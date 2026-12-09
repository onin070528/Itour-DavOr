{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public event details modal for the Explore "Upcoming festivals and events" section and
    the /events list. Each event card stays a link to /events/{slug}; a plain click opens this modal
    instead (resources/js/event_details_modal.js). Follows the x-listing-details-modal pattern.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['events' => []])

{{-- $events: the published App\Models\TourismEvent records shown as cards
     on this page. Only published events are embedded (isPubliclyVisible()),
     and only their public fields (TourismEvent::publicDetails()). @json
     escapes <, >, &, and quotes, so the payload cannot end the <script>
     element; the script fills the fields with textContent only.
     m-auto is required: Tailwind's preflight zeroes <dialog>'s default
     centering margin. --}}
@php
    $arrDetails = collect($events)
        ->filter(fn ($objEvent) => $objEvent instanceof \App\Models\TourismEvent && $objEvent->isPubliclyVisible())
        ->mapWithKeys(fn (\App\Models\TourismEvent $objEvent) => [$objEvent->evt_slug => $objEvent->publicDetails()])
        ->all();
@endphp

<dialog
    id="event-details-modal"
    aria-labelledby="event-details-title"
    class="m-auto w-[calc(100%-2rem)] max-w-2xl overflow-hidden rounded-lg bg-sand-0 p-0 text-sand-900 shadow-xl backdrop:bg-sand-900/60"
>
    {{-- The whole poster or photo, contained (never cropped): portrait posters are common. --}}
    <div class="relative flex min-h-24 justify-center bg-sand-100">
        <img data-event-details-image alt="" class="max-h-[40vh] w-auto max-w-full object-contain" hidden>
        <div data-event-details-placeholder class="flex h-36 w-full items-center justify-center bg-gradient-to-br from-primary-100 to-sand-200">
            <i class="ti ti-confetti text-6xl text-primary-700/40" aria-hidden="true"></i>
        </div>
        <span data-event-details-credit class="absolute right-2 bottom-2 rounded-sm bg-sand-900/60 px-2 py-0.5 text-[11px] text-sand-0" hidden></span>

        <button
            type="button"
            data-event-details-close
            class="absolute top-3 right-3 z-10 flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-sand-0/90 text-sand-800 shadow-sm transition-colors hover:bg-sand-0"
            aria-label="Close event details"
        >
            <i class="ti ti-x text-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div class="max-h-[50vh] overflow-y-auto p-6">
        <p data-event-details-ongoing class="mb-2 inline-flex items-center gap-1.5 rounded-sm bg-success-bg px-2.5 py-1 text-xs font-semibold text-success" hidden>
            <i class="ti ti-confetti" aria-hidden="true"></i>
            Happening now
        </p>

        <h2 id="event-details-title" data-event-details-title class="font-display text-2xl font-bold break-words"></h2>

        <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
            <div class="flex items-start gap-2.5">
                <i class="ti ti-calendar-event mt-0.5 text-primary-700" aria-hidden="true"></i>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold tracking-wide text-sand-500 uppercase">When</dt>
                    <dd data-event-details-dates class="text-sand-800"></dd>
                </div>
            </div>
            <div class="flex items-start gap-2.5">
                <i class="ti ti-map-pin mt-0.5 text-primary-700" aria-hidden="true"></i>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Where</dt>
                    <dd data-event-details-place class="break-words text-sand-800"></dd>
                </div>
            </div>
            <div data-event-details-contact-row class="flex items-start gap-2.5" hidden>
                <i class="ti ti-phone mt-0.5 text-primary-700" aria-hidden="true"></i>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Contact</dt>
                    <dd data-event-details-contact class="break-words text-sand-800"></dd>
                </div>
            </div>
        </dl>

        {{-- Plain text with line breaks kept. --}}
        <p data-event-details-description class="mt-5 text-sm leading-relaxed break-words whitespace-pre-line text-sand-700"></p>

        {{-- Venue map: only for events with coordinates; the same on-demand Mapbox loading and
             "Map can't be displayed" fallback as the event page. --}}
        <section data-event-details-map-section class="mt-6 border-t border-sand-200 pt-5" hidden>
            <h3 class="font-display text-base font-bold text-sand-900">Venue</h3>
            <div data-map-frame class="relative mt-3 h-56 overflow-hidden rounded-md border border-sand-200 bg-gradient-to-b from-primary-100 to-sand-100">
                {{-- The wrapper owns the absolute positioning (mapbox-gl.css sets .mapboxgl-map { position: relative }). --}}
                <div class="absolute inset-0">
                    <div
                        id="event-details-map"
                        role="region"
                        aria-label="Map of the event venue"
                        data-mapbox-token="{{ \App\Support\MapboxToken::browserToken() }}"
                        class="relative h-full w-full"
                    ></div>
                </div>
                <x-map-loading />
                <x-map-fallback hint="The venue and dates above still apply." />
            </div>
        </section>

        <div class="mt-6 flex flex-wrap gap-3">
            <button
                type="button"
                data-event-details-copy
                class="inline-flex cursor-pointer items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 shadow-sm transition-colors hover:bg-primary-900"
            >
                <i class="ti ti-link" aria-hidden="true"></i>
                Copy link
            </button>
            <button
                type="button"
                data-event-details-close
                class="inline-flex cursor-pointer items-center rounded-sm border border-sand-300 px-5 py-2.5 text-sm font-semibold text-sand-800 transition-colors hover:border-primary-300 hover:text-primary-700"
            >
                Close
            </button>
        </div>
    </div>

    {{-- "Link copied" toasts: inside the dialog so they show above its backdrop. --}}
    <div data-event-details-toasts aria-live="polite" class="pointer-events-none absolute top-4 left-1/2 z-20 flex -translate-x-1/2 flex-col gap-2"></div>

    <script type="application/json" id="event-details-data">@json($arrDetails)</script>
</dialog>
