{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Explore page "Browse by municipality" — a scrollable row of the 11 municipality tiles with
    published listing counts. A tile applies the existing municipality filter and jumps to All listings.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['tiles'])

{{-- $tiles is ExploreShowcase::municipalityTiles(). The photo is the first
     published listing photo of that municipality, with its credit; with no
     photo the tile shows a branded placeholder (never a stock photo). A
     municipality with no published listing is a dimmed "Coming soon" tile
     and not a link. --}}
<section id="explore-municipalities" aria-labelledby="explore-municipalities-title" class="mt-10">
    <h2 id="explore-municipalities-title" class="font-display text-xl font-bold text-sand-900">Browse by municipality</h2>
    <p class="mt-1 text-sm text-sand-600">Published listings in each of the province's 11 municipalities.</p>

    <ul class="-mx-4 mt-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0" aria-label="Municipalities">
        @foreach ($tiles as $arrTile)
            @php
                $blnHasListings = $arrTile['count'] > 0;
                $strTileBase = 'relative flex h-36 w-40 shrink-0 snap-start flex-col justify-end overflow-hidden rounded-md border border-sand-200 shadow-sm sm:w-44';
            @endphp
            <li class="shrink-0" data-municipality-tile="{{ $arrTile['name'] }}">
                @if ($blnHasListings)
                    <a href="{{ $arrTile['url'] }}" class="group {{ $strTileBase }} transition-shadow hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-700">
                @else
                    <div aria-disabled="true" class="{{ $strTileBase }} opacity-60">
                @endif
                    @if ($arrTile['photoUrl'])
                        <img src="{{ $arrTile['photoUrl'] }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition-transform duration-300 group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100">
                    @else
                        {{-- Branded placeholder: the iTOUR colours and a map icon. --}}
                        <div class="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-primary-700 to-primary-900">
                            <i class="ti ti-map-2 text-5xl text-sand-0/25" aria-hidden="true"></i>
                        </div>
                    @endif
                    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-sand-900/85 via-sand-900/30 to-transparent"></div>
                    @if ($arrTile['photoUrl'] && $arrTile['photoCredit'])
                        <x-photo-credit-badge :credit="$arrTile['photoCredit']" :linked="false" class="absolute top-2 right-2" />
                    @endif
                    <span class="relative px-3 font-display text-sm leading-tight font-bold text-sand-0">{{ $arrTile['name'] }}</span>
                    <span class="relative px-3 pt-0.5 pb-2.5 text-xs font-medium text-sand-0/90">
                        @if ($blnHasListings)
                            {{ $arrTile['count'] }} {{ \Illuminate\Support\Str::plural('listing', $arrTile['count']) }}
                        @else
                            Coming soon
                        @endif
                    </span>
                @if ($blnHasListings)
                    </a>
                @else
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
</section>
