{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Row actions on Arrival Records — View Details (where QR
    verification decisions are made) and Edit / Edit on Behalf, shown only
    when ArrivalPolicy allows them.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<div class="flex flex-wrap items-center gap-2 md:justify-end">
    <button type="button" data-modal-open="arrival-details-{{ $record->arr_id }}" class="inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-700 hover:border-primary-300 hover:text-primary-700">
        <i class="ti ti-eye" aria-hidden="true"></i>
        @can('approve', $record)
            Review
        @else
            View Details
        @endcan
        <span class="sr-only">{{ $record->displayId() }}</span>
    </button>
    @can('update', $record)
        <a href="{{ route('establishment.arrivals.edit', $record) }}" class="inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-700 hover:border-primary-300 hover:text-primary-700">
            <i class="ti ti-pencil" aria-hidden="true"></i>
            {{ $record->isQrCheckin() ? 'Edit on Behalf' : 'Edit' }}
            <span class="sr-only">{{ $record->displayId() }}</span>
        </a>
    @endcan
</div>
