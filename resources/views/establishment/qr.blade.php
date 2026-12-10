{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Establishment QR codes page — one QR for visitor check-in and a separate one for post-visit feedback.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $arrCards = array_filter([
        $checkinUrl ? [
            'title' => 'Tourist Arrival QR',
            'url' => $checkinUrl,
            'svg' => $qrSvg,
            'hint' => 'Ask guests to scan this code on arrival to fill out the tourist arrival form themselves.',
            'file' => 'checkin',
            'station' => 'Official Check-in Station',
            'badge' => 'bg-accent-300 text-sand-900',
            'headline' => 'Scan to register your visit',
            'subline' => 'Please check in upon arrival • Fast, contactless registration',
            'cta' => 'Open your phone camera to scan and check in',
            'footer' => 'Welcome to '.$establishmentName,
        ] : null,
        $feedbackUrl ? [
            'title' => 'Feedback QR',
            'url' => $feedbackUrl,
            'svg' => $feedbackQrSvg,
            'hint' => 'Display this code where guests can scan it after their stay or visit to answer the feedback form.',
            'file' => 'feedback',
            'station' => 'Guest Feedback Station',
            'badge' => 'bg-primary-300 text-primary-900',
            'headline' => 'Scan to leave your feedback',
            'subline' => 'Your thoughts help us make your stay exceptional',
            'cta' => 'Open your phone camera to scan and rate your visit',
            'footer' => 'Thank you for sharing your experience!',
        ] : null,
    ]);
@endphp
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('establishment.settings')">
    <x-dashboard.page-header
        title="QR Codes"
        description="{{ $establishmentName }} has two separate QR codes: one for tourist arrivals and one for visitor feedback."
    />

    @if ($arrCards)
        <div class="mx-auto mt-6 grid max-w-2xl grid-cols-1 gap-6 xl:max-w-7xl xl:grid-cols-2">
            @foreach ($arrCards as $arrCard)
                {{-- Branded, scannable SVG from App\Services\QrCodeService. Download/print
                     are wired per card in initQrActions() (resources/js/establishment.js). --}}
                <div class="flex flex-col gap-4 rounded-md border border-sand-200 bg-sand-0 p-4 text-center sm:p-5" data-qr-card>
                    <div class="qr-screen-only flex items-center justify-between gap-3">
                        <p class="font-display text-base font-bold text-sand-900">{{ $arrCard['title'] }}</p>
                        <x-dashboard.status-badge tone="success">Active</x-dashboard.status-badge>
                    </div>

                    {{-- The sign itself: double frame (primary outside, accent inside). --}}
                    <div class="qr-sign flex flex-1 flex-col rounded-md border-2 border-primary-700 bg-sand-50 p-1.5">
                        <div class="qr-sign-inner flex flex-1 flex-col items-center rounded-sm border border-accent-300 px-4 py-6 sm:px-6">
                            <img src="{{ asset('storage/itour-images/itour.jpg') }}" alt="iTOUR" width="1024" height="572" class="qr-sign-logo h-14 w-auto">

                            <p class="qr-sign-station mt-4 rounded-full px-4 py-1.5 text-xs font-bold tracking-wide uppercase {{ $arrCard['badge'] }}">{{ $arrCard['station'] }}</p>

                            <p class="qr-sign-name mt-4 font-display text-2xl leading-tight font-extrabold text-balance wrap-anywhere text-primary-900 uppercase sm:text-3xl">{{ $establishmentName }}</p>

                            <p class="qr-sign-headline mt-4 font-display text-base font-extrabold text-sand-900 uppercase">{{ $arrCard['headline'] }}</p>
                            <p class="qr-sign-subline mt-1 text-xs text-sand-700">{{ $arrCard['subline'] }}</p>

                            <div
                                class="qr-sign-code mt-5 flex h-56 w-56 items-center justify-center rounded-lg border border-sand-200 bg-sand-0 p-3 shadow-sm [&>svg]:h-full [&>svg]:w-full sm:h-72 sm:w-72"
                                aria-label="{{ $arrCard['title'] }} for {{ $establishmentName }}"
                            >
                                @if ($arrCard['svg'])
                                    {!! $arrCard['svg'] !!}
                                @else
                                    <p class="text-xs text-sand-600">The QR code could not be generated. Please reload the page.</p>
                                @endif
                            </div>

                            <p class="qr-sign-url mt-3 max-w-xs break-all font-mono text-[11px] text-sand-500">{{ $arrCard['url'] }}</p>

                            <p class="qr-sign-cta mt-4 inline-flex items-center gap-2 rounded-full bg-primary-100 px-4 py-2 text-xs font-medium text-primary-900">
                                <i class="ti ti-camera text-base" aria-hidden="true"></i>
                                {{ $arrCard['cta'] }}
                            </p>

                            <p class="qr-sign-footer mt-auto w-full pt-5">
                                <span class="qr-sign-footer-text block border-t border-sand-200 pt-3 text-[11px] text-sand-600">{{ $arrCard['footer'] }} • Powered by iTOUR</span>
                            </p>
                        </div>
                    </div>

                    {{-- Staff note and actions: outside the sign. --}}
                    <p class="qr-screen-only text-sm text-sand-600">
                        <i class="ti ti-info-circle" aria-hidden="true"></i>
                        {{ $arrCard['hint'] }}
                    </p>

                    <div class="qr-screen-only flex flex-wrap items-center justify-center gap-2">
                        <button type="button" data-qr-card-download data-qr-filename="{{ str($establishmentName ?? 'itour')->slug() }}-{{ $arrCard['file'] }}-qr-sign.png" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                            <i class="ti ti-download" aria-hidden="true"></i>
                            Download QR Code
                        </button>
                        <button type="button" data-qr-card-print class="inline-flex items-center gap-2 rounded-sm border border-sand-300 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                            <i class="ti ti-printer" aria-hidden="true"></i>
                            Print QR Code
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- On/off switch (QrCodeController::updateStatus) — outside #qr-card so it never prints.
             Shown only with a check-in QR on the page; the feedback QR has no switch. --}}
        @if ($canManageQr && $checkinUrl)
            <form method="POST" action="{{ $qrStatusUrl }}" class="mx-auto mt-4 flex max-w-2xl flex-wrap items-center justify-between gap-3 xl:max-w-7xl rounded-md border border-sand-200 bg-sand-0 px-5 py-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_enabled" value="0">
                <div>
                    <p class="text-sm font-semibold text-sand-900">QR check-in is on</p>
                    <p class="text-xs text-sand-500">Closed for a while? Turn it off — scans will show "not accepting registrations" until you turn it back on. The QR code stays the same.</p>
                </div>
                <button
                    type="button"
                    data-confirm-trigger
                    data-confirm-title="Turn off QR check-in?"
                    data-confirm-message="Guests who scan your QR code will see that {{ $establishmentName }} is not accepting registrations. Your printed QR code keeps working once you turn it back on."
                    data-confirm-label="Turn off"
                    data-confirm-tone="danger"
                    class="inline-flex items-center gap-2 rounded-sm border border-sand-300 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-danger hover:text-danger"
                >
                    <i class="ti ti-player-pause" aria-hidden="true"></i>
                    Turn off QR check-in
                </button>
            </form>
        @endif

        <style media="print">
            body * { visibility: hidden; }
            .qr-print-target, .qr-print-target * { visibility: visible; }
            .qr-print-target { position: fixed; inset: 0; border: none; }
            /* Print only the sign, with its colors. */
            .qr-print-target .qr-screen-only { display: none !important; }
            .qr-print-target, .qr-print-target * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        </style>
    @endif

    {{-- Summary comment: when there is no check-in QR, say why — next to the
         feedback QR when it is shown, or on its own. --}}
    @if ($isQrSwitchedOff)
        <x-dashboard.empty-state
            class="mt-6"
            icon="ti-player-pause"
            title="QR check-in is turned off"
            description="Guests who scan the QR code for {{ $establishmentName }} see that it is not accepting registrations. Turn it back on to accept QR check-ins again — the same printed QR code works."
        >
            @if ($canManageQr)
                <x-slot:action>
                    <form method="POST" action="{{ $qrStatusUrl }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_enabled" value="1">
                        <button type="submit" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                            <i class="ti ti-player-play" aria-hidden="true"></i>
                            Turn QR check-in back on
                        </button>
                    </form>
                </x-slot:action>
            @endif
        </x-dashboard.empty-state>
    @elseif (! $checkinUrl && $requiresArrivalRecords)
        <x-dashboard.empty-state
            class="mt-6"
            icon="ti-qrcode"
            title="QR check-in isn't available yet"
            description="{{ $establishmentName }} can't accept QR check-ins right now. A check-in QR code appears here once your LGU has set your establishment to Online iTOUR reporting with an active account, and QR check-in is switched on for it. Contact your LGU if you think this is wrong."
        />
    @elseif (! $arrCards)
        <x-dashboard.empty-state
            class="mt-6"
            icon="ti-qrcode"
            title="No QR codes to show yet"
            description="The feedback QR code for {{ $establishmentName }} appears here once its listing is published in the tourism directory. Contact your LGU if you think this is wrong."
        />
    @endif
</x-layouts.dashboard>
