<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Add the written Visitor Guide fields to tbl_listings for
 * destination (tourist attraction) records: how to get there, what to bring,
 * rules and safety, and the best time to visit. All nullable text, shown on
 * the public destination page and reviewed by the PTO like the description
 * (Listing::PUBLIC_CONTENT_FIELDS).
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
        Schema::table('tbl_listings', function (Blueprint $table) {
            $table->text('lst_how_to_get_there')->nullable();
            $table->text('lst_what_to_bring')->nullable();
            $table->text('lst_safety_rules')->nullable();
            $table->string('lst_best_time')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_listings', function (Blueprint $table) {
            $table->dropColumn(['lst_how_to_get_there', 'lst_what_to_bring', 'lst_safety_rules', 'lst_best_time']);
        });
    }
};
