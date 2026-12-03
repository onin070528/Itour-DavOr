{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Site-wide advisory banner above the public navigation.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{-- One banner: the first active Advisory (urgent first, then newest). The
     panel lists the full text; resources/js/advisory_banner.js opens it and
     handles dismissing. --}}
@php
    $objAdvisories = \App\Models\Announcement::bannerAdvisories();
    $objTop = $objAdvisories->first();
@endphp

@if ($objTop)
    @php
        $blnIsUrgent = $objTop->isUrgent();
        $intMore = $objAdvisories->count() - 1;
        // Urgent: dismissed for this browser session. Info: until the advisory is edited.
        $strKey = $blnIsUrgent ? (string) $objTop->ann_id : $objTop->ann_id.':'.$objTop->ann_updated_at?->timestamp;
    @endphp
    <div data-advisory-banner data-advisory-key="{{ $strKey }}" data-advisory-storage="{{ $blnIsUrgent ? 'session' : 'local' }}">
        <div
            role="{{ $blnIsUrgent ? 'alert' : 'status' }}"
            @class([
                'border-b text-sm',
                'border-danger/20 bg-danger-bg text-danger-strong' => $blnIsUrgent,
                'border-primary-300/40 bg-primary-100 text-primary-900' => ! $blnIsUrgent,
            ])
        >
            <div class="mx-auto flex max-w-[1200px] items-start gap-2 px-4 py-2 sm:items-center sm:px-6 lg:px-8">
                <i class="ti {{ $blnIsUrgent ? 'ti-alert-triangle' : 'ti-speakerphone' }} mt-0.5 shrink-0 text-base sm:mt-0" aria-hidden="true"></i>
                <p class="min-w-0 flex-1 leading-snug">
                    <span class="font-bold">{{ $blnIsUrgent ? 'Advisory' : 'Notice' }}:</span>
                    {{ $objTop->bannerText() }}
                    <button type="button" data-advisory-toggle="first" aria-expanded="false" aria-controls="advisory-panel" class="ml-1 font-semibold whitespace-nowrap underline underline-offset-2 hover:no-underline">Read advisory</button>
                    @if ($intMore > 0)
                        <button type="button" data-advisory-toggle="all" aria-expanded="false" aria-controls="advisory-panel" class="ml-1 font-semibold whitespace-nowrap underline underline-offset-2 hover:no-underline">+{{ $intMore }} more</button>
                    @endif
                </p>
                <button type="button" data-advisory-dismiss aria-label="Dismiss advisory" class="-mr-1 shrink-0 rounded-sm p-1 hover:bg-black/5">
                    <i class="ti ti-x text-base" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div id="advisory-panel" data-advisory-panel hidden class="border-b border-sand-200 bg-sand-0 text-sm text-sand-800">
            <div class="mx-auto flex max-w-[1200px] flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8">
                @foreach ($objAdvisories as $intIndex => $objAdvisory)
                    <article @if ($intIndex > 0) data-advisory-extra hidden @endif>
                        <h2 class="font-display text-base font-bold text-sand-900">{{ $objAdvisory->ann_title }}</h2>
                        <p class="mt-1 whitespace-pre-line">{{ $objAdvisory->ann_body }}</p>
                        <p class="mt-1.5 text-xs text-sand-700">{{ $objAdvisory->windowLabel() }} · Posted by {{ $objAdvisory->postedByOffice() }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </div>
    {{-- Hides an already dismissed banner before the page is painted, so it never flashes (approved inline exception). --}}
    <script>
        try { var objBanner = document.currentScript.previousElementSibling; var objStore = objBanner.dataset.advisoryStorage === 'session' ? sessionStorage : localStorage; if (objStore.getItem('itour-advisory-dismissed:' + objBanner.dataset.advisoryKey)) { objBanner.hidden = true; } } catch (errStorage) {}
    </script>
@endif
