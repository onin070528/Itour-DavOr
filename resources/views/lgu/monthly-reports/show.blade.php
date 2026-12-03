{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU monthly arrival report detail, verification and history.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $isVerified = $report->mar_status === \App\Enums\MonthlyReportStatus::Verified;
    $isDraft = $report->mar_status === \App\Enums\MonthlyReportStatus::Draft;
    $isForCorrection = $report->mar_status === \App\Enums\MonthlyReportStatus::ForCorrection;
    $isManualPaper = $report->mar_submission_source === \App\Enums\ReportSubmissionSource::ManualPaper;
    $isSubmitted = $report->mar_status === \App\Enums\MonthlyReportStatus::Submitted;
    $isSubmittedOrVerified = ! $isDraft && ! $isForCorrection;
    $period = $report->mar_period_month->format('Y-m');
    // A paper draft whose establishment has since switched to Online iTOUR.
    $isStranded = $isManualPaper && $isDraft && $report->listing->reportingMethod()->isOnline();

    [$stepLabels, $stepStates] = match (true) {
        $isDraft => [['Encode', 'Preview', 'Send for review', 'Verification'], ['done', 'current', 'pending', 'pending']],
        $isForCorrection => [['With the establishment', 'Review', 'Verification'], ['current', 'pending', 'pending']],
        $isSubmitted => [['Received', 'Open for review', 'Verification'], ['done', 'current', 'pending']],
        $isVerified => [['Received', 'Open for review', 'Verification'], ['done', 'done', 'done']],
        default => [['Received', 'Open for review', 'Verification'], ['done', 'done', 'current']],
    };
    $steps = array_map(fn ($label, $state) => ['label' => $label, 'state' => $state], $stepLabels, $stepStates);
    $description = match (true) {
        $isDraft => 'A paper report your office is encoding. Check it against the paper, then submit it.',
        $isForCorrection => 'Returned to the establishment. It comes back to you when it is resubmitted.',
        $isSubmitted => 'Newly received. Looking at it changes nothing; Start Review begins your review.',
        $isVerified => 'Verified establishment report.',
        default => 'Under your review. Check the figures, then decide.',
    };
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], $report->mar_submission_source === \App\Enums\ReportSubmissionSource::ManualPaper && $report->mar_status === \App\Enums\MonthlyReportStatus::Draft ? ['Manual Entry', route('lgu.monthlyReports.manualEntry.index', ['period' => $report->mar_period_month->format('Y-m'), ...$listQuery])] : ['Establishment Submissions', route('lgu.monthlyReports.index', ['period' => $report->mar_period_month->format('Y-m'), 'show' => $show])], [$report->listing->lst_name.' — '.$report->mar_period_month->format('F Y'), null]]">
    <x-dashboard.page-header
        :title="$report->listing->lst_name.' — '.$report->mar_period_month->format('F Y')"
        :description="$description"
    >
        <x-slot:actions>
            <x-dashboard.status-badge :tone="$report->mar_status->badgeTone()">{{ $report->mar_status->label() }}</x-dashboard.status-badge>
            @unless ($locked)
                <a href="{{ route('lgu.monthlyReports.edit', ['monthlyArrivalReport' => $report, 'show' => $show]) }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                    <i class="ti ti-edit" aria-hidden="true"></i>
                    Edit / Correct
                </a>
            @endunless
            @if (! $isStranded && auth()->user()->can('editDraft', $report))
                <a href="{{ route('lgu.monthlyReports.manualEntry', ['listing' => $report->listing, 'period' => $report->mar_period_month->format('Y-m'), ...$listQuery]) }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                    <i class="ti ti-edit" aria-hidden="true"></i>
                    Edit Draft
                </a>
            @endif
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6">
        <x-dashboard.workflow-steps :steps="$steps" />
    </div>

    @if ($isForCorrection)
        <div class="mt-4 rounded-md border-2 border-danger/40 bg-danger-bg px-4 py-3 text-sm text-danger">
            <p class="flex items-center gap-2 font-semibold"><i class="ti ti-arrow-back-up" aria-hidden="true"></i> Returned to the establishment for correction. Waiting for it to resubmit.</p>
            <p class="mt-1 text-base">Remarks: {{ $report->mar_remarks ?: '—' }}</p>
        </div>
    @elseif ($isVerified)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-success/20 bg-success-bg px-4 py-3 text-sm font-semibold text-success">
            <span class="flex items-center gap-2"><i class="ti ti-circle-check" aria-hidden="true"></i> This report has been verified and counts toward the municipal report.</span>
            <a href="{{ route('lgu.monthlyReports.municipal.show', $period) }}" class="text-xs font-semibold text-primary-700 hover:text-primary-900">View {{ $report->mar_period_month->format('F Y') }} Municipal Report</a>
        </div>
    @endif

    {{-- What to do next. --}}
    @if ($isSubmitted)
        @can('startReview', $report)
            <section class="mt-4 flex flex-wrap items-center gap-3 rounded-md border border-primary-300 bg-sand-0 p-4" aria-label="Next action">
                <form method="POST" action="{{ route('lgu.monthlyReports.review', ['monthlyArrivalReport' => $report, 'show' => $show]) }}" data-submit-once>
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                        <i class="ti ti-eye-check" aria-hidden="true"></i>
                        Start Review
                    </button>
                </form>
                <p class="text-sm text-sand-600">Marks the report as being checked. You decide on it in the next step.</p>
            </section>
        @endcan
    @elseif ($isStranded)
        <section class="mt-4 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900" aria-label="Next action">
            <p class="font-semibold">This paper draft can't be edited or submitted: the establishment now reports through Online iTOUR.</p>
            <p class="mt-1">It still counts as unfinished, so the {{ $report->mar_period_month->format('F Y') }} municipal report can't be sent to PTO. To finish it, switch the establishment back to Manual/Paper reporting, then submit and verify the draft.</p>
            <a href="{{ route('lgu.directory.establishments.show', $report->listing) }}" class="mt-2 inline-flex font-semibold text-primary-700 hover:underline">Open {{ $report->listing->lst_name }} in Tourism Directory</a>
        </section>
    @elseif ($isDraft)
        @can('submit', $report)
            <section class="mt-4 rounded-md border border-primary-300 bg-sand-0 p-4" aria-label="Next action">
                <p class="text-sm text-sand-600">This paper report is a draft. Check the Report Preview against the paper report, then submit it for review and verification.</p>
                <form method="POST" action="{{ route('lgu.monthlyReports.submit', ['monthlyArrivalReport' => $report, 'show' => $show, ...$listQuery]) }}" class="mt-3" data-submit-once>
                    @csrf
                    @method('PATCH')
                    <button
                        type="button"
                        data-confirm-trigger
                        data-confirm-title="Submit this encoded report?"
                        data-confirm-message="Confirm the encoded numbers match the physical report. After submitting, the draft can no longer be edited and the report still needs to be verified."
                        data-confirm-label="Submit"
                        class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900"
                    >
                        <i class="ti ti-send" aria-hidden="true"></i>
                        Submit
                    </button>
                </form>
            </section>
        @endcan
    @elseif (! $isVerified && ! $isForCorrection)
        <section class="mt-4 rounded-md border border-primary-300 bg-sand-0 p-4" aria-label="Next action">
            <div class="flex flex-wrap items-center gap-3">
                @can('verify', $report)
                    <form method="POST" action="{{ route('lgu.monthlyReports.verify', $report) }}" data-submit-once>
                        @csrf
                        @method('PATCH')
                        <button
                            type="button"
                            data-confirm-trigger
                            data-confirm-title="Verify this report?"
                            data-confirm-message="Confirm the encoded numbers match {{ $isManualPaper ? 'the physical report' : 'the recorded arrivals below' }} before verifying."
                            data-confirm-label="Verify Report"
                            data-confirm-tone="success"
                            class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900"
                        >
                            <i class="ti ti-check" aria-hidden="true"></i>
                            Verify Report
                        </button>
                    </form>
                @endcan

                @can('returnForCorrection', $report)
                    <button type="button" data-modal-open="return-report-modal" class="btn-warning px-4 py-2.5 text-sm">
                        <i class="ti ti-arrow-back-up" aria-hidden="true"></i>
                        Return for Correction
                    </button>
                @endcan
            </div>
            @if ($isManualPaper)
                <p class="mt-2 text-sm text-sand-600">Your office encoded this paper report, so if a figure is wrong, fix it with Edit / Correct, then verify.</p>
            @endif
        </section>

        @can('returnForCorrection', $report)
            <x-dashboard.modal id="return-report-modal" title="Return for Correction" :open="$errors->has('remarks')">
                <form id="return-report-form" method="POST" action="{{ route('lgu.monthlyReports.return', ['monthlyArrivalReport' => $report, 'show' => $show]) }}" class="flex flex-col gap-3" data-submit-once>
                    @csrf
                    @method('PATCH')
                    <p class="text-sm text-sand-700">The establishment will see these remarks, fix its arrival records, and resubmit the report.</p>
                    <label for="return-remarks" class="text-xs font-semibold text-sand-700">Remarks <span class="text-danger" aria-hidden="true">*</span></label>
                    <textarea id="return-remarks" name="remarks" rows="3" required maxlength="2000" placeholder="What needs to be corrected?" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">{{ old('remarks') }}</textarea>
                    @error('remarks')
                        <p class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </form>
                <x-slot:footer>
                    <button type="button" data-modal-close class="rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">Cancel</button>
                    <button type="submit" form="return-report-form" class="btn-warning bg-warning-bg px-4 py-2 text-sm">Return</button>
                </x-slot:footer>
            </x-dashboard.modal>
        @endcan
    @endif

    @if ($nextReport)
        <p class="mt-4 text-sm">
            <a href="{{ route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $nextReport, 'show' => $show]) }}" class="inline-flex items-center gap-1.5 font-semibold text-primary-700 hover:text-primary-900">
                Next report to review: {{ $nextReport->listing?->lst_name }}
                <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        </p>
    @endif

    @if ($isManualPaper)
        <p class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm">
            @if ($nextListing)
                <a href="{{ route('lgu.monthlyReports.manualEntry', ['listing' => $nextListing, 'period' => $period, ...$listQuery]) }}" class="font-semibold text-primary-700 hover:underline">Next paper report to encode: {{ $nextListing->lst_name }}</a>
            @endif
            <a href="{{ route('lgu.monthlyReports.manualEntry.index', ['period' => $period, ...$listQuery]) }}" class="font-semibold text-primary-700 hover:underline">Manual Entry for {{ $report->mar_period_month->format('F Y') }}</a>
        </p>
    @endif

    @if ($locked && $isSubmittedOrVerified)
        <div class="mt-6 flex items-center gap-2 rounded-md border border-sand-300 bg-sand-100 px-4 py-3 text-sm font-semibold text-sand-700">
            <i class="ti ti-lock" aria-hidden="true"></i>
            This report is part of a municipal report already with PTO, so it can no longer be corrected here.
        </div>
    @endif

    <x-dashboard.tabs sync="view" panel-host="#lgu-report-panels" :tabs="[
        ['label' => 'Report Details', 'panel' => 'details', 'active' => $activeView === 'details', 'icon' => 'ti-list-details'],
        ['label' => 'Report Preview', 'panel' => 'a4', 'active' => $activeView === 'a4', 'icon' => 'ti-file-description'],
    ]" />

    <div id="lgu-report-panels">
    <div data-tab-panel="details" @class(['hidden' => $activeView !== 'details'])>
    @if ($balanceErrors !== [])
        <div class="mt-6 rounded-md border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning">
            <p class="font-semibold">Check these totals before verifying — PTO will not accept a municipal report whose columns don't add up:</p>
            <ul class="mt-1 list-disc pl-5 text-xs">
                @foreach ($balanceErrors as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-dashboard.kpi-card label="Total Visitors" :value="number_format($report->mar_total_visitors)" tone="neutral" />
        <div class="rounded-md border border-sand-200 bg-sand-0 p-4">
            <p class="text-xs font-medium text-sand-500">Source</p>
            <p class="mt-1.5"><x-dashboard.status-badge :tone="$report->mar_submission_source->badgeTone()">{{ $report->mar_submission_source->label() }}</x-dashboard.status-badge></p>
        </div>
    </div>

    <div class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
        <h2 class="font-display text-base font-bold text-sand-900">Visitor Breakdown</h2>
        <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach ([
                'Sex' => ['Male' => $report->mar_party_male, 'Female' => $report->mar_party_female],
                'Origin' => ['Local' => $report->mar_party_local, 'Foreign' => $report->mar_party_foreign],
                'Age group' => ['Adults' => $report->mar_party_adults, 'Children' => $report->mar_party_children, 'Seniors' => $report->mar_party_seniors],
            ] as $groupLabel => $groupValues)
                <div class="rounded-md border border-sand-200 p-4">
                    <h3 class="text-xs font-semibold text-sand-500 uppercase">{{ $groupLabel }}</h3>
                    <dl class="mt-2 space-y-1 text-sm">
                        @foreach ($groupValues as $label => $value)
                            <div class="flex justify-between gap-3">
                                <dt class="text-sand-700">{{ $label }}</dt>
                                <dd class="font-semibold text-sand-900">{{ number_format($value) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>

        <x-dashboard.residence-breakdown :report="$report" />

        @if ($originBreakdown['withinProvince'] > 0 || $originBreakdown['outsideProvince'] > 0 || $originBreakdown['topForeignCountries']->isNotEmpty())
            <div class="mt-5 border-t border-sand-200 pt-5">
                <h3 class="font-display text-sm font-bold text-sand-900">Local Guest Origin</h3>
                <dl class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">Within Davao Oriental</dt>
                        <dd class="mt-1 text-sm text-sand-800">{{ number_format($originBreakdown['withinProvince']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">Outside Davao Oriental</dt>
                        <dd class="mt-1 text-sm text-sand-800">{{ number_format($originBreakdown['outsideProvince']) }}</dd>
                    </div>
                </dl>

                @if ($originBreakdown['topOriginPlaces']->isNotEmpty())
                    <div class="mt-4">
                        <p class="text-xs font-semibold text-sand-500 uppercase">Top Origin Provinces</p>
                        <ul class="mt-1.5 flex flex-col gap-1 text-sm text-sand-800">
                            @foreach ($originBreakdown['topOriginPlaces'] as $place => $count)
                                <li class="flex items-center justify-between">
                                    <span>{{ $place }}</span>
                                    <span class="font-semibold">{{ number_format($count) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($originBreakdown['topForeignCountries']->isNotEmpty())
                    <div class="mt-4">
                        <p class="text-xs font-semibold text-sand-500 uppercase">Top Foreign Countries</p>
                        <ul class="mt-1.5 flex flex-col gap-1 text-sm text-sand-800">
                            @foreach ($originBreakdown['topForeignCountries'] as $country => $count)
                                <li class="flex items-center justify-between">
                                    <span>{{ $country }}</span>
                                    <span class="font-semibold">{{ number_format($count) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        <dl class="mt-5 grid grid-cols-1 gap-4 border-t border-sand-200 pt-5 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-semibold text-sand-500 uppercase">Submitted</dt>
                <dd class="mt-1 text-sm text-sand-800">
                    @if ($report->mar_submitted_at)
                        {{ $report->submitter->usr_name ?? '—' }} · {{ $report->mar_submitted_at->format('M j, Y g:i A') }}
                    @else
                        Not yet submitted
                    @endif
                </dd>
            </div>
            @if ($report->mar_verified_at)
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">Verified</dt>
                    <dd class="mt-1 text-sm text-sand-800">{{ $report->verifier->usr_name ?? '—' }} · {{ $report->mar_verified_at->format('M j, Y g:i A') }}</dd>
                </div>
            @endif
        </dl>
    </div>

    @if ($report->arrivals->isNotEmpty())
        <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
            <h2 class="border-b border-sand-200 px-5 py-4 font-display text-base font-bold text-sand-900">Underlying Arrivals ({{ $report->arrivals->count() }})</h2>
            <table class="w-full min-w-[600px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Visit Type</th>
                        <th class="px-4 py-3">Party Size</th>
                        <th class="px-4 py-3">Logged Via</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($report->arrivals as $arrival)
                        <tr>
                            <td class="px-4 py-3 text-sand-700">{{ $arrival->arr_date->format('M j, Y') }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $arrival->arr_visit_type ?? '—' }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $arrival->arr_party_size }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $arrival->arr_source?->label() ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </div>

    {{-- Report Preview: the same official A4 layout used for printing and for the municipal report. --}}
    <div data-tab-panel="a4" @class(['hidden' => $activeView !== 'a4'])>
        <x-dashboard.report-preview-frame
            frame-id="lgu-report-preview-frame"
            :preview-url="route('lgu.monthlyReports.preview', $report)"
            :pdf-url="route('lgu.monthlyReports.pdf', $report)"
            :dta-url="$dtaOneUrl"
        />
    </div>
    </div>

    @if ($history->isNotEmpty())
        <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
            <h2 class="border-b border-sand-200 px-5 py-4 font-display text-base font-bold text-sand-900">Verification History</h2>
            <table class="w-full min-w-[640px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Action</th>
                        <th class="px-4 py-3">By</th>
                        <th class="px-4 py-3">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($history as $entry)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap text-sand-700">{{ $entry['when']->format('M j, Y g:i A') }}</td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="$entry['tone']">{{ $entry['action'] }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-sand-700">{{ $entry['actor'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-sand-600">
                                {{ $entry['reason'] ?? '—' }}
                                @if ($entry['changes'] !== [])
                                    <ul class="mt-1 flex flex-col gap-0.5 text-xs text-sand-500">
                                        @foreach ($entry['changes'] as $strChange)
                                            <li>{{ $strChange }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.dashboard>
