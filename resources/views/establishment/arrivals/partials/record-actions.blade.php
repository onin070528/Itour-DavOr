{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Row actions on Arrival Records — View Details (where QR
    verification decisions are made) and Edit, shown only when
    ArrivalPolicy allows them. On a wide screen the two buttons have the
    same width in two fixed columns, so they line up from row to row even
    when a row has no Edit. One Edit for every record: Manual Entries and
    QR Check-ins alike.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $actionClass = 'inline-flex min-h-9 items-center justify-center gap-1.5 rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-700 hover:border-primary-300 hover:text-primary-700 md:w-full';
@endphp
<div class="flex flex-wrap items-center gap-2 md:ml-auto md:grid md:w-max md:grid-cols-[5.5rem_5.5rem]">
    <button type="button" data-modal-open="arrival-details-{{ $record->arr_id }}" class="{{ $actionClass }}">
        <i class="ti ti-eye" aria-hidden="true"></i>
        @can('approve', $record)
            Review
        @else
            View
        @endcan
        <span class="sr-only">details of {{ $record->displayId() }}</span>
    </button>
    @can('update', $record)
        <a href="{{ route('establishment.arrivals.edit', $record) }}" class="{{ $actionClass }}">
            <i class="ti ti-pencil" aria-hidden="true"></i>
            Edit
            <span class="sr-only">{{ $record->displayId() }}</span>
        </a>
    @endcan
</div>
