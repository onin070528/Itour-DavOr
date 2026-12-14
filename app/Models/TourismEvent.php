<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for tbl_events, the festivals and events of a
 * municipality, with the workflow statuses and the public visibility rule.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\ChecksStoredFiles;
use App\Services\ImageFileStore;
use App\Services\TourismEventService;
use App\Support\PhotoCredit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Named TourismEvent (not Event) so it never clashes with Laravel's Event
 * facade. Status, municipality, slug, photo path, review remarks, and the
 * audit columns are set by App\Services\TourismEventService, never mass
 * assigned from request input.
 */
#[Table('tbl_events', key: 'evt_id')]
#[Fillable(['evt_title', 'evt_description', 'evt_venue', 'evt_lat', 'evt_lng', 'evt_start_date', 'evt_end_date', 'evt_contact_info', 'evt_photo_status', 'evt_photo_credit', 'evt_photo_credit_short', 'evt_photo_source_url', 'evt_image_focus_x', 'evt_image_focus_y'])]
class TourismEvent extends Model
{
    use ChecksStoredFiles;

    public const CREATED_AT = 'evt_created_at';

    public const UPDATED_AT = 'evt_updated_at';

    /** Folder of event photos on the public disk. */
    public const IMAGE_FOLDER = 'event-images';

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_FOR_PTO_REVIEW = 'FOR_PTO_REVIEW';

    public const STATUS_FOR_CORRECTION = 'FOR_CORRECTION';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    public const STATUS_ARCHIVED = 'ARCHIVED';

