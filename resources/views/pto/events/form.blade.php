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

    @php
        // Summary comment: the subtitle follows what the save buttons below can do.
        $strDescription = match (true) {
            $isNew => 'Save and publish to show the event on Explore right away, or save it as a draft to finish later.',
            $event->evt_status === \App\Models\TourismEvent::STATUS_PUBLISHED => 'This event is published. Changes are public as soon as you save them.',
            $event->evt_status === \App\Models\TourismEvent::STATUS_FOR_PTO_REVIEW => 'This LGU event is waiting for your review. Save your changes here, then publish it or return it for correction from the event page.',
            $event->isPublishableByPto() => 'Save and publish when the event is ready, or save your changes and publish it later.',
            default => 'Save your changes. An LGU event is published only after the LGU sends it for review.',
        };
    @endphp

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add event' : 'Edit '.$event->evt_title"
            :description="$strDescription"
        />
    </div>

    <x-dashboard.event-form :event="$event" :is-new="$isNew" :route-prefix="$routePrefix" :form-actions="$formActions" :is-pto-workflow="$isPtoWorkflow" :municipalities="$municipalities" :max-image-kb="$maxImageKb" />
</x-layouts.dashboard>
