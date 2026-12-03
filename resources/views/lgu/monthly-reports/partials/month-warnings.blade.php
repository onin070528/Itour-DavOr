{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Manual Entry warnings about the chosen month — not ended yet, or
    its municipal report is already with PTO (or frozen), so a report encoded
    now is not in that copy. Information only.
    Expects $month and $summary (Lgu\MonthlyReportsController::_municipalSummary()).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $isCurrentMonth = $month->isSameMonth(now());
    $isSent = $summary['isSentToPto'];
    $isFrozen = $summary['municipalReport']?->isFrozen() ?? false;
@endphp

@if ($isCurrentMonth)
    <p class="mt-4 flex items-start gap-2 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
        <i class="ti ti-calendar-exclamation mt-0.5 text-warning" aria-hidden="true"></i>
        <span><span class="font-semibold">{{ $month->format('F Y') }} has not ended.</span> Encode it only if the paper report already covers the whole month.</span>
    </p>
@endif

@if ($isSent)
    <div class="mt-4 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
        <p class="font-semibold">The {{ $month->format('F Y') }} municipal report is {{ $isFrozen ? 'already verified by PTO' : 'already with PTO' }}.</p>
        <p class="mt-1">
            @if ($isFrozen)
                A report encoded now is not included in the frozen copy, and this screen has no way to resubmit a verified month.
            @else
                A report encoded now is not included in the submitted copy. Only if PTO returns it can the municipal report be resubmitted, with the reports Verified at that time.
            @endif
        </p>
        <a href="{{ route('lgu.monthlyReports.municipal.show', $month->format('Y-m')) }}" class="mt-1 inline-flex font-semibold text-primary-700 hover:underline">Open the municipal report</a>
    </div>
@endif
