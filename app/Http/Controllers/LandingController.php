<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders the public landing page — things to do, categories,
 * and municipalities — and the Nearby page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Category;
use App\Models\Listing;
use App\Models\SiteSetting;
use App\Services\ThingsToDoShowcase;
use App\Support\ProvinceMap;
use App\Support\TourismCatalog;
use Illuminate\Support\Collection;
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
     * The "Things to do" section comes from ThingsToDoShowcase (cached for
     * ten minutes). Whether water activities are suspended is checked on
     * every request, since an advisory can start or end without a save.
     */
    public function index(): View
    {
        return view('landing', [
            'thingsToDo' => ThingsToDoShowcase::forLanding(),
            'waterActivitiesSuspended' => Announcement::isWaterActivitySuspended(),
            'municipalities' => TourismCatalog::municipalities(),
            'categoryCards' => $this->_categoryCards(),
            'announcements' => Announcement::query()->currentlyVisible()->where('ann_type', '!=', Announcement::TYPE_ADVISORY)->limit(5)->get(),
            'about' => SiteSetting::valuesOf(SiteSetting::ABOUT_KEYS),
            'provinceMap' => ProvinceMap::forPage(),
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
     * Display the public Nearby page: a map and list of the province's public
     * places, narrowed by the server's Find Near Me search once the visitor
     * picks a location. The page only carries public fields — the same ones
     * the landing page's "View Details" modal already used.
     */
    public function nearby(): View
    {
        // Public listings only, filtered in the database (not every row loaded and dropped here).
        $objActiveListings = collect(TourismCatalog::publicListings());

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
     * Public modal fields only (Objective 3,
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
            ])
            ->keyBy('id')
            ->all();
    }

    /**
     * Active listings that have coordinates, in the shape the Nearby page's
     * Mapbox map and list are built from. `hours` is the stored value or null.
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
                'rating' => $arrListing['rating'],
                'ratingCount' => $arrListing['ratingCount'],
            ])
            ->values()
            ->all();
    }
}
