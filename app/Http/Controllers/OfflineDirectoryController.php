<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public snapshot of the published tourism directory, kept by the
 * browser for offline reading. Served without a session or cookies (see
 * routes/web.php), so it is the same for every visitor, signed in or not.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

class OfflineDirectoryController extends Controller
{
    private const JSON_OPTIONS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * GET /offline-directory.json — every publicly visible listing
     * (Listing::scopePubliclyVisible(), the same rule as Explore) with only
     * the approved public fields. Columns are selected and mapped one by one,
     * so a new listing column never reaches the snapshot by itself; edits
     * waiting for PTO approval live in lst_pending_changes and are not read.
     *
     * 410 when the snapshot is switched off, so a browser can delete its
     * copy; 503 when it cannot be built whole — never a partial list.
     */
    public function show(): JsonResponse
    {
        $arrSettings = config('tourism_directory.offline_snapshot');

        if (! $arrSettings['enabled']) {
            return $this->_respond(['enabled' => false], 410);
        }

        try {
            $arrSnapshot = [
                'version' => (int) $arrSettings['version'],
                'generatedAt' => now()->toIso8601String(),
                'maxAgeHours' => (int) $arrSettings['max_age_hours'],
                'listings' => $this->_publicListings(),
            ];

            if (strlen(json_encode($arrSnapshot, self::JSON_OPTIONS | JSON_THROW_ON_ERROR)) > (int) $arrSettings['max_bytes']) {
                throw new RuntimeException('The offline directory snapshot is larger than its configured limit.');
            }
        } catch (Throwable $objError) {
            report($objError);

            return $this->_respond(['message' => 'The offline directory is not available right now.'], 503);
        }

        return $this->_respond($arrSnapshot, 200);
    }

    /**
     * @return array<int, array{slug: string, name: string, category: string, type: ?string, municipality: ?string, barangay: ?string, description: ?string}>
     */
    private function _publicListings(): array
    {
        return Listing::query()
            ->publiclyVisible()
            ->select(['lst_id', 'lst_slug', 'cat_id', 'lst_category', 'lst_type', 'lst_name', 'lst_municipality', 'lst_barangay', 'lst_description'])
            ->with('categoryRecord')
            ->orderBy('lst_name')
            ->orderBy('lst_id')
            ->get()
            ->map(fn (Listing $objListing) => [
                'slug' => $objListing->lst_slug,
                'name' => $objListing->lst_name,
                'category' => $objListing->categoryName(),
                'type' => $objListing->lst_type,
                'municipality' => $objListing->lst_municipality,
                'barangay' => $objListing->lst_barangay,
                'description' => $objListing->lst_description,
            ])
            ->values()
            ->all();
    }

    /**
     * `no-cache` makes any HTTP cache ask the server again before reusing a
     * response, so a withdrawn listing is never replayed from it.
     *
     * @param  array<string, mixed>  $arrBody
     */
    private function _respond(array $arrBody, int $intStatus): JsonResponse
    {
        return response()->json($arrBody, $intStatus, [
            'Cache-Control' => 'public, no-cache',
            'X-Robots-Tag' => 'noindex',
        ], self::JSON_OPTIONS);
    }
}
