{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: One landing page "Things to do" tile, linking to Explore filtered by the activity.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['tile', 'signature' => false, 'suspended' => false])

{{-- $tile is one App\Services\ThingsToDoShowcase tile. The whole tile is
     ONE link, so the credit badge is a plain span (no nested link). The
     bottom gradient keeps the white text at least 4.5:1 over any photo. --}}
<a
    href="{{ route('explore', ['activity' => $tile['slug']]) }}"
    {{ $attributes->merge(['class' => 'group relative flex overflow-hidden rounded-md bg-sand-900 shadow-sm focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-accent-500']) }}
>
    <img
        src="{{ $tile['imageUrl'] }}"
        alt="{{ $tile['name'] }}"
        width="1600"
        height="1067"
        loading="lazy"
        decoding="async"
        class="absolute inset-0 h-full w-full object-cover transition-transform duration-300 group-hover:scale-105 motion-reduce:transition-none motion-reduce:group-hover:scale-100"
    >
    {{-- Summary comment: the text sits in the bottom ~60% of a tile (~65%
         on the signature card), where the overlay is at least 60% black:
         white text stays above 4.5:1 even over a white photo. --}}
    <span @class([
        'pointer-events-none absolute inset-0 bg-gradient-to-t',
        'from-black/90 via-black/75 via-60% to-black/10' => $signature,
        'from-black/90 via-black/75 via-55% to-black/0 to-90%' => ! $signature,
    ]) aria-hidden="true"></span>

    @if ($suspended)
        <span role="note" aria-label="Activity suspended due to an active advisory" class="absolute top-3 left-3 z-10 inline-flex items-center gap-1 rounded-sm bg-warning-bg px-2 py-0.5 text-[11px] font-bold tracking-wide text-warning-strong uppercase">
            <i class="ti ti-alert-triangle" aria-hidden="true"></i>
            Suspended
        </span>
    @endif

    @if ($tile['photoCredit'])
        <x-photo-credit-badge :credit="$tile['photoCredit']" :linked="false" class="absolute top-2 right-2" />
    @endif

    <span @class(['relative mt-auto flex flex-col text-white', 'p-5 sm:p-7' => $signature, 'p-4' => ! $signature])>
        <span @class(['font-display font-bold leading-snug', 'text-xl sm:text-3xl' => $signature, 'text-sm sm:text-lg' => ! $signature])>{{ $tile['name'] }}</span>

        @if ($signature)
            <span class="mt-2 max-w-xl text-sm leading-relaxed text-white/90 sm:text-base">{{ $tile['summary'] }}</span>
            @if (filled($tile['tip']))
                <span class="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-accent-300 sm:text-sm">
                    <i class="ti ti-bulb" aria-hidden="true"></i>
                    {{ $tile['tip'] }}
                </span>
            @endif
        @endif

        <span class="mt-2 inline-flex items-center gap-1 text-xs font-medium text-white/90">
            <i class="ti ti-map-pin" aria-hidden="true"></i>
            {{ $tile['placeCount'] }} {{ \Illuminate\Support\Str::plural('place', $tile['placeCount']) }}
        </span>
    </span>
</a>
