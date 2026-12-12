<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Province-wide Tourism Directory — destinations, establishments,
 * and Travel & Tours guides in one category-driven list/map view.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Enums\ManagingLevel;
use App\Http\Requests\SaveAttractionRequest;
use App\Http\Requests\SaveEstablishmentRequest;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Rules\ContactNumber;
use App\Services\ListingPublishWorkflow;
use App\Support\ContactNumber as ContactNumberFormat;
use App\Support\OperationLogger;
use App\Support\TourismCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DirectoryController extends PtoController
{
    /**
     * One category-driven list/map view replacing the old separate
     * Destinations / Establishments / Map pages. Every filter (the
     * Categories panel, the list columns, the map pins) reads from
     * tbl_categories and Listing::isQrEnabled() — adding or renaming a
     * category needs no code change here.
     */
    public function index(Request $objRequest): View|RedirectResponse
    {
        $objCategories = Category::query()->orderBy('cat_sort_order')->get();
        $arrFilters = $this->_directoryFilters($objRequest);

        // Name order with the id as a tie-breaker, so a row never appears on
        // two pages (or on none) while paging.
        $objListings = $this->_filteredListings($arrFilters)
            ->with(['categoryRecord', 'establishmentUser', 'establishmentImages' => fn ($objQuery) => $objQuery->where('img_status', 'PUBLISHED')])
            ->orderBy('lst_name')
            ->orderBy('lst_id')
            ->paginate((int) config('tourism_directory.admin_results_per_page'))
            ->withQueryString();

        // Summary comment: a page past the end — after a filter shrank the
        // results, or an action moved the last row on this page out of the
        // filter — goes to the last page that exists, keeping the filters.
        if ($objListings->currentPage() > $objListings->lastPage()) {
            return redirect()->to($objListings->url($objListings->lastPage()));
        }

        // Photos waiting for the PTO's decision, per listing (lst_id => count),
        // by the same rule as the photo queue. Separate from listing status.
        $arrPendingPhotoCounts = EstablishmentImage::query()
            ->awaitingPtoDecision()
            ->toBase()
            ->selectRaw('lst_id, COUNT(*) AS photo_count')
            ->groupBy('lst_id')
            ->pluck('photo_count', 'lst_id')
            ->all();

        return $this->renderPto($objRequest, 'pto.directory.index', 'directory', 'Tourism Directory', [
            'arrPendingPhotoCounts' => $arrPendingPhotoCounts,
            'listings' => $objListings,
            'filters' => $arrFilters,
            'blnIsFiltered' => array_filter($arrFilters) !== [],
            'statusFilters' => self::DIRECTORY_STATUS_FILTERS,
            'categories' => $objCategories,
            // Province-wide totals for the Categories panel and the review banner, whatever the filter.
            'categoryCounts' => Listing::query()->toBase()->selectRaw('cat_id, COUNT(*) AS listing_count')->groupBy('cat_id')->pluck('listing_count', 'cat_id'),
            'intAllListingsCount' => Listing::query()->count(),
            'intReviewCount' => Listing::query()->awaitingPtoDecision()->count(),
            'mapListings' => $this->_mapListings($arrFilters),
            'municipalities' => Municipality::query()->orderBy('mun_name')->get(),
            'barangaysByMunicipality' => collect(array_keys(TourismCatalog::barangays()))
                ->mapWithKeys(fn (string $strName) => [$strName => TourismCatalog::barangaysFor($strName)])
                ->all(),
        ]);
    }

    /**
     * Status filter options of the directory list: stored value => label.
     * The stored values are never renamed (Objective 3 lifecycle mapping).
     *
     * @var array<string, string>
     */
    public const DIRECTORY_STATUS_FILTERS = [
        'Active' => 'Active (destinations)',
        'DRAFT' => 'Draft',
        'FOR_LGU_REVIEW' => 'Waiting for LGU Review',
        'FOR_PTO_REVIEW' => 'For PTO Review',
        'FOR_CORRECTION' => 'Returned to LGU',
        'PUBLISHED' => 'Published',
        'UNPUBLISHED' => 'Unpublished',
        'Suspended' => 'Suspended',
        'Archived' => 'Archived',
    ];

    /**
     * The list filters from the query string. Only valid values are kept —
     * a stale or hand-edited value is ignored (treated as "All") rather
     * than failing the page.
     *
     * @return array{q: ?string, municipality: ?int, status: ?string, category: ?int, photos: ?string}
     */
    private function _directoryFilters(Request $objRequest): array
    {
        $arrValid = Validator::make($objRequest->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'municipality' => ['nullable', 'integer', Rule::exists('tbl_municipalities', 'mun_id')],
            'status' => ['nullable', 'string', Rule::in(array_keys(self::DIRECTORY_STATUS_FILTERS))],
            'category' => ['nullable', 'integer', Rule::exists('tbl_categories', 'cat_id')],
            'photos' => ['nullable', 'string', Rule::in(['pending'])],
        ])->valid();

        $strKeyword = trim((string) ($arrValid['q'] ?? ''));

        return [
            'q' => $strKeyword === '' ? null : $strKeyword,
            'municipality' => isset($arrValid['municipality']) ? (int) $arrValid['municipality'] : null,
            'status' => $arrValid['status'] ?? null,
            'category' => isset($arrValid['category']) ? (int) $arrValid['category'] : null,
            'photos' => $arrValid['photos'] ?? null,
        ];
    }

    /**
     * Every listing matching the filters (the PTO sees the whole province).
     *
     * @param  array{q: ?string, municipality: ?int, status: ?string, category: ?int, photos: ?string}  $arrFilters
     */
    private function _filteredListings(array $arrFilters): Builder
    {
        return Listing::query()
            ->when($arrFilters['q'], fn (Builder $objQuery, string $strKeyword) => $objQuery->matchingDirectorySearch($strKeyword))
            ->when($arrFilters['municipality'], fn (Builder $objQuery, int $intMunicipalityId) => $objQuery->where('mun_id', $intMunicipalityId))
            ->when($arrFilters['status'], fn (Builder $objQuery, string $strStatus) => $objQuery->where('lst_status', $strStatus))
            ->when($arrFilters['category'], fn (Builder $objQuery, int $intCategoryId) => $objQuery->where('cat_id', $intCategoryId))
            ->when($arrFilters['photos'], fn (Builder $objQuery) => $objQuery->whereIn('lst_id', EstablishmentImage::query()->awaitingPtoDecision()->select('lst_id')));
    }

    /**
     * Map pins for every listing matching the same filters — all pages,
     * not only the one shown — loaded with their own small query. Tour
     * guides are list-only and listings without coordinates are counted,
     * not plotted. Mapbox order is [lng, lat]; the browser builds it from
     * these separate fields.
     *
     * @param  array{q: ?string, municipality: ?int, status: ?string, category: ?int}  $arrFilters
     * @return array{pins: Collection<int, array<string, mixed>>, unplotted: int}
     */
    private function _mapListings(array $arrFilters): array
    {
        $objMatching = $this->_filteredListings($arrFilters)
            ->with('categoryRecord')
            ->withRatingSummary()
            ->orderBy('lst_name')
            ->orderBy('lst_id')
            ->get(['lst_id', 'cat_id', 'lst_category', 'lst_type', 'lst_name', 'lst_municipality', 'lst_barangay', 'lst_status', 'lst_image', 'lst_lat', 'lst_lng']);

        $objPins = $objMatching
            ->filter(fn (Listing $objListing) => $objListing->lst_lat !== null && $objListing->lst_lng !== null && ! $objListing->isTourGuide())
            ->map(fn (Listing $objListing) => [
                'name' => $objListing->lst_name,
                'categoryLabel' => $objListing->categoryRecord?->cat_name,
                'isDestination' => $objListing->isDestinationOnly(),
                'municipality' => $objListing->lst_municipality,
                'barangay' => $objListing->lst_barangay,
                'status' => $objListing->lst_status,
                'image' => $objListing->lst_image ? asset('storage/itour-images/'.$objListing->lst_image) : null,
                'lat' => (float) $objListing->lst_lat,
                'lng' => (float) $objListing->lst_lng,
                'rating' => $objListing->publicRating(),
                'ratingCount' => $objListing->publicRatingCount(),
            ])
            ->values();

        return ['pins' => $objPins, 'unplotted' => $objMatching->count() - $objPins->count()];
    }

    /**
     * A new directory record starts as Draft (Objective 3, D3) — nothing
     * the PTO creates is published automatically. It goes live only through
     * the review workflow: a PTO-managed destination is moved to Pending
     * Review with submitForReview() and then approved (publish()); an
     * LGU-managed destination or an establishment is submitted by its LGU.
     * Every step is audit-logged.
     */
    public function store(Request $objRequest): RedirectResponse
    {
        $arrFields = $this->validatedListingFields($objRequest);
        $intMunicipalityId = $this->municipalityIdByName($arrFields['lst_municipality']);
        $strCategory = $this->legacyCategorySlug($arrFields['cat_id']);
        $objManagingLevel = $this->_validatedManagingLevel($objRequest, $strCategory);
        $objPto = $objRequest->user();

        try {
            $objListing = Listing::query()->make([
                ...$arrFields,
                'lst_slug' => Listing::uniqueSlug($arrFields['lst_name'], 'listing'),
                'lst_category' => $strCategory,
                'mun_id' => $intMunicipalityId,
                'lst_status' => 'DRAFT',
            ]);
            // Set by application logic only — never mass-assigned from the request.
            $objListing->lst_managing_level = $objManagingLevel;
            $objListing->lst_created_by = $objPto->usr_id;
            $objListing->lst_updated_by = $objPto->usr_id;
            $objListing->save();
        } catch (\Throwable $objException) {
            Log::error('Failed to create PTO directory listing.', ['exception' => $objException]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::created($objPto, $objListing->auditEntityType(), $objListing->lst_id, $intMunicipalityId, null, [
            'name' => $objListing->lst_name,
            'category' => $objListing->categoryRecord?->cat_name,
            'municipality' => $objListing->lst_municipality,
            'status' => 'DRAFT',
        ]);

        return back()->with('toast', "{$objListing->lst_name} was added as a Draft. It is not public until it passes review.");
    }

    public function update(Request $objRequest, Listing $listing): RedirectResponse
    {
        $arrFields = $this->validatedListingFields($objRequest);
        $intMunicipalityId = $this->municipalityIdByName($arrFields['lst_municipality']);
        $strCategory = $this->legacyCategorySlug($arrFields['cat_id']);
        $objManagingLevel = $this->_validatedManagingLevel($objRequest, $strCategory);
        $arrBefore = $listing->getOriginal();

        try {
            $listing->fill([
                ...$arrFields,
                'lst_category' => $strCategory,
                'mun_id' => $intMunicipalityId,
            ]);
            $listing->lst_managing_level = $objManagingLevel;
            $listing->lst_updated_by = $objRequest->user()->usr_id;
            $listing->save();
        } catch (\Throwable $objException) {
            Log::error('Failed to update PTO directory listing.', ['exception' => $objException, 'listing_id' => $listing->lst_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        // A4/A3: the PTO can edit LGU-owned records; every such edit is
        // audit-logged with the old and new values via OperationLogger.
        OperationLogger::updated($objRequest->user(), $listing->auditEntityType(), $listing->lst_id, $intMunicipalityId, $listing->lst_id, OperationLogger::diff($arrBefore, $listing));

        return back()->with('toast', 'Listing saved.');
    }

    /**
     * "Change Status", always with a reason written into the operation log:
     * suspend or archive a record, restore an archived destination to Draft,
     * or reinstate a suspended destination to Draft (Objective 3, D3). The
     * allowed targets depend on the record's current status
     * (Listing::statusChangeOptions()) — a destination is never set straight
     * back to Published here. Publishing is only ever
     * App\Services\ListingPublishWorkflow::publish(), gated by
     * App\Policies\ListingPolicy::publish() (P1 — only the PTO publishes).
     */
    public function updateStatus(Request $objRequest, Listing $listing, ListingPublishWorkflow $objWorkflow): RedirectResponse
    {
        abort_unless($objRequest->user()->can('archive', $listing), 403);

        $arrData = $objRequest->validate([
            'status' => ['required', 'string', Rule::in($listing->statusChangeOptions())],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'status.in' => 'That status change is not allowed from the listing\'s current status.',
        ]);

        // Read before the change: restoring an archived establishment also
        // turns its QR switch off (ListingPublishWorkflow::changeStatus()).
        $blnIsEstablishmentRestore = ! $listing->isDestinationOnly()
            && $listing->lst_status === 'Archived'
            && $arrData['status'] === 'DRAFT';

        try {
            $objWorkflow->changeStatus($objRequest->user(), $listing, $arrData['status'], $arrData['reason']);
        } catch (ValidationException $objException) {
            return back()->with('toast', $objException->validator->errors()->first())->with('toast_tone', 'danger');
        }

        $strToast = match (true) {
            $blnIsEstablishmentRestore => "{$listing->lst_name} is back in Draft and can go through review again. QR check-in stays off until its LGU or establishment account turns it back on.",
            $arrData['status'] === 'DRAFT' => "{$listing->lst_name} is back in Draft. It must be submitted and approved again before it is public.",
            default => "{$listing->lst_name} is now {$arrData['status']}.",
        };

        return back()->with('toast', $strToast);
    }

    /**
     * "Submit for review": Draft (or Returned for Correction) -> Pending
     * Review for a destination the PTO manages (Objective 3, D10) — the
     * same step an LGU takes for its own destinations
     * (Lgu\DirectoryController::submitToPto()). Never publishes; the PTO
     * then decides with "Approve & Publish" on the review screen.
     */
    public function submitForReview(Request $objRequest, Listing $listing, ListingPublishWorkflow $objWorkflow): RedirectResponse
    {
        abort_unless($objRequest->user()->can('submit', $listing), 403);

        try {
            $objWorkflow->submitToPto($objRequest->user(), $listing);
        } catch (ValidationException $objException) {
            return back()->with('toast', $objException->validator->errors()->first())->with('toast_tone', 'danger');
        }

        return back()->with('toast', "{$listing->lst_name} is now Pending Review. Approve & Publish it from the review screen when it is ready.");
    }

    /**
     * "Approve & Publish": FOR_PTO_REVIEW → PUBLISHED, or held changes to a
     * Published listing applied to the live listing, in one transaction.
     * P1: only the PTO may do this — see App\Policies\ListingPolicy::publish().
     */
    public function publish(Request $objRequest, Listing $listing, ListingPublishWorkflow $objWorkflow): RedirectResponse
    {
        abort_unless($objRequest->user()->can('publish', $listing), 403);

        $blnIsChangeRequest = $listing->hasPendingChanges();

        try {
            $objWorkflow->publish($objRequest->user(), $listing);
        } catch (ValidationException $objException) {
            return back()->with('toast', $objException->validator->errors()->first())->with('toast_tone', 'danger');
        }

        return back()->with('toast', $blnIsChangeRequest ? "The changes to {$listing->lst_name} are now live." : "{$listing->lst_name} is now live.");
    }

    /**
     * "Return for Correction" (remarks required): FOR_PTO_REVIEW →
     * FOR_CORRECTION, or held changes to a Published listing returned while
     * the published version stays live. Every LGU user in that
     * municipality is notified and sees the remarks.
     */
    public function returnToLgu(Request $objRequest, Listing $listing, ListingPublishWorkflow $objWorkflow): RedirectResponse
    {
        abort_unless($objRequest->user()->can('publish', $listing), 403);

        $arrData = $objRequest->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $objWorkflow->returnToLgu($objRequest->user(), $listing, $arrData['reason']);
        } catch (ValidationException $objException) {
            return back()->with('toast', $objException->validator->errors()->first())->with('toast_tone', 'danger');
        }

        return back()->with('toast', "{$listing->lst_name} was returned to the LGU for correction.");
    }

    /**
     * PUBLISHED → UNPUBLISHED, with a reason — pulls a live listing back
     * for revision (distinct from Suspend/Archive, see updateStatus()).
     */
    public function unpublish(Request $objRequest, Listing $listing, ListingPublishWorkflow $objWorkflow): RedirectResponse
    {
        abort_unless($objRequest->user()->can('publish', $listing), 403);

        $arrData = $objRequest->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $objWorkflow->unpublish($objRequest->user(), $listing, $arrData['reason']);
        } catch (ValidationException $objException) {
            return back()->with('toast', $objException->validator->errors()->first())->with('toast_tone', 'danger');
        }

        return back()->with('toast', "{$listing->lst_name} was unpublished.");
    }

    /**
     * Category/type-dependent validation: coordinates are never accepted
     * for a Tour Guide (so it can never collect a QR identifier either — see
     * Listing::isQrEnabled()), a note is required for the "Others" category,
     * and a license number is required for a Tour Guide.
     *
     * @return array<string, mixed>
     */
    private function validatedListingFields(Request $objRequest): array
    {
        $objCategory = Category::query()->find($objRequest->input('cat_id'));
        $blnIsGuide = Listing::isTourGuideType($objRequest->input('type'));
        $blnIsDestination = $objCategory?->isDestinationCategory() ?? false;

        // Summary comment: destination-only fields (Objective 3) are read
        // only for the Tourist Destinations category, under their own names
        // so the hidden establishment Type select can never collide with them.
        $arrDestinationRules = $blnIsDestination
            ? ['destination_type' => SaveAttractionRequest::destinationTypeRules(), ...SaveAttractionRequest::visitorFieldRules()]
            : [];

        // Summary comment: the establishment detail rules (including R13's
        // Category -> Type check) are shared with the LGU form; PTO adds the
        // unrestricted category and its municipality picker.
        $objSaved = $objRequest->route('listing');
        $objRequest->merge(['contact_phone' => ContactNumberFormat::normalizeAgainst($objRequest->input('contact_phone'), $objSaved instanceof Listing ? $objSaved->lst_contact_phone : null)]);

        $arrData = $objRequest->validate([
            ...SaveEstablishmentRequest::listingFieldRules($objCategory, $blnIsGuide),
            ...$arrDestinationRules,
            'cat_id' => ['required', 'integer', 'exists:tbl_categories,cat_id'],
            'municipality' => ['required', 'string', Rule::in(Municipality::query()->pluck('mun_name'))],
            // PTO form: these contact fields are required (a tour guide has no owner, email or hours fields).
            'description' => ['required', 'string'],
            'contact_office' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', new ContactNumber],
            'owner_name' => [$blnIsGuide ? 'nullable' : 'required', 'string', 'max:255'],
            'email' => [$blnIsGuide ? 'nullable' : 'required', 'email', 'max:255'],
            'opening_time' => [$blnIsGuide ? 'nullable' : 'required', 'date_format:H:i'],
            'closing_time' => [$blnIsGuide ? 'nullable' : 'required', 'date_format:H:i'],
        ]);

        // Opening and closing times are stored together in the existing lst_hours text column.
        $arrData['hours'] = (! empty($arrData['opening_time']) && ! empty($arrData['closing_time']))
            ? date('g:i A', strtotime($arrData['opening_time'])).' - '.date('g:i A', strtotime($arrData['closing_time']))
            : null;

        $arrDestinationFields = $blnIsDestination
            ? ['lst_visitor_information' => $arrData['visitor_information'] ?? null, 'lst_entrance_fee' => $arrData['entrance_fee'] ?? null]
            : [];

        // The written Visitor Guide: required for a destination, optional for an establishment, none for a tour guide.
        $arrGuideFields = $blnIsGuide ? [] : [
            'lst_how_to_get_there' => $arrData['how_to_get_there'] ?? null,
            'lst_what_to_bring' => $arrData['what_to_bring'] ?? null,
            'lst_safety_rules' => $arrData['safety_rules'] ?? null,
            'lst_best_time' => $arrData['best_time'] ?? null,
        ];

        return [
            ...$arrDestinationFields,
            ...$arrGuideFields,
            'lst_name' => $arrData['name'],
            'cat_id' => $arrData['cat_id'],
            'lst_type' => $blnIsDestination ? ($arrData['destination_type'] ?? null) : ($arrData['type'] ?? null),
            'lst_owner_name' => $arrData['owner_name'] ?? null,
            'lst_municipality' => $arrData['municipality'],
            'lst_barangay' => $arrData['barangay'] ?? null,
            'lst_lat' => $arrData['lat'] ?? null,
            'lst_lng' => $arrData['lng'] ?? null,
            'lst_description' => $arrData['description'] ?? null,
            'lst_contact_office' => $arrData['contact_office'] ?? null,
            'lst_contact_phone' => $arrData['contact_phone'] ?? null,
            'lst_email' => $arrData['email'] ?? null,
            'lst_website' => $arrData['website'] ?? null,
            'lst_hours' => $arrData['hours'] ?? null,
            'lst_license_number' => $arrData['license_number'] ?? null,
            'lst_category_note' => $arrData['category_note'] ?? null,
        ];
    }

    /**
     * The managing level chosen for a destination-only record (LGU or PTO,
     * D10). Left empty it stays null, which reads as LGU-managed — the same
     * as every destination created before managing levels existed. Always
     * null for an establishment, which has no managing level.
     */
    private function _validatedManagingLevel(Request $objRequest, string $strCategory): ?ManagingLevel
    {
        if ($strCategory !== 'destinations') {
            return null;
        }

        $arrData = $objRequest->validate([
            'managing_level' => ['nullable', Rule::enum(ManagingLevel::class)],
        ]);

        return isset($arrData['managing_level']) ? ManagingLevel::from($arrData['managing_level']) : null;
    }

    private function municipalityIdByName(string $strMunicipality): ?int
    {
        return Municipality::query()->where('mun_name', $strMunicipality)->value('mun_id');
    }

    /**
     * Keeps the legacy free-text `lst_category` column in sync with the new
     * `cat_id` relation (still read by App\Support\TourismCatalog and the
     * public Explore page until those callers move onto the relation).
     */
    private function legacyCategorySlug(int $intCategoryId): string
    {
        return Category::query()->find($intCategoryId)?->legacySlug() ?? 'others';
    }
}
