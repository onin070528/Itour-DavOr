<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — creates tbl_historical_arrivals, province-wide monthly
 * visitor totals from past official reports (not tied to any establishment).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per calendar month of a past year. Kept apart from tbl_arrivals
     * and tbl_monthly_arrival_reports on purpose: those hold live,
     * per-establishment records, while this is an official province-wide
     * summary that has no establishment, so it must never be mixed into live
     * reports or spread over listings.
     */
    public function up(): void
    {
        Schema::create('tbl_historical_arrivals', function (Blueprint $table) {
            $table->id('har_id');
            $table->unsignedSmallInteger('har_year');
            $table->unsignedTinyInteger('har_month');
            $table->unsignedInteger('har_philippine_residents');
            $table->unsignedInteger('har_foreign_nationals');
            $table->unsignedInteger('har_overseas_filipinos')->default(0);
            $table->unsignedInteger('har_total_arrivals');
            $table->string('har_source', 150);
            $table->timestamp('har_created_at')->nullable();

            $table->unique(['har_year', 'har_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_historical_arrivals');
    }
};
