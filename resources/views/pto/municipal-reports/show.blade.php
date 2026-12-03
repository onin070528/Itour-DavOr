{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO review of one municipal report — status, next action
    (Verify / Return for Clarification), warnings, the stored and document
    totals side by side, the establishment reports, the documents, details
    and history. PTO never re-encodes establishment data.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    use App\Models\MunicipalReport;

    $statusTone = match ($report->mrp_status) {
        'APPROVED' => 'success',
        'SUBMITTED', 'REVIEWED' => 'warning',
        'RETURNED' => 'danger',
        default => 'neutral',
    };
    $statusLabel = \App\Http\Controllers\Pto\MunicipalReportsController::statusLabel($report->mrp_status);
    $isVerified = $report->mrp_status === MunicipalReport::STATUS_APPROVED;
    $isReturned = $report->mrp_status === MunicipalReport::STATUS_RETURNED;
    $isPending = $report->isAwaitingPtoDecision();
    $monthName = $report->mrp_period_start->format('F Y');
    $period = $report->mrp_period_start->format('Y-m');
    $monthQuery = ['year' => $report->mrp_period_start->year, 'month' => $report->mrp_period_start->month];

    $stepStates = match (true) {
        $isVerified => ['done', 'done', 'done'],
        $isPending => ['done', 'current', 'pending'],
        default => ['current', 'pending', 'pending'],
    };
    $steps = array_map(fn ($label, $state) => ['label' => $label, 'state' => $state], ['LGU submission', 'PTO review', 'Verified'], $stepStates);

    $totalsDiffer = $documentTotal !== null && $documentTotal !== (int) $report->mrp_total_arrivals;
    $excluded = $documentIds === null ? collect() : $establishmentReports->reject(fn ($item) => in_array($item->mar_id, $documentIds, true));
    $excludedReason = $isVerified ? 'Not listed in the frozen copy' : 'Not eligible under the current QR check-in eligibility rule';
    $secondaryButton = 'inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300';
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')" :trail="[['Reports', null], ['LGU Submissions', route('pto.municipalReports.index', [...$monthQuery, ...$listQuery])], [$report->mrp_municipality.' — '.$monthName, null]]">
    <x-dashboard.page-header
        :title="$report->mrp_municipality.' — LGU Consolidated Report'"
        :description="$report->mrp_period_start->format('F j, Y').' to '.$report->mrp_period_end->format('F j, Y')"
    >
        <x-slot:actions>
            <x-dashboard.status-badge :tone="$statusTone">{{ $statusLabel }}</x-dashboard.status-badge>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6">
        <x-dashboard.workflow-steps :steps="$steps" />
    </div>

    @if ($newerRevision)
        <p class="mt-4 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
            The LGU has resubmitted this month, so this is an earlier revision.
            <a href="{{ route('pto.municipalReports.show', ['municipalReport' => $newerRevision, ...$listQuery]) }}" class="font-semibold text-primary-700 hover:underline">Open the newer revision</a>
        </p>
    @endif

    <section class="mt-4 rounded-md border border-primary-300 bg-sand-0 p-5" aria-labelledby="next-step-heading">
        <h2 id="next-step-heading" class="font-display text-base font-bold text-sand-900">What to do next</h2>

        @if ($isVerified)
            <p class="mt-1 text-sm text-sand-700">This report has been verified and is now read-only. Only a fresh LGU resubmission can reopen it.</p>
        @elseif (! $isPending)
            <p class="mt-1 text-sm text-sand-700">
                {{ $isReturned
                    ? 'This report was returned to the LGU for clarification. It can be verified or returned again only after the LGU corrects and resubmits it.'
                    : 'This report has not been submitted for review yet.' }}
            </p>
        @else
            <p class="mt-1 text-sm text-sand-700">Check the totals, establishments and documents below, then verify the report or return it for clarification.</p>

            @if ($balanceErrors !== [])
                <div class="mt-3 rounded-md border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">
                    <p class="font-semibold">This report cannot be verified yet: a group of columns adds up to more than its total. Return it for clarification.</p>
                    <ul class="mt-1 list-disc pl-5 text-xs">
                        @foreach ($balanceErrors as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mt-3 flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('pto.municipalReports.approve', $report) }}" data-submit-once>
                    @csrf
                    @method('PATCH')
                    <button
                        type="button"
                        data-confirm-trigger
                        data-confirm-title="Verify this report?"
                        data-confirm-message="{{ $report->mrp_municipality }}'s report for {{ $monthName }} will be marked Verified and accepted into the official provincial totals.{{ $totalsDiffer ? ' Note: its stored total ('.number_format($report->mrp_total_arrivals).') and document total ('.number_format($documentTotal).') differ.' : '' }}"
                        data-confirm-label="Verify"
                        @disabled($balanceErrors !== [])
                        class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <i class="ti ti-check" aria-hidden="true"></i>
                        Verify
                    </button>
                </form>

                <button type="button" data-modal-open="return-report-modal" class="btn-warning px-4 py-2.5 text-sm">
                    <i class="ti ti-arrow-back-up" aria-hidden="true"></i>
                    Return for Clarification
                </button>
            </div>
        @endif

        @if ($report->mrp_remarks)
            <div @class(['mt-4 rounded-md border p-4', 'border-danger/30 bg-danger-bg' => $isReturned, 'border-sand-200 bg-sand-50' => ! $isReturned])>
                <p class="text-xs font-semibold text-sand-600 uppercase">{{ $isReturned ? 'PTO Remarks' : 'From an earlier return' }}</p>
                <p class="mt-1.5 text-sm leading-relaxed text-sand-800">{{ $report->mrp_remarks }}</p>
            </div>
        @endif

        <p class="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-sm">
            @if ($nextReport)
                <a href="{{ route('pto.municipalReports.show', ['municipalReport' => $nextReport, ...$listQuery]) }}" class="font-semibold text-primary-700 hover:underline">Next report to review: {{ $nextReport->mrp_municipality }}</a>
            @endif
            <a href="{{ route('pto.monthlyReports.index', ['period' => $period, 'municipality_id' => $report->mun_id]) }}" class="font-semibold text-primary-700 hover:underline">View in Provincial Reports</a>
        </p>
    </section>

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="totals-heading">
        <h2 id="totals-heading" class="font-display text-base font-bold text-sand-900">Totals</h2>
        <dl class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="rounded-md border border-sand-200 p-4">
                <dt class="text-xs font-semibold text-sand-500 uppercase">Stored submission total</dt>
                <dd class="mt-1 font-display text-2xl font-extrabold text-sand-900">{{ number_format($report->mrp_total_arrivals) }}</dd>
                <dd class="text-xs text-sand-500">Captured when the LGU submitted this report.</dd>
            </div>
            <div class="rounded-md border border-sand-200 p-4">
                <dt class="text-xs font-semibold text-sand-500 uppercase">Official document total</dt>
                @if ($documentTotal === null)
                    <dd class="mt-1 text-sm font-semibold text-sand-900">No frozen copy saved</dd>
                    <dd class="text-xs text-sand-500">This verified report has no saved copy to compare, so no document total is shown.</dd>
                @else
                    <dd class="mt-1 font-display text-2xl font-extrabold text-sand-900">{{ number_format($documentTotal) }}</dd>
                    <dd class="text-xs text-sand-500">{{ $isVerified ? 'From the copy frozen when the report was verified.' : 'As the Official Report preview calculates it now.' }}</dd>
                @endif
            </div>
        </dl>

        @if ($totalsDiffer)
            <p class="mt-4 flex items-start gap-2 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm font-semibold text-sand-900">
                <i class="ti ti-alert-triangle mt-0.5 text-warning" aria-hidden="true"></i>
                These totals are not the same. {{ $excluded->isNotEmpty() ? 'The establishments left out of the documents are marked below.' : 'Check the establishment reports and the documents before relying on one figure.' }}
            </p>
        @endif

        @if ($comparison)
            <p class="mt-3 text-xs text-sand-600">
                Compared with {{ $comparison['report']->mrp_period_start->format('M Y') }}: {{ number_format($comparison['report']->mrp_total_arrivals) }} arrivals
                ({{ $comparison['percentageChange'] !== null ? ($comparison['difference'] >= 0 ? '+' : '').number_format($comparison['percentageChange'], 1).'%' : 'n/a' }}).
            </p>
        @endif
    </section>

    <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
        <div class="border-b border-sand-200 px-5 py-4">
            <h2 class="font-display text-base font-bold text-sand-900">Breakdown by Establishment ({{ $establishmentReports->count() }})</h2>
            <p class="text-xs text-sand-500">The establishment reports attached to this submission. Opening one changes nothing.</p>
        </div>
        @if ($establishmentReports->isEmpty())
            <x-dashboard.empty-state icon="ti-building-store" title="No establishment reports attached" description="Nothing to break down for this report." />
        @else
            <table class="w-full min-w-[820px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Establishment</th>
                        <th class="px-4 py-3">Source</th>
                        <th class="px-4 py-3">Submitted</th>
                        <th class="px-4 py-3">Verified</th>
                        <th class="px-4 py-3">In Documents</th>
                        <th class="px-4 py-3 text-right">Visitors</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($establishmentReports as $monthlyReport)
                        <tr>
                            <td class="px-4 py-3 font-medium">
                                <a href="{{ route('pto.monthlyReports.show', $monthlyReport) }}" class="text-primary-700 hover:underline">{{ $monthlyReport->listing->lst_name ?? '—' }}</a>
                            </td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="$monthlyReport->mar_submission_source->badgeTone()">{{ $monthlyReport->mar_submission_source->label() }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-sand-700">{{ $monthlyReport->submitter->usr_name ?? '—' }} · {{ $monthlyReport->mar_submitted_at?->format('M j, Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-sand-700">{{ $monthlyReport->verifier->usr_name ?? '—' }} · {{ $monthlyReport->mar_verified_at?->format('M j, Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs text-sand-700">
                                @if ($documentIds === null)
                                    Not known
                                @elseif (in_array($monthlyReport->mar_id, $documentIds, true))
                                    Yes
                                @else
                                    No — {{ $excludedReason }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-sand-800">
                                @if ($monthlyReport->mar_total_visitors === 0)
                                    <span class="text-xs font-semibold text-sand-500">No arrivals</span>
                                @else
                                    {{ number_format($monthlyReport->mar_total_visitors) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($missingEstablishments->isNotEmpty())
        <div class="mt-4 rounded-md border border-warning/20 bg-warning-bg p-4">
            <p class="flex items-center gap-2 text-sm font-semibold text-warning-strong">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                {{ $missingEstablishments->count() }} QR-enabled {{ Str::plural('establishment', $missingEstablishments->count()) }} did not submit a report for this period
            </p>
            @if ($isVerified)
                <p class="mt-1 text-xs text-sand-700">Based on today's establishment records, not on the frozen copy.</p>
            @endif
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ($missingEstablishments as $establishment)
                    <span class="inline-flex items-center gap-1.5 border-l-2 border-warning bg-sand-0 px-2.5 py-1 text-xs font-semibold text-warning-strong">{{ $establishment->lst_name }}</span>
                @endforeach
            </div>
        </div>
    @endif

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="documents-heading">
        <h2 id="documents-heading" class="font-display text-base font-bold text-sand-900">Documents — {{ $monthName }}</h2>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <a href="{{ route('pto.municipalReports.officialReport', $report) }}" target="_blank" rel="noopener" class="{{ $secondaryButton }}"><i class="ti ti-file-description" aria-hidden="true"></i> Official Report</a>
            @if ($hasDocumentRows)
                <a href="{{ route('pto.municipalReports.dta', $report) }}" class="{{ $secondaryButton }}"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i> Download Municipal Tourist Arrival Report (Excel)</a>
            @endif
        </div>
    </section>

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="details-heading">
        <h2 id="details-heading" class="font-display text-base font-bold text-sand-900">Report Details</h2>
        <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            @foreach (array_filter([
                'Reference No.' => sprintf('MRP-%06d', $report->mrp_id),
                'Revision' => 'No. '.$report->mrp_revision_number,
                'Verification Code' => $report->mrp_verification_code,
                'Submitted By' => $report->submitter->usr_name ?? '—',
                'First Submitted' => $report->mrp_created_at->format('M j, Y g:i A'),
                'Last Updated' => $report->mrp_updated_at->format('M j, Y g:i A'),
                'Reviewed' => $report->mrp_reviewed_at ? ($report->reviewer->usr_name ?? '—').' · '.$report->mrp_reviewed_at->format('M j, Y g:i A') : null,
            ]) as $label => $value)
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">{{ $label }}</dt>
                    <dd class="mt-1 text-sand-800">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="history-heading">
        <h2 id="history-heading" class="font-display text-base font-bold text-sand-900">Status History</h2>
        @if ($history->isEmpty())
            <p class="mt-2 text-sm text-sand-500">No status changes recorded yet.</p>
        @else
            <ul class="mt-3 flex flex-col gap-3">
                @foreach ($history as $log)
                    <li class="rounded-md border border-sand-200 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-sand-900">{{ ucfirst($log->opl_action) }}</span>
                            <span class="text-xs text-sand-500">{{ $log->opl_created_at->format('M j, Y g:i A') }}</span>
                        </div>
                        <p class="mt-1 text-xs text-sand-600">{{ $log->user->usr_name ?? 'Unknown user' }}</p>
                        @if ($log->opl_reason)
                            <p class="mt-1.5 text-xs text-sand-700">"{{ $log->opl_reason }}"</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($isPending)
        <x-dashboard.modal id="return-report-modal" title="Return for Clarification" :open="$errors->has('remarks')">
            <form id="return-report-form" method="POST" action="{{ route('pto.municipalReports.return', $report) }}" class="flex flex-col gap-4" data-submit-once>
                @csrf
                @method('PATCH')
                <p class="text-sm text-sand-600">Explain what needs clarifying or correcting. The LGU can review, correct, re-verify, and resubmit — this does not let PTO edit the establishment data directly.</p>
                <div>
                    <label for="return-remarks" class="mb-1 block text-xs font-semibold text-sand-700">Comment <span class="text-danger" aria-hidden="true">*</span></label>
                    <textarea id="return-remarks" name="remarks" rows="4" required maxlength="2000" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">{{ old('remarks') }}</textarea>
                    @error('remarks')
                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </form>

            <x-slot:footer>
                <button type="button" data-modal-close class="rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">Cancel</button>
                <button type="submit" form="return-report-form" class="btn-warning bg-warning-bg px-4 py-2 text-sm">Return for Clarification</button>
            </x-slot:footer>
        </x-dashboard.modal>
    @endif
</x-layouts.dashboard>
