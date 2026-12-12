<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The destinations and establishments plotted on the LGU and PTO
 * management maps. One query serves both: Listing::scopeVisibleTo() limits an
 * LGU account to its own municipality (mun_id) and gives the PTO the whole
 * province, so scope is always derived from the signed-in user.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Models\Listing;
use App\Models\User;

class MapPins
{
    /**
     * Records with a saved map location that $objUser may manage, archived
     * ones and tour guides left out. Unpublished records are included, with
     * their status, because these are management views. Mapbox order is
     * [lng, lat]; the browser builds it from the separate fields.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(User $objUser): array
    {
        return Listing::query()
            ->visibleTo($objUser)
            ->where('lst_status', '!=', 'Archived')
            ->whereNotNull('lst_lat')
            ->whereNotNull('lst_lng')
            ->with('categoryRecord')
            ->withRatingSummary()
            ->orderBy('lst_name')
            ->get()
            ->filter(fn (Listing $objListing) => ! $objListing->isTourGuide() && $objListing->hasValidCoordinates())
            ->map(fn (Listing $objListing) => [
                'name' => $objListing->lst_name,
                'categoryLabel' => $objListing->isDestinationOnly() && $objListing->lst_type ? $objListing->lst_type : $objListing->categoryRecord?->cat_name,
                'isDestination' => $objListing->isDestinationOnly(),
                'municipality' => $objListing->lst_municipality,
                'barangay' => $objListing->lst_barangay,
                'status' => $objListing->lst_status,
                'lat' => (float) $objListing->lst_lat,
                'lng' => (float) $objListing->lst_lng,
                'rating' => $objListing->publicRating(),
                'ratingCount' => $objListing->publicRatingCount(),
            ])
            ->values()
            ->all();
    }
}
