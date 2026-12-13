<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_historical_arrivals, province-wide monthly
 * visitor totals from past official reports.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only historical reference data: seeded from an official report and
 * never written from request input, so nothing here is mass assignable.
 */
#[Table('tbl_historical_arrivals', key: 'har_id')]
class HistoricalArrival extends Model
{
    public const CREATED_AT = 'har_created_at';

    public const UPDATED_AT = null;

    protected $guarded = ['*'];
}
