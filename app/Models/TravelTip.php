<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_travel_tips, the PTO-managed "Know before
 * you go" tips on the public Explore page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Province-wide tips (PTO only). Publication and the audit columns are set
 * by Pto\TravelTipsController, never mass assigned from request input.
 */
#[Table('tbl_travel_tips', key: 'tip_id')]
#[Fillable(['tip_title', 'tip_icon', 'tip_content', 'tip_link_route', 'tip_sort_order'])]
class TravelTip extends Model
{
    public const CREATED_AT = 'tip_created_at';

    public const UPDATED_AT = 'tip_updated_at';

    protected function casts(): array
    {
        return [
            'tip_is_published' => 'boolean',
            'tip_sort_order' => 'integer',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tip_created_by', 'usr_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tip_updated_by', 'usr_id');
    }

    /**
     * Published tips in display order (sort order, then title).
     */
    public function scopePublishedInOrder(Builder $objQuery): Builder
    {
        return $objQuery->where('tip_is_published', true)
            ->orderBy('tip_sort_order')
            ->orderBy('tip_title')
            ->orderBy('tip_id');
    }

    /**
     * The URL of the page this tip links to, or null when it has no link
     * or its route is not in the config allowlist anymore.
     */
    public function linkUrl(): ?string
    {
        $blnIsAllowed = $this->tip_link_route !== null
            && array_key_exists($this->tip_link_route, (array) config('tourism_directory.travel_tip_link_routes'));

        return $blnIsAllowed ? route($this->tip_link_route) : null;
    }

    /**
     * The allowed icon class, or a neutral icon when the stored one is no
     * longer in the config allowlist.
     */
    public function iconClass(): string
    {
        return array_key_exists($this->tip_icon, (array) config('tourism_directory.travel_tip_icons'))
            ? $this->tip_icon
            : 'ti-info-circle';
    }
}
