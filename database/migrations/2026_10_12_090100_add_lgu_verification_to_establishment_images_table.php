<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Migration — adds img_lgu_verified_by and img_lgu_verified_at to
 * tbl_establishment_images: the LGU's verification of an establishment's
 * photo (QA Phase 5, P2/P3). A verified photo stays PENDING and waits for
 * the PTO, whose decision still fills img_reviewed_by / img_reviewed_at, so
 * the two reviews stay distinct. Additive only — both nullable, no existing
 * row is changed or backfilled — and down() drops exactly what up() adds.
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
        Schema::table('tbl_establishment_images', function (Blueprint $table) {
            $table->foreignId('img_lgu_verified_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $table->timestamp('img_lgu_verified_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_establishment_images', function (Blueprint $table) {
            $table->dropConstrainedForeignId('img_lgu_verified_by');
            $table->dropColumn('img_lgu_verified_at');
        });
    }
};
