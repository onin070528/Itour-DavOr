{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO LGU Submissions — one row per municipality for a month, with
    status cards, filter and search kept in the address, and reports waiting
    for review listed first.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $statusTone = fn (string $status) => match ($status) {
        'Verified' => 'success',
        'For Review' => 'warning',
        'For Clarification' => 'danger',
        default => 'neutral',
    };
    $status = $listQuery['status'] ?? null;
    $search = $listQuery['q'] ?? '';
    $monthQuery = ['year' => $year, 'month' => $month];
    $hints = [
        'for_review' => 'Waiting for your decision',
        'for_clarification' => 'Returned to the LGU',
        'not_submitted' => 'Nothing received',
        'verified' => 'In the official totals',
    ];
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')" :trail="[['Reports', null], ['LGU Submissions', null], [$period->format('F Y'), null]]">
    <x-dashboard.page-header
        title="LGU Submissions"
        description="Consolidated monthly reports submitted by each of the province's {{ $municipalityCount }} LGU Tourism Offices — verify, or return for clarification. PTO never re-encodes establishment-level data."
    />

    {{-- Needs action covers every month (decision R4); By month keeps the month, status and search filters. --}}
    <x-dashboard.tabs :tabs="[
        ['label' => 'By month', 'href' => route('pto.municipalReports.index', [...$monthQuery, ...$listQuery]), 'active' => ! $blnIsNeedsAction],
        ['label' => 'Needs action', 'href' => route('pto.municipalReports.index', ['tab' => 'needs-action']), 'active' => $blnIsNeedsAction, 'count' => $needsActionCount],
    ]" />

    @if ($blnIsNeedsAction)
        <p class="mt-4 text-sm text-sand-600">Municipal reports from every month that are waiting for your decision.</p>
        <x-dashboard.needs-action-list :rows="$needsActionRows" empty="No municipal report is waiting for your review." />
    @else

    <form method="GET" action="{{ route('pto.municipalReports.index') }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-md border border-sand-200 bg-sand-0 p-4">
        <div>
            <label for="year" class="form-label">Year</label>
            <select id="year" name="year" data-auto-submit class="form-input">
                @foreach ($yearOptions as $y)
                    <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="month" class="form-label">Month</label>
            <select id="month" name="month" data-auto-submit class="form-input">
                @for ($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}" @selected($month === $m)>{{ \Carbon\CarbonImmutable::create(2000, $m, 1)->format('F') }}</option>
                @endfor
            </select>
        </div>
        <div>
            <label for="status" class="form-label">Show</label>
            <select id="status" name="status" data-auto-submit class="form-input">
                <option value="">All municipalities</option>
                <option value="attention" @selected($status === 'attention')>Requiring attention</option>
                @foreach ($statusFilters as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="q" class="form-label">Search municipality</label>
            <input id="q" type="search" name="q" value="{{ $search }}" maxlength="100" class="form-input">
        </div>
        <button type="submit" class="btn-secondary">Search</button>
    </form>

    <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($statusFilters as $value => $label)
            <a
                href="{{ route('pto.municipalReports.index', array_filter([...$monthQuery, 'status' => $status === $value ? null : $value, 'q' => $search])) }}"
                @if ($status === $value) aria-current="true" @endif
                @class(['block rounded-md border bg-sand-0 p-4 transition-colors hover:border-primary-300', 'border-primary-700 ring-2 ring-primary-500' => $status === $value, 'border-sand-200' => $status !== $value])
            >
                <p class="text-xs font-medium text-sand-500">{{ $label }}</p>
                <p class="mt-1.5 font-display text-2xl font-extrabold text-sand-900">{{ $counts->get($label, 0) }}</p>
                <p class="mt-1 text-xs text-sand-500">{{ $hints[$value] }}</p>
            </a>
        @endforeach
    </div>

    <p class="mt-4 text-xs text-sand-500">
        {{ $rows->count() }} of {{ $municipalityCount }} LGUs — {{ $period->format('F Y') }}
        @if ($status !== null || $search !== '')
            · <a href="{{ route('pto.municipalReports.index', $monthQuery) }}" class="font-semibold text-primary-700 hover:underline">Show all</a>
        @endif
        · <a href="{{ route('pto.monthlyReports.index', ['period' => $period->format('Y-m')]) }}" class="font-semibold text-primary-700 hover:underline">View this month in Provincial Reports</a>
    </p>

    @if ($rows->isEmpty())
        <x-dashboard.empty-state class="mt-3" icon="ti-file-report" title="No LGUs match" description="Try a different filter or search, or choose Show all." />
    @else
        <div class="mt-3 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
            <table class="w-full min-w-[720px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Municipality</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Stored Total</th>
                        <th class="px-4 py-3">Last Updated</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($rows as $row)
                        <tr class="hover:bg-sand-50">
                            <td class="px-4 py-3 font-medium text-sand-900">{{ $row['municipality']->mun_name }}</td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="$statusTone($row['status'])">{{ $row['status'] }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-right font-semibold text-sand-800">{{ $row['report'] ? number_format($row['report']->mrp_total_arrivals) : '—' }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $row['report']?->mrp_updated_at?->format('M j, Y g:i A') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($row['report'])
                                    <a href="{{ route('pto.municipalReports.show', ['municipalReport' => $row['report'], ...$listQuery]) }}" @class(['rounded-sm px-3 py-1.5 text-xs font-semibold', 'bg-primary-700 text-sand-0 hover:bg-primary-900' => $row['status'] === 'For Review', 'border border-sand-300 text-sand-800 hover:border-primary-300' => $row['status'] !== 'For Review'])>
                                        {{ $row['status'] === 'For Review' ? 'Review' : 'View' }}
                                    </a>
                                @else
                                    <span class="text-xs text-sand-400">No submission yet</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @endif
</x-layouts.dashboard>
