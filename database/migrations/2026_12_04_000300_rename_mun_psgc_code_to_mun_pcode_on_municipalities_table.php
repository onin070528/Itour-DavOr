<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renames mun_psgc_code to mun_pcode: the column holds HDX P-codes, not PSA 10-digit PSGC codes.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->dropUnique(['mun_psgc_code']);
        });

        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->renameColumn('mun_psgc_code', 'mun_pcode');
        });

        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->unique(['mun_pcode']);
        });
    }

    public function down(): void
    {
        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->dropUnique(['mun_pcode']);
        });

        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->renameColumn('mun_pcode', 'mun_psgc_code');
        });

        Schema::table('tbl_municipalities', function (Blueprint $objTable) {
            $objTable->unique(['mun_psgc_code']);
        });
    }
};
