<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders the public landing page — featured destinations,
 * establishments, and municipalities — and the Nearby page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Category;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\QrFeedback;
use App\Support\DirectionsLink;
use App\Support\TourismCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class LandingController extends Controller
{
    /**
     * The catalog fields the "View Details" modal shows
     * (resources/js/app.js initListingDetailsModal) — the only ones sent to
     * the browser for it. `id` is the public slug.
     *
     * @var array<int, string>
     */
    private const MODAL_FIELDS = [
        'id', 'name', 'category', 'municipality', 'barangay', 'lat', 'lng', 'description', 'rating', 'tags',
        'displayImageUrl', 'categoryIcon', 'contactOffice', 'contactPhone', 'hours', 'href', 'email', 'website',
    ];

    /**
     * Display the public iTOUR landing page.
     *
     * The Signature Experiences showcase (a curated mix of destinations and
     * establishments) comes from TourismCatalog, the single source of truth
     * shared with the /explore hub. Tourist feedback comes from the database
     * (see _touristFeedback()).
     *
     * `moreExperiences` holds every other Active listing, rendered hidden
     * and revealed in place by the showcase's "Explore all" toggle.
     * `listingDetails` feeds the shared "View Details" modal, keyed by
     * listing id so any card on the page can open it.
     */
    public function index(): View
    {
        $arrSignatureExperiences = TourismCatalog::signatureExperiences();
        $objActiveListings = collect(TourismCatalog::listings())->where('isPubliclyVisible', true);
        $arrSignatureIds = array_column($arrSignatureExperiences, 'id');

        return view('landing', [
            'signatureExperiences' => $arrSignatureExperiences,
            'moreExperiences' => $objActiveListings->whereNotIn('id', $arrSignatureIds)->values()->all(),
            'listingDetails' => $this->_listingDetails($objActiveListings),
            'featuredEstablishments' => TourismCatalog::featuredEstablishments(4),
            'municipalities' => TourismCatalog::municipalities(),
            'categoryCards' => $this->_categoryCards(),
            'announcements' => Announcement::query()->currentlyVisible()->limit(5)->get(),
            'touristFeedback' => $this->_touristFeedback(),
        ]);
    }

    /**
     * The "Find tourism services by category" cards: the same categories
     * and slugs as the Explore sidebar (TourismCatalog::exploreCategories()),
     * each with a short description and how many publicly visible listings
     * it holds. A failed count shows zero rather than breaking the page.
     *
     * @return array<int, array{slug: string, label: string, icon: string, description: string, count: int}>
     */
    private function _categoryCards(): array
    {
        $arrDescriptions = [
            'destinations' => 'Beaches, falls, mountains and heritage sites',
            'accommodation' => 'Accredited resorts, hotels and lodges',
            'restaurants' => 'Local dining and seafood places',
            'farm-agri-tourism' => 'Farms and agri-tourism experiences',
            'wellness-spa' => 'Spas, wellness and relaxation services',
            'tour-guides' => 'Registered local guides and tour operators',
            'transportation' => 'Accredited transport and tour transfers',
            'recreation-activities' => 'Adventure, sports and leisure activities',
            'mice-events' => 'Meeting, event and convention venues',
            'local-delicacies' => 'Local products, pasalubong and other services',
        ];

        try {
            $arrCounts = Listing::query()->publiclyVisible()->toBase()
                ->selectRaw('lst_category, COUNT(*) AS listing_count')
                ->groupBy('lst_category')
                ->pluck('listing_count', 'lst_category')
                ->all();
        } catch (Throwable $objError) {
            report($objError);
            $arrCounts = [];
        }

        // Summary comment: MICE & Events and Others are left off the landing page cards.
        $arrHiddenSlugs = ['mice-events', 'local-delicacies'];
        $arrCategories = array_values(array_filter(
            TourismCatalog::exploreCategories(),
            fn (array $arrCategory) => ! in_array($arrCategory['slug'], $arrHiddenSlugs, true),
        ));

        return array_map(fn (array $arrCategory) => $arrCategory + [
            'description' => $arrDescriptions[$arrCategory['slug']] ?? '',
            'count' => (int) ($arrCounts[$arrCategory['slug']] ?? 0),
        ], $arrCategories);
    }

    /**
     * Recent tourist feedback for the landing page, merged from both
     * feedback tables: QR-form feedback and analyzed analytics feedback.
     * Each item carries its star rating for the card (analytics feedback
     * has none). Only feedback about publicly
     * visible listings is used, and only the comment, rating, listing name
     * and visit month are returned — never the tourist's name, email, or
     * any internal field. A failure returns an empty list so the landing
     * page keeps working.
     *
     * @return array<int, array{text: string, rating: ?int, listing: string, visited: ?string, at: int}>
     */
    private function _touristFeedback(): array
    {
        $intLimit = 12;
        $intTextLength = 220;

        try {
            $arrQrFeedback = QrFeedback::query()
                ->with('listing:lst_id,lst_name')
                ->whereHas('listing', fn ($objQuery) => $objQuery->publiclyVisible())
                ->whereNotNull('fbk_rating')
                ->whereNotNull('fbk_text')
                ->where('fbk_text', '!=', '')
                ->latest('fbk_created_at')
                ->limit($intLimit)
                ->get()
                ->map(fn (QrFeedback $objFeedback) => [
                    'text' => Str::limit(trim($objFeedback->fbk_text), $intTextLength),
                    'rating' => $objFeedback->fbk_rating,
                    'listing' => $objFeedback->listing->lst_name,
                    'visited' => $objFeedback->fbk_visit_date?->format('F Y'),
                    'at' => $objFeedback->fbk_created_at->getTimestamp(),
                ]);

            $arrAnalyticsFeedback = Feedback::query()
                ->with('listing:lst_id,lst_name')
                ->analyzed()
                ->whereHas('listing', fn ($objQuery) => $objQuery->publiclyVisible())
                ->latest('fbk_created_at')
                ->limit($intLimit)
                ->get()
                ->map(fn (Feedback $objFeedback) => [
                    'text' => Str::limit(trim($objFeedback->fbk_translated_text ?: $objFeedback->fbk_original_text), $intTextLength),
                    'rating' => null,
                    'listing' => $objFeedback->listing->lst_name,
                    'visited' => $objFeedback->fbk_visit_date?->format('F Y'),
                    'at' => $objFeedback->fbk_created_at->getTimestamp(),
                ]);

            return $arrQrFeedback->concat($arrAnalyticsFeedback)
                ->filter(fn (array $arrItem) => $arrItem['text'] !== '')
                ->sortByDesc('at')
                ->take($intLimit)
                ->values()
                ->all();
        } catch (Throwable $objError) {
            report($objError);

            return [];
        }
    }

    /**
     * Display the public Nearby page: a map and list of the province's public
     * places, narrowed by the server's Find Near Me search once the visitor
     * picks a location. The page only carries public fields — the same ones
     * the landing page's "View Details" modal already used.
     */
    public function nearby(): View
    {
        $objActiveListings = collect(TourismCatalog::listings())->where('isPubliclyVisible', true);

        return view('nearby', [
            'nearbyPlaces' => $this->nearbyPlaces($objActiveListings),
            'listingDetails' => $this->_listingDetails($objActiveListings),
            'categories' => Category::query()->active()->get()
                ->map(fn (Category $objCategory) => [
                    'slug' => $objCategory->legacySlug(),
                    'label' => $objCategory->isDestinationCategory() ? 'Destinations' : $objCategory->cat_name,
                    'icon' => TourismCatalog::categoryIcon($objCategory->legacySlug()),
                ])
                ->all(),
        ]);
    }

    /**
     * The public modal fields of each listing, keyed by listing id.
     * "Get directions" links are built here (destination coordinates only,
     * App\Support\DirectionsLink). Public modal fields only (Objective 3,
     * Phase 7): no workflow status, visibility flag, or stored file name
     * reaches the page's JSON.
     *
     * @param  Collection<int, array<string, mixed>>  $objActiveListings
     * @return array<string, array<string, mixed>>
     */
    private function _listingDetails(Collection $objActiveListings): array
    {
        return $objActiveListings
            ->map(fn (array $arrListing) => [
                ...array_intersect_key($arrListing, array_flip(self::MODAL_FIELDS)),
                'categoryLabel' => TourismCatalog::categoryLabel($arrListing['category']),
                'directionsUrl' => DirectionsLink::toDestination($arrListing['lat'], $arrListing['lng']),
            ])
            ->keyBy('id')
            ->all();
    }

    /**
     * Active listings that have coordinates, in the shape the Nearby page's
     * Mapbox map and list are built from. `directionsUrl` is the server-built
     * destination-only link; `hours` is the stored value or null.
     *
     * @param  Collection<int, array<string, mixed>>  $objActiveListings
     * @return array<int, array<string, mixed>>
     */
    private function nearbyPlaces(Collection $objActiveListings): array
    {
        return $objActiveListings
            ->filter(fn ($arrListing) => $arrListing['lat'] !== null && $arrListing['lng'] !== null)
            ->map(fn ($arrListing) => [
                'slug' => $arrListing['id'],
                'name' => $arrListing['name'],
                'kind' => $arrListing['category'] === 'destinations' ? 'destination' : 'establishment',
                'category' => $arrListing['category'],
                'categoryLabel' => $arrListing['destinationType'] ?: TourismCatalog::categoryLabel($arrListing['category']),
                'municipality' => $arrListing['municipality'],
                'barangay' => $arrListing['barangay'],
                'lat' => (float) $arrListing['lat'],
                'lng' => (float) $arrListing['lng'],
                'hours' => $arrListing['hours'],
                'href' => $arrListing['href'],
                'directionsUrl' => DirectionsLink::toDestination($arrListing['lat'], $arrListing['lng']),
            ])
            ->values()
            ->all();
    }
}
