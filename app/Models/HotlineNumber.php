<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_hotline_numbers, the extra contact numbers
 * of a hotline. The primary number stays in tbl_hotlines.hot_contact_number.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * hot_id is set through Hotline::extraNumbers(), never mass assigned.
 */
#[Table('tbl_hotline_numbers', key: 'hln_id')]
#[Fillable(['hln_label', 'hln_contact_number', 'hln_sort_order'])]
class HotlineNumber extends Model
{
    public const CREATED_AT = 'hln_created_at';

    public const UPDATED_AT = 'hln_updated_at';

    public function hotline(): BelongsTo
    {
        return $this->belongsTo(Hotline::class, 'hot_id', 'hot_id');
    }
}
