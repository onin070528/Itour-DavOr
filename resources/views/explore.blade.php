{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public Explore page — a header strip with the search and filters; on the unfiltered first
    page, the municipality tiles, upcoming events, curated rows, and travel tips (ExploreShowcase); and
    the unified Tourism Directory, searched, filtered, and paginated on the server (ExploreController),
    with category chips and a Grid, Table, or Map view.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    // Explore URLs keep the current filters; the default view and empty values stay out of the query string.
    $fnExploreUrl = fn (array $arrChanges = []) => route('explore', array_filter(
        [...$filters, ...$arrChanges],
        fn ($mixValue, $strKey) => $mixValue !== '' && $mixValue !== null && ! ($strKey === 'view' && $mixValue === 'grid'),
        ARRAY_FILTER_USE_BOTH,
    ));
    $blnHasFilters = $hasFilters;
    $strActiveCategoryLabel = $filters['category'] !== '' ? \App\Support\TourismCatalog::exploreCategoryLabel($filters['category']) : null;
    $strChipBase = 'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors';
@endphp

<x-layouts.public title="Explore" description="Search tourist destinations, accommodation, food, and other tourism services across Davao Oriental." :canonical="route('explore')">
    <div id="explore-root">
        <x-explore.header-strip :filters="$filters" :municipalities="$municipalities" :destination-types="$destinationTypes" :total="$listings->total()" />

        @if ($filters['municipality'] !== '')
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <x-explore.fare-notice :municipality="$filters['municipality']" />
            </div>
        @endif

        <div class="mx-auto max-w-7xl px-4 pb-10 sm:px-6 lg:px-8">
            {{-- Sections around the directory: unfiltered first page only (ExploreController::index()). --}}
            @if ($showsShowcase)
                @if ($municipalityTiles)
                    <x-explore.municipality-tiles :tiles="$municipalityTiles" />
                @endif

                @if ($upcomingEvents->isNotEmpty())
                    <x-explore.upcoming-events :events="$upcomingEvents" />
                @endif

                @if ($curatedRows !== [])
                    <section id="explore-curated" aria-labelledby="explore-curated-title" class="mt-10">
                        <h2 id="explore-curated-title" class="font-display text-xl font-bold text-sand-900">Places worth a visit</h2>
                        @foreach ($curatedRows as $arrRow)
                            <x-explore.curated-row :row="$arrRow" :photos="$municipalityPhotos" />
                        @endforeach
                    </section>
                @endif

                @if ($travelTips->isNotEmpty())
                    <x-explore.travel-tips :tips="$travelTips" />
                @endif
            @endif

            {{-- All listings: the existing directory. Tiles, rows, and "See all" links land here (#all-listings). --}}
            <section id="all-listings" aria-labelledby="all-listings-title" class="mt-10 scroll-mt-[72px] lg:scroll-mt-[98px]">
                <h2 id="all-listings-title" class="font-display text-xl font-bold text-sand-900">All listings</h2>

                {{-- Category chips (same slugs and data-* hooks as before), with published counts under the
                     current search and filters. A chip with no listings is shown but disabled. --}}
                <nav id="explore-category-chips" class="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Categories">
                    @php
                        $blnAllActive = $filters['category'] === '';
                    @endphp
                    <a href="{{ $fnExploreUrl(['category' => '', 'type' => '']) }}#all-listings" data-category-all aria-current="{{ $blnAllActive ? 'true' : 'false' }}"
                        @class([$strChipBase, 'hover:border-primary-300', 'border-primary-300 bg-primary-100 text-primary-700' => $blnAllActive, 'border-sand-300 bg-sand-0 text-sand-700' => ! $blnAllActive])>
                        <i class="ti ti-apps" aria-hidden="true"></i>
                        All listings
                        @if ($categoryCounts !== null)
                            <span class="rounded-full bg-sand-0/70 px-1.5 text-[11px] font-bold" aria-label="{{ $categoryCounts['all'] }} listings">{{ $categoryCounts['all'] }}</span>
                        @endif
                    </a>
                    @foreach ($categories as $category)
                        @php
                            $blnActive = $filters['category'] === $category['slug'];
                            $intCount = $categoryCounts[$category['slug']] ?? null;
                            $blnDisabled = $intCount === 0 && ! $blnActive;
                        @endphp
                        @if ($blnDisabled)
                            <span data-category-chip="{{ $category['slug'] }}" aria-current="false" aria-disabled="true" title="No listings yet"
                                class="{{ $strChipBase }} cursor-not-allowed border-sand-200 bg-sand-50 text-sand-400">
                                <i class="ti {{ $category['icon'] }}" aria-hidden="true"></i>
                                {{ $category['label'] }}
                                <span class="rounded-full px-1.5 text-[11px] font-bold" aria-label="0 listings">0</span>
                            </span>
                        @else
                            <a href="{{ $fnExploreUrl(['category' => $category['slug'], 'type' => $category['slug'] === 'destinations' ? $filters['type'] : '']) }}#all-listings" data-category-chip="{{ $category['slug'] }}" aria-current="{{ $blnActive ? 'true' : 'false' }}"
                                @class([$strChipBase, 'hover:border-primary-300', 'border-primary-300 bg-primary-100 text-primary-700' => $blnActive, 'border-sand-300 bg-sand-0 text-sand-700' => ! $blnActive])>
                                <i class="ti {{ $category['icon'] }}" aria-hidden="true"></i>
                                {{ $category['label'] }}
                                @if ($intCount !== null)
                                    <span class="rounded-full bg-sand-100 px-1.5 text-[11px] font-bold" aria-label="{{ $intCount }} listings">{{ $intCount }}</span>
                                @endif
                            </a>
                        @endif
                    @endforeach
                </nav>

                {{-- Active activity filter (from a landing "Things to do" tile): a removable chip. --}}
                @if ($activity)
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-sand-600">Activity:</span>
                        <a href="{{ $fnExploreUrl(['activity' => '', 'page' => '']) }}" data-activity-chip="{{ $activity->act_slug }}"
                            aria-label="Remove the activity filter: {{ $activity->act_name }}"
                            class="{{ $strChipBase }} border-primary-300 bg-primary-100 text-primary-700">
                            <i class="ti ti-compass" aria-hidden="true"></i>
                            {{ $activity->act_name }}
                            <i class="ti ti-x" aria-hidden="true"></i>
                        </a>
                    </div>
                @endif

                {{-- Water-based activity during an active water advisory (Announcement::activeWaterAdvisory()). --}}
                @if ($waterAdvisory)
                    <div role="note" data-activity-advisory class="mt-4 flex items-start gap-2 rounded-md border border-warning/40 bg-warning-bg px-4 py-3 text-sm text-warning-strong">
                        <i class="ti ti-alert-triangle mt-0.5 shrink-0" aria-hidden="true"></i>
                        <p><span class="font-semibold">Advisory:</span> {{ $waterAdvisory->bannerText() }}</p>
                    </div>
                @endif

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    @if ($blnHasFilters)
                        <a href="{{ route('explore', $filters['view'] !== 'grid' ? ['view' => $filters['view']] : []) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
                            <i class="ti ti-x" aria-hidden="true"></i>
                            Clear search and filters
                        </a>
                    @else
                        <span></span>
                    @endif

                    {{-- View switcher --}}
                    <nav class="flex shrink-0 items-center gap-1 rounded-sm border border-sand-300 bg-sand-50 p-1" aria-label="Change view">
                        @foreach (['grid' => ['ti-layout-grid', 'Grid'], 'table' => ['ti-table', 'Table'], 'map' => ['ti-map-2', 'Map']] as $strView => [$strIcon, $strLabel])
                            <a href="{{ $fnExploreUrl(['view' => $strView, 'page' => $listings->currentPage() > 1 ? $listings->currentPage() : '']) }}" data-view-option="{{ $strView }}" aria-current="{{ $filters['view'] === $strView ? 'true' : 'false' }}" title="{{ $strLabel }} view"
                                @class(['inline-flex items-center gap-1.5 rounded-sm px-3 py-2 text-sm font-semibold', 'bg-sand-0 text-primary-700 shadow-sm' => $filters['view'] === $strView, 'text-sand-600' => $filters['view'] !== $strView])>
                                <i class="ti {{ $strIcon }}" aria-hidden="true"></i>
                                <span class="hidden sm:inline">{{ $strLabel }}</span>
                            </a>
                        @endforeach
                    </nav>
                </div>

                {{-- Results --}}
                <div class="mt-4">
                    @if ($listings->isEmpty())
                        <div id="explore-empty" class="flex flex-col items-center justify-center rounded-md border border-sand-200 bg-sand-0 px-6 py-16 text-center">
                            <i class="ti ti-map-search mb-3 text-3xl text-sand-400" aria-hidden="true"></i>
                            @if ($filters['q'] !== '')
                                <p class="font-display text-base font-bold text-sand-900">No listings match “{{ $filters['q'] }}”</p>
                                <p class="mt-1 text-sm text-sand-600">Check the spelling, try a shorter word, or search by municipality or category.</p>
                            @elseif ($blnHasFilters)
                                <p class="font-display text-base font-bold text-sand-900">No listings match the selected filters</p>
                                <p class="mt-1 text-sm text-sand-600">{{ $strActiveCategoryLabel ? "Nothing in {$strActiveCategoryLabel} yet" : 'Nothing here yet' }}{{ $filters['municipality'] !== '' ? " for {$filters['municipality']}" : '' }}. Try a different category, municipality, or destination type.</p>
                            @else
                                <p class="font-display text-base font-bold text-sand-900">No listings are published yet</p>
                                <p class="mt-1 text-sm text-sand-600">Check back soon — the tourism offices are adding destinations and services.</p>
                            @endif
                            @if ($blnHasFilters)
                                <a href="{{ route('explore') }}" id="explore-reset" class="mt-4 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2 text-sm font-semibold text-sand-800 hover:border-primary-300">
                                    Browse the full directory
                                </a>
                            @endif
                        </div>
                    @elseif ($filters['view'] === 'table')
                        <div id="explore-table" class="overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
                            <table class="w-full min-w-[820px] border-collapse text-sm">
                                <thead>
                                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                                        <th class="px-4 py-3">Name</th>
                                        <th class="px-4 py-3">Category</th>
                                        <th class="px-4 py-3">Location</th>
                                        <th class="px-4 py-3">Contact</th>
                                        <th class="px-4 py-3">Hours</th>
                                        <th class="px-4 py-3">Rating</th>
                                        <th class="px-4 py-3"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-sand-100">
                                    @foreach ($entries as $entry)
                                        <tr class="hover:bg-sand-50">
                                            <td class="flex items-center gap-3 px-4 py-3">
                                                <span class="relative h-11 w-11 shrink-0 overflow-hidden rounded-sm bg-sand-200"><x-listing-photo :listing="$entry" sizes="44px" class="h-full w-full object-cover" /></span>
                                                <span class="flex flex-col items-start gap-1">
                                                    <span class="font-semibold text-sand-900">{{ $entry['name'] }}</span>
                                                    @if ($entry['isDotAccredited'])
                                                        <x-dot-accredited-badge />
                                                    @endif
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 text-sand-700">{{ $entry['categoryLabel'] }}</td>
                                            <td class="px-4 py-3 text-sand-700">{{ $entry['barangay'] }}, {{ $entry['municipality'] }}</td>
                                            <td class="px-4 py-3 text-sand-700">{{ $entry['contactOffice'] }}<br><span class="text-xs text-sand-500">{{ $entry['contactPhone'] }}</span></td>
                                            <td class="px-4 py-3 text-sand-700">{{ $entry['hours'] }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap text-sand-700"><i class="ti ti-star text-accent-500" aria-hidden="true"></i> {{ $entry['rating'] !== null ? number_format($entry['rating'], 1) : 'New' }}</td>
                                            <td class="px-4 py-3 text-right"><a href="{{ $entry['href'] }}" class="inline-flex items-center rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300 hover:text-primary-700">View</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif ($filters['view'] === 'map')
                        @php($arrMappedSlugs = array_column($mapPlaces, 'slug'))
                        <div id="explore-map">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <p id="explore-map-caption" class="text-xs text-sand-500">Pins mark the listings on this page — select one for details.</p>
                                <x-map-legend :items="['destination' => 'Destination', 'establishment' => 'Tourism service']" />
                            </div>
                            <div data-map-frame class="relative h-[420px] overflow-hidden rounded-md border border-sand-200 bg-gradient-to-b from-primary-100 to-sand-100 sm:h-[520px]">
                                {{-- The wrapper owns the absolute positioning: mapbox-gl.css sets
                                     .mapboxgl-map { position: relative } unlayered, which beats
                                     Tailwind v4's layered utilities. --}}
                                <div class="absolute inset-0">
                                    <div
                                        id="explore-map-canvas"
                                        role="region"
                                        aria-label="Map of the listings on this page"
                                        data-mapbox-token="{{ \App\Support\MapboxToken::browserToken() }}"
                                        data-mapbox-center-lat="6.9214"
                                        data-mapbox-center-lng="126.2686"
                                        class="relative h-full w-full"
                                    ></div>
                                </div>
                                <x-map-loading />
                                <x-map-fallback hint="Use the list below, or switch to the Grid or Table view." />
                            </div>

                            {{-- The same listings as a plain list, so the map is never the only way to reach one. --}}
                            <ol class="mt-4 divide-y divide-sand-100 rounded-md border border-sand-200 bg-sand-0 shadow-sm" aria-label="Listings on this page">
                                @foreach ($entries as $entry)
                                    <li data-map-item="{{ $entry['id'] }}" class="flex items-center justify-between gap-3 px-4 py-2.5 transition-colors">
                                        <div class="min-w-0">
                                            <a href="{{ $entry['href'] }}" class="font-semibold text-sand-900 hover:text-primary-700">{{ $entry['name'] }}</a>
                                            <p class="text-xs text-sand-500">{{ $entry['categoryLabel'] }} · {{ $entry['municipality'] }}</p>
                                        </div>
                                        @if (in_array($entry['id'], $arrMappedSlugs, true))
                                            <button type="button" data-map-focus="{{ $entry['id'] }}" class="inline-flex shrink-0 items-center gap-1 rounded-sm border border-sand-300 px-2.5 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300 hover:text-primary-700">
                                                <i class="ti ti-map-pin" aria-hidden="true"></i>
                                                Show on map
                                            </button>
                                        @else
                                            <span class="shrink-0 text-xs text-sand-400">No map location yet</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        <script type="application/json" id="explore-data">@json(['places' => $mapPlaces, 'total' => count($entries), 'municipalities' => $municipalities])</script>
                        <x-municipality-fare-data />
                    @else
                        <div id="explore-grid" class="grid grid-cols-1 gap-6 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($entries as $entry)
                                <x-explore-listing-card :listing="$entry" :fallback-photo="$municipalityPhotos[$entry['municipality']] ?? null" />
                            @endforeach
                        </div>
                    @endif
                </div>

                <x-public-pagination :paginator="$listings" />
            </section>
        </div>

        {{-- Shared details modal (Mapbox map, no Google Maps). Grid cards no longer open it: each card links to its detail page. --}}
        @if ($listingDetails !== [])
            <x-listing-details-modal :listings="$listingDetails" />
        @endif
    </div>
</x-layouts.public>
