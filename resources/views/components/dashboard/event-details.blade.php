{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Read-only details of a festival or event for the PTO and LGU dashboards — status,
    PTO remarks, dates, place, contact, description, and photo. All text is escaped plain text.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['event'])

<div class="flex flex-col gap-4">
    @if ($event->evt_status === \App\Models\TourismEvent::STATUS_FOR_CORRECTION && filled($event->evt_review_remarks))
        <div role="note" class="rounded-md border border-warning/40 bg-warning-bg px-4 py-3 text-sm text-warning-strong">
            <p class="font-semibold">Returned for correction by the PTO</p>
            <p class="mt-1 whitespace-pre-line">{{ $event->evt_review_remarks }}</p>
        </div>
    @endif

    <section class="dashboard-panel">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="dashboard-panel-title">Details</h2>
            <x-dashboard.status-badge :tone="$event->statusTone()">{{ $event->statusLabel() }}</x-dashboard.status-badge>
        </div>
        <dl class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="detail-term">Dates</dt>
                <dd class="mt-1 text-sm text-sand-900">{{ $event->dateRangeLabel() }}</dd>
            </div>
            <div>
                <dt class="detail-term">Municipality</dt>
                <dd class="mt-1 text-sm text-sand-900">{{ $event->municipality?->mun_name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="detail-term">Venue</dt>
                <dd class="mt-1 text-sm text-sand-900">{{ $event->hasVenue() ? $event->evt_venue : 'Not set' }}</dd>
            </div>
            <div>
                <dt class="detail-term">Map location</dt>
                <dd class="mt-1 text-sm text-sand-900">{{ $event->hasCoordinates() ? $event->evt_lat.', '.$event->evt_lng : 'Not set' }}</dd>
            </div>
            <div>
                <dt class="detail-term">Contact information</dt>
                <dd class="mt-1 text-sm text-sand-900">{{ $event->evt_contact_info ?: '—' }}</dd>
            </div>
            <div>
                <dt class="detail-term">Public link</dt>
                <dd class="mt-1 text-sm text-sand-900">/events/{{ $event->evt_slug }}</dd>
            </div>
        </dl>
        <div class="mt-4">
            <p class="detail-term">Description</p>
            <p class="mt-1 text-sm leading-relaxed break-words whitespace-pre-line text-sand-800">{{ $event->evt_description }}</p>
        </div>
    </section>

    <section class="dashboard-panel">
        <h2 class="dashboard-panel-title">Photo</h2>
        @if ($event->hasImageFile())
            {{-- The whole photo (a portrait poster is not cropped). --}}
            <img src="{{ $event->imageUrl() }}" alt="Photo of {{ $event->evt_title }}" class="mt-3 max-h-96 w-auto max-w-full rounded-sm border border-sand-200 bg-sand-50 object-contain">
        @elseif ($event->evt_image)
            <p class="mt-2 flex items-start gap-1.5 rounded-sm border border-warning/40 bg-warning-bg px-3 py-2 text-xs font-medium text-warning-strong" role="status">
                <i class="ti ti-photo-off mt-0.5" aria-hidden="true"></i>
                <span>The saved photo file can no longer be found in storage, so public pages show the placeholder. Upload the photo again from Edit, or remove it there.</span>
            </p>
        @else
            <p class="mt-2 text-sm text-sand-500">No photo yet. The public page shows a placeholder.</p>
        @endif
    </section>

    <p class="text-xs text-sand-500">
        Added by {{ $event->createdBy?->usr_name ?? 'a former account' }}{{ $event->evt_created_at ? ' on '.$event->evt_created_at->format('M j, Y g:i A') : '' }}.
        @if ($event->updatedBy && $event->evt_updated_at)
            Last updated by {{ $event->updatedBy->usr_name }} on {{ $event->evt_updated_at->format('M j, Y g:i A') }}.
        @endif
    </p>
</div>
