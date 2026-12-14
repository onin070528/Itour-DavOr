<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_establishment_images, the establishment photo upload/approval
 * workflow.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Models\Concerns\ChecksStoredFiles;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One establishment photo and its approval history. `lst_id` is the
 * real FK — it references the `tbl_listings` table (App\Models\
 * Listing). `img_replaces_id` chains Replace requests (the new row
 * stays Pending while the row it targets stays Published until approval —
 * see Establishment\ImagesController::replace() in a later sub-stage).
 */
#[Table('tbl_establishment_images', key: 'img_id')]
#[Fillable([
    'lst_id', 'img_path', 'img_thumbnail_path', 'img_alt_text', 'img_credit',
    'img_source_role', 'img_status', 'img_is_cover', 'img_sort_order', 'img_hash',
    'img_review_note', 'img_uploaded_by', 'img_reviewed_by', 'img_reviewed_at',
    'img_replaces_id', 'img_has_ownership_declared', 'img_archived_at',
])]
class EstablishmentImage extends Model
{
    use ChecksStoredFiles;

    public const CREATED_AT = 'img_created_at';

    public const UPDATED_AT = 'img_updated_at';

    protected function casts(): array
    {
        return [
            'img_source_role' => ImageSourceRole::class,
            'img_status' => ImageStatus::class,
            'img_is_cover' => 'boolean',
            'img_has_ownership_declared' => 'boolean',
            'img_reviewed_at' => 'datetime',
            'img_lgu_verified_at' => 'datetime',
            'img_archived_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'lst_id', 'lst_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'img_uploaded_by', 'usr_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'img_reviewed_by', 'usr_id');
    }

    /**
     * The LGU user who verified this establishment photo for the PTO.
     */
    public function lguVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'img_lgu_verified_by', 'usr_id');
    }

    /**
     * The Published image this row is a pending Replace request for.
     */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'img_replaces_id', 'img_id');
    }

    /**
     * The pending Replace request against this (Published) image, if any —
     * "Only one pending replacement per image" means this is a HasOne, not
     * a HasMany.
     */
    public function replacedBy(): HasOne
    {
        return $this->hasOne(self::class, 'img_replaces_id', 'img_id');
    }

    /**
     * Whether this image is currently visible on public pages — Published,
     * and only Published; Pending/Returned/Archived never show publicly.
     */
    public function isPublished(): bool
    {
        return $this->img_status === ImageStatus::Published;
    }

    /**
     * Whether the file of a variant ('full' or 'thumbnail') is still on the
     * private disk the establishmentImages.file route serves from. Public
     * pages skip a photo whose file is missing instead of showing a broken
     * image; the row itself is never changed.
     */
    public function hasStoredFile(string $strVariant = 'full'): bool
    {
        $strPath = $strVariant === 'thumbnail' ? $this->img_thumbnail_path : $this->img_path;

        return $this->storedFileExists('local', $strPath);
    }

    /**
     * Whether this image is still awaiting a decision — used by the batch
     * approval queue to skip any id that was already decided by someone
     * else (or is simply stale) by the time its turn comes in the batch.
     */
    public function isPending(): bool
    {
        return $this->img_status === ImageStatus::Pending;
    }

    /**
     * Whether the LGU verified this establishment photo (QA P2/P3): it is
     * still PENDING, now waiting for the PTO.
     */
    public function isVerifiedByLgu(): bool
    {
        return $this->img_lgu_verified_at !== null;
    }

    /**
     * Who decides on this pending photo now. An establishment photo goes
     * to its LGU first and, once the LGU verified it, to the PTO — LGU
     * verification alone never publishes it (QA P2). Other sources follow
     * ImageSourceRole::getApproverRole(). Null for PTO uploads.
     */
    public function currentApproverRole(): ?ImageSourceRole
    {
        if ($this->img_source_role === ImageSourceRole::Establishment && $this->isVerifiedByLgu()) {
            return ImageSourceRole::Pto;
        }

        return $this->img_source_role->getApproverRole();
    }

    /**
     * An establishment's photo waiting on a profile (or a change request)
     * the establishment has not sent yet: a Draft/Unpublished profile, or
     * a live one whose change request is still with the establishment. It
     * keeps its stored PENDING status but is shown as "Not yet submitted"
     * and stays out of the LGU's approval queue until it is sent (QA D1).
     */
    public function isAwaitingProfileSubmission(): bool
    {
        if (! $this->isPending() || $this->img_source_role !== ImageSourceRole::Establishment || $this->isVerifiedByLgu()) {
            return false;
        }

        $objListing = $this->listing;
        $blnIsUnsentProfile = in_array($objListing?->lst_status, Listing::UNSUBMITTED_STATUSES, true);
        $blnIsUnsentChangeRequest = $objListing?->isPubliclyVisible() && $objListing->lst_pending_stage === Listing::PENDING_STAGE_ESTABLISHMENT;

        return $blnIsUnsentProfile || $blnIsUnsentChangeRequest;
    }

    /**
     * The status shown to users (see isAwaitingProfileSubmission() and
     * isVerifiedByLgu()); the stored status is unchanged.
     */
    public function statusLabel(): string
    {
        return match (true) {
            $this->isAwaitingProfileSubmission() => 'Not yet submitted',
            $this->isPending() && $this->isVerifiedByLgu() => 'Verified by LGU — waiting for PTO',
            default => $this->img_status->label(),
        };
    }

    /**
     * Tone for <x-dashboard.status-badge>, matching statusLabel().
     */
    public function statusTone(): string
    {
        return match (true) {
            $this->isAwaitingProfileSubmission() => 'neutral',
            $this->isPending() && $this->isVerifiedByLgu() => 'info',
            default => $this->img_status->badgeTone(),
        };
    }

    /**
     * Establishment photos waiting for this LGU's decision: pending, in
     * the LGU's own municipality, on a profile the establishment has
     * submitted. Shared by the LGU photo queue and its sidebar badge.
     */
    public function scopeAwaitingLguDecision(Builder $objQuery, User $objLgu): Builder
    {
        return $objQuery
            ->where('img_status', ImageStatus::Pending->value)
            ->where('img_source_role', ImageSourceRole::Establishment->value)
            ->whereNull('img_lgu_verified_at')
            ->whereHas('listing', fn (Builder $objListing) => $objListing
                ->where('mun_id', $objLgu->mun_id)
                ->whereNotIn('lst_status', Listing::UNSUBMITTED_STATUSES)
                ->where(fn (Builder $objStage) => $objStage
                    ->whereNull('lst_pending_stage')
                    ->orWhere('lst_pending_stage', '!=', Listing::PENDING_STAGE_ESTABLISHMENT)));
    }

    /**
     * Photos waiting for the PTO's decision: LGU uploads, and
     * establishment photos the LGU has verified (QA P2). Shared by the PTO
     * photo queue and its sidebar badge.
     */
    public function scopeAwaitingPtoDecision(Builder $objQuery): Builder
    {
        return $objQuery
            ->where('img_status', ImageStatus::Pending->value)
            ->where(fn (Builder $objSource) => $objSource
                ->where('img_source_role', ImageSourceRole::Lgu->value)
                ->orWhere(fn (Builder $objVerified) => $objVerified
                    ->where('img_source_role', ImageSourceRole::Establishment->value)
                    ->whereNotNull('img_lgu_verified_at')));
    }
}
