<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — adds lst_pending_stage to tbl_listings: who holds an
 * establishment's change request to its published profile (QA Phase 5,
 * D2): ESTABLISHMENT (still editing, not sent), LGU (sent, waiting for the
 * LGU — or returned to the LGU by the PTO), PTO (verified by the LGU,
 * waiting for the PTO). NULL keeps today's meaning exactly: no request, or
 * LGU-held changes in lst_pending_changes. Additive only — nullable, no
 * existing row is changed or backfilled — and down() drops exactly what
 * up() adds.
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
        Schema::table('tbl_listings', function (Blueprint $table) {
            $table->string('lst_pending_stage', 20)->nullable()->after('lst_pending_changes');
            $table->index('lst_pending_stage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_listings', function (Blueprint $table) {
            $table->dropIndex(['lst_pending_stage']);
            $table->dropColumn('lst_pending_stage');
        });
    }
};
