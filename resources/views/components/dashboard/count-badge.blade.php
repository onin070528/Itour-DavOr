{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Orange "needs action" count badge for the sidebar and the
    "Needs action" tabs. Shows the number of records waiting (capped at
    "99+"), nothing when the count is zero, and tells screen readers what
    the number means. Dark text on orange: 5.8:1 contrast (WCAG AA).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['count' => 0, 'navKey' => null])

@php
    $intCount = (int) $count;
    $strShown = $intCount > 99 ? '99+' : (string) $intCount;
@endphp

@if ($intCount > 0)
    <span {{ $attributes->merge(['class' => 'inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-accent-500 px-1.5 py-0.5 text-[10px] leading-none font-bold text-sand-900']) }} data-count-badge="{{ $intCount }}"@if ($navKey) data-nav-badge="{{ $navKey }}"@endif>{{ $strShown }}</span><span class="sr-only">{{ $intCount === 1 ? 'item needs' : 'items need' }} your action</span>
@endif
