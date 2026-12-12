{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Mapbox map of the destinations and establishments a management account can see,
    with the Satellite, Streets and 3D views (resources/js/scope_map.js).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['mapData', 'label'])

<div class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-display text-base font-bold text-sand-900">{{ $label }}</h2>
        <div class="flex items-center gap-3 text-xs text-sand-600">
            <span class="inline-flex items-center gap-1"><i class="ti ti-map-pin-filled text-primary-700" aria-hidden="true"></i> Destination</span>
            <span class="inline-flex items-center gap-1"><i class="ti ti-map-pin-filled text-accent-500" aria-hidden="true"></i> Establishment</span>
        </div>
    </div>

    <div class="relative mt-3 h-[600px] overflow-hidden rounded-md border border-sand-200 bg-sand-100">
        {{-- The wrapper owns the absolute positioning: mapbox-gl.css sets
             .mapboxgl-map { position: relative } unlayered, which beats Tailwind's layered utilities. --}}
        <div class="absolute inset-0">
            <div
                id="scope-map"
                class="h-full w-full"
                role="region"
                aria-label="{{ $label }}"
                data-mapbox-token="{{ \App\Support\MapboxToken::browserToken() }}"
                data-center-lat="7.0"
                data-center-lng="126.3"
                data-boundaries-url="{{ asset('data/davao_oriental_municipalities.geojson') }}"
            ></div>
        </div>
        <p id="scope-map-status" class="absolute inset-x-0 bottom-0 z-10 bg-sand-0/90 px-4 py-2 text-xs text-sand-600" hidden></p>
        <script type="application/json" id="scope-map-data">@json($mapData)</script>
    </div>
    <p id="scope-map-count" class="mt-2 text-xs text-sand-500">
        <i class="ti ti-map-pin text-primary-700" aria-hidden="true"></i>
        {{ number_format(count($mapData['pins'])) }} {{ \Illuminate\Support\Str::plural('pin', count($mapData['pins'])) }} with a saved map location, including records not yet published.
    </p>
</div>
