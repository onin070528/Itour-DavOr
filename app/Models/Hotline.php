<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_hotlines, the province-wide hotline directory.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Province-wide emergency hotlines (public Hotlines page). PTO-managed
 * only — there is no municipality scoping column by design, LGUs have no
 * access.
 */
#[Table('tbl_hotlines', key: 'hot_id')]
#[Fillable(['hot_agency_name', 'hot_agency_type', 'hot_contact_number', 'hot_scope', 'hot_is_24_7', 'hot_is_active', 'hot_sort_order', 'hot_created_by', 'hot_updated_by'])]
class Hotline extends Model
{
    public const CREATED_AT = 'hot_created_at';

    public const UPDATED_AT = 'hot_updated_at';

    /** The scope of a hotline that serves the whole province. */
    public const SCOPE_PROVINCE_WIDE = 'Province-wide';

    /** How many extra numbers a hotline may have besides its primary one. */
    public const MAX_EXTRA_NUMBERS = 5;

    protected function casts(): array
    {
        return [
            'hot_is_24_7' => 'boolean',
            'hot_is_active' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hot_created_by', 'usr_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hot_updated_by', 'usr_id');
    }

    /**
     * The extra numbers (tbl_hotline_numbers), in display order. The
     * primary number stays in hot_contact_number.
     */
    public function extraNumbers(): HasMany
    {
        return $this->hasMany(HotlineNumber::class, 'hot_id', 'hot_id')->orderBy('hln_sort_order')->orderBy('hln_id');
    }

    /**
     * The extra numbers as label/number pairs, in display order — the shape
     * the PTO form, the operation log, and the public page share.
     *
     * @return list<array{label: ?string, number: string}>
     */
    public function extraNumberList(): array
    {
        return $this->extraNumbers
            ->map(fn (HotlineNumber $objNumber) => ['label' => $objNumber->hln_label, 'number' => $objNumber->hln_contact_number])
            ->values()
            ->all();
    }

    /**
     * Active hotlines, in display order, for the public Hotlines page.
     */
    public function scopeActive(Builder $objQuery): Builder
    {
        return $objQuery->where('hot_is_active', true)->orderBy('hot_sort_order');
    }

    /**
     * The scopes the PTO picks from: Province-wide, then every municipality
     * by name (tbl_municipalities). hot_scope stays a plain string; a
     * hotline saved earlier with another value keeps it (see
     * Pto\HotlinesController::validatedFields()).
     *
     * @return list<string>
     */
    public static function availableScopes(): array
    {
        $arrMunicipalities = Municipality::query()->orderBy('mun_name')->pluck('mun_name')->all();

        return [self::SCOPE_PROVINCE_WIDE, ...$arrMunicipalities];
    }
}
