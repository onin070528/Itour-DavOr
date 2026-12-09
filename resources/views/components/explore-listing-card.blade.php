{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Listing card used by the Explore page — cover, type, DOT Accredited badge (when applicable),
    name, rating, location, a short description excerpt, and the Details / Directions / Call actions.
    The card is one link to the detail page; the actions sit above that link.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['listing', 'fallbackPhoto' => null])

{{-- $listing is ExploreShowcase::exploreEntry() output. $fallbackPhoto
     (url, credit) is the municipality's photo, shown when the listing has
     none. Directions opens the shared details modal on the Mapbox map
     (x-listing-details-modal, data-open-map) and shows only with a valid
     map location; Call shows only with a usable phone number. There is no
     booking action. --}}
@php
    $strActionBase = 'inline-flex items-center gap-1.5 rounded-sm border px-3 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-primary-700';
@endphp

<article class="group relative flex flex-col overflow-hidden rounded-md border border-sand-200 bg-sand-0 shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md">
    <div class="relative h-44 overflow-hidden bg-sand-200">
        <x-listing-photo :listing="$listing" :fallback-url="$fallbackPhoto['url'] ?? null" :fallback-credit="$fallbackPhoto['credit'] ?? null" class="transition-transform duration-300 group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100" />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-sand-900/55 via-transparent to-transparent"></div>
        {{-- Same label source as the category chips (TourismCatalog::exploreCategoryLabel()); a destination shows its type. --}}
        <span class="relative m-3 inline-block rounded-sm bg-sand-900/45 px-2.5 py-1 text-xs font-semibold text-sand-0">
            {{ $listing['categoryLabel'] }}
        </span>
    </div>

    <div class="flex flex-1 flex-col gap-2 p-5">
        {{-- Public trust badge from the existing accreditation field (Listing::isDotAccredited()). --}}
        @if ($listing['isDotAccredited'] ?? false)
            <x-dot-accredited-badge class="self-start" />
        @endif

        <div class="flex items-start justify-between gap-2">
            {{-- Stretched link: the ::after layer makes the entire card clickable. --}}
            <h3 class="font-display text-lg font-bold text-sand-900">
                <a href="{{ $listing['href'] }}" class="after:absolute after:inset-0 after:content-[''] focus-visible:outline-2 focus-visible:outline-primary-700">{{ $listing['name'] }}</a>
            </h3>
            <span class="mt-0.5 inline-flex shrink-0 items-center gap-1 text-sm font-semibold text-sand-800">
                <i class="ti ti-star text-accent-500" aria-hidden="true"></i>
                {{ $listing['rating'] !== null ? number_format($listing['rating'], 1) : 'New' }}
            </span>
        </div>

        <p class="flex items-center gap-1 text-xs font-medium text-sand-500">
            <i class="ti ti-map-pin" aria-hidden="true"></i>
            {{ $listing['barangay'] }}, {{ $listing['municipality'] }}
        </p>

        {{-- A short excerpt (App\Support\TextSummary); the full description is on the detail page. --}}
        @if ($listing['summary'] ?? '')
            <p class="line-clamp-3 text-sm leading-relaxed break-words text-sand-600">{{ $listing['summary'] }}</p>
        @endif

        {{-- Actions sit above the stretched link (relative z-10). --}}
        <div data-card-actions class="relative z-10 mt-auto flex flex-wrap items-center gap-2 border-t border-sand-100 pt-3">
            <a href="{{ $listing['href'] }}" class="{{ $strActionBase }} border-sand-300 text-sand-800 hover:border-primary-300 hover:text-primary-700" aria-label="Details of {{ $listing['name'] }}">
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                Details
            </a>
            @if ($listing['hasDirections'] ?? false)
                <button type="button" data-listing-details="{{ $listing['id'] }}" data-open-map class="{{ $strActionBase }} cursor-pointer border-primary-700 text-primary-700 hover:bg-primary-100" aria-label="Directions to {{ $listing['name'] }}">
                    <i class="ti ti-route" aria-hidden="true"></i>
                    Directions
                </button>
            @endif
            @if ($listing['telHref'] ?? null)
                <a href="{{ $listing['telHref'] }}" class="{{ $strActionBase }} border-sand-300 text-sand-800 hover:border-primary-300 hover:text-primary-700" aria-label="Call {{ $listing['name'] }}">
                    <i class="ti ti-phone" aria-hidden="true"></i>
                    Call
                </a>
            @endif
        </div>
    </div>
</article>
