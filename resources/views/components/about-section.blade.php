{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: "About Davao Oriental" section below the landing hero.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{-- $about: the about_* rows of tbl_site_settings (plain text, escaped here). --}}
@props(['about' => []])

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
    <section id="about" class="scroll-mt-[63px] border-b border-sand-200 bg-sand-0 lg:scroll-mt-[90px]" data-about-section>
        <div class="mx-auto max-w-[1200px] px-4 py-14 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <x-section-heading :eyebrow="$about['about_label'] ?? null" :description="$about['about_intro'] ?? null">
                    {{ $about['about_heading'] ?? '' }}
                </x-section-heading>

                @if ($arrFacts !== [])
                    <dl class="mt-8 grid grid-cols-2 gap-3">
                        @foreach ($arrFacts as $arrFact)
                            <div class="rounded-md border border-sand-200 bg-sand-50 p-4">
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
        </div>
    </section>
@endif
