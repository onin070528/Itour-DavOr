<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the data for one establishment's DOT Form DTA-1 (Tourism
 * Attraction Visitor Record) for the month of a MonthlyArrivalReport — one
 * row per calendar day, from the counted arrivals (Manual Entries and
 * approved QR Check-ins) that report was added up from. Rendered into the
 * official workbook by App\Exports\DtaOneReportExport.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Enums\ArrivalResidence;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Models\Arrival;
use App\Models\MonthlyArrivalReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Figures keep DTA-1's rule "Total number must be reported. Sex and
 * Residence entries are optional": the Grand Total is always the reported
 * total (arr_party_size), never the sum of a possibly incomplete breakdown,
 * and a breakdown figure no arrival provided stays NULL (blank on the
 * form), never zero. A day with no counted arrivals reports a Grand Total
 * of 0 and no breakdown.
 */
final class DtaOneReportBuilder
{
    /** Grand Total breakdown columns on tbl_arrivals (derived per arrival by ArrivalRecorder). */
    private const GRAND_TOTAL_COLUMNS = ['male' => 'arr_party_male', 'female' => 'arr_party_female'];

    /** Shown when a report has no day-by-day arrival records (see isAvailableFor()). */
    public const UNAVAILABLE_MESSAGE = 'A DTA-1 can only be generated from the daily arrival records of an establishment that reports online through iTOUR. This report has no daily records.';

    /**
     * Whether a DTA-1 can be generated for the report: only a Digital
     * report of a QR-enabled establishment has the day-by-day arrival
     * records the form needs. A Manual/Paper report holds monthly totals
     * only, so it has no daily rows to export.
     */
    public static function isAvailableFor(MonthlyArrivalReport $objReport): bool
    {
        $objReport->loadMissing('listing.categoryRecord');

        $blnIsDigital = $objReport->mar_submission_source === ReportSubmissionSource::Digital;
        $blnIsQrEnabled = $objReport->listing?->isQrEnabled() ?? false;

        return $blnIsDigital && $blnIsQrEnabled;
    } // end isAvailableFor

    /**
     * The breakdown figures of one day row, in DTA-1 column order — each
     * residence group's male/female/total, then the Grand Total
     * male/female (the Grand Total itself is 'total') — keyed by figure
     * name, each with its tbl_arrivals column.
     *
     * @return array<string, string>
     */
    public static function figureColumns(): array
    {
        $arrColumns = [];

        foreach (ArrivalResidence::cases() as $objResidence) {
            foreach (['male', 'female', 'total'] as $strPart) {
                $arrColumns["{$objResidence->value}_{$strPart}"] = $objResidence->column($strPart);
            } // end foreach part
        } // end foreach residence

        return [...$arrColumns, ...self::GRAND_TOTAL_COLUMNS];
    } // end figureColumns

    /**
     * @return array{
     *     reference: string,
     *     status_label: string,
     *     is_official: bool,
     *     period: CarbonImmutable,
     *     municipality: string,
     *     attraction: string,
     *     attraction_type: string,
     *     days: array<int, array{weekday: string, figures: array<string, ?int>, total: int}>,
     *     totals: array<string, ?int>,
     *     grand_total: int,
     *     record_count: int,
     *     sex_unspecified: int,
     *     residence_unspecified: int,
     *     incomplete_days: array<int, int>,
     *     report_total: int,
     * }
     */
    public static function build(MonthlyArrivalReport $objReport): array
    {
        $objReport->loadMissing(['listing.categoryRecord', 'municipality']);

        $objListing = $objReport->listing;
        $dtMonth = CarbonImmutable::parse($objReport->mar_period_month)->startOfMonth();
        $objArrivals = self::_countedArrivals($objReport, $dtMonth);
        $objArrivalsByDay = $objArrivals->groupBy(fn (Arrival $objArrival) => (int) $objArrival->arr_date->format('j'));

        // One row per calendar day of the month (28 to 31 rows).
        $arrDays = [];
        $intDay = 1;

        while ($intDay <= $dtMonth->daysInMonth) {
            $objDayArrivals = $objArrivalsByDay->get($intDay, collect());
            $arrDays[$intDay] = [
                'weekday' => $dtMonth->setDay($intDay)->format('D'),
                'figures' => self::_sumFigures($objDayArrivals),
                'total' => (int) $objDayArrivals->sum('arr_party_size'),
            ];
            $intDay++;
        } // end while day

        $arrTotals = self::_sumFigures($objArrivals);
        $intGrandTotal = (int) $objArrivals->sum('arr_party_size');

        return [
            'reference' => sprintf('MAR-%06d', $objReport->mar_id),
            'status_label' => $objReport->mar_status->label(),
            // Official only once the LGU verified it; before that it is a working copy.
            'is_official' => $objReport->mar_status === MonthlyReportStatus::Verified,
            'period' => $dtMonth,
            'municipality' => $objReport->municipality?->mun_name ?? (string) $objListing->lst_municipality,
            'attraction' => $objListing->lst_name,
            'attraction_type' => self::_attractionType($objReport),
            'days' => $arrDays,
            'totals' => $arrTotals,
            'grand_total' => $intGrandTotal,
            'record_count' => $objArrivals->count(),
            'sex_unspecified' => self::_unspecified($intGrandTotal, [$arrTotals['male'], $arrTotals['female']]),
            'residence_unspecified' => self::_unspecified($intGrandTotal, self::_residenceTotals($arrTotals)),
            'incomplete_days' => self::_incompleteDays($arrDays),
            'report_total' => (int) $objReport->mar_total_visitors,
        ];
    } // end build

