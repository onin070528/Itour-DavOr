<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_activity_tags, the listing tags an activity matches.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One listing tag of an activity. The tag is stored as text because listing
 * tags are a JSON array on tbl_listings.lst_tags, not a table.
 */
#[Table('tbl_activity_tags', key: 'atg_id')]
#[Fillable(['atg_tag'])]
class ActivityTag extends Model
{
    public $timestamps = false;

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'act_id', 'act_id');
    }
}
