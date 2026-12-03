{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public landing page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.public>
    <x-hero-section />

    <x-about-section :about="$about" :map="$provinceMap" />

    {{-- Find tourism services by category: the Explore hub's categories
         (LandingController::_categoryCards()); each card opens the directory
         filtered to that category. --}}
    <section id="categories" class="bg-sand-0">
        <div class="mx-auto max-w-[1200px] px-4 py-16 sm:px-6 lg:px-8">
            <x-section-heading
                eyebrow="Directory"
                description="Every listing is part of the provincial tourism directory, reviewed by the Provincial Tourism Office and municipal tourism offices."
                action-label="View full directory"
                :action-href="route('explore')"
            >
                Find tourism services by category
            </x-section-heading>

            <div class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($categoryCards as $category)
                    <a href="{{ route('explore', ['category' => $category['slug']]) }}" class="group flex gap-4 rounded-lg border border-sand-200 bg-sand-50 p-5 transition-colors hover:border-primary-300 hover:bg-primary-100/40">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-primary-100 text-primary-700 transition-colors group-hover:bg-primary-700 group-hover:text-sand-0">
                            <i class="ti {{ $category['icon'] }} text-xl" aria-hidden="true"></i>
                        </span>
                        <span class="min-w-0">
                            <span class="block whitespace-nowrap text-sm font-bold text-sand-900">{{ $category['label'] }}</span>
                            <span class="mt-0.5 block text-xs font-medium text-primary-700">{{ $category['count'] }} listed</span>
                            <span class="mt-1 block text-xs leading-relaxed text-sand-700">{{ $category['description'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Promotions, events, and announcements (advisories are in the site banner). --}}
    @if ($announcements->isNotEmpty())
        <section class="border-b border-sand-200 bg-primary-50">
            <div class="mx-auto flex max-w-[1200px] flex-col gap-3 px-4 py-5 sm:px-6 lg:px-8">
                @foreach ($announcements as $announcement)
                    <div class="flex flex-wrap items-start gap-3 text-sm">
                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-primary-700 px-2.5 py-1 text-xs font-semibold text-sand-0">
                            <i class="ti ti-speakerphone" aria-hidden="true"></i>
                            {{ $announcement->ann_type }}
                        </span>
                        <p class="text-sand-800">
                            <span class="font-semibold text-sand-900">{{ $announcement->ann_title }}</span>
                            — {{ $announcement->ann_body }}
                        </p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Signature Experiences: a curated mix of destinations and
         establishments in one showcase (see
         TourismCatalog::signatureExperiences()) — replaces the previous
         separate "Featured Destinations" and "Tourism Establishments
         Preview" sections. --}}
    <section id="destinations" class="border-y border-sand-200 bg-sand-100">
        <div class="mx-auto max-w-[1200px] px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <x-section-heading
                eyebrow="Featured Destinations"
                description="Curated places that capture the nature, culture and spirit of the Philippine sunrise capital."
                action-label="Explore all"
                :action-href="route('explore')"
                action-id="experiences-explore-all"
            >
                Signature experiences of Davao Oriental
            </x-section-heading>

            <div class="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($signatureExperiences as $listing)
                    <x-experience-card :listing="$listing" />
                @endforeach

                {{-- Revealed in place by "Explore all" (initExperiencesExploreAll
                     in resources/js/app.js). --}}
                @foreach ($moreExperiences as $listing)
                    <x-experience-card :listing="$listing" data-more-experience hidden />
                @endforeach
            </div>
        </div>
    </section>

    {{-- Explore by Municipality --}}
    <section class="border-b border-sand-200 bg-sand-0">
        <div class="mx-auto max-w-[1200px] px-4 py-14 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
                <x-section-heading
                    eyebrow="Explore by Municipality"
                    description="Find local destinations and accredited services across every city and municipality."
                >
                    Eleven places, one remarkable coast
                </x-section-heading>

                <div class="flex flex-wrap gap-2.5 lg:max-w-lg lg:justify-end">
                    @foreach ($municipalities as $municipality)
                        <a
                            href="{{ route('explore', ['municipality' => $municipality['name']]) }}"
                            class="inline-flex items-center gap-1.5 rounded-full border border-sand-300 bg-sand-0 px-3.5 py-2 text-sm font-medium text-sand-700 transition-colors hover:border-primary-300 hover:text-primary-700"
                        >
                            <i class="ti ti-map-pin" aria-hidden="true"></i>
                            {{ $municipality['name'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <x-cta-section />

    <x-listing-details-modal :listings="$listingDetails" />
</x-layouts.public>
