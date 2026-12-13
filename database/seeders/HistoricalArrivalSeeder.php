<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds the 2024 and 2025 province-wide monthly guest arrival totals
 * (Form A, "Report on the Regional Distribution of Travelers", Davao
 * Oriental) as historical data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HistoricalArrivalSeeder extends Seeder
{
    /**
     * Year => [source note, month => [Philippine residents, foreign
     * nationals, overseas Filipinos]]. The grand total of a month is the sum
     * of the three. Year totals printed on the forms:
     *  - 2024: 506,490 residents, 1,140 foreign, 507,630 overall.
     *  - 2025: 476,587 residents, 1,951 foreign, 478,538 overall.
     *
     * @var array<int, array{source: string, months: array<int, array{0: int, 1: int, 2: int}>}>
     */
    private const HISTORICAL_YEARS = [
        2024 => [
            'source' => '2024 Davao Oriental Summary, DAE-3B.2 and Form A',
            'months' => [
                1 => [40752, 62, 0],
                2 => [30221, 83, 0],
                3 => [51219, 102, 0],
                4 => [33599, 96, 0],
                5 => [38346, 140, 0],
                6 => [55125, 95, 0],
                7 => [43384, 115, 0],
                8 => [37762, 84, 0],
                9 => [32887, 90, 0],
                10 => [40620, 85, 0],
                11 => [42243, 71, 0],
                12 => [60332, 117, 0],
            ],
        ],
        2025 => [
            'source' => '2025 Davao Oriental Tourist Arrival Data Summary, Form A',
            'months' => [
                1 => [35024, 161, 0],
                2 => [33424, 201, 0],
                3 => [29340, 199, 0],
                4 => [51459, 292, 0],
                5 => [48033, 241, 0],
                6 => [45158, 84, 0],
                7 => [39610, 113, 0],
                8 => [42216, 97, 0],
                9 => [38516, 99, 0],
                10 => [30033, 106, 0],
                11 => [28464, 103, 0],
                12 => [55310, 255, 0],
            ],
        ],
    ];

    /**
     * Create-only: a month that already has a row is left exactly as it is,
     * so re-seeding never overwrites a correction made afterwards.
     */
    public function run(): void
    {
        $arrRows = [];

        foreach (self::HISTORICAL_YEARS as $intYear => $arrYear) {
            foreach ($arrYear['months'] as $intMonth => [$intResidents, $intForeign, $intOverseas]) {
                array_push($arrRows, [
                    'har_year' => $intYear,
                    'har_month' => $intMonth,
                    'har_philippine_residents' => $intResidents,
                    'har_foreign_nationals' => $intForeign,
                    'har_overseas_filipinos' => $intOverseas,
                    'har_total_arrivals' => $intResidents + $intForeign + $intOverseas,
                    'har_source' => $arrYear['source'],
                    'har_created_at' => now(),
                ]);
            } // end foreach month
        } // end foreach year

        DB::table('tbl_historical_arrivals')->insertOrIgnore($arrRows);
    }
}
