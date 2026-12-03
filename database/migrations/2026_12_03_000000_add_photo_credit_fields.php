<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Photo credit columns for listings and establishment photos, and the site settings table.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_listings', function (Blueprint $objTable) {
            $objTable->string('lst_photo_credit')->nullable();
            $objTable->string('lst_photo_credit_short', 50)->nullable();
            $objTable->string('lst_photo_source_url', 500)->nullable();
            $objTable->string('lst_photo_status', 20)->default('own');
        });

        // img_credit (existing) is the full credit.
        Schema::table('tbl_establishment_images', function (Blueprint $objTable) {
            $objTable->string('img_photo_credit_short', 50)->nullable();
            $objTable->string('img_photo_source_url', 500)->nullable();
            $objTable->string('img_photo_status', 20)->default('own');
        });

        Schema::create('tbl_site_settings', function (Blueprint $objTable) {
            $objTable->id('sts_id');
            $objTable->string('sts_key', 100)->unique();
            $objTable->text('sts_value')->nullable();
            $objTable->timestamp('sts_created_at')->nullable();
            $objTable->timestamp('sts_updated_at')->nullable();
        });

        DB::table('tbl_site_settings')->insert([
            'sts_key' => 'footer_attribution',
            'sts_value' => 'Destination imagery sourced from the Department of Tourism (tourism.gov.ph). Pending approval for use.',
            'sts_created_at' => now(),
            'sts_updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_site_settings');

        Schema::table('tbl_establishment_images', function (Blueprint $objTable) {
            $objTable->dropColumn(['img_photo_credit_short', 'img_photo_source_url', 'img_photo_status']);
        });

        Schema::table('tbl_listings', function (Blueprint $objTable) {
            $objTable->dropColumn(['lst_photo_credit', 'lst_photo_credit_short', 'lst_photo_source_url', 'lst_photo_status']);
        });
    }
};
