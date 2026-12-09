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

    @php
        // Summary comment: the subtitle follows what the save buttons below can do.
        $strDescription = ! $isNew && $event->evt_status === \App\Models\TourismEvent::STATUS_FOR_CORRECTION
            ? 'The PTO returned this event. Fix the items in the remarks, then save and resubmit.'
            : 'Save and submit to send the event to the Provincial Tourism Office for review, or save it as a draft to finish later. It is public only after the PTO publishes it.';
    @endphp

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add event' : 'Edit '.$event->evt_title"
            :description="$strDescription"
        />
    </div>

    <x-dashboard.event-form :event="$event" :is-new="$isNew" :route-prefix="$routePrefix" :form-actions="$formActions" :is-pto-workflow="$isPtoWorkflow" :locked-municipality="$municipality" :max-image-kb="$maxImageKb" />
</x-layouts.dashboard>
