{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: One Explore page curated row (e.g. "Top-rated places", "Places to stay") — a horizontally
    scrollable row of compact listing cards with a "See all" link that applies the matching filter.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['row', 'photos' => []])

{{-- $row is one ExploreShowcase::curatedRows() item; $photos the
     municipality photos used when a listing has no photo of its own. --}}
<section aria-labelledby="explore-row-{{ $row['key'] }}" data-curated-row="{{ $row['key'] }}" class="mt-8">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <h3 id="explore-row-{{ $row['key'] }}" class="flex items-center gap-2 font-display text-lg font-bold text-sand-900">
            <i class="ti {{ $row['icon'] }} text-primary-700" aria-hidden="true"></i>
            {{ $row['title'] }}
        </h3>
        @if ($row['seeAllUrl'])
            <a href="{{ $row['seeAllUrl'] }}" class="inline-flex items-center gap-1 text-sm font-semibold text-primary-700 hover:text-primary-900">
                See all <span class="sr-only">{{ $row['title'] }}</span>
                <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        @endif
    </div>

    <ul class="-mx-4 mt-3 flex snap-x gap-4 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0">
        @foreach ($row['entries'] as $arrEntry)
            @php
                $arrFallback = $photos[$arrEntry['municipality']] ?? null;
            @endphp
            <li class="w-60 shrink-0 snap-start sm:w-64">
                <article class="group relative flex h-full flex-col overflow-hidden rounded-md border border-sand-200 bg-sand-0 shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md">
                    <div class="relative h-36 overflow-hidden bg-sand-200">
                        <x-listing-photo :listing="$arrEntry" sizes="256px" :fallback-url="$arrFallback['url'] ?? null" :fallback-credit="$arrFallback['credit'] ?? null" class="transition-transform duration-300 group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100" />
                        <span class="absolute top-2 left-2 rounded-sm bg-sand-900/55 px-2 py-0.5 text-[11px] font-semibold text-sand-0">{{ $arrEntry['categoryLabel'] }}</span>
                    </div>
                    <div class="flex flex-1 flex-col gap-1 p-4">
                        <div class="flex items-start justify-between gap-2">
                            <h4 class="font-display text-base leading-snug font-bold break-words text-sand-900">
                                <a href="{{ $arrEntry['href'] }}" class="after:absolute after:inset-0 after:content-[''] focus-visible:outline-2 focus-visible:outline-primary-700">{{ $arrEntry['name'] }}</a>
                            </h4>
                            <span class="mt-0.5 inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-sand-800">
                                <i class="ti ti-star text-accent-500" aria-hidden="true"></i>
                                {{ $arrEntry['rating'] !== null ? number_format($arrEntry['rating'], 1) : 'New' }}
                            </span>
                        </div>
                        <p class="flex items-center gap-1 text-xs font-medium text-sand-500">
                            <i class="ti ti-map-pin" aria-hidden="true"></i>
                            {{ $arrEntry['municipality'] }}
                        </p>
                    </div>
                </article>
            </li>
        @endforeach
    </ul>
</section>
