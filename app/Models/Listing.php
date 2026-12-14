<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for a tourism destination or establishment listing.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Enums\FeedbackAnalysisStatus;
use App\Enums\ImageStatus;
use App\Enums\ManagingLevel;
use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Services\ThingsToDoShowcase;
use App\Support\SecurityLogger;
use App\Support\TourismCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * A tourism destination or establishment — the real, DB-backed replacement
 * for App\Support\TourismCatalog::listings(). `lst_category` is
 * 'destinations' for destinations, or one of the non-destination category
 * slugs (TourismCatalog::categories()) for establishments. There is no
 * separate Establishment/Destination model or table — RBAC (see
 * ListingPolicy) branches on `lst_category` instead.
 *
 * `lst_municipality`/`mun_id` stay in #[Fillable] for the same reason
 * as on App\Models\User: legitimate create/update calls (seeders, the PTO
 * directory, the LGU's own-municipality create paths) set them explicitly,
 * and no controller ever passes raw request input for them. Once assigned,
 * only a signed-in PTO Administrator may move a listing to another
 * municipality — enforced in booted() below, whichever code path tries.
 * `lst_reporting_mode` is deliberately NOT fillable: switching it has side
 * effects (QR, account), so it is only ever set explicitly. Likewise
 * `lst_managing_level`, `lst_created_by`, and `lst_updated_by` decide or
 * record who may edit a record, so they are set explicitly by application
 * logic, never mass-assigned.
 */
#[Table('tbl_listings', key: 'lst_id')]
#[Fillable([
    'lst_slug', 'lst_name', 'lst_owner_name', 'lst_category', 'cat_id', 'lst_type', 'lst_license_number', 'lst_accreditation_status',
    'lst_category_note', 'lst_municipality', 'mun_id', 'lst_barangay', 'lst_lat', 'lst_lng', 'lst_description',
    'lst_rating', 'lst_tags', 'lst_image', 'lst_contact_office', 'lst_contact_phone', 'lst_hours',
    'lst_email', 'lst_website', 'lst_status', 'lst_visitor_information', 'lst_entrance_fee',
    'lst_how_to_get_there', 'lst_what_to_bring', 'lst_safety_rules', 'lst_best_time',
])]
class Listing extends Model
{
    use HasFactory;

    public const CREATED_AT = 'lst_created_at';

    public const UPDATED_AT = 'lst_updated_at';

    /** getQrStatus(): QR works — scans open the check-in form. */
    public const QR_STATUS_ACTIVE = 'active';

    /** getQrStatus(): eligible, but the establishment/LGU switched QR check-in off. */
    public const QR_STATUS_SWITCHED_OFF = 'switched_off';

    /** getQrStatus(): reports online, but has no active linked account (none yet, or suspended). */
    public const QR_STATUS_NO_ACCOUNT = 'no_account';

    /** getQrStatus(): eligible establishment that reports on paper — arrivals go through LGU manual entry. */
    public const QR_STATUS_MANUAL_REPORTING = 'manual_reporting';

    /** getQrStatus(): a Tour Guide, suspended/archived listing, or QR-disabled category. */
    public const QR_STATUS_NOT_ELIGIBLE = 'not_eligible';

    /** users.status of an account that can sign in and collect QR arrivals. */
    public const ACCOUNT_STATUS_ACTIVE = 'Active';

    /** The live statuses (liveStatus()): PUBLISHED establishments, Active destination-only records. */
    public const LIVE_STATUSES = ['PUBLISHED', 'Active'];

    /** Destination listing returned by the PTO to the LGU with remarks (lst_review_remarks). */
    public const STATUS_FOR_CORRECTION = 'FOR_CORRECTION';

    /** Establishment statuses that take it out of operation (Pto\DirectoryController::updateStatus()). */
    public const INACTIVE_ESTABLISHMENT_STATUSES = ['Suspended', 'Archived'];

    /**
     * The tour guide type used before the R13 type list existed — still
     * recognized by isTourGuide() so any row or fixture carrying it keeps
     * its list-only behavior.
     */
    public const LEGACY_TOUR_GUIDE_TYPE = 'Tour Guide';

    /**
     * The fields that make up public destination content. Nothing in this
     * list reaches the public site without PTO approval (R10): while a new
     * request is with the PTO they are locked for LGU edits
     * (hasLockedPublicContent()), and LGU edits to a Published listing are
     * held in lst_pending_changes until the PTO approves them. Visitor
     * information and the entrance fee are reviewed too (Objective 3, D9).
     * Contact details and hours are not public destination content and
     * always save.
     *
     * @var array<int, string>
     */
    public const PUBLIC_CONTENT_FIELDS = [
        'lst_name', 'cat_id', 'lst_type', 'lst_category_note', 'lst_barangay', 'lst_lat', 'lst_lng', 'lst_description',
        'lst_visitor_information', 'lst_entrance_fee',
        'lst_how_to_get_there', 'lst_what_to_bring', 'lst_safety_rules', 'lst_best_time',
    ];

    /**
     * Public content the Explore keyword search looks in (plus the category
     * name). Never owner, contact-person, workflow, or internal fields.
     *
     * @var array<int, string>
     */
    public const PUBLIC_SEARCH_COLUMNS = ['lst_name', 'lst_municipality', 'lst_barangay', 'lst_type', 'lst_description'];

    /**
     * What the PTO Tourism Directory search looks in — the same name,
     * municipality, and owner the list showed before it was paginated on
     * the server. PTO only; never used on a public page.
     *
     * @var array<int, string>
     */
    public const DIRECTORY_SEARCH_COLUMNS = ['lst_name', 'lst_municipality', 'lst_owner_name'];

    /**
     * The stored accreditation text (lst_accreditation_status, free text)
     * that means "DOT Accredited", after isDotAccredited() normalizes case
     * and punctuation — "DOT Accredited" and the form's own example
     * "DOT-accredited" both qualify.
     */
    public const DOT_ACCREDITED_NORMALIZED = 'dot accredited';

