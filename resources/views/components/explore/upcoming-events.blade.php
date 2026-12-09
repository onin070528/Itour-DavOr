{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Explore page "Upcoming festivals & events" — the next few published events (end date today
    or later) as event cards, with a link to the full list; a card opens its details in a modal.
    Rendered only when there is at least one.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['events'])

<section id="explore-events" aria-labelledby="explore-events-title" class="mt-10">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="explore-events-title" class="font-display text-xl font-bold text-sand-900">Upcoming festivals &amp; events</h2>
            <p class="mt-1 text-sm text-sand-600">Published by the Provincial Tourism Office and the municipal tourism offices.</p>
        </div>
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-primary-700 hover:text-primary-900">
            View all events
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </a>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($events as $objEvent)
            <x-event-card :event="$objEvent" />
        @endforeach
    </div>

    {{-- A plain click on a card opens its details here; the card links still open /events/{slug}. --}}
    <x-event-details-modal :events="$events" />
</section>
