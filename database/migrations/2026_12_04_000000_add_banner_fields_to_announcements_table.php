<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Advisory banner fields on tbl_announcements, and date-time start/end windows.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The start and end columns keep their names and become date-times.
     * An end date used to include that whole day, so it becomes 00:00 of
     * the next day (Asia/Manila), which keeps every window the same.
     */
    public function up(): void
    {
        Schema::table('tbl_announcements', function (Blueprint $objTable) {
            $objTable->string('ann_level', 10)->default('info');
            $objTable->boolean('ann_affects_water')->default(false);
            $objTable->string('ann_short_text', 140)->nullable();
            $objTable->dateTime('ann_start_date')->nullable()->change();
            $objTable->dateTime('ann_end_date')->nullable()->change();
        });

        foreach (DB::table('tbl_announcements')->whereNotNull('ann_end_date')->get(['ann_id', 'ann_end_date']) as $objRow) {
            DB::table('tbl_announcements')->where('ann_id', $objRow->ann_id)->update([
                'ann_end_date' => Carbon::parse($objRow->ann_end_date)->startOfDay()->addDay()->format('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down(): void
    {
        // Back to an inclusive end date: the day of the last second of the window.
        foreach (DB::table('tbl_announcements')->whereNotNull('ann_end_date')->get(['ann_id', 'ann_end_date']) as $objRow) {
            DB::table('tbl_announcements')->where('ann_id', $objRow->ann_id)->update([
                'ann_end_date' => Carbon::parse($objRow->ann_end_date)->subSecond()->toDateString(),
            ]);
        }

        foreach (DB::table('tbl_announcements')->whereNotNull('ann_start_date')->get(['ann_id', 'ann_start_date']) as $objRow) {
            DB::table('tbl_announcements')->where('ann_id', $objRow->ann_id)->update([
                'ann_start_date' => Carbon::parse($objRow->ann_start_date)->toDateString(),
            ]);
        }

        Schema::table('tbl_announcements', function (Blueprint $objTable) {
            $objTable->date('ann_start_date')->nullable()->change();
            $objTable->date('ann_end_date')->nullable()->change();
            $objTable->dropColumn(['ann_level', 'ann_affects_water', 'ann_short_text']);
        });
    }
};
