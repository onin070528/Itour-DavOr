{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU Tourism Reports page — establishment-by-month status table.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $statusTone = fn (?string $status) => match ($status) {
        'Verified' => 'success',
        'For Review' => 'warning',
        'Submitted' => 'info',
        'Draft' => 'neutral',
        default => 'danger',
    };
    $statusIs = fn ($report, \App\Enums\MonthlyReportStatus $status) => $report && $report->mar_status === $status;
    $period = $month->format('Y-m');

    // The card / filter each row belongs to. An online establishment's unsent
    // draft arrives here with no report, so it stays "Not Submitted".
    $groupOf = fn (array $row) => match ($row['status']) {
        'Submitted', 'For Review' => 'review',
        'For Correction' => 'returned',
        'Draft' => 'draft',
        'Verified' => 'verified',
        default => 'not_submitted',
    };
    $groups = ['review' => 'To review', 'not_submitted' => 'Not Submitted', 'draft' => 'Draft', 'returned' => 'Returned', 'verified' => 'Verified'];
    $grouped = $rows->groupBy($groupOf);
    $countOf = fn (string $group) => $grouped->get($group)?->count() ?? 0;
    $onlineMissing = $grouped->get('not_submitted', collect())->filter(fn (array $row) => $row['listing']->reportingMethod()->isOnline())->count();
    $hints = [
        'review' => 'Waiting for your decision',
        'not_submitted' => $onlineMissing.' online · '.($countOf('not_submitted') - $onlineMissing).' paper',
        'draft' => 'Paper reports you are encoding',
        'returned' => 'With the establishment',
        'verified' => 'Counted in the municipal report',
    ];
    $order = array_flip(array_keys($groups));
    $listed = $rows->filter(fn (array $row) => $show === null || $groupOf($row) === $show)
        ->sortBy(fn (array $row) => $order[$groupOf($row)])
        ->values();
    $reportUrl = fn ($report, array $extra = []) => route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $report, 'show' => $show, ...$extra]);
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], ['Establishment Submissions', null], [$month->format('F Y'), null]]">
    <x-dashboard.page-header
        title="Establishment Submissions"
        description="Receive, review, and verify the monthly reports of establishments in {{ $municipality }}. Verified reports are added to your Municipal Report automatically."
    >
        <x-slot:actions>
            <a href="{{ route('lgu.monthlyReports.manualEntry.index', ['period' => $period]) }}" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                <i class="ti ti-pencil" aria-hidden="true"></i>
                Manual Entry
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    {{-- Needs action covers every month (decision R4); By month keeps the month and status filters. --}}
    <x-dashboard.tabs :tabs="[
        ['label' => 'By month', 'href' => route('lgu.monthlyReports.index', ['period' => $period, 'show' => $show]), 'active' => ! $blnIsNeedsAction],
        ['label' => 'Needs action', 'href' => route('lgu.monthlyReports.index', ['tab' => 'needs-action']), 'active' => $blnIsNeedsAction, 'count' => $needsActionCount],
    ]" />

    @if ($blnIsNeedsAction)
        <p class="mt-4 text-sm text-sand-600">Establishment reports from every month that are waiting for your review or verification.</p>
        <x-dashboard.needs-action-list :rows="$needsActionRows" empty="No establishment report is waiting for your review." />
    @else
    <form method="GET" action="{{ route('lgu.monthlyReports.index') }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-md border border-sand-200 bg-sand-0 p-4">
        <div>
            <label for="period" class="mb-1 block text-xs font-semibold text-sand-700">Reporting Month</label>
            <select id="period" name="period" data-auto-submit class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-900">
                @foreach ($monthOptions as $option)
                    <option value="{{ $option->format('Y-m') }}" @selected($option->isSameMonth($month))>{{ $option->format('F Y') }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="show" class="mb-1 block text-xs font-semibold text-sand-700">Show</label>
            <select id="show" name="show" data-auto-submit class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-900">
                <option value="">All establishments</option>
                @foreach ($groups as $value => $label)
                    <option value="{{ $value }}" @selected($show === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <noscript><button type="submit" class="rounded-sm border border-sand-300 px-4 py-2.5 text-sm font-semibold text-sand-800">Apply</button></noscript>
    </form>

    <div class="mt-6">
        <x-dashboard.workflow-steps :steps="$steps" />
    </div>

    {{-- Next step: tell the LGU where to go once every received report is decided. --}}
    @if ($summary['canSubmit'])
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-md border border-success/20 bg-success-bg px-4 py-3 text-sm text-success">
            <p class="flex items-center gap-2 font-semibold"><i class="ti ti-circle-check" aria-hidden="true"></i> All received reports for {{ $month->format('F Y') }} are decided. The municipal report is ready to preview and submit.</p>
            <a href="{{ route('lgu.monthlyReports.municipal.show', $period) }}" class="rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">Go to Municipal Report</a>
        </div>
    @elseif ($summary['isSentToPto'])
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-md border border-sand-300 bg-sand-100 px-4 py-3 text-sm text-sand-700">
            <p class="flex items-center gap-2 font-semibold"><i class="ti ti-send" aria-hidden="true"></i> The {{ $month->format('F Y') }} municipal report status: {{ $summary['status'] }}.</p>
            <a href="{{ route('lgu.monthlyReports.municipal.show', $period) }}" class="text-xs font-semibold text-primary-700 hover:text-primary-900">View Municipal Report</a>
        </div>
    @else
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-md border border-sand-300 bg-sand-0 px-4 py-3 text-sm text-sand-800">
            <p class="font-semibold">
                @if ($countOf('review') > 0)
                    {{ $countOf('review') }} {{ str('report')->plural($countOf('review')) }} for {{ $month->format('F Y') }} {{ $countOf('review') === 1 ? 'is' : 'are' }} waiting for your review.
                @elseif ($countOf('returned') > 0)
                    Waiting for establishments to resubmit returned reports.
                @elseif ($countOf('draft') > 0)
                    Finish and submit the paper reports you are encoding.
                @else
                    No reports are waiting for you for {{ $month->format('F Y') }}.
                @endif
            </p>
            <a href="{{ route('lgu.monthlyReports.municipal.show', $period) }}" class="text-xs font-semibold text-primary-700 hover:text-primary-900">View the {{ $month->format('F Y') }} Municipal Report</a>
        </div>
    @endif

    <div class="mt-6 flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="font-display text-base font-bold text-sand-900">{{ $month->format('F Y') }}</h2>
        <p class="text-sm font-semibold text-sand-700">{{ $verifiedCount }} of {{ $rows->count() }} establishments verified</p>
    </div>
    <p class="mt-1 text-xs text-sand-500">Total Establishments: {{ $rows->count() }}. Select a card to list only those.</p>
    <div class="mt-3 grid grid-cols-2 gap-4 lg:grid-cols-5">
        @foreach ($groups as $value => $label)
            <a
                href="{{ route('lgu.monthlyReports.index', ['period' => $period, 'show' => $show === $value ? null : $value]) }}"
                @if ($show === $value) aria-current="true" @endif
                @class(['block rounded-md border bg-sand-0 p-4 transition-colors hover:border-primary-300', 'border-primary-700 ring-2 ring-primary-500' => $show === $value, 'border-sand-200' => $show !== $value])
            >
                <p class="text-xs font-medium text-sand-500">{{ $label }}</p>
                <p class="mt-1.5 font-display text-2xl font-extrabold text-sand-900">{{ $countOf($value) }}</p>
                <p class="mt-1 text-xs text-sand-500">{{ $hints[$value] }}</p>
            </a>
        @endforeach
    </div>

    <div data-filterable-table data-page-size="10" class="mt-6">
        <div class="rounded-t-md border border-b-0 border-sand-200 bg-sand-0 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-display text-base font-bold text-sand-900">Establishment Reports · {{ $month->format('F Y') }}</h2>
                    <p class="text-xs text-sand-500">Reports to review are listed first. A missing report is Not Submitted, never zero arrivals.</p>
                    @if ($show !== null)
                        <p class="mt-1 text-xs font-semibold text-sand-700">
                            Showing: {{ $groups[$show] }} ·
                            <a href="{{ route('lgu.monthlyReports.index', ['period' => $period]) }}" class="text-primary-700 hover:underline">Show all</a>
                        </p>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <div class="flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5">
                        <i class="ti ti-search text-sand-500" aria-hidden="true"></i>
                        <input data-filter-input type="search" placeholder="Search establishment..." class="w-48 border-0 bg-transparent text-sm text-sand-900 placeholder:text-sand-500 focus:outline-none">
                    </div>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto rounded-b-md border border-sand-200 bg-sand-0 shadow-sm">
            <table class="w-full min-w-[920px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Establishment</th>
                        <th class="px-4 py-3">Reporting Month</th>
                        <th class="px-4 py-3">Source</th>
                        <th class="px-4 py-3">Submitted / Encoded</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Arrival Total</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @forelse ($listed as $row)
                        @php($report = $row['report'])
                        <tr data-row data-status="{{ $row['status'] }}" data-search-text="{{ strtolower($row['listing']->lst_name) }}" @class(['hover:bg-sand-50', 'bg-danger-bg/40' => ! $report])>
                            <td class="px-4 py-3">
                                <p class="font-medium text-sand-900">
                                    {{-- Opening a report changes nothing; only Start Review does. --}}
                                    @if ($row['report'])
                                        <a href="{{ $reportUrl($row['report']) }}" class="text-primary-700 hover:underline">{{ $row['listing']->lst_name }}</a>
                                    @else
                                        {{ $row['listing']->lst_name }}
                                    @endif
                                </p>
                                <p class="text-xs text-sand-500">{{ $row['listing']->categoryName() }} · {{ $row['listing']->reportingMethod()->label() }}</p>
                            </td>
                            <td class="px-4 py-3 text-sand-700">{{ $month->format('F Y') }}</td>
                            <td class="px-4 py-3 text-sand-700">
                                @if ($report)
                                    <span class="inline-flex items-center gap-1.5"><i class="ti {{ $report->mar_submission_source->icon() }}" aria-hidden="true"></i> {{ $report->mar_submission_source->label() }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sand-700">{{ $report?->mar_submitted_at?->format('M j, Y') ?? '—' }}</td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="$statusTone($row['status'])">{{ $row['status'] }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-right font-semibold text-sand-800">{{ $report ? number_format($report->mar_total_visitors) : '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                @if (! $report && $row['draftInProgress'])
                                    <span class="text-xs text-sand-500">Draft in progress</span>
                                @elseif (! $report && $row['listing']->reportingMethod()->isOnline())
                                    {{-- Online iTOUR establishments submit their own report; no second (paper) source. --}}
                                    <span class="text-xs text-sand-500">Awaiting establishment</span>
                                @elseif (! $report)
                                    <a href="{{ route('lgu.monthlyReports.manualEntry', ['listing' => $row['listing'], 'period' => $period]) }}" class="text-sm font-semibold text-primary-700 hover:text-primary-900">
                                        Manual Entry
                                    </a>
                                @elseif ($statusIs($report, \App\Enums\MonthlyReportStatus::Submitted))
                                    <form method="POST" action="{{ route('lgu.monthlyReports.review', ['monthlyArrivalReport' => $report, 'show' => $show]) }}" class="inline" data-submit-once>
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">Start Review</button>
                                    </form>
                                @elseif ($statusIs($report, \App\Enums\MonthlyReportStatus::ForReview))
                                    <a href="{{ $reportUrl($report) }}" class="rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">
                                        Verify / Return
                                    </a>
                                @elseif ($statusIs($report, \App\Enums\MonthlyReportStatus::Draft))
                                    <a href="{{ $reportUrl($report) }}" class="rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">
                                        Continue Draft
                                    </a>
                                @else
                                    <button type="button" data-modal-open="lgu-report-modal-{{ $report->mar_id }}" class="rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">
                                        View
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-sand-500">{{ $show === null ? 'No establishments found for this municipality.' : 'No establishments under "'.$groups[$show].'" for '.$month->format('F Y').'.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="mt-3 text-xs text-sand-500"><span data-result-count>{{ $listed->count() }}</span> of {{ $rows->count() }} establishments</p>

        <x-dashboard.empty-state
            data-empty-state
            class="hidden mt-3"
            icon="ti-map-search"
            title="No establishments match"
            description="Try a different search term."
        />

        <div data-pagination class="mt-4 flex items-center justify-center gap-1"></div>
    </div>

    {{-- Quick-view modals for View (Verified / For Correction rows) — the page stays put. --}}
    @foreach ($listed as $row)
        @php($report = $row['report'])
        @if ($report && in_array($report->mar_status, [\App\Enums\MonthlyReportStatus::Verified, \App\Enums\MonthlyReportStatus::ForCorrection], true))
            @include('lgu.monthly-reports.partials.report-modal', ['report' => $report, 'listing' => $row['listing']])
        @endif
    @endforeach
    @endif
</x-layouts.dashboard>
