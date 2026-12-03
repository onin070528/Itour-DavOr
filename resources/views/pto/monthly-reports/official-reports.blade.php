{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO Official DOT Reports — the province's Provincial Tourist
    Arrival Report for a month: preview, PDF and Excel, built only from
    municipal reports the PTO verified, with the LGUs still missing shown
    separately (never counted as zero).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')" :trail="[['Reports', null], ['Official DOT Reports', null], [$periodOptions[$period] ?? $period, null]]">
    <x-dashboard.page-header
        title="Official DOT Reports"
        description="The province's Provincial Tourist Arrival Report in the Department of Tourism's official format, from the municipal reports the PTO verified."
    >
        <x-slot:actions>
            <a href="{{ route('pto.monthlyReports.index', ['period' => $period]) }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                <i class="ti ti-calendar-event" aria-hidden="true"></i>
                View {{ $periodOptions[$period] ?? $period }} in Provincial Reports
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <x-dashboard.official-dot-reports
        :report-name="\App\Exports\DtaProvincialReportExport::REPORT_NAME"
        :action="route('pto.monthlyReports.officialReports')"
        :period-options="$periodOptions"
        :period="$period"
        :report-status="$reportStatus"
        empty-title="Nothing to show"
        empty-description="Choose a reporting month."
    />
</x-layouts.dashboard>
