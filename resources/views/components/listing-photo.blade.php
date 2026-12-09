{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Listing photo with an optional fallback photo, then a category placeholder, when no image exists.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['listing', 'sizes' => '(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw', 'fallbackUrl' => null, 'fallbackCredit' => null])

{{-- Shared cover-photo slot for every public card (Explore, landing preview
     cards, Signature Experiences): the cover photo when one exists,
     otherwise a neutral category icon (7E — never a stock/DOT placeholder
     photo). $listing is the TourismCatalog::listings() array shape.
     An uploaded cover also offers its 400px copy (srcset): the browser
     picks it only where it stays sharp; $sizes is the photo's display width.
     $fallbackUrl (optional, default null — Home passes none) is shown when
     the listing has no photo: the Explore page passes a photo of the
     listing's municipality, with its credit ($fallbackCredit). --}}
@if ($listing['displayImageUrl'])
    @php
        $strThumbnailUrl = $listing['displayThumbnailUrl'] ?? null;
    @endphp
    <img
        src="{{ $listing['displayImageUrl'] }}"
        @if ($strThumbnailUrl)
            srcset="{{ $strThumbnailUrl }} 400w, {{ $listing['displayImageUrl'] }} 1920w"
            sizes="{{ $sizes }}"
        @endif
        alt="{{ $listing['name'] }}"
        loading="lazy"
        {{ $attributes->merge(['class' => 'absolute inset-0 h-full w-full object-cover']) }}
    >
@elseif ($fallbackUrl)
    <img
        src="{{ $fallbackUrl }}"
        alt="A place in {{ $listing['municipality'] }} (no photo of {{ $listing['name'] }} yet)"
        loading="lazy"
        data-photo-fallback
        {{ $attributes->merge(['class' => 'absolute inset-0 h-full w-full object-cover']) }}
    >
    {{-- A borrowed photo is always labelled as such (bottom-left, clear of
         the card's top-left category badge); its credit sits top-right. --}}
    <span data-representative-photo class="absolute bottom-2 left-2 z-10 max-w-[calc(100%-1rem)] truncate rounded-sm bg-sand-900/80 px-2 py-0.5 text-[11px] font-semibold text-sand-0">
        Representative photo · {{ $listing['municipality'] }}
    </span>
    @if ($fallbackCredit)
        <x-photo-credit-badge :credit="$fallbackCredit" :linked="false" class="absolute top-2 right-2" />
    @endif
@else
    <div {{ $attributes->merge(['class' => 'absolute inset-0 flex items-center justify-center bg-sand-200']) }}>
        <i class="ti {{ $listing['categoryIcon'] }} text-4xl text-sand-400" aria-hidden="true"></i>
    </div>
@endif
