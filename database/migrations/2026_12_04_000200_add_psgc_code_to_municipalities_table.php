<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PSGC code of each municipality, for matching official boundary data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Values are filled later from the official boundary file, after approval.
    public function up(): void
    {
        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->string('mun_psgc_code', 10)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->dropUnique(['mun_psgc_code']);
            $objTable->dropColumn('mun_psgc_code');
        });
    }
};
