{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO Events list — festivals and events of every municipality.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <x-dashboard.page-header
        title="Events"
        description="Festivals and events of every municipality. Published events appear on the public Explore page until they end. LGU events come here for review; events you add can be published directly."
    >
        <x-slot:actions>
            <a href="{{ route('pto.events.create') }}" class="btn-primary">
                <i class="ti ti-plus" aria-hidden="true"></i>
                Add Event
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <x-dashboard.event-list :events="$events" :filters="$filters" :route-prefix="$routePrefix" :municipalities="$municipalities" />
</x-layouts.dashboard>
