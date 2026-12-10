<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Add the image focus point to tbl_events. Event cards crop the
 * photo to fit; staff pick the part of the photo that must stay visible,
 * stored as a percentage across (x) and down (y), 0–100. 50/50 is the
 * centre, the same crop cards used before. The event modal and event page
 * show the whole photo and ignore these values.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive: two nullable columns with a default of 50, so existing events
     * keep the centred crop.
     */
    public function up(): void
    {
        Schema::table('tbl_events', function (Blueprint $objTable) {
            $objTable->smallInteger('evt_image_focus_x')->nullable()->default(50);
            $objTable->smallInteger('evt_image_focus_y')->nullable()->default(50);
        });
    }

    public function down(): void
    {
        Schema::table('tbl_events', function (Blueprint $objTable) {
            $objTable->dropColumn(['evt_image_focus_x', 'evt_image_focus_y']);
        });
    }
};
