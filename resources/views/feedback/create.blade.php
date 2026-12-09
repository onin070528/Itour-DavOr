{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public tourist feedback page (Objective 4) — the standalone
    page for the shared feedback form (x-feedback-form), reached from the
    footer, a listing's Share button without its script, and the listing's
    feedback QR code (/feedback/{uuid} redirects here with the place
    fixed). No account, no results shown.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.public title="Share Your Experience" description="Tell the Davao Oriental tourism offices about your visit." robots="noindex, nofollow">
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>

    <div class="mx-auto max-w-xl px-4 py-10 sm:px-6">
        <h1 class="font-display text-2xl font-bold text-sand-900">Share Your Experience</h1>
        <p class="mt-1.5 text-sm text-sand-600">
            @if ($selectedListing)
                Tell us about your visit to <span class="font-semibold text-sand-800">{{ $selectedListing->lst_name }}</span>.
            @else
                Tell us about a destination or establishment you visited in Davao Oriental.
            @endif
            You can write in English, Bisaya, Tagalog, or any language.
        </p>

        @if ($isRequestedListingUnavailable)
            <p class="mt-4 rounded-sm border border-sand-200 bg-sand-0 px-3.5 py-2.5 text-sm text-sand-700" role="status">
                That place isn't accepting feedback right now. Please choose another one from the list.
            </p>
        @endif

        <x-feedback-form
            class="mt-6"
            mode="page"
            :listing="$selectedListing"
            :listing-groups="$listingGroups"
            :max-visit-date="$maxVisitDate"
        />
    </div>
</x-layouts.public>
