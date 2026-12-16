{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Establishment Arrival Records page — review, manage, and verify
    the establishment's Manual Entries and QR Check-ins.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $hasFilters = $filters['search'] !== '' || $filters['from'] || $filters['to'] || $filters['method'] || $filters['status'] || $filters['visitType'];
    $inputClass = 'w-full rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-900 focus:border-primary-500 focus:outline-none';
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('establishment.settings')">
    <x-dashboard.page-header
        title="Arrival Records"
        description="Review, manage, and verify tourist arrivals recorded for your establishment."
    >
        <x-slot:actions>
            <a href="{{ route('establishment.arrivals.record') }}" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                <i class="ti ti-plus" aria-hidden="true"></i>
                Add Arrival
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    {{-- Keeps the list current: resources/js/establishment.js asks the changes
         route every few seconds and reloads when an arrival is added or changed.
         While a record or a filter is open it shows this notice instead. --}}
    <div
        data-arrival-records-live
        data-version="{{ $recordsVersion }}"
        data-changes-url="{{ route('establishment.arrivals.changes') }}"
        role="status"
        aria-live="polite"
        hidden
        class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-sm border border-primary-300 bg-primary-100/40 px-3 py-2 text-sm text-sand-900"
    >
        <span><i class="ti ti-bell text-primary-700" aria-hidden="true"></i> New or updated arrivals are available.</span>
        <button type="button" data-arrival-records-reload class="min-h-9 font-semibold text-primary-700 hover:text-primary-900">Show them</button>
    </div>

    <p class="mt-2 text-sm text-sand-600">
        <span class="font-semibold text-sand-900">{{ $establishmentName }}</span>
        @if ($establishmentMunicipality)
            · {{ $establishmentMunicipality }}
        @endif
        @if ($establishmentType)
            · {{ $establishmentType }}
        @endif
    </p>

    {{-- Record counts — each record is one visitor group, not one tourist. --}}
    <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-dashboard.kpi-card label="Total Records" :value="number_format($summary['total'])" delta="Groups recorded, not visitors" />
        <x-dashboard.kpi-card label="Pending Verification" :value="number_format($summary['pending'])" :delta="$summary['pending'] ? 'QR check-ins to review' : 'Nothing to review'" :tone="$summary['pending'] ? 'warning' : 'neutral'" :href="route('establishment.arrivals.index', ['status' => 'Pending'])" />
        <x-dashboard.kpi-card label="Recorded QR Check-ins" :value="number_format($summary['approvedQr'])" delta="Verified and counted" tone="success" />
        <x-dashboard.kpi-card label="Manual Entries" :value="number_format($summary['manual'])" delta="Recorded by staff" />
    </div>
    <p class="mt-2 text-xs text-sand-500">Verified visitors (Manual Entries + approved QR check-ins): <span class="font-semibold text-sand-800">{{ number_format($summary['countedVisitors']) }}</span>. Pending and returned QR check-ins are not counted.</p>

    {{-- Server-side filters: only this establishment's records are ever queried. --}}
    <form method="GET" action="{{ route('establishment.arrivals.index') }}" class="mt-5 rounded-md border border-sand-200 bg-sand-0 p-4" role="search" aria-label="Filter arrival records">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="sm:col-span-2">
                <label for="records-search" class="mb-1 block text-xs font-semibold text-sand-700">Search</label>
                <input id="records-search" type="search" name="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="Lead visitor name or GR-number" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="records-from" class="mb-1 block text-xs font-semibold text-sand-700">Visit date from</label>
                <input id="records-from" type="date" name="from" value="{{ $filters['from'] }}" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="records-to" class="mb-1 block text-xs font-semibold text-sand-700">Visit date to</label>
                <input id="records-to" type="date" name="to" value="{{ $filters['to'] }}" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="records-method" class="mb-1 block text-xs font-semibold text-sand-700">Recording Method</label>
                <select id="records-method" name="method" class="{{ $inputClass }}">
                    <option value="">All Methods</option>
                    @foreach (\App\Enums\ArrivalSource::cases() as $source)
                        <option value="{{ $source->value }}" @selected($filters['method'] === $source->value)>{{ $source->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="records-status" class="mb-1 block text-xs font-semibold text-sand-700">Verification Status</label>
                <select id="records-status" name="status" class="{{ $inputClass }}">
                    <option value="">All Statuses</option>
                    @foreach ($statusOptions as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="records-visit-type" class="mb-1 block text-xs font-semibold text-sand-700">Visit Type</label>
                <select id="records-visit-type" name="visitType" class="{{ $inputClass }}">
                    <option value="">All Visit Types</option>
                    @foreach (\App\Services\ArrivalRecorder::VISIT_TYPES as $visitType)
                        <option value="{{ $visitType }}" @selected($filters['visitType'] === $visitType)>{{ $visitType }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-5 lg:justify-end">
                <a href="{{ route('establishment.arrivals.index') }}" class="flex min-h-10 items-center rounded-sm border border-sand-300 px-4 py-2 text-sm font-semibold text-sand-700 hover:border-primary-300">Reset</a>
                <button type="submit" class="flex min-h-10 items-center gap-2 rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                    <i class="ti ti-filter" aria-hidden="true"></i>
                    Apply Filters
                </button>
            </div>
        </div>
    </form>

    <p class="mt-3 text-xs text-sand-500">
        @if ($records->total())
            Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }} {{ str('record')->plural($records->total()) }}{{ $hasFilters ? ' matching your filters' : '' }}
        @endif
    </p>

    @if ($records->isEmpty())
        <x-dashboard.empty-state
            class="mt-3"
            icon="ti-map-search"
            :title="$hasFilters ? 'No records match these filters' : 'No arrivals recorded yet'"
            :description="$hasFilters ? 'Try a different search or reset the filters.' : 'Use Add Arrival to log your first visitor group, or share your QR code with visitors.'"
        >
            <x-slot:action>
                <a href="{{ $hasFilters ? route('establishment.arrivals.index') : route('establishment.arrivals.record') }}" class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                    {{ $hasFilters ? 'Reset Filters' : 'Add Arrival' }}
                </a>
            </x-slot:action>
        </x-dashboard.empty-state>
    @else
        {{-- Desktop / tablet table --}}
        <div class="mt-3 hidden overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm md:block">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th scope="col" class="px-4 py-3">Visit Date</th>
                        <th scope="col" class="px-4 py-3">Visitor / Lead Name</th>
                        <th scope="col" class="px-4 py-3 text-right">Total Visitors</th>
                        <th scope="col" class="px-4 py-3">Recording Method</th>
                        <th scope="col" class="px-4 py-3">Visit Type</th>
                        <th scope="col" class="px-4 py-3">Verification Status</th>
                        <th scope="col" class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($records as $record)
                        <tr class="hover:bg-sand-50">
                            <td class="px-4 py-3 whitespace-nowrap text-sand-700">{{ $record->arr_date->format('M j, Y') }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-sand-900">{{ $record->arr_visitor_name ?: 'Not given' }}</p>
                                <p class="text-xs text-sand-500">{{ $record->displayId() }}
                                    @isset($overlaps[$record->arr_id])
                                        · <span class="font-semibold text-warning">Possible overlap</span>
                                    @endisset
                                </p>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-sand-900">{{ number_format($record->arr_party_size) }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $record->arr_source?->label() ?? '—' }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $record->arr_visit_type ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <x-dashboard.status-badge :tone="$record->arr_status?->badgeTone() ?? 'neutral'">{{ $record->arr_status?->label() ?? '—' }}</x-dashboard.status-badge>
                            </td>
                            <td class="px-4 py-3">
                                @include('establishment.arrivals.partials.record-actions', ['record' => $record])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Phone layout: one card per record, no horizontal scrolling --}}
        <ul class="mt-3 flex flex-col gap-3 md:hidden">
            @foreach ($records as $record)
                <li class="rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-sand-900">{{ $record->arr_visitor_name ?: 'Not given' }}</p>
                            <p class="text-xs text-sand-500">{{ $record->displayId() }} · {{ $record->arr_date->format('M j, Y') }}</p>
                        </div>
                        <x-dashboard.status-badge :tone="$record->arr_status?->badgeTone() ?? 'neutral'">{{ $record->arr_status?->label() ?? '—' }}</x-dashboard.status-badge>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-2 text-xs">
                        <div>
                            <dt class="text-sand-500">Visitors</dt>
                            <dd class="font-semibold text-sand-900">{{ number_format($record->arr_party_size) }}</dd>
                        </div>
                        <div>
                            <dt class="text-sand-500">Method</dt>
                            <dd class="font-semibold text-sand-900">{{ $record->arr_source?->label() ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-sand-500">Visit Type</dt>
                            <dd class="font-semibold text-sand-900">{{ $record->arr_visit_type ?? '—' }}</dd>
                        </div>
                    </dl>
                    @isset($overlaps[$record->arr_id])
                        <p class="mt-2 text-xs font-semibold text-warning">Possible overlap with {{ implode(', ', $overlaps[$record->arr_id]) }}</p>
                    @endisset
                    <div class="mt-3 border-t border-sand-100 pt-3">
                        @include('establishment.arrivals.partials.record-actions', ['record' => $record])
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="mt-4">
            {{ $records->onEachSide(1)->links() }}
        </div>

        {{-- One details modal (with its decisions) and one return modal per row. --}}
        @foreach ($records as $record)
            @include('establishment.arrivals.partials.record-details', [
                'record' => $record,
                'recordHistory' => $history->get($record->arr_id, collect()),
                'overlapIds' => $overlaps[$record->arr_id] ?? [],
            ])
        @endforeach
    @endif
</x-layouts.dashboard>
