{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: One establishment monthly report — both the review step before
    sending (Save Draft -> Review -> Submit to LGU) and the permanent record
    of a past report. Two tabs: Report Details and Report Preview (the
    official A4 document, with Print / Download PDF). Read-only: the figures are the
    saved, server-computed totals. Submit to LGU is offered only while the
    report is a Draft or returned For Correction; verified reports cannot
    be edited.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $isForCorrection = $report->mar_status === \App\Enums\MonthlyReportStatus::ForCorrection;
    $periodValue = $report->mar_period_month->format('Y-m');
    $isVerified = $report->mar_status === \App\Enums\MonthlyReportStatus::Verified;
    $isWithLgu = in_array($report->mar_status, \App\Enums\MonthlyReportStatus::awaitingReview(), true);
    $monthName = $report->mar_period_month->format('F Y');
    $stepStates = match (true) {
        $isVerified => ['done', 'done', 'done', 'done'],
        $isWithLgu => ['done', 'done', 'done', 'current'],
        default => ['done', 'current', 'pending', 'pending'],
    };
    $steps = array_map(fn ($label, $state) => ['label' => $label, 'state' => $state], ['Prepare', 'Review', 'Send to LGU', 'LGU verification'], $stepStates);
    $isBlocked = $isOutOfDate;
    $monthHasEnded = $report->mar_period_month->endOfMonth()->isPast();
    $secondaryButton = 'inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300';
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('establishment.settings')" :trail="[['Reports', null], ['Monthly Reports', route('establishment.arrivals.monthly', ['year' => $report->mar_period_month->year, 'tab' => 'records'])], [$report->mar_period_month->format('F Y'), null]]">
    <x-dashboard.page-header
        :title="'Monthly Report — '.$monthName"
        :description="$canSubmit ? 'Check the figures below, then send the report to your LGU.' : 'Your saved report record. It can no longer be changed from your side.'"
    >
        <x-slot:actions>
            <x-dashboard.status-badge :tone="$report->mar_status->badgeTone()">{{ $report->mar_status->label() }}</x-dashboard.status-badge>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6">
        <x-dashboard.workflow-steps :steps="$steps" />
    </div>

    @if ($isForCorrection)
        <section id="correction-remarks" class="mt-4 rounded-md border-2 border-danger/40 bg-danger-bg px-5 py-4 text-sm text-danger" aria-labelledby="correction-heading">
            <h2 id="correction-heading" class="flex items-center gap-2 font-display text-base font-bold"><i class="ti ti-alert-triangle" aria-hidden="true"></i> Returned by the LGU for correction</h2>
            <p class="mt-2 text-base">What to fix: {{ $report->mar_remarks ?: '—' }}</p>
            <ol class="mt-3 list-decimal space-y-1 pl-5 text-sand-800">
                <li>Correct your arrivals: add a missing guest group, or edit a record.</li>
                <li>Press <span class="font-semibold">Update Totals</span> so the report uses the corrected arrivals.</li>
                <li>Check the figures, then press <span class="font-semibold">Submit to LGU</span> again.</li>
            </ol>
        </section>
    @endif

    {{-- What to do next, with the one main action. --}}
    @if ($canSubmit)
        <section class="mt-4 rounded-md border border-primary-300 bg-sand-0 p-5" aria-labelledby="next-step-heading">
            <h2 id="next-step-heading" class="font-display text-base font-bold text-sand-900">
                {{ $isBlocked ? 'Before you can submit' : ($isForCorrection ? 'Ready to resubmit?' : 'Ready to send?') }}
            </h2>

            {{-- D5: a month can't be submitted while QR Check-ins in it still
                 wait for staff verification. --}}
            @if ($pendingQrCount > 0)
                <div id="pending-qr-notice" class="mt-3 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
                    <p class="flex items-center gap-2 font-semibold"><i class="ti ti-qrcode text-warning" aria-hidden="true"></i> {{ $pendingQrCount }} QR {{ str('check-in')->plural($pendingQrCount) }} for {{ $monthName }} {{ $pendingQrCount === 1 ? 'is' : 'are' }} waiting for verification</p>
                    <p class="mt-1">{{ $pendingQrCount === 1 ? 'It is' : 'They are' }} not counted in these totals. To count {{ $pendingQrCount === 1 ? 'it' : 'them' }}, approve in Arrival Records and press <span class="font-semibold">Update Totals</span> before you submit. You can also submit without {{ $pendingQrCount === 1 ? 'it' : 'them' }}.</p>
                    <a href="{{ route('establishment.arrivals.index', ['status' => 'Pending']) }}" class="mt-2 inline-flex font-semibold text-primary-700 hover:text-primary-900">Review QR check-ins</a>
                </div>
            @endif
            @if ($isOutOfDate)
                <p class="mt-3 flex items-start gap-2 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
                    <i class="ti ti-refresh mt-0.5 text-warning" aria-hidden="true"></i>
                    <span><span class="font-semibold">The totals are out of date.</span> Arrivals for {{ $monthName }} changed after this report was saved. Press <span class="font-semibold">Update Totals</span>, then check the figures.</span>
                </p>
            @endif
            @if ($returnedCount > 0)
                <p class="mt-3 text-sm text-sand-700">{{ $returnedCount }} QR {{ str('registration')->plural($returnedCount) }} returned for correction {{ $returnedCount === 1 ? 'is' : 'are' }} not counted.</p>
            @endif
            @unless ($monthHasEnded)
                <p class="mt-3 text-sm font-semibold text-warning-strong">{{ $monthName }} has not ended. Guests who arrive after you submit cannot be added.</p>
            @endunless

            <p class="mt-3 text-sm text-sand-600">
                <span class="font-semibold">Update Totals</span> adds up your recorded arrivals again and saves the draft. <span class="font-semibold">Submit to LGU</span> sends it; after that you cannot change it.
            </p>

            <div class="mt-4 flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('establishment.arrivals.monthly.submit') }}" data-submit-once>
                    @csrf
                    <input type="hidden" name="period_month" value="{{ $periodValue }}">
                    <button
                        type="button"
                        data-confirm-trigger
                        data-confirm-title="Submit the {{ $monthName }} report to the LGU?"
                        data-confirm-message="It reports {{ number_format($report->mar_total_visitors) }} total visitors. Once submitted, you cannot edit it; the LGU will review and verify it."
                        data-confirm-label="Submit to LGU"
                        @disabled($isBlocked)
                        class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <i class="ti ti-send" aria-hidden="true"></i>
                        Submit to LGU
                    </button>
                </form>

                <form method="POST" action="{{ route('establishment.arrivals.monthly.draft') }}" data-submit-once>
                    @csrf
                    <input type="hidden" name="period_month" value="{{ $periodValue }}">
                    <button type="submit" class="{{ $secondaryButton }}">
                        <i class="ti ti-refresh" aria-hidden="true"></i>
                        Update Totals
                    </button>
                </form>

                <a href="{{ route('establishment.arrivals.record', ['period' => $periodValue]) }}" class="{{ $secondaryButton }}">
                    <i class="ti ti-user-plus" aria-hidden="true"></i>
                    Add Arrival
                </a>
                <a href="{{ route('establishment.arrivals.index', ['from' => $report->mar_period_month->startOfMonth()->toDateString(), 'to' => $report->mar_period_month->endOfMonth()->toDateString()]) }}" class="{{ $secondaryButton }}">
                    <i class="ti ti-list-details" aria-hidden="true"></i>
                    {{ $monthName }} arrivals
                </a>
            </div>
        </section>
    @elseif ($isVerified)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-success/20 bg-success-bg px-4 py-3 text-sm font-semibold text-success">
            <p class="flex items-center gap-2"><i class="ti ti-circle-check" aria-hidden="true"></i> Verified by {{ $report->verifier->usr_name ?? 'the LGU' }} on {{ $report->mar_verified_at?->format('F j, Y') }}. This report is final and part of your official record.</p>
            <a href="{{ $dtaOne['previewUrl'] ?? route('establishment.arrivals.monthly.show', ['monthlyArrivalReport' => $report, 'view' => 'a4']) }}" class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-sand-0 hover:bg-primary-900">Open Official DOT Report</a>
        </div>
    @elseif ($isWithLgu)
        <div class="mt-4 flex items-center gap-2 rounded-md border border-sand-300 bg-sand-100 px-4 py-3 text-sm font-semibold text-sand-700">
            <i class="ti ti-clock" aria-hidden="true"></i>
            Sent to the LGU. They are checking it now — you don't need to do anything.
        </div>
    @endif

    <x-dashboard.tabs sync="view" panel-host="#monthly-report-panels" :tabs="[
        ['label' => 'Report Details', 'panel' => 'details', 'active' => $activeView === 'details', 'icon' => 'ti-list-details'],
        ['label' => 'Report Preview', 'panel' => 'a4', 'active' => $activeView === 'a4', 'icon' => 'ti-file-description'],
    ]" />

    <div id="monthly-report-panels">
    <div data-tab-panel="details" @class(['hidden' => $activeView !== 'details'])>
    <div class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-semibold text-sand-500 uppercase">Establishment</dt>
                <dd class="mt-1 text-sm text-sand-800">
                    {{ $report->listing->lst_name ?? $establishmentName }}
                    <span class="block text-xs text-sand-500">{{ $report->listing->categoryRecord?->cat_name ?? 'Uncategorized' }} · {{ trim(($report->listing->lst_barangay ?? '').', '.($report->listing->lst_municipality ?? ''), ', ') }}</span>
                </dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-sand-500 uppercase">Reporting Month</dt>
                <dd class="mt-1 text-sm text-sand-800">{{ $report->mar_period_month->format('F Y') }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-sand-500 uppercase">Report Source</dt>
                <dd class="mt-1 text-sm text-sand-800">{{ $report->mar_submission_source->label() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-semibold text-sand-500 uppercase">Status</dt>
                <dd class="mt-1"><x-dashboard.status-badge :tone="$report->mar_status->badgeTone()">{{ $report->mar_status->label() }}</x-dashboard.status-badge></dd>
            </div>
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
            <div>
                <dt class="text-xs font-semibold text-sand-500 uppercase">Last Saved</dt>
                <dd class="mt-1 text-sm text-sand-800">{{ $report->mar_updated_at->format('M j, Y g:i A') }}</dd>
            </div>
        </dl>
    </div>

    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="totals-heading">
        <h2 id="totals-heading" class="font-display text-base font-bold text-sand-900">Report Totals — {{ $monthName }}</h2>
        <p class="mt-3 text-xs font-semibold text-sand-500 uppercase">Total Visitors</p>
        <p class="font-display text-4xl font-extrabold text-sand-900">{{ number_format($report->mar_total_visitors) }}</p>
        <p class="text-xs text-sand-500">Added up by iTOUR from the arrivals listed below.</p>

        <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ([
                'Sex' => ['Male' => $report->mar_party_male, 'Female' => $report->mar_party_female],
                'Origin' => ['Local' => $report->mar_party_local, 'Foreign' => $report->mar_party_foreign],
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
        <p class="mt-3 text-xs text-sand-500">A group can add up to less than the total when those details were not recorded for some guests.</p>

        <x-dashboard.residence-breakdown :report="$report" />
    </section>

    @if ($originBreakdown['withinProvince'] > 0 || $originBreakdown['outsideProvince'] > 0 || $originBreakdown['topForeignCountries']->isNotEmpty())
        <div class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
            <h2 class="font-display text-base font-bold text-sand-900">Where Your Guests Came From</h2>
            <dl class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">Within Davao Oriental</dt>
                    <dd class="mt-1 text-sm text-sand-800">{{ number_format($originBreakdown['withinProvince']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-sand-500 uppercase">Outside Davao Oriental</dt>
                    <dd class="mt-1 text-sm text-sand-800">{{ number_format($originBreakdown['outsideProvince']) }}</dd>
                </div>
                @if ($originBreakdown['topOriginPlaces']->isNotEmpty())
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">Top Provinces</dt>
                        <dd class="mt-1 text-sm text-sand-800">{{ $originBreakdown['topOriginPlaces']->map(fn ($count, $place) => $place.' ('.number_format($count).')')->implode(', ') }}</dd>
                    </div>
                @endif
                @if ($originBreakdown['topForeignCountries']->isNotEmpty())
                    <div>
                        <dt class="text-xs font-semibold text-sand-500 uppercase">Top Countries</dt>
                        <dd class="mt-1 text-sm text-sand-800">{{ $originBreakdown['topForeignCountries']->map(fn ($count, $country) => $country.' ('.number_format($count).')')->implode(', ') }}</dd>
                    </div>
                @endif
            </dl>
        </div>
    @endif

    {{-- The guest arrivals this report was added up from. --}}
    <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
        <div class="border-b border-sand-200 px-5 py-4">
            <h2 class="font-display text-base font-bold text-sand-900">Guest Arrivals Included ({{ $arrivals->count() }})</h2>
            <p class="text-xs text-sand-500">The recorded arrivals this report's totals were added up from.</p>
        </div>
        @if ($arrivals->isEmpty())
            <p class="px-5 py-4 text-sm text-sand-500">
                {{ $report->mar_submission_source === \App\Enums\ReportSubmissionSource::ManualPaper ? 'This report was encoded by the LGU from a paper report, so it has no individual arrival records.' : 'No guest arrivals were recorded for this month — this is a zero-arrival report.' }}
            </p>
        @else
            <table class="w-full min-w-[560px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Visit Type</th>
                        <th class="px-4 py-3 text-right">Guests</th>
                        <th class="px-4 py-3">Recorded Through</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($arrivals as $arrival)
                        <tr>
                            <td class="px-4 py-2.5 text-sand-700">{{ $arrival->arr_date->format('M j, Y') }}</td>
                            <td class="px-4 py-2.5 text-sand-700">{{ $arrival->arr_visit_type ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold text-sand-800">{{ number_format($arrival->arr_party_size) }}</td>
                            <td class="px-4 py-2.5 text-sand-700">{{ $arrival->arr_source?->label() ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    </div>

    {{-- Report Preview: the official A4 document, with Print / Download PDF,
         and this month's Monthly Tourist Arrival Report in the DOT form
         (view, PDF, Excel) — the form code is not shown to establishments. --}}
    <div data-tab-panel="a4" @class(['hidden' => $activeView !== 'a4'])>
        <section id="dta-one-report" class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-4" aria-labelledby="dta-one-heading">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="dta-one-heading" class="font-display text-sm font-bold text-sand-900">Monthly Tourist Arrival Report (official DOT form)</h2>
                    <p @class(['mt-0.5 text-xs', 'text-success' => $dtaOne['isOfficial'] && $dtaOne['available'], 'text-sand-600' => ! ($dtaOne['isOfficial'] && $dtaOne['available'])])>{{ $dtaOne['available'] ? $dtaOne['message'] : 'Not available: this report has no daily arrival records in iTOUR to build the form from.' }}</p>
                </div>
                @if ($dtaOne['available'])
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ $dtaOne['previewUrl'] }}" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                            <i class="ti ti-eye" aria-hidden="true"></i>
                            View Form
                        </a>
                        <a href="{{ $dtaOne['pdfUrl'] }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                            <i class="ti ti-download" aria-hidden="true"></i>
                            PDF
                        </a>
                        <a href="{{ $dtaOne['excelUrl'] }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                            <i class="ti ti-file-spreadsheet" aria-hidden="true"></i>
                            <span>Excel<span class="sr-only"> — Download Monthly Tourist Arrival Report</span></span>
                        </a>
                    </div>
                @endif
            </div>
        </section>

        <x-dashboard.report-preview-frame
            frame-id="report-preview-frame"
            :preview-url="route('establishment.arrivals.monthly.preview', $report)"
            :pdf-url="route('establishment.arrivals.monthly.pdf', $report)"
        />
    </div>
    </div>

</x-layouts.dashboard>
