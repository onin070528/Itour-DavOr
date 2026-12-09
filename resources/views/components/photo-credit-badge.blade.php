{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public photo credit badge for a photo that is not our own.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['credit', 'linked' => true])

{{-- $credit is App\Support\PhotoCredit::forDisplay() output (credit, short,
     url). Inside a card that is itself one link, pass :linked="false": the
     badge is then a plain span (no nested link) with the full credit in its
     title attribute. Position it with the class attribute. --}}
@php($blnIsLink = $linked && filled($credit['url'] ?? null))
@if ($blnIsLink)
    <a
        href="{{ $credit['url'] }}"
        target="_blank"
        rel="noopener noreferrer"
        aria-label="Photo credit: {{ $credit['credit'] }}, opens in a new tab"
        title="Photo: {{ $credit['credit'] }}"
        {{ $attributes->merge(['class' => 'z-10 rounded bg-black/60 px-1.5 py-0.5 text-[11px] font-medium text-white/90 hover:bg-black/75']) }}
    >Photo: {{ $credit['short'] }}</a>
@else
    <span
        title="Photo: {{ $credit['credit'] }}"
        {{ $attributes->merge(['class' => 'z-10 rounded bg-black/60 px-1.5 py-0.5 text-[11px] font-medium text-white/90']) }}
    >Photo: {{ $credit['short'] }}</span>
@endif