    /** Destination statuses the PTO can return to Draft: Archived (restore) and Suspended (reinstate). */
    public const DRAFT_RETURNABLE_STATUSES = ['Archived', 'Suspended'];

    /**
     * An establishment's own profile package is still with the
     * establishment (not yet sent to the LGU) in these statuses — the same
     * editable window as ListingPolicy::update() and ImagePolicy.
     */
    public const UNSUBMITTED_STATUSES = ['DRAFT', 'UNPUBLISHED'];

    /**
     * Who holds an establishment's change request to its published
     * profile (lst_pending_stage, QA Phase 5 D2): the establishment (still
     * editing, not sent), the LGU (sent — or returned to the LGU by the
     * PTO), or the PTO (verified by the LGU). NULL means no establishment
     * request: lst_pending_changes, if set, are LGU-held changes exactly as
     * before.
     */
    public const PENDING_STAGE_ESTABLISHMENT = 'ESTABLISHMENT';

    public const PENDING_STAGE_LGU = 'LGU';

    public const PENDING_STAGE_PTO = 'PTO';

    /**
     * The profile fields an establishment changes through its change
     * request. Unlike LGU edits, contact details and hours are held for
     * review too (QA D2) — never public before the PTO approves them.
     *
     * @var array<int, string>
     */
    public const ESTABLISHMENT_CHANGE_FIELDS = [
        'lst_name', 'cat_id', 'lst_type', 'lst_barangay', 'lst_description',
        'lst_contact_phone', 'lst_hours', 'lst_email', 'lst_website',
        'lst_how_to_get_there', 'lst_what_to_bring', 'lst_safety_rules', 'lst_best_time',
    ];

    /**
     * Plain labels for held fields, shown wherever a change request is
     * reviewed (LGU establishment details, PTO review screen).
     *
     * @var array<string, string>
     */
    public const CHANGE_FIELD_LABELS = [
        'lst_name' => 'Name',
        'cat_id' => 'Category',
        'lst_type' => 'Type',
        'lst_category_note' => 'Category note',
        'lst_barangay' => 'Barangay / Address',
        'lst_lat' => 'Latitude',
        'lst_lng' => 'Longitude',
        'lst_description' => 'Description',
        'lst_visitor_information' => 'Visitor information',
        'lst_entrance_fee' => 'Entrance fee',
        'lst_how_to_get_there' => 'How to get there',
        'lst_what_to_bring' => 'What to bring',
        'lst_safety_rules' => 'Rules and safety',
        'lst_best_time' => 'Best time to visit',
        'lst_contact_phone' => 'Contact number',
        'lst_hours' => 'Operating hours',
        'lst_email' => 'Email',
        'lst_website' => 'Website / Social media',
    ];

    protected static function booted(): void
    {
        static::creating(function (Listing $objListing) {
            $objListing->lst_uuid ??= (string) Str::uuid();
        });

        // Summary comment: a listing's municipality is fixed once assigned.
        // Only a signed-in PTO Administrator may move it; any other signed-in
        // actor gets a 403 and a security log entry. Contexts with no
        // signed-in user (seeders, console commands, queued jobs) are left
        // alone so structural backfills such as RbacScopeBackfillSeeder keep
        // working — same rule as App\Models\User's LGU reassignment guard.
        static::updating(function (Listing $objListing) {
            $blnIsReassigning = $objListing->isDirty('mun_id') && $objListing->getOriginal('mun_id') !== null;

            if (! $blnIsReassigning) {
                return;
            }

            $objActor = Auth::user();
            $blnIsBlockedActor = $objActor !== null && ! $objActor->isPto();

            if ($blnIsBlockedActor) {
                SecurityLogger::accessDenied($objActor, 'listing_municipality_reassign', Listing::class, $objListing->mun_id);

                throw new AuthorizationException('Only the Provincial Tourism Office can move a listing to another municipality.');
            }
        });

        // Summary comment: the landing "Things to do" counts depend on each
        // listing's tags and visibility, so any saved or deleted listing
        // clears that cached section.
        static::saved(fn () => ThingsToDoShowcase::forget());
        static::deleted(fn () => ThingsToDoShowcase::forget());
    }

    protected function casts(): array
    {
        return [
            'lst_tags' => 'array',
            'lst_rating' => 'decimal:1',
            'lst_lat' => 'float',
            'lst_lng' => 'float',
            'lst_is_qr_enabled' => 'boolean',
            'lst_pending_changes' => 'array',
            'lst_reporting_mode' => ReportingMethod::class,
            'lst_managing_level' => ManagingLevel::class,
        ];
    }

    /**
     * Assigns a uuid to every listing that has none and returns how many
     * were filled. Needed because seeding through DatabaseSeeder runs
     * WithoutModelEvents, which skips booted()'s creating hook. Existing
     * uuids are never touched, so QR codes already printed keep working.
     */
    public static function backfillMissingUuids(): int
    {
        $intFilledCount = 0;

        // Summary comment: one quiet save per row — no events, no timestamps
        // bump beyond the uuid itself.
        static::query()->whereNull('lst_uuid')->orderBy('lst_id')->each(function (Listing $objListing) use (&$intFilledCount) {
            $objListing->forceFill(['lst_uuid' => (string) Str::uuid()])->saveQuietly();
            $intFilledCount++;
        }); // end each listing without uuid

        return $intFilledCount;
    }

    /**
     * A slug from $strName not used by any listing yet ("aliwagwag-falls",
     * then "aliwagwag-falls-2", ...). Slugs are the public URL of a listing.
     * $strFallbackBase is used when $strName has no slug-able characters.
     */
    public static function uniqueSlug(string $strName, string $strFallbackBase = 'destination'): string
    {
        $strBase = Str::slug($strName) ?: $strFallbackBase;
        $strSlug = $strBase;
        $intSuffix = 2;

        while (static::query()->where('lst_slug', $strSlug)->exists()) {
            $strSlug = "{$strBase}-{$intSuffix}";
            $intSuffix++;
        } // end while slug taken

        return $strSlug;
    }

