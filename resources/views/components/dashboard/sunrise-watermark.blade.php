{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Decorative "Panoramic Sunrise & Pacific Waves" watermark. Position,
    size, colour and opacity are set by the caller; viewBox picks the crop.
    The sun is centred at (520, 130).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['viewBox' => '0 0 800 260'])

@php
    // Long and short rays fanned over the sun, as [angle, outer radius].
    $arrRays = [
        [8, 150], [19, 128], [30, 162], [41, 134], [52, 158], [63, 130], [74, 150], [85, 126],
        [95, 126], [106, 150], [117, 130], [128, 158], [139, 134], [150, 162], [161, 128], [172, 150],
    ];
    // Swell rows below the horizon, as [height, horizontal offset].
    $arrSwells = [[158, 0], [180, -55], [204, -20], [230, -90], [258, -40], [288, -110], [320, -10], [354, -75], [390, -35]];
@endphp

<svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="{{ $viewBox }}"
    fill="none"
    stroke="currentColor"
    stroke-width="3"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    focusable="false"
    {{ $attributes->class('pointer-events-none select-none print:hidden') }}
>
    {{-- Rising sun --}}
    <path d="M450 130 A70 70 0 0 1 590 130" stroke-width="4" />

    {{-- Rays; every other one is broken into dashes --}}
    @foreach ($arrRays as [$intAngle, $intOuter])
        <line
            x1="{{ round(520 + 86 * cos(deg2rad($intAngle)), 1) }}"
            y1="{{ round(130 - 86 * sin(deg2rad($intAngle)), 1) }}"
            x2="{{ round(520 + $intOuter * cos(deg2rad($intAngle)), 1) }}"
            y2="{{ round(130 - $intOuter * sin(deg2rad($intAngle)), 1) }}"
            @if ($loop->odd) stroke-dasharray="26 9" @endif
        />
    @endforeach

    {{-- Horizon --}}
    <path d="M350 130 H690 M710 130 H735" />

    {{-- Drifting swells on both sides of the sun --}}
    <path d="M20 112 q40 -16 80 0 t80 0 t80 0 t80 0" />
    <path d="M130 88 q35 -14 70 0 t70 0 t70 0" stroke-dasharray="90 14" />
    <path d="M250 44 q22 -10 44 0 t44 0" />
    <path d="M280 62 q22 -10 44 0 t44 0" stroke-dasharray="30 10" />
    <path d="M660 56 q22 -10 44 0 t44 0 t44 0" stroke-dasharray="50 10" />
    <path d="M690 78 q22 -10 44 0 t44 0 t44 0" />
    <path d="M670 108 q35 -18 70 0 t70 0" />

    {{-- Pacific waves --}}
    @foreach ($arrSwells as [$intY, $intOffset])
        <path
            d="M{{ $intOffset }} {{ $intY }} q55 -22 110 0 t110 0 t110 0 t110 0 t110 0 t110 0 t110 0 t110 0 t110 0"
            @if ($loop->even) stroke-dasharray="150 14 60 14" @endif
        />
    @endforeach
</svg>
