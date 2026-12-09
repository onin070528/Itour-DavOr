<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Create tbl_activities, the PTO-managed "Things to do" activities
 * shown on the public landing page.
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
     * Province-wide activities (PTO only, no municipality column by design).
     * The photo credit columns follow tbl_listings (2026_12_03 migration).
     */
    public function up(): void
    {
        Schema::create('tbl_activities', function (Blueprint $objTable) {
            $objTable->id('act_id');
            $objTable->string('act_name', 60);
            $objTable->string('act_slug')->unique();
            $objTable->string('act_summary', 160);
            $objTable->string('act_tip', 80)->nullable();
            $objTable->string('act_image')->nullable();
            $objTable->string('act_photo_credit')->nullable();
            $objTable->string('act_photo_credit_short', 50)->nullable();
            $objTable->string('act_photo_source_url', 500)->nullable();
            $objTable->string('act_photo_status', 20)->default('own');
            $objTable->boolean('act_is_signature')->default(false);
            $objTable->boolean('act_water_based')->default(false);
            $objTable->integer('act_sort_order')->default(0);
            $objTable->boolean('act_is_published')->default(false);
            $objTable->foreignId('act_created_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $objTable->foreignId('act_updated_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $objTable->timestamp('act_created_at')->nullable();
            $objTable->timestamp('act_updated_at')->nullable();

            $objTable->index(['act_is_published', 'act_sort_order']);
        });

        // Summary comment: at most one signature activity. The application
        // clears the others in a transaction; this partial unique index
        // (PostgreSQL and SQLite) backs that rule up in the database.
        DB::statement('CREATE UNIQUE INDEX tbl_activities_one_signature ON tbl_activities (act_is_signature) WHERE act_is_signature = true');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_activities');
    }
};
