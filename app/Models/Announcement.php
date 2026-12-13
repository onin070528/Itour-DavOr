<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_announcements, PTO-posted announcements/promotions/advisories.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Services\ThingsToDoShowcase;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

#[Table('tbl_announcements', key: 'ann_id')]
#[Fillable(['ann_title', 'ann_body', 'ann_type', 'ann_start_date', 'ann_end_date', 'ann_is_published', 'ann_created_by', 'ann_updated_by', 'ann_level', 'ann_affects_water', 'ann_short_text'])]
class Announcement extends Model
{
    public const TYPE_PROMOTION = 'Promotion';

    public const TYPE_ADVISORY = 'Advisory';

    public const TYPE_EVENT = 'Event';

    public const TYPE_ANNOUNCEMENT = 'Announcement';

    public const LEVEL_URGENT = 'urgent';

    public const LEVEL_INFO = 'info';

    /** How many live non-advisory items the landing page lists. */
    public const LANDING_LIMIT = 5;

    /** Public visibility (visibilityStatus()): not published. */
    public const VISIBILITY_DRAFT = 'draft';

    /** Public visibility: published, but its start is still ahead. */
    public const VISIBILITY_SCHEDULED = 'scheduled';

    /** Public visibility: published and inside its window. */
    public const VISIBILITY_LIVE = 'live';

    /** Public visibility: published, but its end has passed. */
    public const VISIBILITY_EXPIRED = 'expired';

    public const CREATED_AT = 'ann_created_at';

    public const UPDATED_AT = 'ann_updated_at';

    protected static function booted(): void
    {
        // Summary comment: advisories affect the cached landing
        // "Things to do" section, so any announcement change clears it.
        static::saved(fn () => ThingsToDoShowcase::forget());
        static::deleted(fn () => ThingsToDoShowcase::forget());
    }

    protected function casts(): array
    {
        return [
            'ann_start_date' => 'datetime',
            'ann_end_date' => 'datetime',
            'ann_is_published' => 'boolean',
            'ann_affects_water' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ann_created_by', 'usr_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ann_updated_by', 'usr_id');
    }

    /**
     * Published and inside its window (Asia/Manila, the app timezone): the
     * start has passed or is empty, and the end is still ahead or empty.
     * The end is exclusive — an end of Dec 20 00:00 means "until Dec 19,
     * 11:59 PM".
     */
    public function scopeActive(Builder $objQuery): Builder
    {
        $dtmNow = now();

        return $objQuery->where('ann_is_published', true)
            ->where(function (Builder $objQuery) use ($dtmNow) {
                $objQuery->whereNull('ann_start_date')->orWhere('ann_start_date', '<=', $dtmNow);
            })
            ->where(function (Builder $objQuery) use ($dtmNow) {
                $objQuery->whereNull('ann_end_date')->orWhere('ann_end_date', '>', $dtmNow);
            });
    }

    /**
     * Active announcements, newest first, for the public landing page.
     */
    public function scopeCurrentlyVisible(Builder $objQuery): Builder
    {
        return $objQuery->active()->orderByDesc('ann_start_date');
    }

    /**
     * The landing page's announcement list: live items that are not
     * advisories (those are in the site banner), newest first, at most
     * LANDING_LIMIT. The PTO list uses the same query to tell which live
     * items are actually shown.
     *
     * @return Collection<int, self>
     */
    public static function landingList(): Collection
    {
        return self::query()
            ->currentlyVisible()
            ->where('ann_type', '!=', self::TYPE_ADVISORY)
            ->limit(self::LANDING_LIMIT)
            ->get();
    }

    /**
     * Where the item stands for the public, by the same rules as
     * scopeActive(): Draft (not published), Scheduled (start still ahead),
     * Expired (end passed; the end is exclusive), otherwise Live.
     */
    public function visibilityStatus(?Carbon $dtmNow = null): string
    {
        $dtmNow ??= now();

        if (! $this->ann_is_published) {
            return self::VISIBILITY_DRAFT;
        }

        if ($this->ann_start_date !== null && $this->ann_start_date->greaterThan($dtmNow)) {
            return self::VISIBILITY_SCHEDULED;
        }

        if ($this->ann_end_date !== null && $this->ann_end_date->lessThanOrEqualTo($dtmNow)) {
            return self::VISIBILITY_EXPIRED;
        }

        return self::VISIBILITY_LIVE;
    }

    public function isAdvisory(): bool
    {
        return $this->ann_type === self::TYPE_ADVISORY;
    }

    public function scopeAdvisories(Builder $objQuery): Builder
    {
        return $objQuery->where('ann_type', self::TYPE_ADVISORY);
    }

    /**
     * Active advisories for the site banner: urgent first, then newest.
     * A failed query shows no banner instead of breaking the page.
     *
     * @return Collection<int, self>
     */
    public static function bannerAdvisories(): Collection
    {
        try {
            return self::query()
                ->with('createdBy')
                ->advisories()
                ->active()
                ->orderByRaw("CASE WHEN ann_level = 'urgent' THEN 0 ELSE 1 END")
                ->orderByDesc('ann_created_at')
                ->orderByDesc('ann_id')
                ->get();
        } catch (Throwable $errQuery) {
            report($errQuery);

            return new Collection;
        }
    }

    /**
     * The active advisory that suspends water activities (urgent first,
     * then newest), or null. A failed query returns null so public pages
     * keep working.
     */
    public static function activeWaterAdvisory(): ?self
    {
        try {
            return self::query()
                ->advisories()
                ->active()
                ->where('ann_affects_water', true)
                ->orderByRaw("CASE WHEN ann_level = 'urgent' THEN 0 ELSE 1 END")
                ->orderByDesc('ann_created_at')
                ->orderByDesc('ann_id')
                ->first();
        } catch (Throwable $errQuery) {
            report($errQuery);

            return null;
        }
    }

    /**
     * Whether an active advisory suspends water activities (weather chip,
     * landing "Things to do" tiles).
     */
    public static function isWaterActivitySuspended(): bool
    {
        return self::activeWaterAdvisory() !== null;
    }

    public function isUrgent(): bool
    {
        return $this->ann_level === self::LEVEL_URGENT;
    }

    /**
     * The one-line banner text; older advisories without one show their title.
     */
    public function bannerText(): string
    {
        return filled($this->ann_short_text) ? $this->ann_short_text : $this->ann_title;
    }

    /**
     * The last day shown to people: the day before an exclusive 00:00 end.
     */
    public function lastDay(): ?Carbon
    {
        return $this->ann_end_date?->copy()->subSecond();
    }

    /**
     * For example "From Dec 2, 2026 12:00 AM until Dec 19, 2026 11:59 PM".
     */
    public function windowLabel(): string
    {
        $strFrom = $this->ann_start_date ? 'From '.$this->ann_start_date->format('M j, Y g:i A') : 'In effect';
        $strUntil = $this->ann_end_date ? ' until '.$this->lastDay()->format('M j, Y').' 11:59 PM' : ' until further notice';

        return $strFrom.$strUntil;
    }

    public function postedByOffice(): string
    {
        return $this->createdBy?->usr_organization_name ?: 'Provincial Tourism Office';
    }
}
