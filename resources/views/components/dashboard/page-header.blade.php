{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Dashboard page header — title, description and action slot.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['title', 'description' => null])

<div class="relative flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
    {{-- -z-10 keeps it behind the header text and cards; it fades out to the left. --}}
    <x-dashboard.sunrise-watermark preserveAspectRatio="xMaxYMin slice" class="absolute -top-6 -right-6 -z-10 h-44 w-[34rem]max-w-[calc(100%+3rem)] text-primary-700 opacity-[0.14] [mask-image:linear-gradient(to_right,transparent,black_45%)]" />

    <div>
        <h1 class="text-2xl sm:text-3xl">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1.5 max-w-2xl text-sm leading-relaxed text-sand-600">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
