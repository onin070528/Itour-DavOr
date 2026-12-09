{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO create/edit form for a festival or event (any municipality).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <a href="{{ route('pto.events.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
        <i class="ti ti-arrow-left" aria-hidden="true"></i> All events
    </a>

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add Event' : 'Edit '.$event->evt_title"
            :description="$isNew ? 'A new event is saved as a Draft. Publish it from the event page when it is ready.' : 'Changes to a published event are public as soon as you save them.'"
        />
    </div>

    <x-dashboard.event-form :event="$event" :is-new="$isNew" :route-prefix="$routePrefix" :municipalities="$municipalities" :max-image-kb="$maxImageKb" />
</x-layouts.dashboard>
