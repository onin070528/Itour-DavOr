{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The summary strip of one establishment's monthly report, shared
    by the LGU and PTO report pages: Total Visitors, the Grand Total Male /
    Female, the source, and (optionally) the status. A report saved before
    the place-of-residence groups also shows its recorded Local / Foreign
    totals here, since it has no residence table.
    Props: report (MonthlyArrivalReport), showStatus (bool, default false)
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['report', 'showStatus' => false])

@php
    $arrFigures = ['Male' => $report->mar_party_male, 'Female' => $report->mar_party_female];

    if (! $report->hasResidenceBreakdown()) {
        $arrFigures['Local'] = $report->mar_party_local;
        $arrFigures['Foreign'] = $report->mar_party_foreign;
    }
@endphp

<dl {{ $attributes->class(['mt-6 flex flex-wrap items-end gap-x-8 gap-y-4 rounded-md border border-sand-200 bg-sand-0 p-4']) }}>
    <div>
        <dt class="text-xs font-medium text-sand-500">Total Visitors</dt>
        <dd class="font-display text-3xl font-extrabold text-sand-900">{{ number_format($report->mar_total_visitors) }}</dd>
    </div>
    @foreach ($arrFigures as $strLabel => $intValue)
        <div>
            <dt class="text-xs font-medium text-sand-500">{{ $strLabel }}</dt>
            <dd class="text-lg font-semibold text-sand-900">{{ number_format($intValue) }}</dd>
        </div>
    @endforeach
    <div>
        <dt class="text-xs font-medium text-sand-500">Source</dt>
        <dd class="mt-1"><x-dashboard.status-badge :tone="$report->mar_submission_source->badgeTone()">{{ $report->mar_submission_source->label() }}</x-dashboard.status-badge></dd>
    </div>
    @if ($showStatus)
        <div>
            <dt class="text-xs font-medium text-sand-500">Status</dt>
            <dd class="mt-1"><x-dashboard.status-badge :tone="$report->mar_status->badgeTone()">{{ $report->mar_status->label() }}</x-dashboard.status-badge></dd>
        </div>
    @endif
</dl>
