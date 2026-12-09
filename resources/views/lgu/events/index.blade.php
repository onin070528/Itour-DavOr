{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU Events list — the festivals and events of the LGU's own municipality.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <x-dashboard.page-header
        title="Events"
        :description="'Festivals and events of '.$municipality.'. Add an event as a Draft, then send it to the Provincial Tourism Office for review. It appears on the public Explore page once the PTO publishes it.'"
    >
        <x-slot:actions>
            <a href="{{ route('lgu.events.create') }}" class="btn-primary">
                <i class="ti ti-plus" aria-hidden="true"></i>
                Add event
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <x-dashboard.event-list :events="$events" :filters="$filters" :route-prefix="$routePrefix" />
</x-layouts.dashboard>
