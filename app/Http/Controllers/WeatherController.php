<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public JSON endpoint for the landing page weather chip.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Services\WeatherService;
use Illuminate\Http\JsonResponse;

class WeatherController extends Controller
{
    public function __construct(private readonly WeatherService $objWeather) {}

    /**
     * GET /weather — the cached weather batch for all 11 municipalities, or
     * `{"available": false}` when there is no usable data (the page then
     * hides the chip). The browser never calls the weather API itself, and
     * no visitor data is involved.
     */
    public function index(): JsonResponse
    {
        $arrBatch = $this->objWeather->batch();

        if ($arrBatch === null) {
            return response()->json(['available' => false]);
        }

        return response()->json(['available' => true] + $arrBatch)->header('Cache-Control', 'public, max-age=300');
    }
}
