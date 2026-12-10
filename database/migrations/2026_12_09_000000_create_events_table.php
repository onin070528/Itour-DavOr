<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Create tbl_events, the festivals and events shown on the public
 * Explore page, managed by the LGU (own municipality) and the PTO.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per festival or event. mun_id is the municipality the event
     * belongs to (the LGU scoping anchor, like tbl_listings.mun_id). The
     * coordinates follow tbl_listings (double, nullable, both or neither);
     * the photo credit columns follow tbl_activities. evt_status uses the
     * listing workflow values: DRAFT, FOR_PTO_REVIEW, FOR_CORRECTION,
     * PUBLISHED, ARCHIVED (App\Models\TourismEvent).
     */
    public function up(): void
    {
        Schema::create('tbl_events', function (Blueprint $objTable) {
            $objTable->id('evt_id');
            $objTable->string('evt_title', 150);
            $objTable->string('evt_slug')->unique();
            $objTable->text('evt_description');
            $objTable->foreignId('mun_id')->constrained('tbl_municipalities', 'mun_id')->restrictOnDelete();
            $objTable->string('evt_venue', 200);
            $objTable->double('evt_lat')->nullable();
            $objTable->double('evt_lng')->nullable();
            $objTable->date('evt_start_date');
            $objTable->date('evt_end_date');
            $objTable->string('evt_image')->nullable();
            $objTable->string('evt_photo_credit')->nullable();
            $objTable->string('evt_photo_credit_short', 50)->nullable();
            $objTable->string('evt_photo_source_url', 500)->nullable();
            $objTable->string('evt_photo_status', 20)->default('own');
            $objTable->string('evt_contact_info')->nullable();
            $objTable->string('evt_status', 20)->default('DRAFT');
            $objTable->text('evt_review_remarks')->nullable();
            $objTable->foreignId('evt_created_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $objTable->foreignId('evt_updated_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $objTable->timestamp('evt_created_at')->nullable();
            $objTable->timestamp('evt_updated_at')->nullable();

            $objTable->index(['evt_status', 'evt_start_date']);
            $objTable->index('mun_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_events');
    }
};
