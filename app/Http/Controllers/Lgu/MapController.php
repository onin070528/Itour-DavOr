<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The LGU municipality map page: the boundary of the signed-in
 * LGU's own municipality and the destinations and establishments in it.
 * The municipality comes from the authenticated user's mun_id, never from
 * the request.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Lgu;

use App\Models\Municipality;
use App\Support\MapPins;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MapController extends LguController
{
    public function index(Request $objRequest): View
    {
        $objUser = $objRequest->user();

        return $this->renderLgu($objRequest, 'lgu.map', 'map', 'Municipality Map', [
            'mapData' => [
                'scope' => 'municipality',
                'municipality' => (string) Municipality::query()->whereKey((int) $objUser->mun_id)->value('mun_name'),
                'pins' => MapPins::forUser($objUser),
            ],
        ]);
    }
}
