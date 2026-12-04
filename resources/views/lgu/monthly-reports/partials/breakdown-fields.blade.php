{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The monthly report breakdown boxes shared by Manual Entry and
    Correct Report — one DOT Form DTA-1 row: each place-of-residence group's
    Male / Female / Total (laid out as one grid row per group) and the
    Grand Total by sex, plus the live "breakdown versus total" check (resources/js/manual_entry_form.js, display only —
    the server rules in App\Support\ManualReportForm decide). Fields,
    labels, names, and rules come from App\Support\ManualReportForm; a blank
    box stays blank (not reported), never 0.
    Expects: $fieldGroups (ManualReportForm::groups()), $report (?MonthlyArrivalReport)
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $arrHints = \App\Support\ManualReportForm::groupHints();
    $arrLegacy = \App\Support\ManualReportForm::legacyResidence($report);
    // Residence groups are the groups whose boxes are res_<group>_<part>.
    $arrResidenceGroups = array_filter($fieldGroups, fn (array $arrFields) => str_starts_with((string) array_key_first($arrFields), 'res_'));
    // The one other group is the Grand Total by sex (read-only, derived).
    $arrSexGroups = array_diff_key($fieldGroups, $arrResidenceGroups);
    $strGridColumns = 'sm:grid-cols-[minmax(0,1fr)_repeat(3,minmax(0,7.5rem))]';
@endphp

<p id="breakdown-blank-note" class="mt-5 flex items-start gap-2 rounded-sm border border-sand-200 bg-sand-50 px-3 py-2 text-xs text-sand-700">
    <i class="ti ti-info-circle mt-0.5" aria-hidden="true"></i>
    <span>Every breakdown box below is optional. Leave a box <strong class="font-semibold">blank</strong> when the paper report does not give that figure — it is recorded as not reported. Type <strong class="font-semibold">0</strong> only when the report shows zero.</span>
</p>

@if ($arrLegacy)
    <p class="mt-4 flex items-start gap-2 rounded-sm border border-sand-200 bg-sand-50 px-3 py-2 text-xs text-sand-700">
        <i class="ti ti-info-circle mt-0.5" aria-hidden="true"></i>
        <span>This report was saved before the place-of-residence groups: Local {{ number_format($arrLegacy['local']) }}, Foreign {{ number_format($arrLegacy['foreign']) }}. These figures are kept as recorded unless you enter the place-of-residence figures below.</span>
    </p>
@endif

{{-- 1. Place of residence: one row per group, Male / Female / Total. --}}
<section id="residence-breakdown" tabindex="-1" aria-labelledby="residence-breakdown-heading" class="mt-5">
    <h3 id="residence-breakdown-heading" class="font-display text-sm font-bold text-sand-900">Place of residence</h3>
    <p id="residence-total-note" class="mt-1 text-xs text-sand-600">Each group's Total is calculated from its Male and Female: their sum, or the one figure entered. It can't be typed.</p>
    @error('residence') <p id="residence-error" class="form-error">{{ $message }}</p> @enderror

    <div class="mt-3 hidden gap-3 border-b border-sand-200 pb-2 text-xs font-semibold tracking-wide text-sand-500 uppercase sm:grid {{ $strGridColumns }}" aria-hidden="true">
        <span>Group</span>
        <span>Male</span>
        <span>Female</span>
        <span>Total</span>
    </div>

    @foreach ($arrResidenceGroups as $strGroup => $arrFields)
        @php($strGroupKey = \Illuminate\Support\Str::of((string) array_key_first($arrFields))->after('res_')->beforeLast('_')->toString())
        <fieldset class="border-b border-sand-100 py-3" data-residence-group="{{ $strGroupKey }}">
            <legend class="sr-only">{{ $strGroup }}</legend>
            <div class="grid grid-cols-3 gap-3 sm:items-center {{ $strGridColumns }}">
                <p class="col-span-3 text-sm font-semibold text-sand-800 sm:col-span-1" aria-hidden="true">{{ $strGroup }}</p>
                @foreach ($arrFields as $strField => $strLabel)
                    @php($blnIsTotalBox = \Illuminate\Support\Str::afterLast($strField, '_') === 'total')
                    <div>
                        <label for="{{ $strField }}" class="form-label sm:sr-only">{{ $strLabel }}</label>
                        <input
                            id="{{ $strField }}"
                            type="number"
                            name="{{ $strField }}"
                            min="0"
                            step="1"
                            inputmode="numeric"
                            placeholder="—"
                            value="{{ old($strField, \App\Support\ManualReportForm::formValue($report, $strField)) }}"
                            data-part="{{ \Illuminate\Support\Str::afterLast($strField, '_') }}"
                            aria-describedby="breakdown-blank-note @if ($blnIsTotalBox) residence-total-note @endif @error($strField) {{ $strField }}-error @enderror"
                            @error($strField) aria-invalid="true" @enderror
                            @if ($blnIsTotalBox) readonly @endif
                            @class(['form-input', 'read-only:bg-sand-50 read-only:font-semibold read-only:text-sand-800' => $blnIsTotalBox, 'border-danger' => $errors->has($strField)])
                        >
                    </div>
                @endforeach
            </div>
            @foreach ($arrFields as $strField => $strLabel)
                @error($strField) <p id="{{ $strField }}-error" class="form-error">{{ $message }}</p> @enderror
            @endforeach
            <p data-group-message class="mt-1 hidden text-xs font-semibold text-warning-strong" aria-live="polite"></p>
        </fieldset>
    @endforeach
</section>

{{-- 2. Grand Total by sex, calculated from the residence groups. --}}
@foreach ($arrSexGroups as $strGroup => $arrFields)
    <fieldset class="mt-5" data-breakdown-group="sex">
        <legend class="font-display text-sm font-bold text-sand-900">{{ $strGroup }}</legend>
        @isset($arrHints[$strGroup])
            <p id="sex-total-note" class="mt-1 text-xs text-sand-600">{{ $arrHints[$strGroup] }}</p>
        @endisset
        <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:max-w-xl">
            @foreach ($arrFields as $strField => $strLabel)
                <div>
                    <label for="{{ $strField }}" class="form-label">{{ $strLabel }}</label>
                    <input
                        id="{{ $strField }}"
                        type="number"
                        name="{{ $strField }}"
                        min="0"
                        step="1"
                        inputmode="numeric"
                        placeholder="—"
                        value="{{ old($strField, \App\Support\ManualReportForm::formValue($report, $strField)) }}"
                        aria-describedby="sex-total-note @error($strField) {{ $strField }}-error @enderror"
                        @error($strField) aria-invalid="true" @enderror
                        readonly
                        @class(['form-input', 'read-only:bg-sand-50 read-only:font-semibold read-only:text-sand-800', 'border-danger' => $errors->has($strField)])
                    >
                    @error($strField) <p id="{{ $strField }}-error" class="form-error">{{ $message }}</p> @enderror
                </div>
            @endforeach
            {{-- Display only (no name, never submitted): Grand Total Male + Female, filled by resources/js/manual_entry_form.js. --}}
            <div>
                <label for="party_total" class="form-label">Total</label>
                <input id="party_total" type="number" placeholder="—" readonly data-sex-total aria-describedby="sex-total-note" class="form-input read-only:bg-sand-50 read-only:font-semibold read-only:text-sand-800">
            </div>
        </div>
    </fieldset>
@endforeach

{{-- 3. Live check, filled by resources/js/manual_entry_form.js. --}}
<section class="mt-6 rounded-sm border border-sand-200 bg-sand-50 p-3" aria-labelledby="breakdown-check-heading" data-breakdown-check hidden>
    <h3 id="breakdown-check-heading" class="text-xs font-semibold tracking-wide text-sand-600 uppercase">Breakdown check</h3>
    <ul class="mt-2 flex flex-col gap-1 text-sm" data-breakdown-check-list aria-live="polite"></ul>
    <p class="mt-2 text-xs text-sand-500">This check is a guide only; the figures are checked again when you save.</p>
</section>
