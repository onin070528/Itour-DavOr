{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Festival and event list for the PTO and LGU dashboards — filters (search, municipality
    for the PTO, status, upcoming/past) and a paginated table. The rows come from a query already
    scoped to the user (TourismEvent::scopeVisibleTo()).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['events', 'filters', 'routePrefix', 'municipalities' => null])

@php
    $arrStatusLabels = [
        \App\Models\TourismEvent::STATUS_DRAFT => 'Draft',
        \App\Models\TourismEvent::STATUS_FOR_PTO_REVIEW => 'Pending PTO Review',
        \App\Models\TourismEvent::STATUS_FOR_CORRECTION => 'For Correction',
        \App\Models\TourismEvent::STATUS_PUBLISHED => 'Published',
        \App\Models\TourismEvent::STATUS_ARCHIVED => 'Archived',
    ];
    $blnHasFilters = $filters['q'] !== '' || $filters['municipality'] !== null || $filters['status'] !== '' || $filters['when'] !== '';
    $strSelectClass = 'rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-700';
@endphp

<form method="GET" action="{{ route($routePrefix.'.index') }}" role="search" aria-label="Filter the events" class="mt-6 flex flex-col gap-3 rounded-md border border-sand-200 bg-sand-0 p-4 lg:flex-row lg:flex-wrap lg:items-center">
    <div class="flex flex-1 items-center gap-2 rounded-sm border border-sand-300 bg-sand-50 px-3 py-2 lg:min-w-64">
        <i class="ti ti-search text-sand-500" aria-hidden="true"></i>
        <label for="events-search" class="sr-only">Search by title or venue</label>
        <input id="events-search" name="q" type="search" value="{{ $filters['q'] }}" maxlength="100" placeholder="Search by title or venue..." class="w-full border-0 bg-transparent text-sm text-sand-900 placeholder:text-sand-500 focus:outline-none">
    </div>
    @if ($municipalities !== null)
        <label for="events-municipality" class="sr-only">Municipality</label>
        <select id="events-municipality" name="municipality" data-auto-submit class="{{ $strSelectClass }}">
            <option value="">All Municipalities</option>
            @foreach ($municipalities as $objMunicipality)
                <option value="{{ $objMunicipality->mun_id }}" @selected($filters['municipality'] === $objMunicipality->mun_id)>{{ $objMunicipality->mun_name }}</option>
            @endforeach
        </select>
    @endif
    <label for="events-status" class="sr-only">Status</label>
    <select id="events-status" name="status" data-auto-submit class="{{ $strSelectClass }}">
        <option value="">All Statuses</option>
        @foreach ($arrStatusLabels as $strValue => $strLabel)
            <option value="{{ $strValue }}" @selected($filters['status'] === $strValue)>{{ $strLabel }}</option>
        @endforeach
    </select>
    <label for="events-when" class="sr-only">Date</label>
    <select id="events-when" name="when" data-auto-submit class="{{ $strSelectClass }}">
        <option value="">Any date</option>
        <option value="upcoming" @selected($filters['when'] === 'upcoming')>Upcoming and ongoing</option>
        <option value="past" @selected($filters['when'] === 'past')>Past</option>
    </select>
    <div class="flex gap-2">
        <button type="submit" class="btn-primary justify-center">
            <i class="ti ti-filter" aria-hidden="true"></i>
            Filter
        </button>
        @if ($blnHasFilters)
            <a href="{{ route($routePrefix.'.index') }}" class="btn-secondary justify-center">Clear</a>
        @endif
    </div>
</form>

@if ($events->isEmpty())
    <x-dashboard.empty-state class="mt-4" icon="ti-confetti" :title="$blnHasFilters ? 'No events match the filters' : 'No events yet'" :description="$blnHasFilters ? 'Try a different search, status, or date.' : 'Add the first festival or event above.'" />
@else
    <div class="mt-4 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
        <table class="w-full min-w-[820px] border-collapse text-sm">
            <thead>
                <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                    <th class="px-4 py-3">Event</th>
                    <th class="px-4 py-3">Municipality</th>
                    <th class="px-4 py-3">Dates</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Last updated</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-sand-100">
                @foreach ($events as $objEvent)
                    <tr class="hover:bg-sand-50">
                        <td class="px-4 py-3">
                            <a href="{{ route($routePrefix.'.show', $objEvent) }}" class="font-medium text-sand-900 hover:text-primary-700">{{ $objEvent->evt_title }}</a>
                            @if ($objEvent->hasVenue())
                                <p class="mt-0.5 text-[11px] text-sand-500">{{ $objEvent->evt_venue }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sand-700">{{ $objEvent->municipality?->mun_name ?? '—' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-sand-700">{{ $objEvent->dateRangeLabel() }}</td>
                        <td class="px-4 py-3">
                            <x-dashboard.status-badge :tone="$objEvent->statusTone()">{{ $objEvent->statusLabel() }}</x-dashboard.status-badge>
                        </td>
                        <td class="px-4 py-3 text-sand-700">{{ $objEvent->evt_updated_at?->format('M j, Y g:i A') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route($routePrefix.'.show', $objEvent) }}" class="btn-small">Open</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-public-pagination :paginator="$events" />
@endif
