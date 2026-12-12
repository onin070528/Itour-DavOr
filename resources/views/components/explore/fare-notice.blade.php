{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Minimum fare notice for the municipality chosen on Explore (config/municipality_fares.php).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['municipality'])

@php
    $arrFare = config('municipality_fares.municipalities.'.$municipality);
    $arrBasisLabels = ['reported' => 'Reported notice', 'dated' => 'Older source', 'partial' => 'Partial pricing'];
@endphp

@if ($arrFare)
    <aside class="mt-4 rounded-md border border-accent-500/40 bg-accent-500/10 p-4" aria-label="Minimum fare notice for {{ $municipality }}" data-fare-notice>
        <p class="text-xs font-semibold tracking-wide text-accent-700 uppercase"><i class="ti ti-receipt" aria-hidden="true"></i> Minimum fare notice · {{ $municipality }}</p>
        <p class="mt-1 text-lg font-semibold text-sand-900">{{ $arrFare['minimum_fare'] }} <span class="text-sm font-normal text-sand-600">· {{ $arrFare['mode'] }}</span></p>
        <p class="mt-1 text-sm text-sand-700">{{ $arrFare['notice'] }}</p>
        <p class="mt-2 text-xs text-sand-600">{{ $arrBasisLabels[$arrFare['basis']] ?? 'Notice' }} · Source: {{ $arrFare['source'] }} · Checked {{ config('municipality_fares.checked_on') }}. Not official unless the LGU confirms it.</p>
    </aside>
@endif
