{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Landing page "Things to do" section — activities linking to the places in Explore.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['showcase', 'waterSuspended' => false])

{{-- $showcase is App\Services\ThingsToDoShowcase::forLanding(): the
     signature card, the 2×2 grid beside it, and the remaining tiles. With
     no signature every tile is in `rest`, shown as an even grid. Hidden
     when no activity qualifies. --}}
@php
    $blnHasSignature = $showcase['signature'] !== null;
    $intRestCount = count($showcase['rest']);
    // A single leftover tile in a two-column row stretches full width.
    $blnStretchLast = $blnHasSignature && $intRestCount % 2 === 1;
    $fnIsSuspended = fn (array $arrTile) => $waterSuspended && $arrTile['isWaterBased'];
    $strTileHeight = 'h-48 sm:h-56';
@endphp

@if ($blnHasSignature || $intRestCount > 0)
    <section id="things-to-do" class="border-y border-sand-200 bg-sand-100">
        <div class="mx-auto max-w-[1200px] px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <x-section-heading
                eyebrow="Things to do"
                description="From the country's first sunrise to a UNESCO forest."
                action-label="Explore all places"
                :action-href="route('explore')"
            >
                Top experiences in Davao Oriental
            </x-section-heading>

            @if ($blnHasSignature)
                <div class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <x-activity-tile
                        :tile="$showcase['signature']"
                        signature
                        :suspended="$fnIsSuspended($showcase['signature'])"
                        class="col-span-2 h-[26rem] lg:row-span-2 lg:h-auto"
                    />
                    @foreach ($showcase['grid'] as $arrTile)
                        <x-activity-tile :tile="$arrTile" :suspended="$fnIsSuspended($arrTile)" :class="$strTileHeight" />
                    @endforeach
                </div>

                @if ($intRestCount > 0)
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:mt-4 sm:gap-4">
                        @foreach ($showcase['rest'] as $arrTile)
                            <x-activity-tile
                                :tile="$arrTile"
                                :suspended="$fnIsSuspended($arrTile)"
                                :class="$blnStretchLast && $loop->last ? $strTileHeight.' col-span-2' : $strTileHeight"
                            />
                        @endforeach
                    </div>
                @endif
            @else
                <div class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                    @foreach ($showcase['rest'] as $arrTile)
                        <x-activity-tile :tile="$arrTile" :suspended="$fnIsSuspended($arrTile)" :class="$strTileHeight" />
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
