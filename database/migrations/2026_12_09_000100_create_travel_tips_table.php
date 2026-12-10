<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Create tbl_travel_tips, the PTO-managed "Know before you go"
 * tips shown on the public Explore page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Province-wide tips (PTO only, no municipality column by design).
     * tip_icon and tip_link_route hold values from the allowlists in
     * config/tourism_directory.php; tip_content is plain text.
     */
    public function up(): void
    {
        Schema::create('tbl_travel_tips', function (Blueprint $objTable) {
            $objTable->id('tip_id');
            $objTable->string('tip_title', 100);
            $objTable->string('tip_icon', 50);
            $objTable->text('tip_content');
            $objTable->string('tip_link_route', 50)->nullable();
            $objTable->integer('tip_sort_order')->default(0);
            $objTable->boolean('tip_is_published')->default(false);
            $objTable->foreignId('tip_created_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $objTable->foreignId('tip_updated_by')->nullable()->constrained('tbl_users', 'usr_id')->nullOnDelete();
            $objTable->timestamp('tip_created_at')->nullable();
            $objTable->timestamp('tip_updated_at')->nullable();

            $objTable->index(['tip_is_published', 'tip_sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_travel_tips');
    }
};
