{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Per-row indicator of photos waiting for LGU verification. Expects $intPhotoCount and $strDetailsUrl.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@if ($intPhotoCount > 0)
    <a href="{{ $strDetailsUrl }}#photo-review" class="mt-1 flex w-fit items-center gap-1 rounded-sm bg-warning-bg px-1.5 py-0.5 text-[11px] font-semibold text-warning-strong" data-pending-photos="{{ $intPhotoCount }}">
        <i class="ti ti-camera" aria-hidden="true"></i>
        {{ $intPhotoCount }} {{ Str::plural('photo', $intPhotoCount) }} to verify
    </a>
@endif
