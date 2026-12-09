{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public festival/event card — poster or photo (cropped to fit), date block, title,
    municipality, and venue. The whole card is one link to the public event page (a plain click opens
    the event details modal where the page has one). The single source
    of the card design: the Explore section, /events, and the event form's live preview all use it.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['event', 'preview' => false])

{{-- $event is an App\Models\TourismEvent with its municipality loaded.
     Public mode: a published event; only public fields are shown. A
     portrait poster is cropped to the card (object-cover), keeping the
     focus point staff chose (imageObjectPosition()); the event page
     shows it whole. With no photo the card shows a neutral icon, never a
     stock photo. The venue is optional: placeLabel() shows only the
     municipality when it is empty.
     Preview mode (`preview`): the event form's live preview. The event may
     be unsaved (no dates yet); the title is not a link, and the
     data-preview-* hooks let resources/js/form_preview_panel.js update the
     text with textContent as the form is typed in. --}}
@php
    $strImageUrl = $event->imageUrl();
    $arrCredit = $preview ? null : $event->photoCredit();
    $dtStart = $event->evt_start_date;
    $blnHasStarted = ! $preview && $dtStart !== null && $dtStart->lte(today());
@endphp

<article
    {{ $attributes->merge(['class' => 'group relative flex flex-col overflow-hidden rounded-md border border-sand-200 bg-sand-0 shadow-sm transition-all'.($preview ? '' : ' hover:-translate-y-0.5 hover:shadow-md')]) }}
    @if ($preview) data-event-preview @endif
>
    <div class="relative h-44 overflow-hidden bg-sand-200">
        @if ($strImageUrl || $preview)
            <img
                @if ($strImageUrl) src="{{ $strImageUrl }}" @endif
                alt="{{ $preview ? 'Photo preview' : $event->evt_title }}"
                loading="lazy"
                class="absolute inset-0 h-full w-full object-cover"
                style="object-position: {{ $event->imageObjectPosition() }}"
                @if ($preview) data-preview-photo @endif
                @if (! $strImageUrl) hidden @endif
            >
        @endif
        <div
            class="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-primary-100 to-sand-200"
            @if ($preview) data-preview-placeholder @endif
            @if ($strImageUrl) hidden @endif
        >
            <i class="ti ti-confetti text-5xl text-primary-700/40" aria-hidden="true"></i>
        </div>

        {{-- Date block: the start date, shown on every card. --}}
        <div class="absolute top-3 left-3 flex w-14 flex-col items-center rounded-sm bg-sand-0/95 py-1.5 text-center shadow-sm">
            <span class="text-[11px] font-bold tracking-wide text-primary-700 uppercase" @if ($preview) data-preview-month @endif>{{ $dtStart?->format('M') ?? '—' }}</span>
            <span class="font-display text-xl leading-none font-bold text-sand-900" @if ($preview) data-preview-day @endif>{{ $dtStart?->format('j') ?? '—' }}</span>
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
            <span @if ($preview) data-preview-dates @endif>{{ $event->dateRangeLabel() }}</span>
        </p>

        <h3 class="font-display text-lg font-bold break-words text-sand-900">
            @if ($preview)
                <span data-preview-title>{{ $event->evt_title }}</span>
            @else
                {{-- Stretched link: the ::after layer makes the entire card clickable. A plain click opens
                     the event details modal when the page has one (x-event-details-modal); otherwise,
                     and for new-tab clicks or without JavaScript, it opens the event page. --}}
                <a href="{{ route('events.show', $event->evt_slug) }}" data-event-details="{{ $event->evt_slug }}" class="after:absolute after:inset-0 after:content-[''] focus-visible:outline-2 focus-visible:outline-primary-700">{{ $event->evt_title }}</a>
            @endif
        </h3>

        <p class="flex items-start gap-1 text-xs font-medium text-sand-500">
            <i class="ti ti-map-pin mt-0.5" aria-hidden="true"></i>
            <span class="break-words" @if ($preview) data-preview-place @endif>{{ $event->placeLabel() }}</span>
        </p>
    </div>
</article>