    /**
     * Route-model-bind by slug (e.g. "dahican-beach") — every existing
     * link/route built from a listing's mock 'id' already uses this value.
     */
    public function getRouteKeyName(): string
    {
        return 'lst_slug';
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class, 'lst_id', 'lst_id')->orderBy('lsi_sort_order');
    }

    /**
     * The approval-workflow photo system (tblestablishment_images) — a
     * separate, newer table from images()/ListingImage above, which stays
     * as the establishment profile's existing unreviewed gallery. Ordered
     * for direct display: cover first, then by sort order.
     */
    public function establishmentImages(): HasMany
    {
        return $this->hasMany(EstablishmentImage::class, 'lst_id', 'lst_id')
            ->orderByDesc('img_is_cover')
            ->orderBy('img_sort_order');
    }

    /**
     * I2: the configured live-image cap — the single config value every
     * limit check and every user-facing message below reads from. Never
     * hardcode this number anywhere else.
     */
    public function maxLiveImages(): int
    {
        return (int) config('establishment_images.max_live_images_per_listing');
    }

    /**
     * How many of this establishment's photos currently count toward the
     * live-image cap. PUBLISHED and PENDING rows both count; REJECTED and
     * ARCHIVED never do. A pending Replace request does NOT add to this —
     * it always carries img_replaces_id, so it's excluded here and the
     * Published image it targets is the one actually counted until the
     * replacement is approved (EstablishmentImageReviewer::approve()).
     */
    public function liveImageCount(): int
    {
        return $this->establishmentImages()
            ->whereIn('img_status', [ImageStatus::Published->value, ImageStatus::Pending->value])
            ->whereNull('img_replaces_id')
            ->count();
    }

    /**
     * How many more photos this establishment may add right now — never
     * negative, even for an establishment that already exceeds a
     * since-lowered cap (L2: existing photos are never trimmed).
     */
    public function getRemainingSlots(): int
    {
        return max(0, $this->maxLiveImages() - $this->liveImageCount());
    }

    /**
     * True once no more photos may be added — either exactly at the cap,
     * or already over it (an establishment grandfathered in from a higher
     * limit).
     */
    public function isAtOrOverImageLimit(): bool
    {
        return $this->getRemainingSlots() <= 0;
    }

    /**
     * True only when this establishment already has MORE live photos than
     * the current cap allows — distinct from isAtOrOverImageLimit() so the
     * UI can show the stronger "this already has more than N" notice
     * instead of the plain "you've reached N" one.
     */
    public function isOverImageLimit(): bool
    {
        return $this->liveImageCount() > $this->maxLiveImages();
    }

    /**
     * Validates a prospective upload of $intRequestedCount photos against
     * the live-image cap — returns null when it fits, otherwise the exact
     * user-facing rejection message. The single place this wording lives,
     * so the Form Request's fast pre-check and the Service's locked,
     * authoritative re-check (App\Services\EstablishmentImageUploader)
     * always show identical text.
     */
    public function remainingSlotsErrorMessage(int $intRequestedCount): ?string
    {
        $intRemainingSlots = $this->getRemainingSlots();

        if ($intRemainingSlots <= 0) {
            return "You have reached {$this->maxLiveImages()} photos. Remove one to add another.";
        }

        if ($intRequestedCount > $intRemainingSlots) {
            $strPhotoWord = $intRemainingSlots === 1 ? 'photo' : 'photos';

            return "You can add only {$intRemainingSlots} more {$strPhotoWord}. Please select fewer.";
        }

        return null;
    }

    /**
     * "Photo last updated" (LGU/PTO directory lists) — the date of the
     * latest PUBLISHED image. Callers that already eager-loaded
     * establishmentImages with a PUBLISHED-only constraint avoid an extra
     * query here; everyone else falls back to one.
     */
    public function publishedPhotoLastUpdatedAt(): ?Carbon
    {
        $objImages = $this->relationLoaded('establishmentImages')
            ? $this->establishmentImages
            : $this->establishmentImages()->where('img_status', 'PUBLISHED')->get();

        return $objImages->where('img_status', 'PUBLISHED')->max('img_updated_at');
    }

    /**
     * Every PUBLISHED image for the public gallery (7E) — cover first, then
     * by sort order, same ordering establishmentImages() already applies.
     */
    public function publishedGalleryImages(): Collection
    {
        $objImages = $this->relationLoaded('establishmentImages')
            ? $this->establishmentImages
            : $this->establishmentImages()->where('img_status', 'PUBLISHED')->get();

        return $objImages->where('img_status', 'PUBLISHED')->values();
    }

    /**
     * The public-facing photo URL (7E: "cards and detail pages show the
     * cover image"): the PUBLISHED cover from the new photo-management
     * system when one exists, otherwise the establishment's original
     * `image` column (today's only photo for every pre-existing listing),
     * otherwise null — callers render the category placeholder for null.
     */
    public function publicCoverImageUrl(): ?string
    {
        $objCover = $this->publishedGalleryImages()->firstWhere('img_is_cover', true);

        // Summary comment: a cover whose file is missing is skipped, so the
        // page falls back to the original image or the placeholder.
        if ($objCover !== null && $objCover->hasStoredFile('full')) {
            return route('establishmentImages.file', [$objCover, 'full']);
        }

        return $this->lst_image !== null ? asset('storage/itour-images/'.$this->lst_image) : null;
    }

    /**
     * The small (400px-wide) copy of the PUBLISHED cover photo, for card
     * images that offer it next to the full photo (srcset). Null when the
     * cover is the original `image` column, which has no small copy.
     */
    public function publicCoverThumbnailUrl(): ?string
    {
        $objCover = $this->publishedGalleryImages()->firstWhere('img_is_cover', true);
        $blnHasFiles = $objCover !== null && $objCover->hasStoredFile('full') && $objCover->hasStoredFile('thumbnail');

        return $blnHasFiles ? route('establishmentImages.file', [$objCover, 'thumbnail']) : null;
    }

    public function arrivals(): HasMany
    {
        return $this->hasMany(Arrival::class, 'lst_id', 'lst_id');
    }

    public function monthlyArrivalReports(): HasMany
    {
        return $this->hasMany(MonthlyArrivalReport::class, 'lst_id', 'lst_id');
    }

    /**
     * Public tourist feedback submitted for this destination or
     * establishment listing. Kept when the listing is later unpublished,
     * archived, or suspended.
     */
    public function feedbacks(): HasMany
    {
        return $this->hasMany(Feedback::class, 'lst_id', 'lst_id');
    }

    /**
     * Tourist star ratings that count toward the public rating: every
     * submitted feedback row with a valid 1-5 star rating, whatever its
     * analysis status. Sentiment analysis and translation run after the
     * rating is stored, so Pending, Analyzed and Failed (analysis or
     * translation did not finish) all count. Only Rejected feedback
     * (honeypot spam, or text the analysis pipeline refused as invalid)
     * is excluded. Duplicate submissions are never stored and feedback
     * has no soft delete, so a deleted row simply no longer counts.
     */
    public function qualifyingRatings(): HasMany
    {
        return $this->feedbacks()
            ->whereNotNull('fbk_rating')
            ->whereBetween('fbk_rating', [1, 5])
            ->where('fbk_status', '!=', FeedbackAnalysisStatus::Rejected->value);
    }

    /**
     * Adds the qualifying rating count and average to each row in one
     * query (qualifying_ratings_count, qualifying_ratings_avg_fbk_rating),
     * so listing cards never run a rating query per card.
     */
    public function scopeWithRatingSummary(Builder $objQuery): Builder
    {
        return $objQuery
            ->withCount('qualifyingRatings')
            ->withAvg('qualifyingRatings', 'fbk_rating');
    }

    /**
     * The rating shown publicly: the average of the qualifying tourist
     * ratings, rounded to one decimal place, when there is at least one;
     * otherwise null, which cards show as "New". The seeded demo value in
     * lst_rating is deliberately never used, so a listing without real
     * ratings cannot appear rated or rank in "Top-rated places". Uses
     * the withRatingSummary() values when loaded, and
     * otherwise reads them once from the database (always current — no
     * cached copy that could go stale).
     */
    public function publicRating(): ?float
    {
        $blnIsSummaryLoaded = array_key_exists('qualifying_ratings_count', $this->attributes);

        if (! $blnIsSummaryLoaded) {
            $this->loadCount('qualifyingRatings');
            $this->loadAvg('qualifyingRatings', 'fbk_rating');
        }

        $intRatingCount = (int) $this->getAttribute('qualifying_ratings_count');

        if ($intRatingCount > 0) {
            return round((float) $this->getAttribute('qualifying_ratings_avg_fbk_rating'), 1);
        }

        return null;
    }

    /**
     * How many qualifying ratings the public rating averages (0 when none).
     * Call publicRating() first or load withRatingSummary(); it reads the same values.
     */
    public function publicRatingCount(): int
    {
        if (! array_key_exists('qualifying_ratings_count', $this->attributes)) {
            $this->loadCount('qualifyingRatings');
        }

        return (int) $this->getAttribute('qualifying_ratings_count');
    }

    public function municipalityRecord(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'mun_id', 'mun_id');
    }

    /**
     * The account that created this record (lst_created_by), when recorded.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lst_created_by', 'usr_id');
    }

    /**
     * The account that last updated this record (lst_updated_by), when recorded.
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lst_updated_by', 'usr_id');
    }

    /**
     * The fixed-lookup category (tbl_categories) — being cut over to from the
     * legacy free-text `lst_category` string column, which is kept untouched
     * until every reader has moved onto this relation.
     */
    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'cat_id', 'cat_id');
    }

    /**
     * Travel & Tours guides are list-only: no map pin, no QR code, no
     * arrival records. The guide type comes from the single type list
     * (config/establishment_categories.php 'tour_guide_type'); the legacy
     * pre-R13 value is still recognized.
     */
    public function isTourGuide(): bool
    {
        return self::isTourGuideType($this->lst_type);
    }

    /**
     * Whether a (submitted or stored) type value is the tour guide type —
     * for form validation that runs before any Listing exists.
     */
    public static function isTourGuideType(?string $strType): bool
    {
        $arrTourGuideTypes = [config('establishment_categories.tour_guide_type'), self::LEGACY_TOUR_GUIDE_TYPE];

        return in_array($strType, $arrTourGuideTypes, true);
    }

    /**
     * How this establishment reports tourist arrivals (Online iTOUR or
     * Manual/Paper). Falls back to the default for a row read without the
     * column, so callers always get an enum.
     */
    public function reportingMethod(): ReportingMethod
    {
        return $this->lst_reporting_mode instanceof ReportingMethod
            ? $this->lst_reporting_mode
            : ReportingMethod::default();
    }

    /**
     * Which office level manages this destination (App\Enums\ManagingLevel).
     * Falls back to LGU when none is stored — the behavior every record had
     * before the managing level existed — so callers always get an enum.
     */
    public function managingLevel(): ManagingLevel
    {
        return $this->lst_managing_level instanceof ManagingLevel
            ? $this->lst_managing_level
            : ManagingLevel::default();
    }

    /**
     * The statuses the PTO "Change Status" action may move this record to
     * from its current status (Objective 3, D3). Destination-only records:
     * Archived can only be restored to Draft, Suspended can only be
     * reinstated to Draft (never straight to Published) or archived, and
     * anything else can be suspended or archived. Establishments keep their
     * existing Suspend/Archive options, except that an archived
     * establishment can only be restored to Draft (decision Q1,
     * 2026-12-09); it must then pass review again before it is public.
     *
     * @return array<int, string>
     */
    public function statusChangeOptions(): array
    {
        if (! $this->isDestinationOnly()) {
            return $this->lst_status === 'Archived' ? ['DRAFT'] : self::INACTIVE_ESTABLISHMENT_STATUSES;
        }

        return match ($this->lst_status) {
            'Archived' => ['DRAFT'],
            'Suspended' => ['DRAFT', 'Archived'],
            default => ['Suspended', 'Archived'],
        };
    }

    /**
     * Whether this is a destination-only record managed by the PTO — the
     * LGU of its municipality may view it but not edit, submit, or manage
     * its photos (Objective 3, D10). Establishments have no managing level.
     */
    public function isManagedByPto(): bool
    {
        return $this->isDestinationOnly() && $this->managingLevel() === ManagingLevel::Pto;
    }

    /**
     * Single source of truth for "is this listing visible on public pages
     * right now" — branches on category since destinations and
     * establishments use two different status vocabularies (destinations:
     * Active/Suspended/Archived, unchanged; establishments: the DRAFT →
     * FOR_PTO_REVIEW → PUBLISHED → UNPUBLISHED workflow, plus
     * Suspended/Archived). Every public-facing surface (Explore, landing,
     * the detail page, TourismCatalog, the image file guard) must call
     * this instead of comparing `status` itself. An establishment's QR
     * eligibility does not depend on it (see isQrEnabled()).
     */
    public function isPubliclyVisible(): bool
    {
        return $this->lst_category === 'destinations'
            ? $this->lst_status === 'Active'
            : $this->lst_status === 'PUBLISHED';
    }

    /**
     * Case-insensitive keyword search over public content
     * (PUBLIC_SEARCH_COLUMNS) and the category name — "Sleeping Dinosaur",
     * "Mati", "Resort", or "Accommodation". The keyword is a bound value;
     * LIKE wildcards in it (% and _) are escaped so they match literally.
     */
    public function scopeMatchingPublicSearch(Builder $objQuery, string $strKeyword): Builder
    {
        $strPattern = self::_likePattern($strKeyword);
        $strCondition = "LIKE ? ESCAPE '\\'";

        return $objQuery->where(function (Builder $objMatch) use ($strPattern, $strCondition) {
            foreach (self::PUBLIC_SEARCH_COLUMNS as $strColumn) {
                $objMatch->orWhereRaw("LOWER({$strColumn}) {$strCondition}", [$strPattern]);
            } // end foreach searchable column

            $objMatch->orWhereHas('categoryRecord', fn (Builder $objCategory) => $objCategory->whereRaw("LOWER(cat_name) {$strCondition}", [$strPattern]));
        });
    }

    /**
     * PTO Tourism Directory keyword search (DIRECTORY_SEARCH_COLUMNS),
     * case-insensitive, with the same literal-wildcard escaping as the
     * public search.
     */
    public function scopeMatchingDirectorySearch(Builder $objQuery, string $strKeyword): Builder
    {
        $strPattern = self::_likePattern($strKeyword);

        return $objQuery->where(function (Builder $objMatch) use ($strPattern) {
            foreach (self::DIRECTORY_SEARCH_COLUMNS as $strColumn) {
                $objMatch->orWhereRaw("LOWER({$strColumn}) LIKE ? ESCAPE '\\'", [$strPattern]);
            } // end foreach searchable column
        });
    }

    /**
     * A lower-cased "contains" LIKE pattern whose own % and _ (and the
     * escape character) match literally.
     */
    private static function _likePattern(string $strKeyword): string
    {
        return '%'.addcslashes(Str::lower($strKeyword), '\\%_').'%';
    }

    /**
     * Whether the existing accreditation field explicitly says DOT
     * Accredited — the only source of the public "DOT Accredited" badge.
     * The field is free text, so this is strict: after lower-casing and
     * turning punctuation into spaces it must read exactly "dot accredited".
     * NULL, empty, "Pending", "Not DOT accredited", "Accredited" (without
     * DOT), or any longer note do not qualify. Only this yes/no reaches
     * public pages, never the stored text.
     */
    public function isDotAccredited(): bool
    {
        $strNormalized = trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower((string) $this->lst_accreditation_status)));

        return $strNormalized === self::DOT_ACCREDITED_NORMALIZED;
    }

    /**
     * Whether this listing has a usable map location: both coordinates set
     * and within the valid latitude/longitude range. A listing without one
     * never takes part in nearby search, and its Find Nearby is disabled.
     * App\Services\NearbySearchService applies the same rule in SQL.
     */
    public function hasValidCoordinates(): bool
    {
        $blnHasBoth = $this->lst_lat !== null && $this->lst_lng !== null;

        if (! $blnHasBoth) {
            return false;
        }

        $blnIsValidLatitude = $this->lst_lat >= -90 && $this->lst_lat <= 90;
        $blnIsValidLongitude = $this->lst_lng >= -180 && $this->lst_lng <= 180;

        return $blnIsValidLatitude && $blnIsValidLongitude;
    }

    /**
     * Query form of isPubliclyVisible() — the same rule, for database
     * queries that must filter before loading rows (nearby search, the
     * paginated directory). Keep the two in step.
     */
    public function scopePubliclyVisible(Builder $objQuery): Builder
    {
        return $objQuery->where(fn (Builder $objVisible) => $objVisible
            ->where(fn (Builder $objDestination) => $objDestination
                ->where('lst_category', 'destinations')
                ->where('lst_status', 'Active'))
            ->orWhere(fn (Builder $objEstablishment) => $objEstablishment
                ->where('lst_category', '!=', 'destinations')
                ->where('lst_status', 'PUBLISHED')));
    }

    /**
     * Listings that have ANY of $objActivity's tags (Explore ?activity=).
     * Same tag rule as Activity::scopeWithPublicListingCount().
     */
    public function scopeMatchingActivity(Builder $objQuery, Activity $objActivity): Builder
    {
        return $objQuery->whereExists(fn (QueryBuilder $objTags) => $objTags
            ->selectRaw('1')
            ->from('tbl_activity_tags')
            ->where('tbl_activity_tags.act_id', $objActivity->act_id)
            ->whereRaw(Activity::listingHasTagSql()));
    }

    /**
     * Whether tourists may submit new public feedback for this listing
     * (Objective 4): a publicly visible destination (Active) or tourism
     * establishment (PUBLISHED), whatever its reporting method or QR
     * state. Tour guides are excluded because their feedback would be
     * about a named individual. Feedback already stored stays with the
     * listing when it later stops being public.
     */
    public function isAcceptingFeedback(): bool
    {
        return $this->isPubliclyVisible() && ! $this->isTourGuide();
    }

    /**
     * Query form of isAcceptingFeedback() — the same rule, for the public
     * feedback selector and validation. Keep the two in step. A NULL
     * lst_type is not a tour guide, so it is kept explicitly (SQL NOT IN
     * would drop it).
     */
    public function scopeAcceptingFeedback(Builder $objQuery): Builder
    {
        $arrTourGuideTypes = [config('establishment_categories.tour_guide_type'), self::LEGACY_TOUR_GUIDE_TYPE];

        return $objQuery->publiclyVisible()
            ->where(fn (Builder $objType) => $objType
                ->whereNull('lst_type')
                ->orWhereNotIn('lst_type', $arrTourGuideTypes));
    }

    public function isDraft(): bool
    {
        return $this->lst_status === 'DRAFT';
    }

    public function isForPtoReview(): bool
    {
        return $this->lst_status === 'FOR_PTO_REVIEW';
    }

    public function isForLguReview(): bool
    {
        return $this->lst_status === 'FOR_LGU_REVIEW';
    }

    public function isPublished(): bool
    {
        return $this->lst_status === 'PUBLISHED';
    }

    public function isUnpublished(): bool
    {
        return $this->lst_status === 'UNPUBLISHED';
    }

    /**
     * The PTO returned the destination listing request to the LGU with
     * remarks (lst_review_remarks); the LGU corrects and resubmits it.
     */
    public function isForCorrection(): bool
    {
        return $this->lst_status === self::STATUS_FOR_CORRECTION;
    }

    /**
     * Whether this is a destination-only record (a tourist attraction such
     * as a waterfall or beach): no account, no QR, no reporting method.
     */
    public function isDestinationOnly(): bool
    {
        return $this->lst_category === 'destinations';
    }

    /**
     * The status the PTO's "Approve & Publish" sets — the live status of
     * this record type (see isPubliclyVisible()): PUBLISHED for an
     * establishment, Active for a destination-only record, so existing
     * destinations and every public page keep their vocabulary.
     */
    public function liveStatus(): string
    {
        return $this->isDestinationOnly() ? 'Active' : 'PUBLISHED';
    }

    /**
     * The operation_logs entity type for this record.
     */
    public function auditEntityType(): string
    {
        return $this->isDestinationOnly() ? 'destination' : 'establishment';
    }

    /**
     * The LGU details page of this record, as a relative path (used in
     * notifications, so the bell only ever redirects within iTOUR).
     */
    public function lguDetailsPath(): string
    {
        return $this->isDestinationOnly()
            ? route('lgu.directory.attractions.show', $this, false)
            : route('lgu.directory.establishments.show', $this, false);
    }

    /**
     * A live (Published) listing with a change request on the PTO's side:
     * LGU-held edits (no stage, as before), an establishment request the
     * LGU verified (stage PTO — possibly photos only), or one the PTO
     * returned to the LGU (stage LGU with remarks). The published version
     * stays live meanwhile. An establishment request still with the
     * establishment, or newly sent to the LGU, is not on the PTO's side.
     */
    public function hasPendingChanges(): bool
    {
        if (! $this->isPubliclyVisible()) {
            return false;
        }

        return match ($this->lst_pending_stage) {
            null => ! empty($this->lst_pending_changes),
            self::PENDING_STAGE_PTO => true,
            self::PENDING_STAGE_LGU => $this->lst_review_remarks !== null,
            default => false,
        };
    }

    /**
     * Whether an establishment change request is open (any stage).
     */
    public function hasEstablishmentChangeRequest(): bool
    {
        return $this->lst_pending_stage !== null;
    }

    /**
     * LGU-held edits to the published listing (no establishment request).
     */
    public function hasLguHeldChanges(): bool
    {
        return $this->lst_pending_stage === null && $this->hasPendingChanges();
    }

    /**
     * An establishment change request the LGU has to act on: newly sent
     * (no remarks) or returned to the LGU by the PTO (with remarks).
     */
    public function isEstablishmentRequestWithLgu(): bool
    {
        return $this->isPubliclyVisible() && $this->lst_pending_stage === self::PENDING_STAGE_LGU;
    }

    /**
     * Whether the establishment may edit its own profile right now: an
     * unsent profile (Draft/Unpublished), or a live one whose change
     * request is still with the establishment — never while LGU-held
     * changes or a sent request are open (one open request per listing,
     * QA P1).
     */
    public function isEditableByEstablishment(): bool
    {
        if (in_array($this->lst_status, self::UNSUBMITTED_STATUSES, true)) {
            return true;
        }

        $blnStageAllowsEdit = in_array($this->lst_pending_stage, [null, self::PENDING_STAGE_ESTABLISHMENT], true);

        return $this->isPubliclyVisible() && $blnStageAllowsEdit && ! $this->hasLguHeldChanges();
    }

    /**
     * A copy of this listing with the establishment's held changes filled
     * in, for its own profile form. Never saved.
     */
    public function withEstablishmentDraft(): self
    {
        $objCopy = clone $this;

        if ($this->hasEstablishmentChangeRequest()) {
            $objCopy->forceFill($this->lst_pending_changes ?? []);
        }

        return $objCopy;
    }

    /**
     * The held field changes as review rows: label, current (live) value,
     * and proposed value. Category ids are shown by name.
     *
     * @return Collection<int, array{label: string, current: string, proposed: string}>
     */
    public function pendingChangeRows(): Collection
    {
        $arrPending = $this->lst_pending_changes ?? [];
        $fnDisplay = function (string $strField, mixed $mixValue): string {
            if ($mixValue === null || $mixValue === '') {
                return '—';
            }

            return $strField === 'cat_id' ? (Category::query()->find($mixValue)?->cat_name ?? (string) $mixValue) : (string) $mixValue;
        };

        return collect(self::CHANGE_FIELD_LABELS)
            ->filter(fn (string $strLabel, string $strField) => array_key_exists($strField, $arrPending))
            ->map(fn (string $strLabel, string $strField) => [
                'label' => $strLabel,
                'current' => $fnDisplay($strField, $this->getAttribute($strField)),
                'proposed' => $fnDisplay($strField, $arrPending[$strField]),
            ])
            ->values();
    }

    /**
     * The submitted public destination fields (PUBLIC_CONTENT_FIELDS, or
     * the given field list) whose values differ from the live listing —
     * number and blank/null differences normalized, so an untouched form
     * proposes nothing.
     *
     * @param  array<string, mixed>  $arrSubmitted
     * @param  ?array<int, string>  $arrFields  defaults to PUBLIC_CONTENT_FIELDS
     * @return array<string, mixed>
     */
    public function publicFieldChanges(array $arrSubmitted, ?array $arrFields = null): array
    {
        $arrChanged = [];

        foreach (array_intersect_key($arrSubmitted, array_flip($arrFields ?? self::PUBLIC_CONTENT_FIELDS)) as $strField => $mixValue) {
            $mixLive = $this->getAttribute($strField);
            $blnIsNumericPair = is_numeric($mixValue) && is_numeric($mixLive);
            $blnIsSame = $blnIsNumericPair
                ? (float) $mixValue === (float) $mixLive
                : (string) ($mixValue ?? '') === (string) ($mixLive ?? '');

            if (! $blnIsSame) {
                $arrChanged[$strField] = $mixValue;
            }
        } // end foreach submitted public field

        return $arrChanged;
    }

    /**
     * Held changes the PTO returned for correction — they wait for the
     * LGU to correct and resubmit them.
     */
    public function hasReturnedPendingChanges(): bool
    {
        return $this->hasPendingChanges() && $this->lst_review_remarks !== null;
    }

    /**
     * Whether the PTO has something to decide on this listing: a new
     * request (Pending PTO Review), or held changes to a Published one
     * that have not been returned.
     */
    public function isAwaitingPtoDecision(): bool
    {
        return $this->isForPtoReview() || ($this->hasPendingChanges() && ! $this->hasReturnedPendingChanges());
    }

    /**
     * Listings the PTO has to decide on (see isAwaitingPtoDecision()).
     */
    public function scopeAwaitingPtoDecision(Builder $query): Builder
    {
        return $query->where(fn (Builder $objQuery) => $objQuery
            ->where('lst_status', 'FOR_PTO_REVIEW')
            ->orWhere(fn (Builder $objLive) => $objLive
                ->whereIn('lst_status', self::LIVE_STATUSES)
                ->whereNull('lst_review_remarks')
                ->where(fn (Builder $objHeld) => $objHeld
                    ->where(fn (Builder $objLguHeld) => $objLguHeld->whereNull('lst_pending_stage')->whereNotNull('lst_pending_changes'))
                    ->orWhere('lst_pending_stage', self::PENDING_STAGE_PTO))));
    }

    /**
     * Listings back with their LGU for correction: a returned request, or
     * returned held changes to a live listing.
     */
    public function scopeReturnedForCorrection(Builder $query): Builder
    {
        return $query->where(fn (Builder $objQuery) => $objQuery
            ->where('lst_status', self::STATUS_FOR_CORRECTION)
            ->orWhere(fn (Builder $objLive) => $objLive
                ->whereIn('lst_status', self::LIVE_STATUSES)
                ->whereNotNull('lst_review_remarks')
                ->where(fn (Builder $objHeld) => $objHeld
                    ->where(fn (Builder $objLguHeld) => $objLguHeld->whereNull('lst_pending_stage')->whereNotNull('lst_pending_changes'))
                    ->orWhere('lst_pending_stage', self::PENDING_STAGE_LGU))));
    }

    /**
     * Whether public destination content (PUBLIC_CONTENT_FIELDS) is locked
     * for LGU edits: only while the PTO is reviewing a new request. Edits
     * to a Published listing are allowed but held for PTO review instead
     * (ListingPublishWorkflow::submitPendingChanges()).
     */
    public function hasLockedPublicContent(): bool
    {
        return $this->isForPtoReview();
    }

    /**
     * A copy of this listing with any held changes filled in, for showing
     * the LGU its proposed content in the edit form. Never saved.
     */
    public function withPendingChanges(): self
    {
        $objCopy = clone $this;

        if ($this->hasPendingChanges()) {
            $objCopy->forceFill($this->lst_pending_changes ?? []);
        }

        return $objCopy;
    }

    /**
     * The destination listing state in plain words, for establishment
     * lists and details (R12). Derived from the review state only — it
     * does not affect reporting, the account, or QR.
     */
    public function destinationListingLabel(): string
    {
        if ($this->hasReturnedPendingChanges()) {
            return 'Published · Changes returned for correction';
        }

        if ($this->isEstablishmentRequestWithLgu()) {
            return 'Published · Establishment changes waiting for your review';
        }

        if ($this->hasPendingChanges()) {
            return 'Published · Changes pending PTO review';
        }

        return match ($this->lst_status) {
            'DRAFT' => 'Not Requested',
            'FOR_LGU_REVIEW' => 'Waiting for your review',
            'FOR_PTO_REVIEW' => 'Pending PTO Review',
            self::STATUS_FOR_CORRECTION => 'Returned for Correction',
            // A destination-only record is live as Active (liveStatus()).
            'PUBLISHED', 'Active' => 'Published',
            'UNPUBLISHED' => 'Unpublished',
            default => (string) $this->lst_status,
        };
    }

    /**
     * The linked establishment account in plain words: "Active",
     * "Suspended" (kept, but cannot sign in), or "None".
     */
    public function accountStatusLabel(): string
    {
        if ($this->establishmentUser === null) {
            return 'None';
        }

        return $this->hasActiveAccount() ? 'Active' : 'Suspended';
    }

    /**
     * The category name to display: the fixed-lookup category when set,
     * otherwise the legacy slug's label.
     */
    public function categoryName(): string
    {
        return $this->categoryRecord?->cat_name ?? TourismCatalog::categoryLabel((string) $this->lst_category);
    }

    /**
     * Single source of truth for "is this establishment eligible for
     * tourist arrival recording": its category allows QR check-in, it is
     * not a Tour Guide, it is not Suspended or Archived, and it has a
     * `uuid` to encode into the QR/check-in link. Deliberately NOT tied to
     * the destination listing (Phase 3, D4): an establishment that was
     * never featured publicly still records arrivals and is still covered
     * by reports. Every QR-related surface (directory, forms, dashboard
     * filters, report breakdowns, public scan) must call this instead of
     * re-checking category/type/status itself. The `uuid` check guards
     * against a pre-uuid-era or directly-inserted row with no uuid, which
     * would otherwise crash route('lgu.establishmentQr', ...) in the
     * Tourism Directory's QR modal.
     */
    public function isQrEnabled(): bool
    {
        // An establishment is out of operation only when Suspended or
        // Archived (CLAUDE.md §9) — never because it is unpublished. A
        // destination-only record keeps its existing rule: it must be
        // publicly visible (Active).
        $blnIsOperational = $this->isDestinationOnly()
            ? $this->isPubliclyVisible()
            : ! in_array($this->lst_status, self::INACTIVE_ESTABLISHMENT_STATUSES, true);

        return $this->lst_uuid !== null
            && $blnIsOperational
            && $this->requiresArrivalRecords();
    }

    /**
     * Whether this listing is expected to record tourist arrivals (arrival
     * QR, Record Arrival, monthly reports and their reminders). Destinations
     * always do; an establishment does only when its category (set at LGU
     * registration) has arrival recording switched on by the PTO. A Tour
     * Guide never does. Independent of publish status.
     */
    public function requiresArrivalRecords(): bool
    {
        if ($this->isTourGuide()) {
            return false;
        }

        return $this->lst_category === 'destinations'
            || (bool) $this->categoryRecord?->cat_is_qr_enabled;
    }

    /**
     * Whether this listing has its own feedback QR / formal feedback form —
     * any publicly visible destination or establishment except a Tour Guide.
     * Independent of the check-in QR's per-category switch, since feedback is
     * given after the visit.
     */
    public function isFeedbackQrEnabled(): bool
    {
        return $this->lst_uuid !== null
            && $this->isPubliclyVisible()
            && ! $this->isTourGuide();
    }

    /**
     * Whether the linked establishment account exists and can sign in.
     */
    public function hasActiveAccount(): bool
    {
        return $this->establishmentUser?->usr_status === self::ACCOUNT_STATUS_ACTIVE;
    }

    /**
     * Single source of truth for "can this listing's QR code be used right
     * now": the public check-in form, and who may view/download/print the
     * QR, all call this. Establishments and destination accounts (a tourist
     * spot with its own login) both take part. Builds on isQrEnabled()
     * (category, type, status, uuid) and adds: online arrival reporting
     * (always the case for a destination — see isReportingOnline()), an
     * ACTIVE linked account, and the per-listing switch (lst_is_qr_enabled).
     * A Manual/Paper establishment, or one whose account is suspended, gets
     * no QR — its arrivals go through LGU manual/paper entry instead. Publication as a
     * destination is never required. Report and dashboard filters keep
     * using isQrEnabled(), so this never changes which listings a report
     * covers.
     */
    public function isAcceptingRegistrations(): bool
    {
        $blnIsQrEligible = $this->isQrEnabled();
        $blnIsOnlineReporting = $this->isReportingOnline();
        $blnHasActiveAccount = $this->hasActiveAccount();
        $blnIsSwitchedOn = $this->lst_is_qr_enabled !== false;

        return $blnIsQrEligible && $blnIsOnlineReporting && $blnHasActiveAccount && $blnIsSwitchedOn;
    }

    /**
     * Whether arrivals are reported online through the listing's own
     * account. A destination account always is — a tourist spot has no paper
     * reporting path — so its reporting method never blocks its QR; an
     * establishment follows its reporting method (Online iTOUR).
     */
    private function isReportingOnline(): bool
    {
        return $this->lst_category === 'destinations' || $this->reportingMethod()->isOnline();
    }

    /**
     * Why this listing's QR is (or isn't) usable, for screens that show a
     * QR status — one of the QR_STATUS_* constants. Derived from
     * isAcceptingRegistrations(), never re-deciding eligibility itself.
     */
    public function getQrStatus(): string
    {
        if ($this->isAcceptingRegistrations()) {
            return self::QR_STATUS_ACTIVE;
        }

        if (! $this->isQrEnabled()) {
            return self::QR_STATUS_NOT_ELIGIBLE;
        }

        if (! $this->isReportingOnline()) {
            return self::QR_STATUS_MANUAL_REPORTING;
        }

        if (! $this->hasActiveAccount()) {
            return self::QR_STATUS_NO_ACCOUNT;
        }

        return self::QR_STATUS_SWITCHED_OFF;
    }

    /**
     * The single User account linked to this listing via tbl_users.lst_id
     * (only ever set when this listing is an establishment, not a
     * destination — see that column's unique constraint).
     */
    public function establishmentUser(): HasOne
    {
        return $this->hasOne(User::class, 'lst_id', 'lst_id');
    }

    /**
     * PTO: unrestricted. LGU: only listings (establishments or
     * destinations) in its own municipality. Establishment: only its own
     * linked listing, plus read-only visibility of destinations in its own
     * municipality (per the permission matrix — establishments never see
     * other establishments).
     */
    public function scopeVisibleTo(Builder $objQuery, User $objUser): Builder
    {
        return match ($objUser->usr_role) {
            UserRole::PtoAdministrator => $objQuery,
            UserRole::Lgu => $objQuery->where('mun_id', $objUser->mun_id),
            UserRole::Establishment => $objQuery->where(function (Builder $objQuery) use ($objUser) {
                $objQuery->where('lst_id', $objUser->lst_id)
                    ->orWhere(function (Builder $objQuery2) use ($objUser) {
                        $objQuery2->where('lst_category', 'destinations')->where('mun_id', $objUser->mun_id);
                    });
            }),
            default => $objQuery->whereRaw('1 = 0'),
        };
    }
}
