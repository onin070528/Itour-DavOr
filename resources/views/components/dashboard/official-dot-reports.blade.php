{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The body of the Official DOT Reports page, shared by the
    establishment, LGU and PTO pages: choose the report and the reporting
    month, see whether the report can be generated and whether it is the
    official report or a working copy (and what it leaves out), then the
    preview on the form's own page with Print, PDF and Excel. Viewing
    never changes a report's status.
    Props: reportName, action (GET URL of the page), periodOptions
    (value => label), period (selected value or null), reportStatus (null
    when there is nothing to show; see the role controllers'
    officialReports()), emptyTitle, emptyDescription.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['reportName', 'action', 'periodOptions', 'period' => null, 'reportStatus' => null, 'emptyTitle', 'emptyDescription', 'showReportChoice' => true])

<form method="GET" action="{{ $action }}" class="mt-6 flex flex-wrap items-end gap-3 rounded-md border border-sand-200 bg-sand-0 p-4">
    @if ($showReportChoice)
        <div>
            <label for="official-report" class="mb-1 block text-sm font-semibold text-sand-700">Report</label>
            <select id="official-report" name="report" class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-900">
                <option value="tourist-arrival" selected>{{ $reportName }}</option>
            </select>
        </div>
    @endif
    @if ($periodOptions !== [])
        <div>
            <label for="official-report-period" class="mb-1 block text-sm font-semibold text-sand-700">Reporting Month</label>
            <select id="official-report-period" name="period" onchange="this.form.submit()" class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-900">
                @foreach ($periodOptions as $value => $label)
                    <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">Show</button>
    @endif
    <p class="pb-2.5 text-xs text-sand-500">Accommodation reports are not available in iTOUR yet.</p>
</form>

@if ($reportStatus === null)
    <x-dashboard.empty-state class="mt-6" icon="ti-file-off" :title="$emptyTitle" :description="$emptyDescription" />
@else
    <section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-4" aria-labelledby="official-report-status-heading">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="official-report-status-heading" class="font-display text-base font-bold text-sand-900">{{ $reportName }}</h2>
            @if (! $reportStatus['available'])
                <x-dashboard.status-badge tone="neutral">Not available</x-dashboard.status-badge>
            @elseif ($reportStatus['isOfficial'])
                <x-dashboard.status-badge tone="success">Official report</x-dashboard.status-badge>
            @else
                <x-dashboard.status-badge tone="danger">Working copy — not yet approved</x-dashboard.status-badge>
            @endif
            <x-dashboard.status-badge :tone="$reportStatus['statusTone']">{{ $reportStatus['statusLabel'] }}</x-dashboard.status-badge>
        </div>

        <p @class([
            'mt-3 rounded-sm px-3 py-2 text-sm',
            'bg-success-bg text-success' => $reportStatus['available'] && $reportStatus['isOfficial'],
            'bg-danger-bg font-semibold text-danger' => $reportStatus['available'] && ! $reportStatus['isOfficial'],
            'bg-sand-100 text-sand-700' => ! $reportStatus['available'],
        ])>{{ $reportStatus['message'] }}</p>

        <dl class="mt-4 grid gap-3 sm:grid-cols-3">
            @foreach ($reportStatus['facts'] as $label => $value)
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-sand-500">{{ $label }}</dt>
                    <dd class="mt-0.5 text-sm text-sand-900">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($reportStatus['gaps'] !== [])
            <ul class="mt-4 space-y-1 text-sm text-warning">
                @foreach ($reportStatus['gaps'] as $gap)
                    <li class="flex gap-2"><i class="ti ti-alert-triangle mt-0.5" aria-hidden="true"></i><span>{{ $gap }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($reportStatus['available'])
        <x-dashboard.report-preview-frame
            frame-id="official-dot-report-frame"
            :preview-url="$reportStatus['previewUrl']"
            :pdf-url="$reportStatus['pdfUrl']"
            :excel-url="$reportStatus['excelUrl']"
            :caption="$reportStatus['isOfficial'] ? 'The official report, on its own page, as it will be printed.' : 'A working copy, marked as such on every page — not the official report.'"
        />
    @endif
@endif
