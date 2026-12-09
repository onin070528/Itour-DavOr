{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public list of upcoming and ongoing festivals and events (published only, end date today
    or later), grouped by month, with a municipality filter; a card opens its details in a modal.
    Reached from Explore, not the main navigation.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $strMetaDescription = 'Upcoming festivals and events across Davao Oriental, from the Provincial Tourism Office and the municipal tourism offices.';
@endphp

<x-layouts.public title="Festivals & Events" :description="$strMetaDescription" :canonical="route('events.index')">
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <a href="{{ route('explore') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-700 hover:text-primary-900">
            <i class="ti ti-arrow-left" aria-hidden="true"></i>
            Back to Explore
        </a>

        <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl sm:text-3xl">Festivals &amp; Events</h1>
                <p class="mt-2 text-sm text-sand-600">
                    Upcoming and ongoing events published by the Provincial Tourism Office and the municipal tourism offices.
                </p>
            </div>

            {{-- Plain GET form: works without JavaScript. Only known municipality names are applied. --}}
            <form method="GET" action="{{ route('events.index') }}" id="events-filter" class="flex items-center gap-2">
                <label for="events-municipality" class="sr-only">Municipality</label>
                <select id="events-municipality" name="municipality" class="rounded-sm border border-sand-300 bg-sand-0 px-3 py-2 text-sm text-sand-900 focus:border-primary-500 focus:outline-none">
                    <option value="">All municipalities</option>
                    @foreach ($municipalities as $arrMunicipality)
                        <option value="{{ $arrMunicipality['name'] }}" @selected($municipality === $arrMunicipality['name'])>{{ $arrMunicipality['name'] }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary px-3 py-2 text-sm">Show</button>
            </form>
        </div>

        @if ($eventCount === 0)
            <div id="events-empty" class="mt-8 flex flex-col items-center justify-center rounded-md border border-sand-200 bg-sand-0 px-6 py-16 text-center">
                <i class="ti ti-calendar-off mb-3 text-3xl text-sand-400" aria-hidden="true"></i>
                @if ($municipality !== '')
                    <p class="font-display text-base font-bold text-sand-900">No upcoming events in {{ $municipality }} yet</p>
                    <p class="mt-1 text-sm text-sand-600">Try another municipality, or see all upcoming events in the province.</p>
                    <a href="{{ route('events.index') }}" class="mt-4 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2 text-sm font-semibold text-sand-800 hover:border-primary-300">Show all municipalities</a>
                @else
                    <p class="font-display text-base font-bold text-sand-900">No upcoming events right now</p>
                    <p class="mt-1 text-sm text-sand-600">Check back soon — the tourism offices post festivals and events here as they are confirmed.</p>
                    <a href="{{ route('explore') }}" class="mt-4 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2 text-sm font-semibold text-sand-800 hover:border-primary-300">Explore destinations</a>
                @endif
            </div>
        @else
            @foreach ($eventGroups as $strGroup => $arrGroupEvents)
                <section class="mt-8" aria-labelledby="events-group-{{ $loop->index }}">
                    <h2 id="events-group-{{ $loop->index }}" class="font-display text-lg font-bold text-sand-900">{{ $strGroup }}</h2>
                    <div class="mt-3 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($arrGroupEvents as $objEvent)
                            <x-event-card :event="$objEvent" />
                        @endforeach
                    </div>
                </section>
            @endforeach

            {{-- A plain click on a card opens its details here; the card links still open /events/{slug}. --}}
            <x-event-details-modal :events="collect($eventGroups)->flatten(1)" />
        @endif
    </div>
</x-layouts.public>
