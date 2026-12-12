<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The PTO province map page: every registered destination and
 * establishment with a saved map location, with the 11 municipality outlines.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Support\MapPins;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MapController extends PtoController
{
    public function index(Request $objRequest): View
    {
        return $this->renderPto($objRequest, 'pto.map', 'map', 'Province Map', [
            'mapData' => [
                'scope' => 'province',
                'municipality' => '',
                'pins' => MapPins::forUser($objRequest->user()),
            ],
        ]);
    }
}
