<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the Explore page sections around the directory — the
 * municipality tiles, upcoming events, curated rows, travel tips, and the
 * category chip counts — from published records only, in a fixed number
 * of queries. A section whose query fails is hidden and the error logged.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Models\Listing;
use App\Models\TourismEvent;
use App\Models\TravelTip;
use App\Support\ContactNumber;
use App\Support\PhotoCredit;
use App\Support\TourismCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Every public listing the sections need comes from ONE query of the
 * publicly visible listings (with their published photos), loaded once
 * per request: the tiles, municipality photos, and curated rows are all
 * worked out from it in memory, so their cost never grows with the
 * number of listings shown. Nothing here is cached.
 */
class ExploreShowcase
{
    /** The destination type that gets its own "Must-see waterfalls" row. */
    private const WATERFALL_TYPE = 'Waterfall';

    /** The fewest digits a phone number must have to get a Call link. */
    private const MIN_PHONE_DIGITS = 7;

    /** The most digits one phone number may have (with a country code). */
    private const MAX_PHONE_DIGITS = 13;

    /** @var Collection<int, Listing>|null */
    private ?Collection $colPool = null;

    private bool $blnPoolFailed = false;

    /** @var array<string, array{url: string, thumbnailUrl: string, credit: ?array}>|null */
    private ?array $arrPhotos = null;

    /**
     * One listing in the Explore card shape: the shared catalog entry
     * (TourismCatalog::catalogEntry()) plus the Explore-only card fields —
     * the chip-matching label, whether Directions can open (a valid map
     * location), and a tel: target for Call (null without a usable phone).
     *
     * @return array<string, mixed>
     */
    public function exploreEntry(Listing $objListing): array
    {
        $arrEntry = TourismCatalog::catalogEntry($objListing);

        return [
            ...$arrEntry,
            'categoryLabel' => $arrEntry['destinationType'] ?: TourismCatalog::exploreCategoryLabel($objListing->lst_category),
            'hasDirections' => $objListing->hasValidCoordinates(),
            'telHref' => $this->_telHref($objListing->lst_contact_phone),
        ];
    }

    /**
     * The "View Details" modal fields of the given Explore entries, keyed
     * by slug (TourismCatalog::PUBLIC_MODAL_FIELDS only). A listing without
     * a valid map location gets no coordinates, so the modal offers no map.
     *
     * @param  array<int, array<string, mixed>>  $arrEntries
     * @return array<string, array<string, mixed>>
     */
    public function listingDetails(array $arrEntries): array
    {
        $arrDetails = [];

        foreach ($arrEntries as $arrEntry) {
            $arrModal = array_intersect_key($arrEntry, array_flip(TourismCatalog::PUBLIC_MODAL_FIELDS));

            if (! $arrEntry['hasDirections']) {
                $arrModal['lat'] = null;
                $arrModal['lng'] = null;
            }

            $arrDetails[$arrEntry['id']] = [...$arrModal, 'categoryLabel' => $arrEntry['categoryLabel']];
        } // end foreach entry

        return $arrDetails;
    }

    /**
     * The 11 municipality tiles, in TourismCatalog::municipalities() order:
     * name, published listing count, a photo (the first published listing
     * of that municipality that has one) with its credit, and the link that
     * applies the existing municipality filter. Null when the listings
     * could not be read (the section is then hidden).
     *
     * @return array<int, array{name: string, count: int, photoUrl: ?string, photoCredit: ?array, url: string}>|null
     */
    public function municipalityTiles(): ?array
    {
        $colPool = $this->_pool();

        if ($colPool === null) {
            return null;
        }

        $arrCounts = $colPool->countBy('lst_municipality')->all();
        $arrPhotos = $this->municipalityPhotos();
        $arrTiles = [];

        foreach (TourismCatalog::municipalities() as $arrMunicipality) {
            $strName = $arrMunicipality['name'];
            $arrTiles[] = [
                'name' => $strName,
                'count' => (int) ($arrCounts[$strName] ?? 0),
                'photoUrl' => $arrPhotos[$strName]['thumbnailUrl'] ?? null,
                'photoCredit' => $arrPhotos[$strName]['credit'] ?? null,
                'url' => route('explore', ['municipality' => $strName]).'#all-listings',
            ];
        } // end foreach municipality

        return $arrTiles;
    }

