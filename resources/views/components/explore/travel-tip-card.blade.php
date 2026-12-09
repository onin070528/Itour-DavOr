{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: One "Know before you go" travel tip card: a link card when the tip opens an existing page,
    otherwise a card that expands to show its text. Used by the Explore section and, in preview mode,
    by the PTO travel tip form.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['tip', 'preview' => false])

{{-- $tip is an App\Models\TravelTip. Text is plain and Blade-escaped; line
     breaks are kept. The link target comes only from the configured
     allowlist (TravelTip::linkUrl()), and hotline data is never copied here.
     Preview mode always shows the expanded card, with data-preview-* hooks
     that resources/js/form_preview_panel.js fills with textContent. --}}
@php
    $strLinkUrl = $preview ? null : $tip->linkUrl();
    $strLinkLabel = $tip->tip_link_route ? config('tourism_directory.travel_tip_link_routes.'.$tip->tip_link_route) : null;
@endphp

@if ($strLinkUrl)
    <a href="{{ $strLinkUrl }}" data-travel-tip class="group flex h-full flex-col gap-2 rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm transition-shadow hover:border-primary-300 hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary-700">
        <span class="flex items-center gap-2.5 font-display text-base font-bold text-sand-900">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700"><i class="ti {{ $tip->iconClass() }}" aria-hidden="true"></i></span>
            {{ $tip->tip_title }}
        </span>
        <span class="line-clamp-3 text-sm leading-relaxed break-words text-sand-600">{{ $tip->tip_content }}</span>
        <span class="mt-auto inline-flex items-center gap-1 text-sm font-semibold text-primary-700 group-hover:text-primary-900">
            Open {{ $strLinkLabel ?? 'page' }}
            <i class="ti ti-arrow-right" aria-hidden="true"></i>
        </span>
    </a>
@else
    <details
        @if ($preview) open data-travel-tip-preview @else data-travel-tip @endif
        class="group rounded-md border border-sand-200 bg-sand-0 shadow-sm open:border-primary-300"
    >
        <summary class="flex cursor-pointer list-none items-center gap-2.5 p-4 font-display text-base font-bold text-sand-900 hover:text-primary-700 [&::-webkit-details-marker]:hidden">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700"><i class="ti {{ $tip->iconClass() }}" aria-hidden="true" @if ($preview) data-preview-icon @endif></i></span>
            <span class="flex-1 break-words" @if ($preview) data-preview-title @endif>{{ $tip->tip_title }}</span>
            <i class="ti ti-chevron-down text-sand-500 transition-transform group-open:rotate-180" aria-hidden="true"></i>
        </summary>
        <p class="px-4 pb-4 text-sm leading-relaxed break-words whitespace-pre-line text-sand-700" @if ($preview) data-preview-content @endif>{{ $tip->tip_content }}</p>
        @if ($preview && $strLinkLabel)
            <p class="px-4 pb-4 text-xs text-sand-500">On Explore, this card opens {{ $strLinkLabel }} instead.</p>
        @endif
    </details>
@endif
