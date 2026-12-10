<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Make tbl_events.evt_venue optional. Many festivals take place
 * across a whole town, so a venue is not always known; the municipality
 * stays required. Public pages hide the venue line when it is empty.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive: only the NOT NULL constraint is dropped. Existing venues are
     * kept as they are.
     */
    public function up(): void
    {
        Schema::table('tbl_events', function (Blueprint $objTable) {
            $objTable->string('evt_venue', 200)->nullable()->change();
        });
    }

    /**
     * Restores NOT NULL. Events saved without a venue get an empty string
     * first, because the constraint cannot be restored over NULL values;
     * public pages already treat an empty venue as "no venue".
     */
    public function down(): void
    {
        DB::table('tbl_events')->whereNull('evt_venue')->update(['evt_venue' => '']);

        Schema::table('tbl_events', function (Blueprint $objTable) {
            $objTable->string('evt_venue', 200)->nullable(false)->change();
        });
    }
};
