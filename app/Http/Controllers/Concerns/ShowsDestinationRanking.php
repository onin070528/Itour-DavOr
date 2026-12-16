<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared performance-table rows for the dashboards: "Destination
 * Performance" (PTO, TourismAnalytics::destinationRanking()) and
 * "Establishment Performance" (LGU, TourismAnalytics::establishmentRanking()),
 * each row with its municipality, feedback count, and % positive.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Concerns;

use App\Models\Listing;
use App\Models\Municipality;
use App\Services\FeedbackAnalyticsService;
use App\Support\TourismAnalytics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

trait ShowsDestinationRanking
{
    /**
     * TourismAnalytics::destinationRanking() for $arrFilters (the caller
     * decides the scope: an LGU passes its own mun_id, the PTO the
     * province or its chosen municipality). Each row carries its feedback
     * count and % positive (of analyzed feedback, null when none is
     * analyzed) from $objFeedback, which must already be scoped to the
     * signed-in user.
     *
     * @param  array<string, mixed>  $arrFilters
     * @return array<int, array{rank: ?int, destination: string, municipality: ?string, total: ?int, feedbackCount: int, positivePercent: int|float|null}>
     */
    protected function destinationRankingRows(array $arrFilters, Builder $objFeedback, FeedbackAnalyticsService $objAnalytics): array
    {
        return $this->_rankingRows(TourismAnalytics::destinationRanking($arrFilters), $objFeedback, $objAnalytics);
    } // end destinationRankingRows

    /**
     * The same rows for TourismAnalytics::establishmentRanking() — the
     * establishments that record tourist arrivals — plus each one's
     * category name.
     *
     * @param  array<string, mixed>  $arrFilters
     * @return array<int, array{rank: ?int, destination: string, category: ?string, municipality: ?string, total: ?int, feedbackCount: int, positivePercent: int|float|null}>
     */
    protected function establishmentRankingRows(array $arrFilters, Builder $objFeedback, FeedbackAnalyticsService $objAnalytics): array
    {
        $colRanking = TourismAnalytics::establishmentRanking($arrFilters);
        $arrRows = $this->_rankingRows($colRanking, $objFeedback, $objAnalytics);
        $arrCategories = $colRanking->map(fn (array $arrRow) => $arrRow['listing']->categoryRecord?->cat_name)->all();

        foreach ($arrRows as $intIndex => $arrRow) {
            $arrRows[$intIndex]['category'] = $arrCategories[$intIndex] ?? null;
        }

        return $arrRows;
    } // end establishmentRankingRows

    /**
     * Adds municipality, feedback count and % positive to ranked
     * listings ($colRanking from TourismAnalytics).
     *
     * @param  Collection<int, array{listing: Listing, name: string, rank: ?int, total: ?int, reportCount: int}>  $colRanking
     * @return array<int, array<string, mixed>>
     */
    private function _rankingRows(Collection $colRanking, Builder $objFeedback, FeedbackAnalyticsService $objAnalytics): array
    {
        $colMunicipalityNames = Municipality::query()
            ->whereIn('mun_id', $colRanking->pluck('listing.mun_id')->unique())
            ->pluck('mun_name', 'mun_id');

        $colFeedback = $objAnalytics
            ->listingSummaries((clone $objFeedback)->whereIn('lst_id', $colRanking->pluck('listing.lst_id')))
            ->keyBy(fn (array $arrSummary) => $arrSummary['listing']?->lst_id);

        return $colRanking->map(function (array $arrRow) use ($colFeedback, $colMunicipalityNames) {
            $arrSummary = $colFeedback->get($arrRow['listing']->lst_id);
            $blnHasAnalyzed = $arrSummary !== null && $arrSummary['sentiment']['analyzed'] > 0;

            return [
                'rank' => $arrRow['rank'],
                'destination' => $arrRow['name'],
                'municipality' => $colMunicipalityNames->get($arrRow['listing']->mun_id),
                'total' => $arrRow['total'],
                'feedbackCount' => $arrSummary['feedback_count'] ?? 0,
                'positivePercent' => $blnHasAnalyzed ? $arrSummary['sentiment']['positive_pct'] : null,
            ];
        })->all();
    } // end _rankingRows
}
