<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the data for DOT Form DTA-2M (Tourism Attraction Visitor
 * Record, one city/municipality, one month) from the municipal report data
 * App\Support\OfficialReportBuilder already produces — the live
 * consolidation of LGU-verified establishment reports, the saved
 * municipal report, or its frozen snapshot once the PTO verified it — so
 * DTA-2M always lists exactly the reports the municipal report counts.
 * Rendered by App\Exports\DtaMunicipalReportExport.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Models\MonthlyArrivalReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One row per establishment report (one report per establishment per
 * month — the unique (lst_id, mar_period_month) index — so nothing is
 * counted twice). The Grand Total is the reported total; a residence
 * figure that wasn't recorded stays NULL; a sex figure (stored without
 * NULL) is shown blank when it can't be told from "not recorded" (see
 * OfficialReportBuilder::knownPart()).
 */
final class DtaMunicipalReportBuilder
{
    /**
     * $blnIsOfficial: whether the municipal report is PTO-approved and its
     * latest revision (TourismAnalytics::isOfficialMunicipalReport()); any
     * other report is a working copy.
     *
     * @param  array<string, mixed>  $arrOfficialReport  an OfficialReportBuilder report (or a frozen snapshot of one)
     * @return array{
     *     reference: string,
     *     status_label: string,
     *     is_official: bool,
     *     period: CarbonImmutable,
     *     municipality: string,
     *     submission_summary: string,
     *     rows: array<int, array{attraction: string, figures: array<string, ?int>, total: int}>,
     *     totals: array<string, ?int>,
     *     grand_total: int,
     *     has_residence_data: bool,
     *     sex_unspecified: int,
     *     residence_unspecified: int,
     *     incomplete_attractions: array<int, string>,
     * }
     */
    public static function build(array $arrOfficialReport, string $strMunicipality, CarbonImmutable $dtMonth, bool $blnIsOfficial = false): array
    {
        $objSourceRows = collect($arrOfficialReport['groups'] ?? [])
            ->flatMap(fn (array $arrGroup) => $arrGroup['rows'])
            ->sortBy('establishment', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $arrResidenceKeys = array_keys(MonthlyArrivalReport::residenceColumns());
        $blnHasResidenceData = $objSourceRows->isEmpty()
            || $objSourceRows->every(fn (array $arrRow) => array_key_exists($arrResidenceKeys[0], $arrRow));

        $arrRows = $objSourceRows->map(fn (array $arrRow) => self::_row($arrRow, $arrResidenceKeys))->all();

        return [
            'reference' => (string) ($arrOfficialReport['reference_number'] ?? ''),
            'status_label' => (string) ($arrOfficialReport['status_label'] ?? ''),
            'is_official' => $blnIsOfficial,
            'period' => $dtMonth->startOfMonth(),
            'municipality' => $strMunicipality,
            'submission_summary' => (string) ($arrOfficialReport['submission_summary'] ?? ''),
            'rows' => $arrRows,
            'has_residence_data' => $blnHasResidenceData,
            ...self::summarize($arrRows),
        ];
    } // end build

    /**
     * Totals of DTA rows (this builder's 'rows' shape — also used for the
     * province-wide DTA-2P): each figure summed (NULL when no row recorded
     * it), the reported Grand Total, how many visitors have no sex or no
     * residence recorded, and which attractions have an incomplete
     * breakdown.
     *
     * @param  array<int, array{attraction: string, figures: array<string, ?int>, total: int}>  $arrRows
     * @return array{totals: array<string, ?int>, grand_total: int, sex_unspecified: int, residence_unspecified: int, incomplete_attractions: array<int, string>}
     */
    public static function summarize(array $arrRows): array
    {
        $arrTotals = self::_sumFigures(collect($arrRows));
        $intGrandTotal = (int) array_sum(array_column($arrRows, 'total'));
        $intSexKnown = (int) $arrTotals['male'] + (int) $arrTotals['female'];

        return [
            'totals' => $arrTotals,
            'grand_total' => $intGrandTotal,
            'sex_unspecified' => max(0, $intGrandTotal - $intSexKnown),
            'residence_unspecified' => max(0, $intGrandTotal - (int) array_sum(self::_residenceTotals($arrTotals))),
            'incomplete_attractions' => collect($arrRows)->filter(fn (array $arrRow) => self::_isIncomplete($arrRow))->pluck('attraction')->values()->all(),
        ];
    } // end summarize

    /**
     * The breakdown figure keys of a row, in DTA-2M column order (the same
     * as DTA-1): residence groups, then Grand Total male/female.
     *
     * @return array<int, string>
     */
    public static function figureKeys(): array
    {
        return array_keys(DtaOneReportBuilder::figureColumns());
    } // end figureKeys

    /**
     * @param  array<string, mixed>  $arrRow  an OfficialReportBuilder::breakdownRows() row
     * @param  array<int, string>  $arrResidenceKeys
     * @return array{attraction: string, figures: array<string, ?int>, total: int}
     */
    private static function _row(array $arrRow, array $arrResidenceKeys): array
    {
        $intTotal = (int) $arrRow['total'];
        $intSexSum = (int) $arrRow['male'] + (int) $arrRow['female'];
        $arrFigures = [];

        foreach ($arrResidenceKeys as $strKey) {
            $arrFigures[$strKey] = isset($arrRow[$strKey]) ? (int) $arrRow[$strKey] : null;
        } // end foreach residence key

        $arrFigures['male'] = OfficialReportBuilder::knownPart((int) $arrRow['male'], $intSexSum, $intTotal);
        $arrFigures['female'] = OfficialReportBuilder::knownPart((int) $arrRow['female'], $intSexSum, $intTotal);

        return ['attraction' => (string) $arrRow['establishment'], 'figures' => $arrFigures, 'total' => $intTotal];
    } // end _row

    /**
     * Sums each figure over the rows; NULL when no row recorded it.
     *
     * @param  Collection<int, array{attraction: string, figures: array<string, ?int>, total: int}>  $objRows
     * @return array<string, ?int>
     */
    private static function _sumFigures(Collection $objRows): array
    {
        $arrTotals = [];

        foreach (self::figureKeys() as $strKey) {
            $objProvided = $objRows->pluck("figures.{$strKey}")->reject(fn (mixed $mixValue) => $mixValue === null);
            $arrTotals[$strKey] = $objProvided->isEmpty() ? null : (int) $objProvided->sum();
        } // end foreach figure

        return $arrTotals;
    } // end _sumFigures

    /**
     * @param  array<string, ?int>  $arrFigures
     * @return array<int, ?int>
     */
    private static function _residenceTotals(array $arrFigures): array
    {
        return array_map(
            fn (string $strKey) => $arrFigures[$strKey],
            array_values(array_filter(self::figureKeys(), fn (string $strKey) => str_ends_with($strKey, '_total')))
        );
    } // end _residenceTotals

    /**
     * Whether a row's sex or residence breakdown covers fewer visitors than
     * its reported total.
     *
     * @param  array{attraction: string, figures: array<string, ?int>, total: int}  $arrRow
     */
    private static function _isIncomplete(array $arrRow): bool
    {
        $intSexSum = (int) $arrRow['figures']['male'] + (int) $arrRow['figures']['female'];
        $intResidenceSum = (int) array_sum(self::_residenceTotals($arrRow['figures']));

        return $intSexSum < $arrRow['total'] || $intResidenceSum < $arrRow['total'];
    } // end _isIncomplete
}
