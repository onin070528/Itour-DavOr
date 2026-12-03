{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Tourism Reports -> Manual Entry — the month's Manual/Paper
    establishments and where each paper report stands (Encode -> Save Draft
    -> Preview -> Submit, then the same review and verification as an online
    report), with status cards, filter and search kept in the address.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@use('App\Enums\MonthlyReportStatus')
@php
    $period = $month->format('Y-m');
    $list = $listQuery['list'] ?? null;
    $search = $listQuery['q'] ?? '';

    $groupOf = fn (array $row) => match (true) {
        $row['report'] === null => 'not_encoded',
        $row['report']->mar_status === MonthlyReportStatus::Draft => 'draft',
        in_array($row['report']->mar_status, MonthlyReportStatus::awaitingReview(), true) => 'review',
        $row['report']->mar_status === MonthlyReportStatus::Verified => 'verified',
        default => 'other',
    };
    $groups = ['not_encoded' => 'Not encoded', 'draft' => 'Draft', 'review' => 'Submitted for review', 'verified' => 'Verified'];
    $countOf = fn (string $group) => $rows->filter(fn (array $row) => $groupOf($row) === $group)->count();
    $blockedCount = $rows->where('draftInProgress', true)->count();
    $hints = [
        'not_encoded' => $blockedCount > 0 ? $blockedCount.' held by an online draft' : 'No paper report yet',
        'draft' => 'Not sent for review yet',
        'review' => 'Waiting for review or verification',
        'verified' => 'Counted in the municipal report',
    ];
    $listed = $rows
        ->filter(fn (array $row) => $list === null || $groupOf($row) === $list)
        ->filter(fn (array $row) => $search === '' || str_contains(mb_strtolower($row['listing']->lst_name), mb_strtolower($search)))
        ->values();
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], ['Manual Entry', null], [$month->format('F Y'), null]]">
    <x-dashboard.page-header
        title="Manual Entry"
        description="Encode the paper monthly reports of Manual/Paper establishments in {{ $municipality }}. Each report is saved as a draft first, previewed, then submitted for the same review and verification as an online report."
    />

    <form method="GET" action="{{ route('lgu.monthlyReports.manualEntry.index') }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-md border border-sand-200 bg-sand-0 p-4">
        <div>
            <label for="manual-entry-period" class="form-label">Reporting month</label>
            <select id="manual-entry-period" name="period" data-auto-submit class="form-input">
                @foreach ($monthOptions as $option)
                    <option value="{{ $option->format('Y-m') }}" @selected($option->isSameMonth($month))>{{ $option->format('F Y') }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="manual-entry-list" class="form-label">Show</label>
            <select id="manual-entry-list" name="list" data-auto-submit class="form-input">
                <option value="">All paper establishments</option>
                @foreach ($groups as $value => $label)
                    <option value="{{ $value }}" @selected($list === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="manual-entry-search" class="form-label">Search establishment</label>
            <input id="manual-entry-search" type="search" name="q" value="{{ $search }}" maxlength="100" class="form-input">
        </div>
        <button type="submit" class="btn-secondary">Search</button>
    </form>

    @if ($isFutureMonth)
        <p class="mt-4 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm font-semibold text-sand-900">{{ $month->format('F Y') }} has not started yet. Paper reports can't be encoded for a future month.</p>
    @else
        @include('lgu.monthly-reports.partials.month-warnings')
    @endif

    @if ($countOf('draft') > 0)
        <p class="mt-4 rounded-md border border-sand-300 bg-sand-100 px-4 py-3 text-sm text-sand-800">
            {{ $countOf('draft') }} paper {{ str('draft')->plural($countOf('draft')) }} not sent yet. The {{ $month->format('F Y') }} municipal report can't be sent to PTO until {{ $countOf('draft') === 1 ? 'it is' : 'they are' }} submitted and verified.
        </p>
    @endif

    @if ($strandedDrafts->isNotEmpty())
        <div class="mt-4 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
            <p class="font-semibold">Paper drafts that can't be submitted</p>
            <p class="mt-1">These establishments now report through Online iTOUR. Their paper drafts still count as unfinished and block this month's submission to PTO. To finish one, switch the establishment back to Manual/Paper reporting, then submit and verify the draft.</p>
            <ul class="mt-2 space-y-1">
                @foreach ($strandedDrafts as $row)
                    <li>
                        <a href="{{ route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $row['report'], ...$listQuery]) }}" class="font-semibold text-primary-700 hover:underline">{{ $row['listing']->lst_name }}</a>
                        · <a href="{{ route('lgu.directory.establishments.show', $row['listing']) }}" class="text-primary-700 hover:underline">Tourism Directory record</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($groups as $value => $label)
            <a
                href="{{ route('lgu.monthlyReports.manualEntry.index', array_filter(['period' => $period, 'list' => $list === $value ? null : $value, 'q' => $search])) }}"
                @if ($list === $value) aria-current="true" @endif
                @class(['block rounded-md border bg-sand-0 p-4 transition-colors hover:border-primary-300', 'border-primary-700 ring-2 ring-primary-500' => $list === $value, 'border-sand-200' => $list !== $value])
            >
                <p class="text-xs font-medium text-sand-500">{{ $label }}</p>
                <p class="mt-1.5 font-display text-2xl font-extrabold text-sand-900">{{ $countOf($value) }}</p>
                <p class="mt-1 text-xs text-sand-500">{{ $hints[$value] }}</p>
            </a>
        @endforeach
    </div>

    <p class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm">
        <a href="{{ route('lgu.monthlyReports.index', ['period' => $period]) }}" class="font-semibold text-primary-700 hover:underline">Establishment Submissions for {{ $month->format('F Y') }}</a>
        <a href="{{ route('lgu.monthlyReports.municipal.show', $period) }}" class="font-semibold text-primary-700 hover:underline">{{ $month->format('F Y') }} Municipal Report ({{ $summary['status'] }})</a>
    </p>

    @if ($onlineCount > 0)
        <p class="mt-3 flex items-center gap-2 text-xs text-sand-500">
            <i class="ti ti-device-laptop" aria-hidden="true"></i>
            {{ $onlineCount }} Online iTOUR {{ $onlineCount === 1 ? 'establishment submits its own report and is' : 'establishments submit their own reports and are' }} not listed here.
        </p>
    @endif

    <section class="mt-4 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
        <h2 class="border-b border-sand-200 px-5 py-4 font-display text-base font-bold text-sand-900">Manual/Paper establishments · {{ $month->format('F Y') }}</h2>
        <table class="w-full min-w-[720px] border-collapse text-sm">
            <thead>
                <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                    <th class="px-4 py-3">Establishment</th>
                    <th class="px-4 py-3">Paper report</th>
                    <th class="px-4 py-3">Submitted</th>
                    <th class="px-4 py-3 text-right">Arrival total</th>
                    <th class="px-4 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-sand-100">
                @forelse ($listed as $row)
                    @php
                        $report = $row['report'];
                        $strStatus = $report ? $row['status'] : ($row['draftInProgress'] ? 'Online draft' : 'Not encoded');
                        $strTone = $report?->mar_status->badgeTone() ?? ($row['draftInProgress'] ? 'warning' : 'neutral');
                        $entryUrl = route('lgu.monthlyReports.manualEntry', ['listing' => $row['listing'], 'period' => $period, ...$listQuery]);
                        $reportUrl = $report ? route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $report, ...$listQuery]) : null;
                    @endphp
                    <tr class="hover:bg-sand-50">
                        <td class="px-4 py-3">
                            <p class="font-medium text-sand-900">{{ $row['listing']->lst_name }}</p>
                            <p class="text-xs text-sand-500">{{ $row['listing']->categoryName() }}</p>
                        </td>
                        <td class="px-4 py-3"><x-dashboard.status-badge :tone="$strTone">{{ $strStatus }}</x-dashboard.status-badge></td>
                        <td class="px-4 py-3 text-sand-700">
                            @if ($report?->mar_submitted_at)
                                {{ $report->mar_submitted_at->format('M j, Y') }}
                                <span class="block text-xs text-sand-500">{{ $report->submitter->usr_name ?? '—' }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right font-semibold text-sand-800">{{ $report ? number_format($report->mar_total_visitors) : '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            @if ($row['draftInProgress'])
                                {{-- Its online draft is private to the establishment. --}}
                                <p class="ml-auto max-w-xs text-xs text-sand-600">Draft from when it reported online, so it can't be encoded on paper. Only the establishment can finish it, after being switched back to Online iTOUR.</p>
                                <a href="{{ route('lgu.directory.establishments.show', $row['listing']) }}" class="text-xs font-semibold text-primary-700 hover:underline">Tourism Directory record</a>
                            @elseif (! $report)
                                @if ($isFutureMonth)
                                    <span class="text-xs text-sand-500">Month not started</span>
                                @else
                                    <a href="{{ $entryUrl }}" class="btn-primary btn-small">
                                        <i class="ti ti-pencil" aria-hidden="true"></i> Encode
                                    </a>
                                @endif
                            @elseif ($report->mar_status === MonthlyReportStatus::Draft)
                                <div class="inline-flex items-center gap-2">
                                    @unless ($isFutureMonth)
                                        <a href="{{ $entryUrl }}" class="btn-secondary btn-small">Continue draft</a>
                                    @endunless
                                    <a href="{{ route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $report, 'view' => 'a4', ...$listQuery]) }}" class="btn-primary btn-small">Preview &amp; submit</a>
                                </div>
                            @elseif (in_array($report->mar_status, MonthlyReportStatus::awaitingReview(), true))
                                <a href="{{ $reportUrl }}" class="btn-primary btn-small">Open to review</a>
                            @else
                                <a href="{{ $reportUrl }}" class="btn-secondary btn-small">View</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-sand-500">
                            @if ($rows->isEmpty())
                                No Manual/Paper establishments in {{ $municipality }}. Establishments that report on paper are set under Tourism Directory → Establishments.
                            @else
                                No establishments match this filter or search.
                                <a href="{{ route('lgu.monthlyReports.manualEntry.index', ['period' => $period]) }}" class="font-semibold text-primary-700 hover:underline">Show all</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.dashboard>
