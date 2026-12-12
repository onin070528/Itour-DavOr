{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU correction form for a monthly arrival report.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], ['Establishment Submissions', route('lgu.monthlyReports.index', ['period' => $report->mar_period_month->format('Y-m'), 'show' => $show])], [$report->listing->lst_name.' — '.$report->mar_period_month->format('F Y'), route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $report, 'show' => $show])], ['Correct Report', null]]">
    <x-dashboard.page-header
        :title="'Correct Report — '.$report->listing->lst_name"
        :description="$report->mar_period_month->format('F Y').' — adjust the encoded totals and record why.'"
    >
    </x-dashboard.page-header>

    @if ($report->mar_status->value === 'Verified')
        <div class="mt-6 flex items-center gap-2 rounded-md border border-warning/20 bg-warning-bg px-4 py-3 text-sm font-semibold text-warning-strong">
            <i class="ti ti-alert-triangle" aria-hidden="true"></i>
            This report is already Verified — saving a correction will revert it to For Review so it can be checked again.
        </div>
    @endif

    <form data-submit-once method="POST" action="{{ route('lgu.monthlyReports.update', ['monthlyArrivalReport' => $report, 'show' => $show]) }}" class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" data-manual-entry-form>
        @csrf
        @method('PUT')
        @include('lgu.monthly-reports.partials.error-summary')

        <p class="text-sm text-sand-600">Update the reported total and the visitor breakdown to match the correct figures. Sex and place of residence are optional — leave a box blank when the figure isn't known (it is recorded as not reported, never as zero). A breakdown may be smaller than the total — the rest is reported as Not Specified — but never larger.</p>

        @php($strTotalField = \App\Support\ManualReportForm::TOTAL_FIELD)
        <div class="mt-5 sm:max-w-xs">
            <label for="{{ $strTotalField }}" class="form-label">Total Visitors <span class="text-danger" aria-hidden="true">*</span></label>
            <input
                id="{{ $strTotalField }}"
                type="number"
                name="{{ $strTotalField }}"
                min="0"
                step="1"
                inputmode="numeric"
                value="{{ old($strTotalField, $report->mar_total_visitors) }}"
                required
                @error($strTotalField) aria-invalid="true" aria-describedby="{{ $strTotalField }}-error" @enderror
                @class(['form-input', 'border-danger' => $errors->has($strTotalField)])
            >
            @error($strTotalField) <p id="{{ $strTotalField }}-error" class="form-error">{{ $message }}</p> @enderror
        </div>

        @include('lgu.monthly-reports.partials.breakdown-fields')

        <div class="mt-5">
            <label for="reason" class="mb-1 block text-xs font-semibold text-sand-700">Reason for Correction <span class="text-danger" aria-hidden="true">*</span></label>
            <textarea id="reason" name="reason" rows="3" required @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror class="w-full rounded-sm border border-sand-300 px-3 py-2.5 text-sm text-sand-900">{{ old('reason') }}</textarea>
            @error('reason')
                <p id="reason-error" class="mt-1 text-xs text-danger">{{ $message }}</p>
            @enderror
        </div>

        <div class="mt-6 flex items-center gap-2">
            <button type="submit" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900 disabled:cursor-wait disabled:opacity-60">
                <i class="ti ti-device-floppy" aria-hidden="true"></i>
                <span data-button-label>Save Correction</span>
            </button>
        </div>
    </form>
</x-layouts.dashboard>
