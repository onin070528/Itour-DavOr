{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public page of one published festival or event — the full poster or photo (contained,
    not cropped), dates, venue, description, contact, and a Mapbox pin only when the venue has coordinates.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $strImageUrl = $event->imageUrl();
    $arrCredit = $event->photoCredit();
    $strMunicipalityName = $event->municipality?->mun_name;
    $strMetaDescription = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $event->evt_description)), 155);
@endphp

<x-layouts.public :title="$event->evt_title" :description="$strMetaDescription" :canonical="route('events.show', $event->evt_slug)">
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-700 hover:text-primary-900">
            <i class="ti ti-arrow-left" aria-hidden="true"></i>
            All festivals &amp; events
        </a>

        {{-- The whole poster or photo, never cropped (portrait posters are common). --}}
        @if ($strImageUrl)
            <figure class="relative mt-4 flex justify-center overflow-hidden rounded-md bg-sand-100">
                <img src="{{ $strImageUrl }}" alt="{{ $event->evt_title }}" class="max-h-[36rem] w-auto max-w-full object-contain">
                @if ($arrCredit)
                    <x-photo-credit-badge :credit="$arrCredit" class="absolute right-2 bottom-2" />
                @endif
            </figure>
        @endif

        <div class="mt-6">
            @if ($hasEnded)
                <p id="event-ended" class="mb-3 inline-flex items-center gap-1.5 rounded-sm bg-sand-100 px-2.5 py-1 text-xs font-semibold text-sand-700">
                    <i class="ti ti-calendar-x" aria-hidden="true"></i>
                    This event has ended.
                </p>
            @elseif ($isOngoing)
                <p class="mb-3 inline-flex items-center gap-1.5 rounded-sm bg-success-bg px-2.5 py-1 text-xs font-semibold text-success">
                    <i class="ti ti-confetti" aria-hidden="true"></i>
                    Happening now
                </p>
            @endif

            <h1 class="font-display text-2xl font-bold break-words text-sand-900 sm:text-3xl">{{ $event->evt_title }}</h1>
        </div>

        <dl class="mt-5 grid grid-cols-1 gap-4 border-t border-sand-200 pt-5 text-sm sm:grid-cols-2">
            <div class="flex items-start gap-2.5">
                <i class="ti ti-calendar-event mt-0.5 text-primary-700" aria-hidden="true"></i>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold tracking-wide text-sand-500 uppercase">When</dt>
                    <dd class="text-sand-800">{{ $event->dateRangeLabel() }}</dd>
                </div>
            </div>
            <div class="flex items-start gap-2.5">
                <i class="ti ti-map-pin mt-0.5 text-primary-700" aria-hidden="true"></i>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Where</dt>
                    <dd class="break-words text-sand-800">{{ $event->evt_venue }}{{ $strMunicipalityName ? ', '.$strMunicipalityName : '' }}</dd>
                </div>
            </div>
            @if (filled($event->evt_contact_info))
                <div class="flex items-start gap-2.5">
                    <i class="ti ti-phone mt-0.5 text-primary-700" aria-hidden="true"></i>
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Contact</dt>
                        <dd class="break-words text-sand-800">{{ $event->evt_contact_info }}</dd>
                    </div>
                </div>
            @endif
        </dl>

        {{-- Plain text with line breaks kept; Blade escapes it. --}}
        <div class="mt-6 max-w-3xl text-sm leading-relaxed break-words whitespace-pre-line text-sand-700">{{ $event->evt_description }}</div>

        {{-- Venue map: only when the venue has stored coordinates (never a fabricated point). --}}
        @if ($mapData)
            <section id="location" class="mt-8 border-t border-sand-200 pt-6">
                <h2 class="font-display text-lg font-bold text-sand-900">Venue</h2>
                <div data-map-frame class="relative mt-3 h-72 overflow-hidden rounded-md border border-sand-200 bg-gradient-to-b from-primary-100 to-sand-100 sm:h-96">
                    {{-- The wrapper owns the absolute positioning (mapbox-gl.css sets .mapboxgl-map { position: relative }). --}}
                    <div class="absolute inset-0">
                        <div
                            id="event-map"
                            role="region"
                            aria-label="Map of the venue of {{ $event->evt_title }}"
                            data-mapbox-token="{{ \App\Support\MapboxToken::browserToken() }}"
                            class="relative h-full w-full"
                        ></div>
                    </div>
                    <x-map-loading />
                    <x-map-fallback hint="The venue and dates above still apply." />
                </div>
                <script type="application/json" id="event-map-data">@json($mapData)</script>
            </section>
        @endif
    </div>
</x-layouts.public>
