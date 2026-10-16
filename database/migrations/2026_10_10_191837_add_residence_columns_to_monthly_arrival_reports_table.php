<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — adds the DOT Form DTA-1 / DTA-2M place-of-residence
 * figures (This City/Municipality, Other City/Municipality, Other Province,
 * Foreign Country — each Male / Female / Total) to
 * tbl_monthly_arrival_reports. Additive only: every new column is
 * nullable, no existing row is changed or backfilled (a report saved
 * before this keeps NULL, i.e. "not recorded"), and down() drops exactly
 * what up() adds.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The DTA-1 residence categories, in form order (App\Enums\ArrivalResidence). */
    private const RESIDENCE_CATEGORIES = ['this_mun', 'other_mun', 'other_prov', 'foreign'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tbl_monthly_arrival_reports', function (Blueprint $table) {
            // NULL = not recorded (never read as zero visitors); 0 = zero.
            foreach (self::RESIDENCE_CATEGORIES as $strCategory) {
                $table->unsignedInteger("mar_res_{$strCategory}_male")->nullable();
                $table->unsignedInteger("mar_res_{$strCategory}_female")->nullable();
                $table->unsignedInteger("mar_res_{$strCategory}_total")->nullable();
            } // end foreach residence category
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_monthly_arrival_reports', function (Blueprint $table) {
            $arrColumns = [];

            foreach (self::RESIDENCE_CATEGORIES as $strCategory) {
                array_push($arrColumns, "mar_res_{$strCategory}_male", "mar_res_{$strCategory}_female", "mar_res_{$strCategory}_total");
            } // end foreach residence category

            $table->dropColumn($arrColumns);
        });
    }
};
