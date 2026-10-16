{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Establishment Official DOT Reports — the establishment's
    Monthly Tourist Arrival Report for a month it has a monthly report
    for: preview, PDF and Excel; official once the LGU verified the
    report, a working copy before that.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('establishment.settings')">
    <x-dashboard.page-header
        title="Official DOT Reports"
        description="Your Monthly Tourist Arrival Report in the Department of Tourism's official format, from the arrivals in your monthly report."
    >
        <x-slot:actions>
            <a href="{{ route('establishment.arrivals.monthly') }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                <i class="ti ti-arrow-left" aria-hidden="true"></i>
                Back to Monthly Reports
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <x-dashboard.official-dot-reports
        :report-name="\App\Exports\DtaOneReportExport::REPORT_NAME"
        :action="route('establishment.arrivals.officialReports')"
        :period-options="$periodOptions"
        :period="$period"
        :report-status="$reportStatus"
        empty-title="No monthly reports yet"
        empty-description="Save a monthly report under Monthly Reports first. Months without a monthly report have no official report, and are never counted as zero."
    />
</x-layouts.dashboard>
