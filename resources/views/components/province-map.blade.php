{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Static map of Davao Oriental's 11 municipalities for the About section.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{-- $map comes from App\Support\ProvinceMap::forPage(). Official boundaries
     (PSA and NAMRIA via OCHA/HDX); no external request: the SVG is inline.
     Text sizes are in map units: the map is 1000 units tall and drawn
     520px tall on phones, 640px from sm up, so 22 and 18 units stay ≥ 11px.
     It sits directly on the page: no frame, no sea, no neighbouring land. --}}
@props(['map'])

<figure class="mx-auto flex w-fit max-w-full flex-col items-center" data-province-map>
    <svg
        viewBox="0 0 {{ $map['width'] }} {{ $map['height'] }}"
        role="img"
        aria-label="Map of Davao Oriental's 11 municipalities"
        class="h-[520px] w-auto max-w-full sm:h-[640px]"
        style="aspect-ratio: {{ $map['width'] }} / {{ $map['height'] }}"
    >
        {{-- The province alone on the page background: no neighbouring land and no sea fill. --}}
        @if ($map['ocean'])
            <text
                x="{{ $map['ocean']['x'] }}"
                y="{{ $map['ocean']['y'] }}"
                text-anchor="middle"
                class="pointer-events-none fill-sand-400 text-[22px] tracking-[0.2em] uppercase italic sm:text-[18px]"
                aria-hidden="true"
                data-map-ocean
            >
                @foreach (explode(' ', $map['ocean']['text']) as $intWord => $strWord)
                    <tspan x="{{ $map['ocean']['x'] }}" dy="{{ $intWord === 0 ? 0 : '1.3em' }}">{{ $strWord }}</tspan>
                @endforeach
            </text>
        @endif

        @foreach ($map['municipalities'] as $arrMunicipality)
            <a href="{{ $arrMunicipality['href'] }}" class="group focus:outline-none" data-mun-name="{{ $arrMunicipality['name'] }}" data-mun-id="{{ $arrMunicipality['id'] }}" aria-label="Explore {{ $arrMunicipality['name'] }}">
                <title>{{ $arrMunicipality['name'] }}</title>
                <path
                    d="{{ $arrMunicipality['d'] }}"
                    data-mun-id="{{ $arrMunicipality['id'] }}"
                    class="fill-primary-300 stroke-primary-700 transition-colors group-hover:fill-primary-500 group-focus-visible:fill-primary-500 group-focus-visible:stroke-accent-500 group-focus-visible:[stroke-width:3px]"
                    stroke-width="1"
                    vector-effect="non-scaling-stroke"
                />
            </a>
        @endforeach

        {{-- Municipality names: hidden on phones, where they would overlap (tooltips stay). --}}
        <g class="pointer-events-none hidden sm:inline" aria-hidden="true">
            @foreach ($map['municipalities'] as $arrMunicipality)
                @if ($arrMunicipality['isOutside'])
                    <line x1="{{ $arrMunicipality['labelX'] + 4 }}" y1="{{ $arrMunicipality['labelY'] }}" x2="{{ $arrMunicipality['anchorX'] }}" y2="{{ $arrMunicipality['anchorY'] }}" class="stroke-primary-700" stroke-width="1" vector-effect="non-scaling-stroke" />
                @endif
                <text
                    x="{{ $arrMunicipality['labelX'] }}"
                    y="{{ $arrMunicipality['labelY'] }}"
                    text-anchor="{{ $arrMunicipality['isOutside'] ? 'end' : 'middle' }}"
                    dominant-baseline="middle"
                    paint-order="stroke"
                    stroke-width="4"
                    stroke-linejoin="round"
                    @class(['fill-primary-900 stroke-sand-0 text-[18px]', 'font-bold' => $arrMunicipality['isCapital'], 'font-medium' => ! $arrMunicipality['isCapital']])
                    data-map-label
                >{{ $arrMunicipality['name'] }}</text>
            @endforeach
        </g>

        {{-- Landmark pins: decorative, real coordinates. --}}
        <g class="pointer-events-none" aria-hidden="true">
            @foreach ($map['landmarks'] as $arrLandmark)
                @if ($arrLandmark['hasLeader'])
                    <line x1="{{ $arrLandmark['isLabelLeft'] ? $arrLandmark['labelX'] + 4 : $arrLandmark['labelX'] - 4 }}" y1="{{ $arrLandmark['y'] }}" x2="{{ $arrLandmark['isLabelLeft'] ? $arrLandmark['x'] - 9 : $arrLandmark['x'] + 9 }}" y2="{{ $arrLandmark['y'] }}" class="stroke-accent-700" stroke-width="1" vector-effect="non-scaling-stroke" />
                @endif
                <circle cx="{{ $arrLandmark['x'] }}" cy="{{ $arrLandmark['y'] }}" r="8" class="fill-accent-500 stroke-sand-0" stroke-width="2" vector-effect="non-scaling-stroke" data-map-pin />
                <text
                    x="{{ $arrLandmark['labelX'] }}"
                    y="{{ $arrLandmark['y'] }}"
                    text-anchor="{{ $arrLandmark['isLabelLeft'] ? 'end' : 'start' }}"
                    dominant-baseline="middle"
                    paint-order="stroke"
                    stroke-width="4"
                    stroke-linejoin="round"
                    class="fill-sand-900 stroke-sand-0 text-[22px] font-semibold sm:text-[18px]"
                    data-map-pin-label
                >{{ $arrLandmark['name'] }}</text>
            @endforeach
        </g>
    </svg>

    <figcaption class="mt-3 flex w-0 min-w-full flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-sand-700">
        <span>Tap a municipality to explore</span>
        <a href="{{ route('nearby') }}" class="inline-flex items-center gap-1 font-semibold text-primary-700 transition-colors hover:text-primary-900">
            Open full map
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </a>
    </figcaption>

    <ul class="sr-only" aria-label="Municipalities of Davao Oriental">
        @foreach ($map['municipalities'] as $arrMunicipality)
            <li><a href="{{ $arrMunicipality['href'] }}">Explore {{ $arrMunicipality['name'] }}</a></li>
        @endforeach
    </ul>
    <x-municipality-fare-data />
</figure>
