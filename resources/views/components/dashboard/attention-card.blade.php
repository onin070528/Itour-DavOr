{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Dashboard "Needs your attention" card: one row per queue of
    records waiting for the signed-in user (App\Services\
    ActionRequiredService::itemsFor()), each with its count and a link to
    the page where the records are handled. The counts are the same as the
    sidebar badges.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['items' => []])

<section {{ $attributes->merge(['class' => 'rounded-md border border-sand-200 bg-sand-0 p-5']) }} data-attention-card aria-labelledby="attention-card-heading">
    <h2 id="attention-card-heading" class="flex items-center gap-2 font-display text-base font-bold text-sand-900">
        <i class="ti ti-bell-ringing text-accent-600" aria-hidden="true"></i>
        Needs your attention
    </h2>

    @if ($items === [])
        <p class="mt-2 text-sm text-sand-600" data-attention-empty>Nothing is waiting for your action right now.</p>
    @else
        <ul class="mt-3 divide-y divide-sand-200">
            @foreach ($items as $arrItem)
                <li>
                    <a href="{{ $arrItem['href'] }}" data-attention-item="{{ $arrItem['key'] }}" class="flex items-center justify-between gap-3 rounded-sm px-1 py-2.5 text-sm font-semibold text-sand-800 hover:bg-sand-50 hover:text-primary-700 focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:outline-none">
                        <span>{{ $arrItem['label'] }}</span>
                        <span class="flex items-center gap-2">
                            <x-dashboard.count-badge :count="$arrItem['count']" />
                            <i class="ti ti-chevron-right text-sand-400" aria-hidden="true"></i>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
