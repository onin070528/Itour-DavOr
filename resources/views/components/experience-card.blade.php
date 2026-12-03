{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public signature-experience card.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['listing'])

{{-- Used by the landing page's "Signature Experiences" showcase — one card
     style for both destinations and establishments, since both are rows of
     the same listing shape (see App\Support\TourismCatalog::listings()). --}}
<article {{ $attributes->merge(['class' => 'group flex flex-col overflow-hidden rounded-md border border-sand-200 bg-sand-0 shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md']) }}>
    <div class="relative flex h-44 items-end overflow-hidden bg-sand-200">
        <x-listing-photo :listing="$listing" />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-sand-900/55 via-transparent to-transparent"></div>
        <span class="relative m-3 inline-flex items-center gap-1 rounded-sm bg-sand-900/45 px-2.5 py-1 text-xs font-semibold tracking-wide text-sand-0 uppercase">
            <i class="ti ti-map-pin text-[11px]" aria-hidden="true"></i>
            {{ $listing['municipality'] }}
        </span>

        @if ($photoCredit = $listing['photoCredit'] ?? null)
            @php($strTag = $photoCredit['url'] ? 'a' : 'span')
            <{{ $strTag }}
                @if ($photoCredit['url']) href="{{ $photoCredit['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="Photo credit: {{ $photoCredit['credit'] }}, opens in a new tab" @endif
                title="Photo: {{ $photoCredit['credit'] }}"
                class="absolute right-2 bottom-2 z-10 rounded bg-black/60 px-1.5 py-0.5 text-[11px] font-medium text-white/90 hover:bg-black/75"
            >Photo: {{ $photoCredit['short'] }}</{{ $strTag }}>
        @endif
    </div>

    <div class="flex flex-1 flex-col gap-2 p-5">
        <div class="flex items-start justify-between gap-2">
            <h3 class="font-display text-lg font-bold text-sand-900">{{ $listing['name'] }}</h3>
            <span class="mt-0.5 inline-flex shrink-0 items-center gap-1 text-sm font-semibold text-sand-800">
                <i class="ti ti-star text-accent-500" aria-hidden="true"></i>
                {{ $listing['rating'] !== null ? number_format($listing['rating'], 1) : 'New' }}
            </span>
        </div>

        <p class="line-clamp-2 text-sm leading-relaxed text-sand-600">{{ $listing['description'] }}</p>

        <div class="mt-1 flex flex-wrap gap-1.5">
            @foreach ($listing['tags'] as $tag)
                <span class="rounded-sm bg-sand-100 px-2 py-1 text-xs font-medium text-sand-700">{{ $tag }}</span>
            @endforeach
        </div>

        <button type="button" data-listing-details="{{ $listing['id'] }}" class="mt-auto inline-flex cursor-pointer items-center gap-1.5 self-start pt-2 text-sm font-semibold text-primary-700 transition-colors group-hover:text-primary-900">
            View Details
            <i class="ti ti-arrow-right transition-transform group-hover:translate-x-0.5" aria-hidden="true"></i>
        </button>
    </div>
</article>
