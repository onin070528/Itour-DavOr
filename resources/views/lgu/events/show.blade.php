{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU view of one of its own festivals or events, with the actions its status allows:
    edit and send for PTO review (Draft, For Correction) or withdraw to Draft (pending, returned).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@use('App\Models\TourismEvent')
@php
    $strStatus = $event->evt_status;
    $blnCanWithdraw = in_array($strStatus, [TourismEvent::STATUS_FOR_PTO_REVIEW, TourismEvent::STATUS_FOR_CORRECTION], true);
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <a href="{{ route('lgu.events.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
        <i class="ti ti-arrow-left" aria-hidden="true"></i> All events
    </a>

    <div class="mt-3">
        <x-dashboard.page-header :title="$event->evt_title" :description="$event->dateRangeLabel()">
            <x-slot:actions>
                @if ($event->isEditableByLgu())
                    <a href="{{ route('lgu.events.edit', $event) }}" class="btn-secondary">
                        <i class="ti ti-pencil" aria-hidden="true"></i> Edit
                    </a>
                    <form data-submit-once method="POST" action="{{ route('lgu.events.submit', $event) }}">
                        @csrf
                        @method('PATCH')
                        <button type="button" data-confirm-trigger data-confirm-title="Send this event for PTO review?" data-confirm-message="You cannot edit it while the Provincial Tourism Office reviews it. It is public only after the PTO publishes it." data-confirm-label="Send for Review" class="btn-primary">
                            <i class="ti ti-send" aria-hidden="true"></i> {{ $strStatus === TourismEvent::STATUS_FOR_CORRECTION ? 'Resubmit to PTO' : 'Send for PTO Review' }}
                        </button>
                    </form>
                @endif

                @if ($blnCanWithdraw)
                    <form data-submit-once method="POST" action="{{ route('lgu.events.withdraw', $event) }}">
                        @csrf
                        @method('PATCH')
                        <button type="button" data-confirm-trigger data-confirm-title="Withdraw this event to Draft?" data-confirm-message="It leaves the PTO review list. You can edit it and send it again." data-confirm-label="Withdraw" class="btn-secondary">
                            <i class="ti ti-arrow-back-up" aria-hidden="true"></i> Withdraw to Draft
                        </button>
                    </form>
                @endif
            </x-slot:actions>
        </x-dashboard.page-header>
    </div>

    @if ($strStatus === TourismEvent::STATUS_PUBLISHED)
        <p role="note" class="mt-4 max-w-3xl rounded-md border border-sand-200 bg-sand-50 px-4 py-3 text-sm text-sand-700">
            This event is published. To change it, contact the Provincial Tourism Office.
        </p>
    @elseif ($strStatus === TourismEvent::STATUS_ARCHIVED)
        <p role="note" class="mt-4 max-w-3xl rounded-md border border-sand-200 bg-sand-50 px-4 py-3 text-sm text-sand-700">
            This event was archived by the Provincial Tourism Office and is kept as a historical record.
        </p>
    @endif

    <div class="mt-6 max-w-3xl">
        <x-dashboard.event-details :event="$event" />
    </div>
</x-layouts.dashboard>
