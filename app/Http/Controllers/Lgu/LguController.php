<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Base controller shared by every LGU-role controller; renders
 * pages with the LGU sidebar chrome and the account's municipality pre-wired.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Lgu;

use App\Http\Controllers\Controller;
use App\Models\EstablishmentImage;
use App\Models\User;
use App\Support\DashboardNavigation;
use Illuminate\Http\Request;
use Illuminate\View\View;

abstract class LguController extends Controller
{
    /**
     * Render an LGU page with the sidebar nav, active state, and shared
     * sidebar chrome already wired up, plus the current user's assigned
     * municipality — every LGU page is scoped to it.
     *
     * @param  array<string, mixed>  $arrData
     */
    protected function renderLgu(Request $objRequest, string $strView, string $strActiveKey, string $strPageTitle, array $arrData = []): View
    {
        $objUser = $objRequest->user();

        return view($strView, array_merge([
            'user' => $objUser,
            'municipality' => $objUser->usr_organization_subtitle,
            'navSections' => DashboardNavigation::sections($objUser, $strActiveKey),
            'pageTitle' => $strPageTitle,
            'accountHeading' => 'System',
            'settingsHref' => route('lgu.settings'),
        ], $arrData));
    }

    /**
     * Photos waiting for this LGU's verification, per listing (lst_id =>
     * count) — the same rule as the photo queue (awaitingLguDecision()).
     *
     * @return array<int, int>
     */
    protected function pendingPhotoCounts(User $objUser): array
    {
        if ($objUser->mun_id === null) {
            return [];
        }

        return EstablishmentImage::query()
            ->awaitingLguDecision($objUser)
            ->toBase()
            ->selectRaw('lst_id, COUNT(*) AS photo_count')
            ->groupBy('lst_id')
            ->pluck('photo_count', 'lst_id')
            ->all();
    }

    /**
     * Establishments (not images) with at least one Pending photo routed
     * to this LGU — Establishment-sourced uploads within its own
     * municipality only (App\Policies\ImagePolicy::approve() routing) —
     * for the directory's "Photos to verify" notice, which counts
     * listings. The sidebar badge counts individual photos instead
     * (App\Services\ActionRequiredService).
     */
    protected function imageApprovalCount(User $objUser): int
    {
        if ($objUser->mun_id === null) {
            return 0;
        }

        return EstablishmentImage::query()
            ->awaitingLguDecision($objUser)
            ->distinct()
            ->count('lst_id');
    }
}
