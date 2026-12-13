<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders the PTO Tourism Monitoring Dashboard — KPIs, arrival
 * trend, LGU visitation statistics, reporting status, visitor
 * classification, and destination performance, aggregated from real
 * Verified MonthlyArrivalReport / MunicipalReport data via
 * App\Support\TourismAnalytics. PTO watches and validates this data; it
 * never re-encodes it.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Http\Controllers\Concerns\ShowsDestinationRanking;
use App\Models\HistoricalArrival;
use App\Models\Listing;
use App\Models\Municipality;
use App\Services\ActionRequiredService;
use App\Services\FeedbackAnalyticsService;
use App\Support\TourismAnalytics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends PtoController
{
    use ShowsDestinationRanking;

    /**
     * The PTO landing page: the province-wide Tourism Monitoring Dashboard.
     */
    public function index(Request $objRequest, FeedbackAnalyticsService $objAnalytics, ActionRequiredService $objActionRequired): View
    {
        $arrFilters = TourismAnalytics::resolveFilters($objRequest);
        $arrComparison = TourismAnalytics::periodComparison($arrFilters);

        $objMunicipalities = Municipality::query()->orderBy('mun_name')->get();

        // The Establishment filter only ever lists records that can
        // actually collect arrivals — same single source of truth as the
        // Tourism Directory (Listing::isQrEnabled()).
        $objEstablishments = Listing::query()
            ->with('categoryRecord')
            ->when($arrFilters['municipalityId'], fn ($objQuery, $intId) => $objQuery->where('mun_id', $intId))
            ->orderBy('lst_name')
            ->get()
            ->filter(fn (Listing $objListing) => $objListing->isQrEnabled())
            ->values();

        $objReportingStatus = TourismAnalytics::reportingStatus($arrFilters);
        $intNotYetReportedCount = $objReportingStatus->where('status', '!=', 'Verified')->count();

        // Destination Performance follows the year, month, municipality, and
        // classification filters. The Establishment filter is left out on
        // purpose: one establishment would leave every destination blank.
        $arrDestinationFilters = [...$arrFilters, 'listingId' => null];

        return $this->renderPto($objRequest, 'pto.dashboard', 'dashboard', 'Tourism Monitoring Dashboard', [
            'attentionItems' => $objActionRequired->itemsFor($objRequest->user()),
            'filters' => $arrFilters,
            'yearOptions' => TourismAnalytics::yearOptions(),
            'municipalities' => $objMunicipalities,
            'establishments' => $objEstablishments,
            'historicalArrivals' => $this->historicalArrivals(),
            'kpis' => TourismAnalytics::kpis($arrFilters, $arrComparison),
            'arrivalTrend' => TourismAnalytics::arrivalTrend($arrFilters),
            'municipalityComparison' => TourismAnalytics::municipalityComparison($arrFilters),
            'reportingStatus' => $objReportingStatus,
            'notYetReportedCount' => $intNotYetReportedCount,
            'classification' => TourismAnalytics::classificationBreakdown($arrFilters),
            'recentActivity' => TourismAnalytics::recentActivity($arrFilters['municipalityId']),
            'topDestinations' => $this->destinationRankingRows($arrDestinationFilters, $objAnalytics->scopedQuery($objRequest->user()), $objAnalytics),
        ]);
    }

    /**
     * Every year of historical province-wide monthly totals, newest first, or
     * an empty list when none has been loaded. Shown beside, never merged
     * into, the live verified-arrival figures.
     *
     * @return array<int, array{year: int, months: array<int, array<string, int>>, total: int, residents: int, foreign: int}>
     */
    private function historicalArrivals(): array
    {
        $arrYears = [];

        foreach (HistoricalArrival::query()->orderByDesc('har_year')->orderBy('har_month')->get()->groupBy('har_year') as $intYear => $objRows) {
            array_push($arrYears, [
                'year' => (int) $intYear,
                'months' => $objRows->mapWithKeys(fn (HistoricalArrival $objRow) => [(int) $objRow->har_month => [
                    'residents' => (int) $objRow->har_philippine_residents,
                    'foreign' => (int) $objRow->har_foreign_nationals,
                    'total' => (int) $objRow->har_total_arrivals,
                ]])->all(),
                'total' => (int) $objRows->sum('har_total_arrivals'),
                'residents' => (int) $objRows->sum('har_philippine_residents'),
                'foreign' => (int) $objRows->sum('har_foreign_nationals'),
            ]);
        } // end foreach year

        return $arrYears;
    }
}
