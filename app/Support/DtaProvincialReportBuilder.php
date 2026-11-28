<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the data for DOT Form DTA-2P (Tourism Attraction Visitor
 * Record, province level, one month): every LGU's PTO-verified municipal
 * report for the month — its frozen snapshot whenever it has one — run
 * through App\Support\DtaMunicipalReportBuilder, grouped by LGU. Rendered
 * by App\Exports\DtaProvincialReportExport.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Models\Municipality;
use App\Models\MunicipalReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Only PTO-verified, latest-revision municipal reports count
 * (TourismAnalytics::approvedMunicipalReportsFor()): drafts, reports
 * pending PTO review, returned reports, and a verified report since
 * reopened by the LGU are never official totals. One report per LGU and
 * one row per establishment report, so nothing is counted twice; an LGU
 * without a verified report is listed in the notes, never as zero.
 */
final class DtaProvincialReportBuilder
{
    /** The province this system reports for (DTA-2P "Name of Province"). */
    public const PROVINCE_NAME = 'Davao Oriental';

    /**
     * @param  Collection<int, MunicipalReport>  $objApprovedReports  TourismAnalytics::approvedMunicipalReportsFor()
     * @return array{
     *     period: CarbonImmutable,
     *     province: string,
     *     lgus: array<int, array{municipality: string, reference: string, rows: array<int, array{attraction: string, figures: array<string, ?int>, total: int}>, has_residence_data: bool}>,
     *     totals: array<string, ?int>,
     *     grand_total: int,
     *     sex_unspecified: int,
     *     residence_unspecified: int,
     *     incomplete_attractions: array<int, string>,
     *     approved_total: int,
     *     municipal_report_ids: array<int, int>,
     *     unreported_lgus: array<int, string>,
     * }
     */
    public static function build(Collection $objApprovedReports, CarbonImmutable $dtMonth): array
    {
        // One report per LGU: the highest revision, should more than one ever qualify.
        $objReports = $objApprovedReports
            ->sortBy('mrp_revision_number')
            ->keyBy('mun_id')
            ->values();

        $arrLgus = $objReports
            ->map(fn (MunicipalReport $objReport) => self::_lgu($objReport, $dtMonth))
            ->filter(fn (array $arrLgu) => $arrLgu['rows'] !== [])
            ->sortBy('municipality', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        // Each row labelled with its LGU, so the incomplete list stays unambiguous.
        $arrRows = collect($arrLgus)
            ->flatMap(fn (array $arrLgu) => array_map(
                fn (array $arrRow) => [...$arrRow, 'attraction' => "{$arrRow['attraction']} ({$arrLgu['municipality']})"],
                $arrLgu['rows']
            ))
            ->all();

        $objReportedIds = $objReports->pluck('mun_id');

        return [
            'period' => $dtMonth->startOfMonth(),
            'province' => self::PROVINCE_NAME,
            'lgus' => $arrLgus,
            ...DtaMunicipalReportBuilder::summarize($arrRows),
            'approved_total' => (int) $objReports->sum('mrp_total_arrivals'),
            'municipal_report_ids' => $objReports->pluck('mrp_id')->map(fn (mixed $mixId) => (int) $mixId)->all(),
            'unreported_lgus' => Municipality::query()
                ->whereNotIn('mun_id', $objReportedIds)
                ->orderBy('mun_name')
                ->pluck('mun_name')
                ->all(),
        ];
    } // end build

    /**
     * One LGU's block: its verified report's frozen snapshot (or, for a
     * report verified before snapshots existed, its saved data) as DTA rows.
     *
     * @return array{municipality: string, reference: string, rows: array<int, array{attraction: string, figures: array<string, ?int>, total: int}>, has_residence_data: bool}
     */
    private static function _lgu(MunicipalReport $objReport, CarbonImmutable $dtMonth): array
    {
        $arrData = $objReport->mrp_frozen_snapshot ?: OfficialReportBuilder::fromMunicipalReport($objReport);
        $strMunicipality = $objReport->municipalityRecord?->mun_name ?? (string) $objReport->mrp_municipality;
        // Every report here came from approvedMunicipalReportsFor(), so each block is official.
        $arrMunicipal = DtaMunicipalReportBuilder::build($arrData, $strMunicipality, $dtMonth, true);

        return [
            'municipality' => $strMunicipality,
            'reference' => $arrMunicipal['reference'],
            'rows' => $arrMunicipal['rows'],
            'has_residence_data' => $arrMunicipal['has_residence_data'],
        ];
    } // end _lgu
}
