{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Manual Entry form — encode one Manual/Paper establishment's
    paper monthly report (Save Draft, then Preview and Submit), laid out like
    a DOT Form DTA-1 row. Fields come from App\Support\ManualReportForm.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], ['Encode Report', route('lgu.monthlyReports.manualEntry.index', ['period' => $month->format('Y-m'), ...$listQuery])], [$listing->lst_name.' — '.$month->format('F Y'), null]]">
    <x-dashboard.page-header
        :title="'Encode Report — '.$listing->lst_name"
        description="Encode {{ $month->format('F Y') }}'s paper monthly report into iTOUR."
    >
        <x-slot:actions>
            <x-dashboard.status-badge :tone="$report?->mar_status->badgeTone() ?? 'neutral'">{{ $report ? $report->mar_status->label() : 'Not encoded' }}</x-dashboard.status-badge>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6">
        <x-dashboard.workflow-steps :steps="[
            ['label' => 'Encode', 'state' => $report ? 'done' : 'current'],
            ['label' => 'Preview', 'state' => $report ? 'current' : 'pending'],
            ['label' => 'Send for review', 'state' => 'pending'],
            ['label' => 'Verification', 'state' => 'pending'],
        ]" />
    </div>

    @include('lgu.monthly-reports.partials.month-warnings')

    @if ($report && $nextListing)
        <p class="mt-4 text-sm">
            <a href="{{ route('lgu.monthlyReports.manualEntry', ['listing' => $nextListing, 'period' => $month->format('Y-m'), ...$listQuery]) }}" class="inline-flex items-center gap-1.5 font-semibold text-primary-700 hover:text-primary-900">
                Next paper report to encode: {{ $nextListing->lst_name }}
                <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        </p>
    @endif

    <form method="POST" action="{{ route('lgu.monthlyReports.manualEntry.store', ['listing' => $listing, ...$listQuery]) }}" class="dashboard-panel mt-4" data-manual-entry-form>
        @csrf
        @include('lgu.monthly-reports.partials.error-summary')
        <input type="hidden" name="period_month" value="{{ $month->format('Y-m') }}">

        <dl class="grid grid-cols-1 gap-3 rounded-sm border border-sand-200 bg-sand-50 p-3 text-sm sm:grid-cols-4">
            <div>
                <dt class="detail-term">Establishment</dt>
                <dd class="detail-value">{{ $listing->lst_name }}</dd>
            </div>
            <div>
                <dt class="detail-term">Reporting month</dt>
                <dd class="detail-value">{{ $month->format('F Y') }}</dd>
            </div>
            <div>
                <dt class="detail-term">Source</dt>
                <dd class="detail-value">{{ \App\Enums\ReportSubmissionSource::ManualPaper->label() }}</dd>
            </div>
            <div>
                <dt class="detail-term">Status</dt>
                <dd class="detail-value">{{ $report ? $report->mar_status->label() : 'Not encoded yet' }}</dd>
            </div>
        </dl>

        @if ($blnIsProvisional)
            <p class="mt-4 flex items-start gap-2 rounded-sm border border-warning/30 bg-warning-bg px-3 py-2 text-xs text-warning">
                <i class="ti ti-info-circle mt-0.5" aria-hidden="true"></i>
                <span>Provisional fields: these follow the current iTOUR monthly report until the official PTO paper report form is confirmed.</span>
            </p>
        @endif

        <p class="mt-4 text-sm text-sand-600">Enter the figures exactly as they appear on the paper report (DOT Form DTA-1 monthly totals). Only the Total Visitors is required. A breakdown may be smaller than the total — the rest is reported as Not Specified — but never larger.</p>

        @php($strTotalField = \App\Support\ManualReportForm::TOTAL_FIELD)
        <h2 class="mt-6 font-display text-base font-bold text-sand-900">1. Total visitors</h2>
        <div class="mt-2 sm:max-w-xs">
            <label for="{{ $strTotalField }}" class="form-label">Total Visitors <span class="text-danger" aria-hidden="true">*</span><span class="sr-only">(required)</span></label>
            <input
                id="{{ $strTotalField }}"
                type="number"
                name="{{ $strTotalField }}"
                min="0"
                step="1"
                inputmode="numeric"
                value="{{ old($strTotalField, $report?->mar_total_visitors) }}"
                required
                aria-describedby="{{ $strTotalField }}-hint @error($strTotalField) {{ $strTotalField }}-error @enderror"
                @error($strTotalField) aria-invalid="true" @enderror
                @class(['form-input', 'border-danger' => $errors->has($strTotalField)])
            >
            <p id="{{ $strTotalField }}-hint" class="form-hint">Required — the month's total visitors on the paper report (0 if it reports none).</p>
            @error($strTotalField) <p id="{{ $strTotalField }}-error" class="form-error">{{ $message }}</p> @enderror
        </div>

        <h2 class="mt-6 border-t border-sand-200 pt-4 font-display text-base font-bold text-sand-900">2. Breakdown <span class="text-sm font-normal text-sand-500">(optional)</span></h2>
        @include('lgu.monthly-reports.partials.breakdown-fields')

        <h2 class="mt-6 border-t border-sand-200 pt-4 font-display text-base font-bold text-sand-900">3. Check and save</h2>

        <div class="mt-6 flex flex-col gap-3 border-t border-sand-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs text-sand-600">Both buttons save a draft. Nothing is sent for review until you open the preview and submit it there.</p>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="intent" value="draft" class="btn-secondary disabled:cursor-wait disabled:opacity-60">
                    <i class="ti ti-device-floppy" aria-hidden="true"></i>
                    <span data-button-label>Save Draft</span>
                </button>
                <button type="submit" name="intent" value="preview" class="btn-primary disabled:cursor-wait disabled:opacity-60">
                    <i class="ti ti-file-description" aria-hidden="true"></i>
                    <span data-button-label>Save &amp; Preview</span>
                </button>
            </div>
        </div>
    </form>
</x-layouts.dashboard>
