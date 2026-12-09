{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU create/edit form for a festival or event of its own municipality.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <a href="{{ route('lgu.events.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
        <i class="ti ti-arrow-left" aria-hidden="true"></i> All events
    </a>

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add Event' : 'Edit '.$event->evt_title"
            description="Events are saved as a Draft. Send the event to the Provincial Tourism Office for review from its page when it is ready."
        />
    </div>

    <x-dashboard.event-form :event="$event" :is-new="$isNew" :route-prefix="$routePrefix" :locked-municipality="$municipality" :max-image-kb="$maxImageKb" />
</x-layouts.dashboard>
