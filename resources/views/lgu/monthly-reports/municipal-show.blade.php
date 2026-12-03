{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: View Municipal Report — the LGU's own consolidated report for
    one month: where it stands, the next action, how the total is built
    (live, stored at submission, and document totals side by side), every
    establishment grouped by what it needs, the documents, PTO's return
    remarks and the submission history. Nothing here is typed or recalculated.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    use App\Enums\MonthlyReportStatus;
    use App\Models\MunicipalReport;

    $period = $month->format('Y-m');
    $municipalReport = $summary['municipalReport'];
    $isReturned = $municipalReport?->mrp_status === MunicipalReport::STATUS_RETURNED;
    $isApproved = $municipalReport?->mrp_status === MunicipalReport::STATUS_APPROVED;
    $isSent = $summary['isSentToPto'];
    $statusTone = fn (string $status) => match ($status) {
        'Verified' => 'success',
        'For Review' => 'warning',
        'Submitted' => 'info',
        'Draft' => 'neutral',
        default => 'danger',
    };

    $stepStates = match (true) {
        $isApproved => ['done', 'done', 'done'],
        $isSent => ['done', 'done', 'current'],
        $summary['canSubmit'] => ['done', 'current', 'pending'],
        default => ['current', 'pending', 'pending'],
    };
    $steps = array_map(fn ($label, $state) => ['label' => $label, 'state' => $state], ['Review establishments', 'Send to PTO', 'PTO verification'], $stepStates);

    $draftCount = $rows->filter(fn ($row) => $row['report']?->mar_status === MonthlyReportStatus::Draft)->count();
    $submissionsShow = match (true) {
        $summary['awaitingReviewCount'] > 0 => 'review',
        $summary['forCorrectionCount'] > 0 => 'returned',
        $draftCount > 0 => 'draft',
        default => null,
    };
    $submissionsUrl = route('lgu.monthlyReports.index', ['period' => $period, 'show' => $submissionsShow]);

    $lateIds = $late->map(fn ($row) => $row['report']->mar_id)->all();
    $excludedIds = $excluded->map(fn ($row) => $row['report']->mar_id)->all();
    $totalsDiffer = $documentTotal !== $summary['verifiedTotal']
        || ($isSent && (int) $municipalReport->mrp_total_arrivals !== $documentTotal);

    $rowGroups = [
        'Verified' => $rows->filter(fn ($row) => $row['report']?->mar_status === MonthlyReportStatus::Verified),
        'Needs action' => $rows->filter(fn ($row) => $row['report'] && $row['report']->mar_status !== MonthlyReportStatus::Verified),
        'Not Submitted' => $rows->filter(fn ($row) => ! $row['report']),
    ];

    $hasDocuments = $summary['verifiedCount'] > 0 || $municipalReport;
    $primaryButton = 'inline-flex items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900';
    $secondaryButton = 'inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300';
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], ['Municipal Reports', route('lgu.monthlyReports.municipal', ['year' => $month->year, 'section' => 'records'])], [$month->format('F Y'), null]]">

    <x-dashboard.page-header
        :title="'Municipal Report — '.$month->format('F Y')"
        description="{{ $municipality }}'s consolidated monthly tourism report, generated from verified establishment reports."
    >
        <x-slot:actions>
            <x-dashboard.status-badge :tone="$summary['statusTone']">{{ $summary['status'] }}</x-dashboard.status-badge>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6">
        <x-dashboard.workflow-steps :steps="$steps" />
    </div>

    {{-- Shown whenever PTO has returned it, whatever else is still open. --}}
    @if ($isReturned)
        <section class="mt-4 rounded-md border-2 border-danger/40 bg-danger-bg px-5 py-4 text-sm text-danger" aria-labelledby="pto-return-heading">
            <h2 id="pto-return-heading" class="flex items-center gap-2 font-display text-base font-bold"><i class="ti ti-arrow-back-up" aria-hidden="true"></i> Returned by PTO for clarification</h2>
            <p class="mt-2 text-base">Remarks: {{ $municipalReport->mrp_remarks ?: '—' }}</p>
            <p class="mt-2 text-sand-800">Correct the affected establishment reports under Establishment Submissions (each correction needs re-verification), then come back here and resubmit.</p>
        </section>
    @endif

    <section class="mt-4 rounded-md border border-primary-300 bg-sand-0 p-5" aria-labelledby="next-step-heading">
        <h2 id="next-step-heading" class="font-display text-base font-bold text-sand-900">What to do next</h2>
        @if ($isApproved)
            <p class="mt-1 text-sm text-sand-700">PTO verified this report. Nothing more is needed; its establishment reports are locked.</p>
        @elseif ($isSent)
            <p class="mt-1 text-sm text-sand-700">
                {{ $summary['status'] }} — sent by {{ $municipalReport->submitter->usr_name ?? '—' }}. Wait for PTO's decision. The reports in it cannot be corrected unless PTO returns it.
            </p>
        @elseif ($summary['pendingCount'] > 0)
            <p class="mt-1 text-sm text-sand-700">{{ $summary['pendingCount'] }} establishment report(s) still need review or correction before this report can be submitted.</p>
            <a href="{{ $submissionsUrl }}" class="mt-3 {{ $primaryButton }}">Go to Establishment Submissions</a>
        @elseif ($summary['canSubmit'])
            <p class="mt-1 text-sm text-sand-700">Ready for submission. Check the Report Preview and the totals below, then send it.</p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('lgu.monthlyReports.consolidate') }}" data-submit-once>
                    @csrf
                    <input type="hidden" name="period_month" value="{{ $period }}">
                    <button
                        type="button"
                        data-confirm-trigger
                        data-confirm-title="Submit this municipal report to PTO?"
                        data-confirm-message="This sends {{ $municipality }}'s {{ $month->format('F Y') }} report ({{ number_format($summary['verifiedTotal']) }} verified arrivals from {{ $summary['verifiedCount'] }} establishment report(s)) to PTO.{{ $documentTotal !== $summary['verifiedTotal'] ? ' The documents will show '.number_format($documentTotal).'; see How this total is built.' : '' }} Make sure you have checked the Report Preview."
                        data-confirm-label="{{ $isReturned ? 'Resubmit to PTO' : 'Submit to PTO' }}"
                        class="{{ $primaryButton }}"
                    >
                        <i class="ti ti-send" aria-hidden="true"></i>
                        {{ $isReturned ? 'Resubmit to PTO' : 'Submit to PTO' }}
                    </button>
                </form>
                <a href="{{ route('lgu.monthlyReports.municipal.preview', $period) }}" class="{{ $secondaryButton }}">Report Preview</a>
            </div>
        @else
            <p class="mt-1 text-sm text-sand-700">No verified establishment reports for this month yet.</p>
            <a href="{{ $submissionsUrl }}" class="mt-3 {{ $primaryButton }}">Go to Establishment Submissions</a>
        @endif

        @if ($isSent || $summary['pendingCount'] === 0)
            @if ($isSent || $summary['canSubmit'])
                <p class="mt-3 text-sm"><a href="{{ route('lgu.monthlyReports.index', ['period' => $period]) }}" class="font-semibold text-primary-700 hover:underline">Establishment Submissions for {{ $month->format('F Y') }}</a></p>
            @endif
        @endif
    </section>

    @if ($balanceErrors !== [] && ! $summary['isSentToPto'])
        <div class="mt-4 rounded-md border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">
            <p class="font-semibold">PTO cannot verify a report whose columns don't add up. Correct these establishment reports first:</p>
            <ul class="mt-1 list-disc pl-5 text-xs">
                @foreach ($balanceErrors as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="totals-heading">
        <h2 id="totals-heading" class="font-display text-base font-bold text-sand-900">How this total is built</h2>
        <dl class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="rounded-md border border-sand-200 p-4">
                <dt class="text-xs font-semibold text-sand-500 uppercase">Live municipal total</dt>
                <dd class="mt-1 font-display text-2xl font-extrabold text-sand-900">{{ number_format($summary['verifiedTotal']) }}</dd>
                <dd class="text-xs text-sand-500">All Verified establishment reports right now: {{ $summary['verifiedCount'] }} of {{ $summary['establishmentCount'] }} establishments verified.</dd>
            </div>
            <div class="rounded-md border border-sand-200 p-4">
                <dt class="text-xs font-semibold text-sand-500 uppercase">Stored submission total</dt>
                <dd class="mt-1 font-display text-2xl font-extrabold text-sand-900">{{ $municipalReport ? number_format($municipalReport->mrp_total_arrivals) : '—' }}</dd>
                <dd class="text-xs text-sand-500">
                    @if (! $municipalReport)
                        Captured when you submit to PTO. Not submitted yet.
                    @elseif ($isReturned)
                        From the submission PTO returned. Resubmitting captures it again.
                    @else
                        Captured when this report was submitted to PTO.
                    @endif
                </dd>
            </div>
            <div class="rounded-md border border-sand-200 p-4">
                <dt class="text-xs font-semibold text-sand-500 uppercase">Official document total</dt>
                <dd class="mt-1 font-display text-2xl font-extrabold text-sand-900">{{ number_format($documentTotal) }}</dd>
                <dd class="text-xs text-sand-500">
                    {{ $isApproved ? 'The frozen PTO copy, used by the preview, PDF and DTA-2M.' : 'Used by the preview, PDF and DTA-2M'.($isSent ? ' of the submitted report.' : '; it would be sent as it stands.') }}
                </dd>
            </div>
        </dl>

        @if ($totalsDiffer)
            <p class="mt-4 flex items-start gap-2 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm font-semibold text-sand-900">
                <i class="ti ti-alert-triangle mt-0.5 text-warning" aria-hidden="true"></i>
                These totals are not the same. {{ $late->isNotEmpty() || $excluded->isNotEmpty() ? 'The establishments responsible are listed below.' : 'Check the establishment reports and the documents before relying on one figure.' }}
            </p>
        @endif

        @if ($late->isNotEmpty())
            <div class="mt-4 text-sm">
                <h3 class="font-semibold text-sand-900">Verified after submission — not included in the submitted copy</h3>
                <p class="text-xs text-sand-500">These were not sent to PTO. {{ $isApproved ? 'There is no resubmission from this screen for a verified report.' : 'If PTO returns the report, resubmitting includes the reports that are Verified then.' }}</p>
                <ul class="mt-2 divide-y divide-sand-100">
                    @foreach ($late as $row)
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <a href="{{ route('lgu.monthlyReports.show', $row['report']) }}" class="text-primary-700 hover:underline">{{ $row['listing']->lst_name }}</a>
                            <span class="font-semibold text-sand-900">{{ number_format($row['report']->mar_total_visitors) }} visitors</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($excluded->isNotEmpty())
            <div class="mt-4 text-sm">
                <h3 class="font-semibold text-sand-900">Verified, but left out of the documents</h3>
                <p class="text-xs text-sand-500">Counted in the live{{ $municipalReport ? ' and stored totals' : ' total' }}, not in the official documents.</p>
                <ul class="mt-2 divide-y divide-sand-100">
                    @foreach ($excluded as $row)
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <span>
                                <a href="{{ route('lgu.monthlyReports.show', $row['report']) }}" class="text-primary-700 hover:underline">{{ $row['listing']->lst_name }}</a>
                                <span class="block text-xs text-sand-600">{{ $row['reason'] }}</span>
                            </span>
                            <span class="font-semibold text-sand-900">{{ number_format($row['report']->mar_total_visitors) }} visitors</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p class="mt-4 text-xs text-sand-600">
            Not counted in any total: {{ $summary['awaitingReviewCount'] }} to review · {{ $summary['forCorrectionCount'] }} returned · {{ $draftCount }} paper draft(s) · {{ $summary['notSubmittedCount'] }} not submitted. A missing report is never counted as zero.
        </p>
    </section>

    <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
        <div class="border-b border-sand-200 px-5 py-4">
            <h2 class="font-display text-base font-bold text-sand-900">Establishment Breakdown</h2>
            <p class="text-xs text-sand-500">Verified reports are added to the live total automatically. Press an establishment name to open its report.</p>
        </div>
        <table class="w-full min-w-[1000px] border-collapse text-sm">
            <thead>
                <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                    <th class="px-4 py-3">Establishment</th>
                    <th class="px-4 py-3">Source</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Male</th>
                    <th class="px-4 py-3 text-right">Female</th>
                    <th class="px-4 py-3 text-right">Local</th>
                    <th class="px-4 py-3 text-right">Foreign</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3">Verified By</th>
                    <th class="px-4 py-3">In Documents</th>
                </tr>
            </thead>
            @foreach ($rowGroups as $groupLabel => $groupRows)
                @continue($groupRows->isEmpty())
                <tbody class="divide-y divide-sand-100">
                    <tr class="bg-sand-100">
                        <th colspan="10" scope="colgroup" class="px-4 py-2 text-left text-xs font-bold text-sand-700">{{ $groupLabel }} ({{ $groupRows->count() }})</th>
                    </tr>
                    @foreach ($groupRows as $row)
                        @php
                            $report = $row['report'];
                            $isCounted = $report && $report->mar_status === MonthlyReportStatus::Verified;
                            $inDocuments = match (true) {
                                ! $report => 'No — Not Submitted',
                                ! $isCounted => 'Not yet — awaiting verification',
                                in_array($report->mar_id, $lateIds, true) => 'No — verified after submission',
                                in_array($report->mar_id, $excludedIds, true) => 'No — see above',
                                default => 'Yes',
                            };
                        @endphp
                        <tr @class(['text-sand-500' => ! $isCounted])>
                            <td class="px-4 py-3">
                                @if ($report)
                                    <a href="{{ route('lgu.monthlyReports.show', $report) }}" class="font-medium text-sand-900 hover:text-primary-700">{{ $row['listing']->lst_name }}</a>
                                @else
                                    <span class="font-medium text-sand-900">{{ $row['listing']->lst_name }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $report?->mar_submission_source->label() ?? '—' }}</td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="$statusTone($row['status'])">{{ $row['status'] }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-right">{{ $report ? number_format($report->mar_party_male) : '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ $report ? number_format($report->mar_party_female) : '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ $report ? number_format($report->mar_party_local) : '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ $report ? number_format($report->mar_party_foreign) : '—' }}</td>
                            <td class="px-4 py-3 text-right font-semibold">{{ $report ? number_format($report->mar_total_visitors) : '—' }}</td>
                            <td class="px-4 py-3 text-xs">{{ $isCounted ? ($report->verifier->usr_name ?? '—').' · '.$report->mar_verified_at?->format('M j') : '—' }}</td>
                            <td class="px-4 py-3 text-xs">{{ $inDocuments }}</td>
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
            <tfoot>
                <tr class="border-t-2 border-sand-300 bg-sand-50 font-semibold text-sand-900">
                    <td class="px-4 py-3" colspan="3">Municipal Total (verified reports only) — live</td>
                    <td class="px-4 py-3 text-right">{{ number_format($summary['verifiedReports']->sum('mar_party_male')) }}</td>
                    <td class="px-4 py-3 text-right">{{ number_format($summary['verifiedReports']->sum('mar_party_female')) }}</td>
                    <td class="px-4 py-3 text-right">{{ number_format($summary['verifiedReports']->sum('mar_party_local')) }}</td>
                    <td class="px-4 py-3 text-right">{{ number_format($summary['verifiedReports']->sum('mar_party_foreign')) }}</td>
                    <td class="px-4 py-3 text-right">{{ number_format($summary['verifiedTotal']) }}</td>
                    <td class="px-4 py-3" colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="documents-heading">
        <h2 id="documents-heading" class="font-display text-base font-bold text-sand-900">Documents — {{ $month->format('F Y') }}</h2>
        @if (! $hasDocuments)
            <p class="mt-2 text-sm text-sand-500">Documents are available once a report is verified.</p>
        @else
            <div class="mt-3 grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <h3 class="text-sm font-semibold text-sand-800">iTOUR municipal report</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <a href="{{ route('lgu.monthlyReports.municipal.preview', $period) }}" class="{{ $secondaryButton }}"><i class="ti ti-file-description" aria-hidden="true"></i> Report Preview</a>
                        <a href="{{ route('lgu.monthlyReports.municipal.pdf', $period) }}" class="{{ $secondaryButton }}"><i class="ti ti-download" aria-hidden="true"></i> Download PDF</a>
                    </div>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-sand-800">Municipal Tourist Arrival Report (DOT Form DTA-2M)</h3>
                    @if ($hasDocumentRows)
                        <div class="mt-2 flex flex-wrap gap-2">
                            <a href="{{ route('lgu.monthlyReports.municipal.dta.preview', $period) }}" class="{{ $secondaryButton }}">Preview DTA-2M</a>
                            <a href="{{ route('lgu.monthlyReports.municipal.dta.pdf', $period) }}" class="{{ $secondaryButton }}">DTA-2M PDF</a>
                            <a href="{{ route('lgu.monthlyReports.municipal.dta', $period) }}" class="{{ $secondaryButton }}"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i> Download Municipal Tourist Arrival Report (Excel)</a>
                        </div>
                    @else
                        <p class="mt-2 text-sm text-sand-500">No establishment report is eligible for this form.</p>
                    @endif
                    <p class="mt-2 text-sm"><a href="{{ route('lgu.monthlyReports.officialReports', ['period' => $period]) }}" class="font-semibold text-primary-700 hover:underline">Open {{ $month->format('F Y') }} in Official DOT Reports</a></p>
                </div>
            </div>
        @endif
    </section>

    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-md border border-sand-200 bg-sand-0 p-5">
            <h2 class="font-display text-base font-bold text-sand-900">Visitor Classifications</h2>
            <dl class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ([
                    'Male' => $visitorBreakdown['male'],
                    'Female' => $visitorBreakdown['female'],
                    'Adults' => $visitorBreakdown['adults'],
                    'Children' => $visitorBreakdown['children'],
                    'Seniors' => $visitorBreakdown['seniors'],
                    'Local' => $visitorBreakdown['local'],
                    'Foreign' => $visitorBreakdown['foreign'],
                    'Total' => $visitorBreakdown['total'],
                ] as $label => $value)
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">{{ $label }}</dt>
                        <dd class="mt-1 text-sm font-semibold text-sand-900">{{ number_format($value) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-3 text-xs text-sand-500">From verified establishment reports only.</p>
        </div>

        <div class="rounded-md border border-sand-200 bg-sand-0 p-5">
            <h2 class="font-display text-base font-bold text-sand-900">Report Information</h2>
            <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">Reference No.</dt>
                    <dd class="mt-1 text-sand-800">{{ $municipalReport ? sprintf('MRP-%06d', $municipalReport->mrp_id) : 'Assigned when submitted' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">Submitted By</dt>
                    <dd class="mt-1 text-sand-800">{{ $municipalReport ? ($municipalReport->submitter->usr_name ?? '—') : 'Not yet' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">Last Updated</dt>
                    <dd class="mt-1 text-sand-800">{{ $municipalReport ? $municipalReport->mrp_updated_at->format('M j, Y g:i A') : 'Not yet' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">PTO Review</dt>
                    <dd class="mt-1 text-sand-800">{{ $municipalReport?->mrp_reviewed_at ? ($municipalReport->reviewer->usr_name ?? 'PTO').' · '.$municipalReport->mrp_reviewed_at->format('M j, Y') : 'Not yet' }}</dd>
                </div>
                @if ($municipalReport?->mrp_verification_code)
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">Verification Code</dt>
                        <dd class="mt-1 font-mono text-sand-800">{{ $municipalReport->mrp_verification_code }}</dd>
                    </div>
                @endif
                @if ($municipalReport && $municipalReport->mrp_revision_number > 1)
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">Revision</dt>
                        <dd class="mt-1 text-sand-800">No. {{ $municipalReport->mrp_revision_number }}</dd>
                    </div>
                @endif
            </dl>
        </div>
    </div>

    @if ($history->isNotEmpty())
        <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
            <h2 class="border-b border-sand-200 px-5 py-4 font-display text-base font-bold text-sand-900">Submission History</h2>
            <table class="w-full min-w-[640px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Action</th>
                        <th class="px-4 py-3">By</th>
                        <th class="px-4 py-3">Reason / Remarks</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($history as $entry)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap text-sand-700">{{ $entry->opl_created_at->format('M j, Y g:i A') }}</td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="\App\Models\OperationLog::badgeTone($entry->opl_action)">{{ ucfirst(str_replace('_', ' ', $entry->opl_action)) }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-sand-700">{{ $entry->user->usr_name ?? '—' }}</td>
                            <td class="px-4 py-3 text-sand-600">{{ $entry->opl_reason ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.dashboard>
