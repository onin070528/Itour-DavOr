<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Hand-authored demo arrival rows that ArrivalSeeder loads into
 * tbl_arrivals. The former read-model methods were removed on 2026-12-10
 * once every dashboard and page read real data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

/**
 * Demo seed data only: nothing in the application reads from this class.
 */
class EstablishmentMockData
{
    /**
     * The original, hand-authored arrival demo rows for Botanika Nature
     * Resort — the only establishment with any — kept here as the single
     * authored source ArrivalSeeder loads into the `tbl_arrivals` table.
     *
     * @return array<int, array{id: string, date: string, visitorName: ?string, gender: string, classification: string, remarks: ?string, status: string}>
     */
    public static function seedArrivals(string $strName): array
    {
        $arrRows = match ($strName) {
            'Botanika Nature Resort' => [
                ['2026-08-22', 'Kim Soo-jin', 'Female', 'Foreign', 'Celebrating a birthday', 'Recorded'],
                ['2026-08-22', null, 'Male', 'Domestic (Other Province)', null, 'Recorded'],
                ['2026-08-21', 'Marites A.', 'Female', 'Local (Same Province)', null, 'Recorded'],
                ['2026-08-21', null, 'Male', 'Foreign', 'Group of 2', 'Recorded'],
                ['2026-08-20', 'Marco D.', 'Male', 'Domestic (Other Province)', 'Return guest', 'Recorded'],
                ['2026-08-19', null, 'Female', 'Foreign', null, 'Recorded'],
                ['2026-08-19', 'Anna P.', 'Female', 'Local (Same Province)', null, 'Under Review'],
                ['2026-08-18', null, 'Male', 'Domestic (Other Province)', 'Requested airport transfer', 'Recorded'],
                ['2026-08-17', 'Diego R.', 'Male', 'Foreign', null, 'Recorded'],
                ['2026-08-16', null, 'Female', 'Domestic (Other Province)', null, 'Recorded'],
                ['2026-08-15', 'Front Desk Entry', 'Male', 'Local (Same Province)', 'Walk-in', 'Recorded'],
                ['2026-08-14', null, 'Female', 'Foreign', 'Anniversary stay', 'Recorded'],
            ],
            default => [],
        };

        return collect($arrRows)->map(fn ($arrRow, $i) => [
            'id' => 'GR-'.(2026080100 - $i),
            'date' => $arrRow[0],
            'visitorName' => $arrRow[1],
            'gender' => $arrRow[2],
            'classification' => $arrRow[3],
            'remarks' => $arrRow[4],
            'status' => $arrRow[5],
        ])->all();
    }
}
