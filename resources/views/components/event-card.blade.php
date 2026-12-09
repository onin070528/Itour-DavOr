{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public festival/event card — poster or photo (cropped to fit), date block, title,
    municipality, and venue. The whole card is one link to the public event page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['event'])

{{-- $event is a published App\Models\TourismEvent with its municipality
     loaded. Only public fields are shown. A portrait poster is cropped to
     the card (object-cover); the event page shows it whole. With no photo
     the card shows a neutral icon, never a stock photo. --}}
@php
    $strImageUrl = $event->imageUrl();
    $arrCredit = $event->photoCredit();
    $blnHasStarted = $event->evt_start_date->lte(today());
@endphp

<article {{ $attributes->merge(['class' => 'group relative flex flex-col overflow-hidden rounded-md border border-sand-200 bg-sand-0 shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md']) }}>
    <div class="relative h-44 overflow-hidden bg-sand-200">
        @if ($strImageUrl)
            <img src="{{ $strImageUrl }}" alt="{{ $event->evt_title }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
        @else
            <div class="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-primary-100 to-sand-200">
                <i class="ti ti-confetti text-5xl text-primary-700/40" aria-hidden="true"></i>
            </div>
        @endif

        {{-- Date block: the start date, shown on every card. --}}
        <div class="absolute top-3 left-3 flex w-14 flex-col items-center rounded-sm bg-sand-0/95 py-1.5 text-center shadow-sm">
            <span class="text-[11px] font-bold tracking-wide text-primary-700 uppercase">{{ $event->evt_start_date->format('M') }}</span>
            <span class="font-display text-xl leading-none font-bold text-sand-900">{{ $event->evt_start_date->format('j') }}</span>
        </div>

        @if ($blnHasStarted)
            <span class="absolute top-3 right-3 rounded-sm bg-success px-2 py-1 text-[11px] font-semibold text-sand-0">Happening now</span>
        @endif

        @if ($arrCredit)
            <x-photo-credit-badge :credit="$arrCredit" :linked="false" class="absolute right-2 bottom-2" />
        @endif
    </div>

    <div class="flex flex-1 flex-col gap-1.5 p-5">
        <p class="flex items-center gap-1 text-xs font-semibold text-primary-700">
            <i class="ti ti-calendar-event" aria-hidden="true"></i>
            {{ $event->dateRangeLabel() }}
        </p>

        {{-- Stretched link: the ::after layer makes the entire card clickable. --}}
        <h3 class="font-display text-lg font-bold break-words text-sand-900">
            <a href="{{ route('events.show', $event->evt_slug) }}" class="after:absolute after:inset-0 after:content-[''] focus-visible:outline-2 focus-visible:outline-primary-700">{{ $event->evt_title }}</a>
        </h3>

        <p class="flex items-start gap-1 text-xs font-medium text-sand-500">
            <i class="ti ti-map-pin mt-0.5" aria-hidden="true"></i>
            <span class="break-words">{{ $event->evt_venue }}{{ $event->municipality ? ', '.$event->municipality->mun_name : '' }}</span>
        </p>
    </div>
</article>
