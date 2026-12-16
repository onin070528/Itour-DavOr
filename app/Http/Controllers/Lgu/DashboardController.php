<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders the LGU dashboard, a municipality-scoped snapshot of
 * tourism activity (arrivals, destinations, establishments, sentiment).
 * Arrival figures come from Verified monthly reports via
 * App\Support\TourismAnalytics; every query is scoped to the signed-in
 * LGU's own mun_id, never to a request value.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Lgu;

use App\Http\Controllers\Concerns\ShowsDestinationRanking;
use App\Models\Listing;
use App\Services\ActionRequiredService;
use App\Services\FeedbackAnalyticsService;
use App\Support\TourismAnalytics;
use App\Support\TourismCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class DashboardController extends LguController
{
    use ShowsDestinationRanking;

    /**
     * The LGU landing page: a snapshot of tourism activity in the user's
     * assigned municipality.
     */
    public function index(Request $objRequest, FeedbackAnalyticsService $objAnalytics, ActionRequiredService $objActionRequired): View
    {
        $objUser = $objRequest->user();
        // The lgu.municipality middleware guarantees a mun_id, so this scope
        // can never fall through to province-wide figures.
        $intMunicipalityId = (int) $objUser->mun_id;
        $arrFilters = [
            'year' => CarbonImmutable::now()->year,
            'month' => null,
            'municipalityId' => $intMunicipalityId,
            'listingId' => null,
            'classification' => null,
        ];

        // Feedback numbers are real (Objective 4), scoped to this LGU's mun_id.
        $objFeedback = $objAnalytics->scopedQuery($objUser);

        // Directory records of this municipality only (Listing::scopeVisibleTo).
        $objListings = Listing::query()
            ->visibleTo($objUser)
            ->where('lst_status', '!=', 'Archived')
            ->get(['lst_id', 'lst_category', 'lst_status']);
        $objDestinations = $objListings->filter(fn (Listing $objListing) => $objListing->isDestinationOnly());
        $objEstablishments = $objListings->reject(fn (Listing $objListing) => $objListing->isDestinationOnly());

        return $this->renderLgu($objRequest, 'lgu.dashboard', 'dashboard', 'Dashboard', [
            'attentionItems' => $objActionRequired->itemsFor($objUser),
            'summary' => $objAnalytics->withFeedbackCards(
                $this->_summaryCards($arrFilters, $objDestinations->all(), $objEstablishments->all()),
                $objFeedback,
            ),
            'trendYear' => $arrFilters['year'],
            'arrivalTrend' => TourismAnalytics::arrivalTrend($arrFilters),
            // Destinations do not record arrivals, so the LGU table ranks
            // the establishments that do ("Establishment Performance").
            'topEstablishments' => $this->establishmentRankingRows($arrFilters, $objFeedback, $objAnalytics),
            'establishmentCategories' => $objEstablishments
                ->groupBy('lst_category')
                ->map(fn ($objGroup, string $strCategory) => ['label' => TourismCatalog::categoryLabel($strCategory), 'count' => $objGroup->count()])
                ->sortByDesc('count')
                ->values()
                ->all(),
            'establishmentCount' => $objEstablishments->count(),
            'sentiment' => Arr::only($objAnalytics->sentimentSummary($objFeedback), ['positive', 'neutral', 'negative']),
            'recentActivity' => TourismAnalytics::recentActivity($intMunicipalityId),
        ]);
    }

    /**
     * The four KPI cards. "Tourist Feedback" is a placeholder that
     * FeedbackAnalyticsService::withFeedbackCards() replaces with real data.
     *
     * @param  array<string, mixed>  $arrFilters
     * @param  array<int, Listing>  $arrDestinations
     * @param  array<int, Listing>  $arrEstablishments
     * @return array<int, array{label: string, value: string, delta: ?string, tone: string}>
     */
    private function _summaryCards(array $arrFilters, array $arrDestinations, array $arrEstablishments): array
    {
        $arrComparison = TourismAnalytics::periodComparison($arrFilters);
        [$strArrivalsDelta, $strArrivalsTone] = TourismAnalytics::comparisonDelta($arrComparison);
        $intPublishedDestinations = collect($arrDestinations)->filter(fn (Listing $objListing) => $objListing->isPubliclyVisible())->count();
        $intPublishedEstablishments = collect($arrEstablishments)->filter(fn (Listing $objListing) => $objListing->isPubliclyVisible())->count();

        return [
            ['label' => "Verified Arrivals ({$arrFilters['year']})", 'value' => number_format($arrComparison['current']), 'delta' => $strArrivalsDelta, 'tone' => $strArrivalsTone],
            ['label' => 'Tourism Destinations', 'value' => (string) count($arrDestinations), 'delta' => "{$intPublishedDestinations} published", 'tone' => 'neutral'],
            ['label' => 'Tourism Establishments', 'value' => (string) count($arrEstablishments), 'delta' => "{$intPublishedEstablishments} published", 'tone' => 'success'],
            ['label' => 'Tourist Feedback', 'value' => '—', 'delta' => null, 'tone' => 'neutral'],
        ];
    } // end _summaryCards
}