    /**
     * Each municipality's photo, by municipality name: the cover photo of
     * its first published listing (lowest lst_id) that has one, as a full
     * and a small URL with the photo's credit. Used by the tiles and as the
     * card fallback for a listing without its own photo.
     *
     * @return array<string, array{url: string, thumbnailUrl: string, credit: ?array}>
     */
    public function municipalityPhotos(): array
    {
        if ($this->arrPhotos !== null) {
            return $this->arrPhotos;
        }

        $colPool = $this->_pool() ?? new Collection;
        $arrPhotos = [];

        foreach ($colPool as $objListing) {
            $strMunicipality = (string) $objListing->lst_municipality;
            $blnHasPhoto = isset($arrPhotos[$strMunicipality]);

            if ($blnHasPhoto) {
                continue;
            }

            $strUrl = $objListing->publicCoverImageUrl();

            if ($strUrl !== null) {
                $arrPhotos[$strMunicipality] = [
                    'url' => $strUrl,
                    'thumbnailUrl' => $objListing->publicCoverThumbnailUrl() ?? $strUrl,
                    'credit' => PhotoCredit::forListingCover($objListing),
                ];
            }
        } // end foreach pool listing

        $this->arrPhotos = $arrPhotos;

        return $arrPhotos;
    }

    /**
     * The curated rows, existing data only: "Top-rated places" (by rating),
     * then one row each for destinations ("Must-see waterfalls" instead
     * when there are enough Waterfall destinations), accommodation, and
     * food. Each holds up to the configured row size; a row with fewer than
     * the configured minimum is left out. "See all" applies the matching
     * existing filter (none for Top-rated, which has no filter).
     *
     * @return array<int, array{key: string, title: string, icon: string, seeAllUrl: ?string, entries: array<int, array<string, mixed>>}>
     */
    public function curatedRows(): array
    {
        $colPool = $this->_pool();

        if ($colPool === null) {
            return [];
        }

        $colDestinations = $colPool->where('lst_category', 'destinations');
        $colWaterfalls = $colDestinations->where('lst_type', self::WATERFALL_TYPE);
        $blnHasWaterfallRow = $colWaterfalls->count() >= $this->_rowMinimum();

        $arrDefinitions = [
            ['top-rated', 'Top-rated places', 'ti-star', null, $colPool->filter(fn (Listing $objListing) => $objListing->publicRating() !== null)],
            $blnHasWaterfallRow
                ? ['waterfalls', 'Must-see waterfalls', 'ti-droplet', ['type' => self::WATERFALL_TYPE], $colWaterfalls]
                : ['destinations', 'Must-see destinations', 'ti-map-pin', ['category' => 'destinations'], $colDestinations],
            ['accommodation', 'Places to stay', 'ti-bed', ['category' => 'accommodation'], $colPool->where('lst_category', 'accommodation')],
            ['food', 'Local food to try', 'ti-tools-kitchen-2', ['category' => 'restaurants'], $colPool->where('lst_category', 'restaurants')],
        ];

        $arrRows = [];

        foreach ($arrDefinitions as [$strKey, $strTitle, $strIcon, $arrFilter, $colListings]) {
            if ($colListings->count() < $this->_rowMinimum()) {
                continue;
            }

            $arrRows[] = [
                'key' => $strKey,
                'title' => $strTitle,
                'icon' => $strIcon,
                'seeAllUrl' => $arrFilter !== null ? route('explore', $arrFilter).'#all-listings' : null,
                'entries' => $this->_rankByRating($colListings)
                    ->take((int) config('tourism_directory.explore.row_size'))
                    ->map(fn (Listing $objListing) => $this->exploreEntry($objListing))
                    ->values()
                    ->all(),
            ];
        } // end foreach row definition

        return $arrRows;
    }

    /**
     * Up to the configured number of upcoming or ongoing published events
     * (TourismEvent::scopeUpcoming()), soonest first. Empty — and the
     * section hidden — when there are none or the query fails.
     *
     * @return Collection<int, TourismEvent>
     */
    public function upcomingEvents(): Collection
    {
        try {
            return TourismEvent::query()
                ->upcoming()
                ->with('municipality')
                ->limit((int) config('tourism_directory.explore.events_limit'))
                ->get();
        } catch (Throwable $errQuery) {
            report($errQuery);

            return new Collection;
        }
    }