    /** Every status, in workflow order (the admin status filter uses this order). */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_FOR_PTO_REVIEW,
        self::STATUS_FOR_CORRECTION,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    /**
     * The status names shown to people, in sentence case and the same on
     * the list, the event page, the form panel, and the toasts.
     */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_FOR_PTO_REVIEW => 'For PTO review',
        self::STATUS_FOR_CORRECTION => 'For correction',
        self::STATUS_PUBLISHED => 'Published',
        self::STATUS_ARCHIVED => 'Archived',
    ];

    /** Statuses in which the LGU may still edit its own event (decision E3). */
    public const LGU_EDITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_FOR_CORRECTION];

    protected function casts(): array
    {
        return [
            'evt_lat' => 'float',
            'evt_lng' => 'float',
            'evt_start_date' => 'date',
            'evt_end_date' => 'date',
            'evt_image_focus_x' => 'integer',
            'evt_image_focus_y' => 'integer',
        ];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'mun_id', 'mun_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evt_created_by', 'usr_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evt_updated_by', 'usr_id');
    }

    /**
     * PTO sees every event; an LGU sees only its own municipality's events.
     * Any other role sees none.
     */
    public function scopeVisibleTo(Builder $objQuery, User $objUser): Builder
    {
        return match ($objUser->usr_role) {
            UserRole::PtoAdministrator => $objQuery,
            UserRole::Lgu => $objQuery->where('mun_id', $objUser->mun_id),
            default => $objQuery->whereRaw('1 = 0'),
        };
    }

    /**
     * Query form of isPubliclyVisible(): published events only.
     */
    public function scopePubliclyVisible(Builder $objQuery): Builder
    {
        return $objQuery->where('evt_status', self::STATUS_PUBLISHED);
    }

    /**
     * Published events that have not ended yet (the end date is today or
     * later, Asia/Manila), soonest first.
     */
    public function scopeUpcoming(Builder $objQuery): Builder
    {
        return $objQuery->publiclyVisible()
            ->whereDate('evt_end_date', '>=', today())
            ->orderBy('evt_start_date')
            ->orderBy('evt_id');
    }

    /**
     * Single source of truth for "may the public see this event": only a
     * published one. Drafts, pending, returned, and archived events never
     * reach public pages.
     */
    public function isPubliclyVisible(): bool
    {
        return $this->evt_status === self::STATUS_PUBLISHED;
    }

    /**
     * Whether the LGU may still edit this event (its status only; the
     * municipality is checked by App\Policies\TourismEventPolicy).
     */
    public function isEditableByLgu(): bool
    {
        return in_array($this->evt_status, self::LGU_EDITABLE_STATUSES, true);
    }

    /**
     * Whether the PTO may edit this event: anything but an archived
     * (historical) one, which must be restored to Draft first.
     */
    public function isEditableByPto(): bool
    {
        return $this->evt_status !== self::STATUS_ARCHIVED;
    }

    /**
     * Whether the PTO may publish this event now: one an LGU sent for
     * review, or a PTO-created draft (the PTO may publish its own events
     * directly, decision E3). An LGU draft must be submitted first.
     */
    public function isPublishableByPto(): bool
    {
        if ($this->evt_status === self::STATUS_FOR_PTO_REVIEW) {
            return true;
        }

        return $this->evt_status === self::STATUS_DRAFT && $this->isCreatedByPto();
    }

    /**
     * Whether a PTO administrator created this event.
     */
    public function isCreatedByPto(): bool
    {
        return $this->createdBy?->usr_role === UserRole::PtoAdministrator;
    }

    /**
     * Whether both coordinates are set (the form only accepts both or
     * neither, inside Davao Oriental).
     */
    public function hasCoordinates(): bool
    {
        return $this->evt_lat !== null && $this->evt_lng !== null;
    }

    /**
     * Whether the event has a venue. The venue is optional; when it is
     * empty, pages hide the venue line instead of showing a blank label.
     */
    public function hasVenue(): bool
    {
        return filled($this->evt_venue);
    }

    /**
     * The place line of public cards and pages: "Venue, Municipality", or
     * only the municipality when there is no venue. The municipality is
     * always shown (it must be loaded). Plain text; Blade escapes it.
     */
    public function placeLabel(): string
    {
        $arrParts = array_filter([
            $this->hasVenue() ? trim((string) $this->evt_venue) : null,
            $this->municipality?->mun_name,
        ]);

        return implode(', ', $arrParts);
    }

    /**
     * The public fields the event details modal shows (embedded in the
     * Explore and /events pages, x-event-details-modal). Only what the
     * public event page already shows: no status, owner, remarks, or other
     * internal fields. Plain text; the modal sets it with textContent.
     *
     * @return array{title: string, dates: string, place: string, description: string, contact: ?string, imageUrl: ?string, credit: ?string, isOngoing: bool, lat: ?float, lng: ?float, url: string}
     */
    public function publicDetails(): array
    {
        $arrCredit = $this->photoCredit();
        $blnHasStarted = $this->evt_start_date !== null && $this->evt_start_date->lte(today());
        $blnHasEnded = $this->evt_end_date !== null && $this->evt_end_date->lt(today());

        return [
            'title' => (string) $this->evt_title,
            'dates' => $this->dateRangeLabel(),
            'place' => $this->placeLabel(),
            'description' => (string) $this->evt_description,
            'contact' => filled($this->evt_contact_info) ? (string) $this->evt_contact_info : null,
            'imageUrl' => $this->imageUrl(),
            'credit' => $arrCredit !== null ? 'Photo: '.$arrCredit['short'] : null,
            'isOngoing' => $blnHasStarted && ! $blnHasEnded,
            // Summary comment: Mapbox order is [lng, lat]; null when the event has no map location.
            'lat' => $this->hasCoordinates() ? (float) $this->evt_lat : null,
            'lng' => $this->hasCoordinates() ? (float) $this->evt_lng : null,
            'url' => route('events.show', $this->evt_slug),
        ];
    }

    /**
     * The photo's public URL, or null when there is no photo or its file is
     * missing from storage (pages then show their placeholder).
     */
    public function imageUrl(): ?string
    {
        if (! $this->hasImageFile()) {
            return null;
        }

        // A photo on the off-container host is already a URL.
        return ImageFileStore::isRemote($this->evt_image)
            ? $this->evt_image
            : asset('storage/'.$this->evt_image);
    }

    /**
     * Whether the saved photo's file is still in storage. False when there
     * is no photo; evt_image is never cleared because a file is missing.
     */
    public function hasImageFile(): bool
    {
        return $this->storedFileExists(TourismEventService::DISK, $this->evt_image);
    }

    /**
     * The CSS object-position for cropped cards, from the focus point staff
     * chose ("50% 50%" is the centre). Always two whole percentages from 0
     * to 100, so it is safe inside a style attribute.
     */
    public function imageObjectPosition(): string
    {
        $intFocusX = max(0, min(100, (int) ($this->evt_image_focus_x ?? 50)));
        $intFocusY = max(0, min(100, (int) ($this->evt_image_focus_y ?? 50)));

        return "{$intFocusX}% {$intFocusY}%";
    }

    /**
     * What the public credit badge shows, or null for our own photo.
     *
     * @return array{credit: string, short: string, url: ?string}|null
     */
    public function photoCredit(): ?array
    {
        return PhotoCredit::forDisplay($this->evt_photo_credit, $this->evt_photo_credit_short, $this->evt_photo_source_url, $this->evt_photo_status);
    }

    /**
     * The status as shown to people.
     */
    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->evt_status] ?? (string) $this->evt_status;
    }

    /**
     * The x-dashboard.status-badge tone of the status.
     */
    public function statusTone(): string
    {
        return match ($this->evt_status) {
            self::STATUS_FOR_PTO_REVIEW => 'info',
            self::STATUS_FOR_CORRECTION => 'warning',
            self::STATUS_PUBLISHED => 'success',
            default => 'neutral',
        };
    }

    /**
     * For example "Dec 12, 2026" or "Dec 12 – 15, 2026" or
     * "Dec 30, 2026 – Jan 2, 2027".
     */
    public function dateRangeLabel(): string
    {
        $dtStart = $this->evt_start_date;
        $dtEnd = $this->evt_end_date;

        if ($dtStart === null || $dtEnd === null) {
            return '';
        }

        if ($dtStart->isSameDay($dtEnd)) {
            return $dtStart->format('M j, Y');
        }

        if ($dtStart->isSameMonth($dtEnd)) {
            return $dtStart->format('M j').' – '.$dtEnd->format('j, Y');
        }

        if ($dtStart->isSameYear($dtEnd)) {
            return $dtStart->format('M j').' – '.$dtEnd->format('M j, Y');
        }

        return $dtStart->format('M j, Y').' – '.$dtEnd->format('M j, Y');
    }
}