    /**
     * The counted arrivals this report was added up from (Save Draft links
     * them through mar_id), limited to the report's month. Pending,
     * returned, and legacy rows are never counted.
     *
     * @return Collection<int, Arrival>
     */
    private static function _countedArrivals(MonthlyArrivalReport $objReport, CarbonImmutable $dtMonth): Collection
    {
        return $objReport->arrivals()
            ->counted()
            ->inMonth($dtMonth)
            ->get(['arr_id', 'arr_date', 'arr_party_size', ...array_values(self::figureColumns())]);
    } // end _countedArrivals

    /**
     * Sums each breakdown figure over the given arrivals. A figure stays
     * NULL when none of them provided it, so "not recorded" never turns
     * into zero visitors.
     *
     * @param  Collection<int, Arrival>  $objArrivals
     * @return array<string, ?int>
     */
    private static function _sumFigures(Collection $objArrivals): array
    {
        $arrFigures = [];

        foreach (self::figureColumns() as $strKey => $strColumn) {
            $objProvided = $objArrivals->pluck($strColumn)->reject(fn (mixed $mixValue) => $mixValue === null);
            $arrFigures[$strKey] = $objProvided->isEmpty() ? null : (int) $objProvided->sum();
        } // end foreach column

        return $arrFigures;
    } // end _sumFigures

    /**
     * @param  array<string, ?int>  $arrFigures
     * @return array<int, ?int> Each residence group's total.
     */
    private static function _residenceTotals(array $arrFigures): array
    {
        return array_map(
            fn (ArrivalResidence $objResidence) => $arrFigures["{$objResidence->value}_total"],
            ArrivalResidence::cases()
        );
    } // end _residenceTotals

    /**
     * How many of $intTotal visitors the given parts leave unaccounted for.
     *
     * @param  array<int, ?int>  $arrParts
     */
    private static function _unspecified(int $intTotal, array $arrParts): int
    {
        return max(0, $intTotal - array_sum(array_map('intval', $arrParts)));
    } // end _unspecified

    /**
     * Days whose sex or residence breakdown covers fewer visitors than the
     * day's reported total.
     *
     * @param  array<int, array{weekday: string, figures: array<string, ?int>, total: int}>  $arrDays
     * @return array<int, int>
     */
    private static function _incompleteDays(array $arrDays): array
    {
        $arrIncomplete = [];

        foreach ($arrDays as $intDay => $arrDay) {
            $intSexUnspecified = self::_unspecified($arrDay['total'], [$arrDay['figures']['male'], $arrDay['figures']['female']]);
            $intResidenceUnspecified = self::_unspecified($arrDay['total'], self::_residenceTotals($arrDay['figures']));

            if ($intSexUnspecified > 0 || $intResidenceUnspecified > 0) {
                $arrIncomplete[] = $intDay;
            }
        } // end foreach day

        return $arrIncomplete;
    } // end _incompleteDays

    /**
     * "Type of Tourism Attraction": the establishment's existing category
     * and type (e.g. "Accommodation — Resort").
     */
    private static function _attractionType(MonthlyArrivalReport $objReport): string
    {
        $objListing = $objReport->listing;
        $strCategory = (string) $objListing->categoryRecord?->cat_name;
        $strType = (string) $objListing->lst_type;

        return implode(' — ', array_filter([$strCategory, $strType], fn (string $strPart) => $strPart !== ''));
    } // end _attractionType
}
