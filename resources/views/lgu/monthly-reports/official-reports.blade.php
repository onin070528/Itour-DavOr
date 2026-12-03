{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU Official DOT Reports — the municipality's Municipal
    Tourist Arrival Report for a month: preview, PDF and Excel; official
    only once the PTO verified the municipal report, a working copy before
    that. Always the LGU's own municipality.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')" :trail="[['Reports', null], ['Official DOT Reports', null], [$periodOptions[$period] ?? $period, null]]">
    <x-dashboard.page-header
        title="Official DOT Reports"
        description="Your municipality's Municipal Tourist Arrival Report in the Department of Tourism's official format, from the establishment reports you verified."
    >
        <x-slot:actions>
            <a href="{{ route('lgu.monthlyReports.municipal.show', $period) }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                <i class="ti ti-file-report" aria-hidden="true"></i>
                View {{ $periodOptions[$period] ?? $period }} Municipal Report
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <x-dashboard.official-dot-reports
        :report-name="\App\Exports\DtaMunicipalReportExport::REPORT_NAME"
        :action="route('lgu.monthlyReports.officialReports')"
        :period-options="$periodOptions"
        :period="$period"
        :report-status="$reportStatus"
        empty-title="Nothing to show"
        empty-description="Choose a reporting month."
    />
</x-layouts.dashboard>
