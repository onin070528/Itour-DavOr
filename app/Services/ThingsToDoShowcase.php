<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the landing page "Things to do" section — the published
 * activities that have a photo and at least one public listing — and keeps
 * it cached for ten minutes.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Models\Activity;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ThingsToDoShowcase
{
    public const CACHE_KEY = 'landing.things_to_do';

    public const CACHE_SECONDS = 600;

    /** Most activities the section shows: the signature, a 2×2 grid, and up to 4 more. */
    public const MAX_ACTIVITIES = 9;

    /** Tiles in the 2×2 grid beside the signature card. */
    public const GRID_SIZE = 4;

    /**
     * The section's tiles, split for the layout:
     * - signature: the large card, or null when no activity is the signature
     * - grid: up to 4 tiles beside it (empty without a signature)
     * - rest: the remaining tiles (every tile when there is no signature)
     *
     * The water advisory is not cached here (an advisory can start or end
     * without being saved); the landing page checks it on each request.
     * A failure returns an empty section so the landing page keeps working.
     *
     * @return array{signature: ?array<string, mixed>, grid: array<int, array<string, mixed>>, rest: array<int, array<string, mixed>>}
     */
    public static function forLanding(): array
    {
        try {
            $arrTiles = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => self::_qualifyingTiles());
        } catch (Throwable $errQuery) {
            report($errQuery);
            $arrTiles = [];
        }

        return self::layout($arrTiles);
    }

    /**
     * Splits ordered tiles (signature first) into the layout parts.
     *
     * @param  array<int, array<string, mixed>>  $arrTiles
     * @return array{signature: ?array<string, mixed>, grid: array<int, array<string, mixed>>, rest: array<int, array<string, mixed>>}
     */
    public static function layout(array $arrTiles): array
    {
        $blnHasSignature = $arrTiles !== [] && $arrTiles[0]['isSignature'];

        if (! $blnHasSignature) {
            return ['signature' => null, 'grid' => [], 'rest' => $arrTiles];
        }

        return [
            'signature' => $arrTiles[0],
            'grid' => array_slice($arrTiles, 1, self::GRID_SIZE),
            'rest' => array_slice($arrTiles, 1 + self::GRID_SIZE),
        ];
    }

    /**
     * Clears the cached section. Called when an activity, listing, or
     * announcement is saved or deleted; a cache failure never blocks that save.
     */
    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $errCache) {
            report($errCache);
        }
    }

    /**
     * Published activities with a photo and at least one matching public
     * listing, signature first, then by sort order and name — one query.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function _qualifyingTiles(): array
    {
        return Activity::query()
            ->published()
            ->whereNotNull('act_image')
            ->withPublicListingCount()
            ->orderByDesc('act_is_signature')
            ->orderBy('act_sort_order')
            ->orderBy('act_name')
            ->get()
            // Summary comment: a tile needs its photo, so a missing photo file leaves it out.
            ->filter(fn (Activity $objActivity) => (int) $objActivity->public_listing_count > 0 && $objActivity->hasImageFile())
            ->take(self::MAX_ACTIVITIES)
            ->map(fn (Activity $objActivity) => [
                'slug' => $objActivity->act_slug,
                'name' => $objActivity->act_name,
                'summary' => $objActivity->act_summary,
                'tip' => $objActivity->act_tip,
                'imageUrl' => $objActivity->imageUrl(),
                'photoCredit' => $objActivity->photoCredit(),
                'placeCount' => (int) $objActivity->public_listing_count,
                'isSignature' => $objActivity->act_is_signature,
                'isWaterBased' => $objActivity->act_water_based,
            ])
            ->values()
            ->all();
    }
}
