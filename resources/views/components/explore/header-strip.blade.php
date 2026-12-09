{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Explore page header strip — a short photo band with the title and verified-listing count,
    the existing search and filter form, a visible "Near me" button, and the existing Find Near Me panel.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['filters', 'municipalities', 'destinationTypes', 'total'])

{{-- The search form is the same plain GET form as before (the server does
     every filter); only its place changed. Its action ends in
     #all-listings so the results are in view after a search. "Near me"
     opens the existing Find Near Me panel (x-find-near-me, privacy notice
     first); the location is asked for only when the visitor taps
     "Allow Location" there. The band photo is an existing site photo. --}}
<section aria-labelledby="explore-title" data-explore-header>
    <div class="relative h-48 overflow-hidden bg-primary-900 sm:h-52 lg:h-56">
        {{-- Phones get an existing 1280px photo (about a third of the
             1920px band image's bytes); tablets and desktops keep slide4. --}}
        <picture>
            <source media="(max-width: 767px)" srcset="{{ asset('storage/itour-images/pujada-bay.jpg') }}">
            <img
                src="{{ asset('storage/itour-images/slide4-1920.webp') }}"
                alt=""
                fetchpriority="high"
                class="absolute inset-0 h-full w-full object-cover object-bottom md:object-center"
            >
        </picture>
        <div class="absolute inset-0 bg-gradient-to-t from-sand-900/90 via-sand-900/65 to-sand-900/40 max-md:to-sand-900/55"></div>
        <div class="relative mx-auto flex h-full max-w-7xl flex-col justify-end px-4 pb-14 sm:px-6 sm:pb-16 lg:px-8">
            <h1 id="explore-title" class="text-2xl text-sand-0 sm:text-3xl">Explore Davao Oriental</h1>
            <p id="explore-count" class="mt-1.5 flex items-start gap-1.5 text-sm text-sand-0/90" aria-live="polite">
                <i class="ti ti-shield-check mt-0.5 shrink-0" aria-hidden="true"></i>
                <span>{{ $total }} verified {{ \Illuminate\Support\Str::plural('listing', $total) }} from the Provincial Tourism Office and the 11 municipal tourism offices.</span>
            </p>
        </div>
    </div>

    <div class="relative mx-auto -mt-10 max-w-7xl px-4 sm:px-6 lg:px-8">
        {{-- Filter bar: a plain GET form — the server does every filter. --}}
        <form method="GET" action="{{ route('explore') }}#all-listings" class="flex flex-col gap-3 rounded-md border border-sand-200 bg-sand-0 p-4 shadow-md lg:flex-row lg:items-center" role="search">
            @if ($filters['category'] !== '')
                <input type="hidden" name="category" value="{{ $filters['category'] }}">
            @endif
            @if ($filters['view'] !== 'grid')
                <input type="hidden" name="view" value="{{ $filters['view'] }}">
            @endif
            @if ($filters['activity'] !== '')
                <input type="hidden" name="activity" value="{{ $filters['activity'] }}">
            @endif

            <div class="flex flex-1 items-center gap-2 rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 focus-within:border-primary-500 focus-within:ring-2 focus-within:ring-primary-300">
                <i class="ti ti-search text-sand-500" aria-hidden="true"></i>
                <label for="explore-search" class="sr-only">Search destinations, resorts, food...</label>
                <input id="explore-search" name="q" type="search" maxlength="100" value="{{ $filters['q'] }}" placeholder="Search destinations, resorts, food..."
                    class="w-full border-0 bg-transparent text-sm text-sand-900 placeholder:text-sand-500 focus:outline-none">
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:flex lg:items-center">
                <div class="flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 focus-within:border-primary-500 focus-within:ring-2 focus-within:ring-primary-300 lg:w-52">
                    <i class="ti ti-map-pin text-sand-500" aria-hidden="true"></i>
                    <label for="explore-municipality" class="sr-only">Municipality</label>
                    <select id="explore-municipality" name="municipality" class="w-full border-0 bg-transparent text-sm text-sand-900 focus:outline-none">
                        <option value="">All municipalities</option>
                        @foreach ($municipalities as $municipality)
                            <option value="{{ $municipality['name'] }}" @selected($filters['municipality'] === $municipality['name'])>{{ $municipality['name'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 focus-within:border-primary-500 focus-within:ring-2 focus-within:ring-primary-300 lg:w-48">
                    <i class="ti ti-mountain text-sand-500" aria-hidden="true"></i>
                    <label for="explore-type" class="sr-only">Destination type</label>
                    <select id="explore-type" name="type" class="w-full border-0 bg-transparent text-sm text-sand-900 focus:outline-none">
                        <option value="">All destination types</option>
                        @foreach ($destinationTypes as $strDestinationType)
                            <option value="{{ $strDestinationType }}" @selected($filters['type'] === $strDestinationType)>{{ $strDestinationType }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="inline-flex flex-1 shrink-0 items-center justify-center gap-1.5 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900 lg:flex-none">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    Search
                </button>
                {{-- Opens the Find Near Me panel below (resources/js/app.js initExploreNearMe()); a plain anchor without JavaScript. --}}
                <a href="#explore-near-me" data-explore-near-me aria-controls="explore-near-me"
                    class="inline-flex flex-1 shrink-0 items-center justify-center gap-1.5 rounded-sm border border-primary-700 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-primary-700 hover:bg-primary-100 lg:flex-none">
                    <i class="ti ti-current-location" aria-hidden="true"></i>
                    Near me
                </a>
            </div>
        </form>

        {{-- Find Near Me (same component as the landing page) — separate from the keyword search above. --}}
        <details id="explore-near-me" class="group mt-3 scroll-mt-[80px] rounded-md border border-sand-200 bg-sand-0 shadow-sm lg:scroll-mt-[106px]">
            <summary class="flex cursor-pointer items-center gap-2 px-4 py-3 text-sm font-semibold text-sand-800 hover:text-primary-700">
                <i class="ti ti-current-location text-primary-700" aria-hidden="true"></i>
                Find places near me
                <i class="ti ti-chevron-down ml-auto transition-transform group-open:rotate-180" aria-hidden="true"></i>
            </summary>
            <x-find-near-me class="m-3 mt-0 border-0 shadow-none" heading-level="h2" />
        </details>
    </div>
</section>
