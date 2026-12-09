{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Listing photo with a category placeholder when no image exists.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['listing', 'sizes' => '(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw'])

{{-- Shared cover-photo slot for every public card (Explore, landing preview
     cards, Signature Experiences): the cover photo when one exists,
     otherwise a neutral category icon (7E — never a stock/DOT placeholder
     photo). $listing is the TourismCatalog::listings() array shape.
     An uploaded cover also offers its 400px copy (srcset): the browser
     picks it only where it stays sharp; $sizes is the photo's display width. --}}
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
@else
    <div {{ $attributes->merge(['class' => 'absolute inset-0 flex items-center justify-center bg-sand-200']) }}>
        <i class="ti {{ $listing['categoryIcon'] }} text-4xl text-sand-400" aria-hidden="true"></i>
    </div>
@endif
