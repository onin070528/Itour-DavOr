<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Fills the approved HDX P-codes (cod-ab-phl v03) of the 11 municipalities, matched by mun_code.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * mun_code => HDX P-code (OCHA/HDX cod-ab-phl v03, PSA and NAMRIA).
     * The same codes are in Database\Seeders\MunicipalitySeeder for new installs.
     *
     * @var array<string, string>
     */
    private const PCODES = [
        'BAG' => 'PH1102501',
        'BNB' => 'PH1102502',
        'BOS' => 'PH1102503',
        'CAR' => 'PH1102504',
        'CAT' => 'PH1102505',
        'GOV' => 'PH1102506',
        'LUP' => 'PH1102507',
        'MAN' => 'PH1102508',
        'MATI' => 'PH1102509',
        'SAN' => 'PH1102510',
        'TAR' => 'PH1102511',
    ];

    public function up(): void
    {
        foreach (self::PCODES as $strCode => $strPcode) {
            DB::table('tbl_municipalities')->where('mun_code', $strCode)->update(['mun_pcode' => $strPcode]);
        }
    }

    public function down(): void
    {
        DB::table('tbl_municipalities')->whereIn('mun_code', array_keys(self::PCODES))->update(['mun_pcode' => null]);
    }
};
