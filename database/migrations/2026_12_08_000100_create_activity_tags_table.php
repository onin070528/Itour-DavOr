<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Create tbl_activity_tags, linking each activity to listing tags.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Listing tags live in the tbl_listings.lst_tags JSON array (there is no
     * tags table), so each row stores the tag text itself. An activity
     * matches a listing that has ANY of its tags (exact text match).
     */
    public function up(): void
    {
        Schema::create('tbl_activity_tags', function (Blueprint $objTable) {
            $objTable->id('atg_id');
            $objTable->foreignId('act_id')->constrained('tbl_activities', 'act_id')->cascadeOnDelete();
            $objTable->string('atg_tag', 60);

            $objTable->unique(['act_id', 'atg_tag']);
            $objTable->index('atg_tag');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_activity_tags');
    }
};
