<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds the municipalities of Davao Oriental.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Models\Municipality;
use Illuminate\Database\Seeder;

class MunicipalitySeeder extends Seeder
{
    /**
     * The real, id-backed municipalities table — reuses the 11 names from
     * App\Support\TourismCatalog::municipalities() (the existing "full
     * Davao Oriental dataset"), which stays as static map-display data
     * (name + pin coordinates) and is unaffected by this table existing.
     * Always runs, in every environment — this is structural data, not demo
     * data (see RbacDemoAccountSeeder for the production-gated part).
     */
    public function run(): void
    {
        $arrRows = [
            // [name, code, HDX P-code (OCHA/HDX cod-ab-phl v03)]
            ['Boston', 'BOS', 'PH1102503'],
            ['Cateel', 'CAT', 'PH1102505'],
            ['Baganga', 'BAG', 'PH1102501'],
            ['Caraga', 'CAR', 'PH1102504'],
            ['Manay', 'MAN', 'PH1102508'],
            ['City of Mati', 'MATI', 'PH1102509'],
            ['Tarragona', 'TAR', 'PH1102511'],
            ['San Isidro', 'SAN', 'PH1102510'],
            ['Governor Generoso', 'GOV', 'PH1102506'],
            ['Lupon', 'LUP', 'PH1102507'],
            ['Banaybanay', 'BNB', 'PH1102502'],
        ];

        foreach ($arrRows as [$strName, $code, $strPcode]) {
            Municipality::query()->updateOrCreate(['mun_code' => $code], ['mun_name' => $strName])
                ->forceFill(['mun_pcode' => $strPcode])
                ->save();
        }
    }
}
