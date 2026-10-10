<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — adds the DOT Form DTA-1 place-of-residence headcount
 * (This City/Municipality, Other City/Municipality, Other Province, Foreign
 * Country — each Male / Female / Total), QR verification fields, and a
 * duplicate-submission key to tbl_arrivals. Additive only: every new column
 * is nullable, no existing row is changed, and down() drops exactly what
 * up() adds. arr_party_size keeps its meaning as the group's reported total.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The DTA-1 residence categories, in form order. */
    private const RESIDENCE_CATEGORIES = ['this_mun', 'other_mun', 'other_prov', 'foreign'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tbl_arrivals', function (Blueprint $table) {
            // NULL = not provided (never read as zero visitors); 0 = zero.
            foreach (self::RESIDENCE_CATEGORIES as $strCategory) {
                $table->unsignedInteger("arr_res_{$strCategory}_male")->nullable();
                $table->unsignedInteger("arr_res_{$strCategory}_female")->nullable();
                $table->unsignedInteger("arr_res_{$strCategory}_total")->nullable();
            } // end foreach residence category

            $table->foreignId('arr_verified_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $table->timestamp('arr_verified_at')->nullable();
            $table->text('arr_review_remarks')->nullable();
            $table->string('arr_submission_key', 36)->nullable()->unique();

            $table->index(['lst_id', 'arr_status', 'arr_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_arrivals', function (Blueprint $table) {
            $table->dropIndex(['lst_id', 'arr_status', 'arr_date']);
            $table->dropUnique(['arr_submission_key']);
            $table->dropConstrainedForeignId('arr_verified_by');

            $arrColumns = ['arr_verified_at', 'arr_review_remarks', 'arr_submission_key'];

            foreach (self::RESIDENCE_CATEGORIES as $strCategory) {
                array_push($arrColumns, "arr_res_{$strCategory}_male", "arr_res_{$strCategory}_female", "arr_res_{$strCategory}_total");
            } // end foreach residence category

            $table->dropColumn($arrColumns);
        });
    }
};
