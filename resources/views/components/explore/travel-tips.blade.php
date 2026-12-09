{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Explore page "Know before you go" — the published travel tips in their sort order. A tip
    expands to show its text; a tip linked to an existing page (e.g. Emergency Hotlines) opens that page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['tips'])

{{-- $tips are published App\Models\TravelTip records, each drawn by
     x-explore.travel-tip-card (plain, Blade-escaped text; allowlisted
     links only). Rendered only when there is at least one tip. --}}
<section id="explore-tips" aria-labelledby="explore-tips-title" class="mt-10">
    <h2 id="explore-tips-title" class="font-display text-xl font-bold text-sand-900">Know before you go</h2>
    <p class="mt-1 text-sm text-sand-600">Practical tips from the Provincial Tourism Office.</p>

    <div class="mt-4 grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($tips as $objTip)
            <x-explore.travel-tip-card :tip="$objTip" />
        @endforeach
    </div>
</section>
