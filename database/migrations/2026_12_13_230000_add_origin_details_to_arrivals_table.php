<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — adds arr_origin_details to tbl_arrivals: the
 * specific origins of a visitor group from the Group Breakdown (residence
 * group, province or country, Male / Female / Total, and whether the
 * male/female split was unknown). Additive only: the column is nullable,
 * no existing row is changed or backfilled, and the DOT DTA-1 residence
 * columns (arr_res_*) stay the source of the official figures.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tbl_arrivals', function (Blueprint $table) {
            // NULL = no origin details recorded (every older record).
            $table->json('arr_origin_details')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_arrivals', function (Blueprint $table) {
            $table->dropColumn('arr_origin_details');
        });
    }
};
