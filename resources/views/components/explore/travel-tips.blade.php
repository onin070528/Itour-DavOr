{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Explore page "Know before you go" — the published travel tips in their sort order. A tip
    expands to show its text; a tip linked to an existing page (e.g. Emergency Hotlines) opens that page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['tips'])

{{-- $tips are published App\Models\TravelTip records. Text is plain and
     Blade-escaped; line breaks are kept. The link target comes only from
     the configured allowlist (TravelTip::linkUrl()), and hotline data is
     never copied here. Rendered only when there is at least one tip. --}}
<section id="explore-tips" aria-labelledby="explore-tips-title" class="mt-10">
    <h2 id="explore-tips-title" class="font-display text-xl font-bold text-sand-900">Know before you go</h2>
    <p class="mt-1 text-sm text-sand-600">Practical tips from the Provincial Tourism Office.</p>

    <div class="mt-4 grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($tips as $objTip)
            @php
                $strLinkUrl = $objTip->linkUrl();
                $strLinkLabel = $objTip->tip_link_route ? config('tourism_directory.travel_tip_link_routes.'.$objTip->tip_link_route) : null;
            @endphp
            @if ($strLinkUrl)
                <a href="{{ $strLinkUrl }}" data-travel-tip class="group flex h-full flex-col gap-2 rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm transition-shadow hover:border-primary-300 hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary-700">
                    <span class="flex items-center gap-2.5 font-display text-base font-bold text-sand-900">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700"><i class="ti {{ $objTip->iconClass() }}" aria-hidden="true"></i></span>
                        {{ $objTip->tip_title }}
                    </span>
                    <span class="line-clamp-3 text-sm leading-relaxed break-words text-sand-600">{{ $objTip->tip_content }}</span>
                    <span class="mt-auto inline-flex items-center gap-1 text-sm font-semibold text-primary-700 group-hover:text-primary-900">
                        Open {{ $strLinkLabel ?? 'page' }}
                        <i class="ti ti-arrow-right" aria-hidden="true"></i>
                    </span>
                </a>
            @else
                <details data-travel-tip class="group rounded-md border border-sand-200 bg-sand-0 shadow-sm open:border-primary-300">
                    <summary class="flex cursor-pointer list-none items-center gap-2.5 p-4 font-display text-base font-bold text-sand-900 hover:text-primary-700 [&::-webkit-details-marker]:hidden">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700"><i class="ti {{ $objTip->iconClass() }}" aria-hidden="true"></i></span>
                        <span class="flex-1">{{ $objTip->tip_title }}</span>
                        <i class="ti ti-chevron-down text-sand-500 transition-transform group-open:rotate-180" aria-hidden="true"></i>
                    </summary>
                    <p class="px-4 pb-4 text-sm leading-relaxed break-words whitespace-pre-line text-sand-700">{{ $objTip->tip_content }}</p>
                </details>
            @endif
        @endforeach
    </div>
</section>
