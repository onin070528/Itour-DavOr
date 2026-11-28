{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Status indicator (success, warning, danger, info, neutral) —
    coloured text with a small square marker, no pill or tinted background.
    The text colours meet WCAG AA contrast on white and sand backgrounds
    (warning uses the darker --color-warning-strong for its text).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['tone' => 'neutral'])

@php
    [$strTextClass, $strMarkerClass] = match ($tone) {
        'success' => ['text-success', 'bg-success'],
        'warning' => ['text-warning-strong', 'bg-warning'],
        'danger' => ['text-danger', 'bg-danger'],
        'info' => ['text-primary-700', 'bg-primary-700'],
        default => ['text-sand-700', 'bg-sand-500'],
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 text-xs font-semibold {$strTextClass}"]) }}>
    <span class="h-2 w-2 shrink-0 {{ $strMarkerClass }}" aria-hidden="true"></span>
    {{ $slot }}
</span>
