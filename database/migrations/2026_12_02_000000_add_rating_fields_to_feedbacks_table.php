<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Adds the star rating, aspect ratings, and recommendation to
 * tbl_feedbacks. All nullable: existing rows are not rewritten.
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
        Schema::table('tbl_feedbacks', function (Blueprint $objTable) {
            $objTable->unsignedTinyInteger('fbk_rating')->nullable();
            $objTable->json('fbk_aspect_ratings')->nullable();
            $objTable->boolean('fbk_would_recommend')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_feedbacks', function (Blueprint $objTable) {
            $objTable->dropColumn(['fbk_rating', 'fbk_aspect_ratings', 'fbk_would_recommend']);
        });
    }
};
