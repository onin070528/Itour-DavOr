<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_activities, the PTO-managed "Things to do"
 * activities, and the single rule for matching an activity to listings.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Models\Concerns\ChecksStoredFiles;
use App\Services\ActivityService;
use App\Services\ImageFileStore;
use App\Services\ThingsToDoShowcase;
use App\Support\PhotoCredit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Province-wide activities (PTO only). Publication, the signature flag,
 * the stored image path, and the audit columns are set by
 * App\Services\ActivityService, never mass assigned from request input.
 */
#[Table('tbl_activities', key: 'act_id')]
#[Fillable(['act_name', 'act_slug', 'act_summary', 'act_tip', 'act_photo_credit', 'act_photo_credit_short', 'act_photo_source_url', 'act_photo_status', 'act_water_based', 'act_sort_order'])]
class Activity extends Model
{
    use ChecksStoredFiles;

    public const CREATED_AT = 'act_created_at';

    public const UPDATED_AT = 'act_updated_at';

    /** Folder of activity photos on the public disk. */
    public const IMAGE_FOLDER = 'activity-images';

    protected static function booted(): void
    {
        // Summary comment: the landing section is cached; any saved or
        // deleted activity clears it.
        static::saved(fn () => ThingsToDoShowcase::forget());
        static::deleted(fn () => ThingsToDoShowcase::forget());
    }

    protected function casts(): array
    {
        return [
            'act_is_signature' => 'boolean',
            'act_water_based' => 'boolean',
            'act_is_published' => 'boolean',
            'act_sort_order' => 'integer',
        ];
    }

    public function tags(): HasMany
    {
        return $this->hasMany(ActivityTag::class, 'act_id', 'act_id')->orderBy('atg_tag');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'act_created_by', 'usr_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'act_updated_by', 'usr_id');
    }

    public function scopePublished(Builder $objQuery): Builder
    {
        return $objQuery->where('act_is_published', true);
    }

    /**
     * Adds `public_listing_count`: how many publicly visible listings have
     * ANY of the activity's tags, in the same query (no query per activity).
     * Explore's ?activity= filter (Listing::scopeMatchingActivity()) uses
     * the same tag rule, so the counts match its results.
     */
    public function scopeWithPublicListingCount(Builder $objQuery): Builder
    {
        $objCount = Listing::query()
            ->publiclyVisible()
            ->toBase()
            ->selectRaw('COUNT(*)')
            ->whereExists(fn (QueryBuilder $objTags) => $objTags
                ->selectRaw('1')
                ->from('tbl_activity_tags')
                ->whereColumn('tbl_activity_tags.act_id', 'tbl_activities.act_id')
                ->whereRaw(self::listingHasTagSql()));

        if ($objQuery->getQuery()->columns === null) {
            $objQuery->select('tbl_activities.*');
        }

        return $objQuery->selectSub($objCount, 'public_listing_count');
    }

    /**
     * SQL that is true when tbl_listings.lst_tags (a JSON array) contains
     * tbl_activity_tags.atg_tag exactly. PostgreSQL in deployment; SQLite
     * for the main test suite.
     */
    public static function listingHasTagSql(): string
    {
        $strDriver = DB::connection()->getDriverName();

        return match ($strDriver) {
            'pgsql' => '(tbl_listings.lst_tags)::jsonb @> jsonb_build_array(tbl_activity_tags.atg_tag)',
            'sqlite' => 'EXISTS (SELECT 1 FROM json_each(tbl_listings.lst_tags) WHERE json_each.value = tbl_activity_tags.atg_tag)',
            default => throw new RuntimeException("Activity tag matching does not support the {$strDriver} driver."),
        };
    }

    /**
     * The activity's tags as plain text.
     *
     * @return array<int, string>
     */
    public function tagNames(): array
    {
        return $this->tags->pluck('atg_tag')->all();
    }

    /**
     * The photo's public URL, or null when there is no photo or its file is
     * missing from storage.
     */
    public function imageUrl(): ?string
    {
        if (! $this->hasImageFile()) {
            return null;
        }

        // A photo on the off-container host is already a URL.
        return ImageFileStore::isRemote($this->act_image)
            ? $this->act_image
            : asset('storage/'.$this->act_image);
    }

    /**
     * Whether the saved photo's file is still in storage. False when there
     * is no photo; act_image is never cleared because a file is missing.
     */
    public function hasImageFile(): bool
    {
        return $this->storedFileExists(ActivityService::DISK, $this->act_image);
    }

    /**
     * What the public credit badge shows, or null for our own photo.
     *
     * @return array{credit: string, short: string, url: ?string}|null
     */
    public function photoCredit(): ?array
    {
        return PhotoCredit::forDisplay($this->act_photo_credit, $this->act_photo_credit_short, $this->act_photo_source_url, $this->act_photo_status);
    }
}