    /**
     * Published travel tips in their sort order. Empty — and the section
     * hidden — when there are none or the query fails.
     *
     * @return Collection<int, TravelTip>
     */
    public function travelTips(): Collection
    {
        try {
            return TravelTip::query()->publishedInOrder()->get();
        } catch (Throwable $errQuery) {
            report($errQuery);

            return new Collection;
        }
    }

    /**
     * Published listing counts per Explore chip, under the current search
     * and filters except the category itself: $objFiltered is the
     * directory query without its category and destination-type filters.
     * The Tourist Destinations chip keeps the destination-type filter,
     * because its link keeps it. "all" is the All listings chip. Null when
     * the counts could not be read (the chips then show no counts).
     *
     * @return array<string, int>|null
     */
    public function categoryCounts(Builder $objFiltered, string $strDestinationType): ?array
    {
        try {
            $arrBySlug = (clone $objFiltered)
                ->toBase()
                ->select('lst_category')
                ->selectRaw('COUNT(*) AS aggregate')
                ->groupBy('lst_category')
                ->pluck('aggregate', 'lst_category')
                ->map(fn ($mixCount) => (int) $mixCount)
                ->all();

            if ($strDestinationType !== '') {
                $arrBySlug['destinations'] = (clone $objFiltered)->where('lst_category', 'destinations')->where('lst_type', $strDestinationType)->count();
            }
        } catch (Throwable $errQuery) {
            report($errQuery);

            return null;
        }

        $arrCounts = ['all' => array_sum($arrBySlug)];

        foreach (TourismCatalog::exploreCategories() as $arrCategory) {
            $intCount = 0;

            foreach (TourismCatalog::exploreCategorySlugs($arrCategory['slug']) as $strSlug) {
                $intCount += $arrBySlug[$strSlug] ?? 0;
            } // end foreach matched slug

            $arrCounts[$arrCategory['slug']] = $intCount;
        } // end foreach chip

        return $arrCounts;
    }

    /**
     * The publicly visible listings with their published photos, read once
     * per request (two queries), oldest first. Null when the read failed;
     * the failure is logged once.
     *
     * @return Collection<int, Listing>|null
     */
    private function _pool(): ?Collection
    {
        if ($this->colPool !== null || $this->blnPoolFailed) {
            return $this->colPool;
        }

        try {
            $this->colPool = Listing::query()
                ->publiclyVisible()
                ->with(['establishmentImages' => fn ($objQuery) => $objQuery->where('img_status', 'PUBLISHED')])
                ->withRatingSummary()
                ->orderBy('lst_id')
                ->get();
        } catch (Throwable $errQuery) {
            report($errQuery);
            $this->blnPoolFailed = true;
        }

        return $this->colPool;
    }

    /**
     * Highest rating first (unrated last), then by name.
     *
     * @param  Collection<int, Listing>  $colListings
     * @return Collection<int, Listing>
     */
    private function _rankByRating(Collection $colListings): Collection
    {
        return $colListings->sort(function (Listing $objFirst, Listing $objSecond) {
            // The same rating the cards show (Listing::publicRating()).
            $fltFirst = $objFirst->publicRating() ?? -1.0;
            $fltSecond = $objSecond->publicRating() ?? -1.0;

            if ($fltFirst !== $fltSecond) {
                return $fltSecond <=> $fltFirst;
            }

            return strcasecmp((string) $objFirst->lst_name, (string) $objSecond->lst_name);
        });
    }

    /** The fewest listings a curated row needs before it is shown. */
    private function _rowMinimum(): int
    {
        return (int) config('tourism_directory.explore.row_min_listings');
    }

    /**
     * A tel: target for the first phone number in a contact field, or null
     * when there is no usable number. Only digits (and a leading +) are kept.
     */
    private function _telHref(?string $strPhone): ?string
    {
        $strFirst = trim((string) preg_split('/[,;\/]|\bor\b/i', (string) $strPhone)[0]);
        $strDigits = ContactNumber::digits($strFirst);
        $intLength = strlen($strDigits);
        $blnIsUsable = $intLength >= self::MIN_PHONE_DIGITS && $intLength <= self::MAX_PHONE_DIGITS;

        if (! $blnIsUsable) {
            return null;
        }

        return 'tel:'.(str_starts_with($strFirst, '+') ? '+' : '').$strDigits;
    }
}
