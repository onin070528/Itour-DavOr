<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared "Destination Performance" rows for the LGU and PTO
 * dashboards: TourismAnalytics::destinationRanking() with each
 * destination's municipality, feedback count, and % positive.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Concerns;

use App\Models\Municipality;
use App\Services\FeedbackAnalyticsService;
use App\Support\TourismAnalytics;
use Illuminate\Database\Eloquent\Builder;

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
        $colRanking = TourismAnalytics::destinationRanking($arrFilters);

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
    } // end destinationRankingRows
}
