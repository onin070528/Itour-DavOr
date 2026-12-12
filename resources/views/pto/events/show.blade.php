{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO view of one festival or event, with the workflow actions its status allows:
    edit, publish, return for correction (remarks required), archive, restore, delete (Drafts only).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@use('App\Models\TourismEvent')
@php
    $strStatus = $event->evt_status;
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <a href="{{ route('pto.events.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
        <i class="ti ti-arrow-left" aria-hidden="true"></i> All events
    </a>

    <div class="mt-3">
        <x-dashboard.page-header :title="$event->evt_title" :description="$event->municipality?->mun_name.' · '.$event->dateRangeLabel()">
            <x-slot:actions>
                @if ($event->isEditableByPto())
                    <a href="{{ route('pto.events.edit', $event) }}" class="btn-secondary">
                        <i class="ti ti-pencil" aria-hidden="true"></i> Edit
                    </a>
                @endif

                @if ($event->isPublishableByPto())
                    <form data-submit-once method="POST" action="{{ route('pto.events.publish', $event) }}">
                        @csrf
                        @method('PATCH')
                        <button type="button" data-confirm-trigger data-confirm-title="Publish this event?" data-confirm-message="It appears on the public Explore page until its end date." data-confirm-label="Publish" class="btn-primary">
                            <i class="ti ti-world-upload" aria-hidden="true"></i> Approve &amp; Publish
                        </button>
                    </form>
                @endif

                @if ($strStatus === TourismEvent::STATUS_FOR_PTO_REVIEW)
                    <button type="button" data-modal-open="return-event-modal" class="btn-warning px-4 py-2.5 text-sm">
                        <i class="ti ti-arrow-back-up" aria-hidden="true"></i> Return for Correction
                    </button>
                @endif

                @if ($strStatus === TourismEvent::STATUS_ARCHIVED)
                    <form data-submit-once method="POST" action="{{ route('pto.events.restore', $event) }}">
                        @csrf
                        @method('PATCH')
                        <button type="button" data-confirm-trigger data-confirm-title="Restore this event to Draft?" data-confirm-message="It stays hidden from the public until it is published again." data-confirm-label="Restore" class="btn-secondary">
                            <i class="ti ti-restore" aria-hidden="true"></i> Restore to Draft
                        </button>
                    </form>
                @else
                    <form data-submit-once method="POST" action="{{ route('pto.events.archive', $event) }}">
                        @csrf
                        @method('PATCH')
                        <button type="button" data-confirm-trigger data-confirm-title="Archive this event?" data-confirm-message="It is removed from the public site and kept as a historical record. Archived events cannot be deleted." data-confirm-label="Archive" data-confirm-tone="danger" class="btn-secondary">
                            <i class="ti ti-archive" aria-hidden="true"></i> Archive
                        </button>
                    </form>
                @endif

                @if ($strStatus === TourismEvent::STATUS_DRAFT)
                    <form data-submit-once method="POST" action="{{ route('pto.events.destroy', $event) }}">
                        @csrf
                        @method('DELETE')
                        <button type="button" data-confirm-trigger data-confirm-title="Delete this draft event?" data-confirm-message="The draft and its photo are removed. This cannot be undone." data-confirm-label="Delete" data-confirm-tone="danger" class="inline-flex items-center gap-2 rounded-sm bg-danger px-4 py-2.5 text-sm font-semibold text-sand-0 hover:opacity-90">
                            <i class="ti ti-trash" aria-hidden="true"></i> Delete
                        </button>
                    </form>
                @endif
            </x-slot:actions>
        </x-dashboard.page-header>
    </div>

    @if ($strStatus === TourismEvent::STATUS_DRAFT && ! $event->isCreatedByPto())
        <p role="note" class="mt-4 max-w-3xl rounded-md border border-sand-200 bg-sand-50 px-4 py-3 text-sm text-sand-700">
            This is an LGU draft. The LGU sends it for review before it can be published.
        </p>
    @endif

    <div class="mt-6 max-w-3xl">
        <x-dashboard.event-details :event="$event" />
    </div>

    @if ($strStatus === TourismEvent::STATUS_FOR_PTO_REVIEW)
        <x-dashboard.modal id="return-event-modal" title="Return for correction" :open="$errors->has('remarks')">
            <form data-submit-once id="return-event-form" method="POST" action="{{ route('pto.events.return', $event) }}" class="flex flex-col gap-3">
                @csrf
                @method('PATCH')
                <p class="text-sm text-sand-700">The LGU sees these remarks on the event and can resubmit it after making the changes.</p>
                <div>
                    <label for="return-event-remarks" class="form-label">Remarks <span class="text-danger" aria-hidden="true">*</span></label>
                    <textarea id="return-event-remarks" name="remarks" rows="4" required maxlength="2000" class="form-input">{{ old('remarks') }}</textarea>
                    @error('remarks') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </form>
            <x-slot:footer>
                <button type="button" data-modal-close class="btn-secondary">Cancel</button>
                <button type="submit" form="return-event-form" class="btn-warning px-4 py-2.5 text-sm">Return for Correction</button>
            </x-slot:footer>
        </x-dashboard.modal>
    @endif
</x-layouts.dashboard>
