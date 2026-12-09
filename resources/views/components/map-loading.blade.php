{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The "Loading map…" placeholder shown inside a map frame while Mapbox loads. The map
    script hides it once the map has loaded, or when the "Map can't be displayed" message replaces it.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<div data-map-loading {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 z-10 flex items-center justify-center']) }} role="status">
    <p class="flex items-center gap-2 rounded-md bg-sand-0/90 px-3 py-2 text-xs font-semibold text-sand-700 shadow-sm">
        <i class="ti ti-loader-2 animate-spin text-base text-primary-700" aria-hidden="true"></i>
        Loading map…
    </p>
</div>
