{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: "About Davao Oriental" section below the landing hero.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{-- $about: the about_* rows of tbl_site_settings (plain text, escaped here). --}}
@props(['about' => [], 'map' => null])

@php
    $arrFacts = [];
    foreach (range(1, 4) as $intFact) {
        $strValue = trim((string) ($about["about_fact_{$intFact}_value"] ?? ''));
        $strLabel = trim((string) ($about["about_fact_{$intFact}_label"] ?? ''));
        if ($strValue !== '' || $strLabel !== '') {
            $arrFacts[] = ['value' => $strValue, 'label' => $strLabel];
        }
    }
    $strLinkUrl = trim((string) ($about['about_link_url'] ?? ''));
    $blnHasContent = filled($about['about_heading'] ?? null) || filled($about['about_intro'] ?? null);
@endphp

@if ($blnHasContent)
    {{-- scroll-mt matches the sticky header: 63px, and 90px from lg up where the login bar shows. --}}
    {{-- Sand band, like the other alternating landing sections: the border marks the change to the white Directory section below. --}}
    <section id="about" class="scroll-mt-[63px] border-b border-sand-200 bg-sand-100 lg:scroll-mt-[90px]" data-about-section>
        <div @class(['mx-auto max-w-[1200px] px-4 py-14 sm:px-6 lg:px-8', 'grid gap-10 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center' => $map])>
            {{-- @container: the heading scales with this column so it stays on one line from sm up. --}}
            <div class="@container max-w-3xl">
                <x-section-heading
                    :eyebrow="$about['about_label'] ?? null"
                    :description="$about['about_intro'] ?? null"
                    text-width="w-full"
                    heading-class="text-2xl sm:text-[min(1.875rem,3.9cqw)] sm:whitespace-nowrap"
                    description-class="sm:text-justify sm:hyphens-auto"
                >
                    {{ $about['about_heading'] ?? '' }}
                </x-section-heading>

                @if ($arrFacts !== [])
                    <dl class="mt-8 grid grid-cols-2 gap-3">
                        @foreach ($arrFacts as $arrFact)
                            <div class="rounded-md border border-sand-200 bg-sand-0 p-4">
                                <dt class="sr-only">{{ $arrFact['label'] }}</dt>
                                <dd>
                                    <span class="block font-display text-lg font-bold text-primary-700">{{ $arrFact['value'] }}</span>
                                    <span class="mt-0.5 block text-xs text-sand-700">{{ $arrFact['label'] }}</span>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if ($strLinkUrl !== '')
                    <a href="{{ $strLinkUrl }}" class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-primary-700 transition-colors hover:text-primary-900">
                        Read the full history
                        <i class="ti ti-arrow-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>

            @if ($map)
                <x-province-map :map="$map" />
            @endif
        </div>
    </section>
@endif
