<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders the Establishment role's landing dashboard — performance
 * summary, arrival trend, classification breakdown, and recent activity.
 * Arrival figures come from this account's own listing only (its Verified
 * monthly reports via App\Support\TourismAnalytics, and its counted
 * tbl_arrivals rows), never from a request value.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Establishment;

use App\Models\Arrival;
use App\Services\ActionRequiredService;
use App\Services\FeedbackAnalyticsService;
use App\Support\TourismAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class DashboardController extends EstablishmentController
{
    /**
     * The Establishment landing page: how this establishment is performing.
     */
    public function index(Request $objRequest, FeedbackAnalyticsService $objAnalytics, ActionRequiredService $objActionRequired): View
    {
        $objUser = $objRequest->user();
        $dtNow = CarbonImmutable::now();
        // Feedback numbers are real (Objective 4): this account's own listing only.
        $objFeedback = $objAnalytics->scopedQuery($objUser);

        // An account not yet linked to a listing has no arrival data. It must
        // never reach TourismAnalytics with a null listingId, which would
        // mean "every listing".
        $intListingId = $objUser->lst_id !== null ? (int) $objUser->lst_id : null;
        $blnHasListing = $intListingId !== null;

        $arrFilters = [
            'year' => $dtNow->year,
            'month' => null,
            'municipalityId' => null,
            'listingId' => $intListingId,
            'classification' => null,
        ];

        $arrClassification = $blnHasListing
            ? TourismAnalytics::classificationBreakdown($arrFilters)
            : ['local' => 0, 'foreign' => 0];

        return $this->renderEstablishment($objRequest, 'establishment.dashboard', 'dashboard', 'Dashboard', [
            'attentionItems' => $objActionRequired->itemsFor($objRequest->user()),
            'summary' => $objAnalytics->withFeedbackCards($this->_summaryCards($arrFilters, $blnHasListing, $dtNow), $objFeedback),
            'trendYear' => $arrFilters['year'],
            'arrivalTrend' => $blnHasListing
                ? TourismAnalytics::arrivalTrend($arrFilters)
                : ['month' => [], 'year' => []],
            'classificationBreakdown' => collect([
                'Philippine residents' => $arrClassification['local'],
                'Foreign residents' => $arrClassification['foreign'],
            ]),
            'sentiment' => Arr::only($objAnalytics->sentimentSummary($objFeedback), ['positive', 'neutral', 'negative']),
            'recentActivity' => $blnHasListing
                ? TourismAnalytics::recentActivity(null, 6, $intListingId)
                : collect(),
        ]);
    }

    /**
     * The four KPI cards. "Tourist Feedback" and "Overall Sentiment" are
     * placeholders that FeedbackAnalyticsService::withFeedbackCards()
     * replaces with real data.
     *
     * @param  array<string, mixed>  $arrFilters
     * @return array<int, array{label: string, value: string, delta: ?string, tone: string}>
     */
    private function _summaryCards(array $arrFilters, bool $blnHasListing, CarbonImmutable $dtNow): array
    {
        $intVerified = 0;
        $strVerifiedDelta = 'No linked listing';
        $strVerifiedTone = 'neutral';
        $intRecordedThisMonth = 0;

        if ($blnHasListing) {
            $arrComparison = TourismAnalytics::periodComparison($arrFilters);
            $intVerified = $arrComparison['current'];
            [$strVerifiedDelta, $strVerifiedTone] = TourismAnalytics::comparisonDelta($arrComparison);

            // Visitors already recorded this month (Manual Entries and
            // approved QR check-ins), before the monthly report is verified.
            $intRecordedThisMonth = (int) Arrival::query()
                ->where('lst_id', $arrFilters['listingId'])
                ->counted()
                ->inMonth($dtNow)
                ->sum('arr_party_size');
        }

        return [
            ['label' => "Verified Arrivals ({$arrFilters['year']})", 'value' => number_format($intVerified), 'delta' => $strVerifiedDelta, 'tone' => $strVerifiedTone],
            ['label' => 'Visitors Recorded This Month', 'value' => number_format($intRecordedThisMonth), 'delta' => $dtNow->format('F Y').' · not yet verified', 'tone' => 'neutral'],
            ['label' => 'Tourist Feedback', 'value' => '—', 'delta' => null, 'tone' => 'neutral'],
            ['label' => 'Overall Sentiment', 'value' => '—', 'delta' => null, 'tone' => 'neutral'],
        ];
    } // end _summaryCards
}
