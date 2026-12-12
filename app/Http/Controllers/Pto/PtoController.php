<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Base controller shared by every PTO-role controller; renders
 * pages with the PTO sidebar chrome pre-wired.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Http\Controllers\Controller;
use App\Support\DashboardNavigation;
use Illuminate\Http\Request;
use Illuminate\View\View;

abstract class PtoController extends Controller
{
    /**
     * Render a PTO page with the sidebar nav, active state, and shared
     * sidebar chrome (System heading, Settings link) already wired up.
     *
     * @param  array<string, mixed>  $arrData
     */
    protected function renderPto(Request $objRequest, string $strView, string $strActiveKey, string $strPageTitle, array $arrData = []): View
    {
        return view($strView, array_merge([
            'user' => $objRequest->user(),
            'navSections' => DashboardNavigation::sections($objRequest->user(), $strActiveKey),
            'pageTitle' => $strPageTitle,
            'accountHeading' => 'System',
            'settingsHref' => route('pto.settings'),
        ], $arrData));
    }
}
