<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — creates tbl_hotline_numbers, the extra contact numbers
 * of a hotline (for example a second mobile network or a landline).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only. tbl_hotlines.hot_contact_number stays the primary
     * number of every hotline and is not touched; this table holds only the
     * extra numbers, so existing hotlines need no backfill. A number appears
     * at most once per hotline.
     */
    public function up(): void
    {
        Schema::create('tbl_hotline_numbers', function (Blueprint $objTable) {
            $objTable->id('hln_id');
            $objTable->foreignId('hot_id')->constrained('tbl_hotlines', 'hot_id')->cascadeOnDelete();
            $objTable->string('hln_label', 60)->nullable();
            $objTable->string('hln_contact_number', 20);
            $objTable->unsignedSmallInteger('hln_sort_order')->default(0);
            $objTable->timestamp('hln_created_at')->nullable();
            $objTable->timestamp('hln_updated_at')->nullable();

            $objTable->unique(['hot_id', 'hln_contact_number']);
        });
    }

    /**
     * Removes only the extra numbers; every hotline keeps its primary
     * number in tbl_hotlines.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_hotline_numbers');
    }
};
