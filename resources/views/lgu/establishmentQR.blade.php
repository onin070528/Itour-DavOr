{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public QR self check-in form for visitors.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{--
    Public visitor self-registration form, reached by scanning the QR code
    posted at a municipality's registered establishment (hence living next
    to the rest of the LGU views, but served without auth — the visitor
    filling this in is never logged in). $establishmentName is resolved by
    CheckinController from the {establishment} uuid in the URL — the same
    uuid every establishment's QR code encodes (App\Services\QrCodeService).

    Same headcount fields, order, and wording as staff Record Arrival
    (resources/views/establishment/arrivals/record.blade.php): Total
    Visitors first (the one required count — DOT DTA-1: the total number
    must be reported), then the visit type and the lead visitor's required
    name and contact, then the shared optional residence breakdown
    (establishment.arrivals.partials.residence-fields). There is no date
    field: the server records the check-in for today. The registration
    waits for the establishment's verification (Pending) before it counts.
    Both forms are validated and saved by App\Services\ArrivalRecorder.

    Driven by the Alpine arrivalForm() component in public mode
    (resources/js/establishment.js), which posts to CheckinController::store
    and then shows the success step rather than reloading the page.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Visitor Registration · iTOUR Davao Oriental</title>
        <x-pwa-head />

        @fonts
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.46.0/tabler-icons.min.css">

        @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/establishment.js'])
    </head>
    <body class="min-h-screen bg-sand-50 px-4 pt-8 text-sand-900 sm:pt-12">
        <div class="mx-auto flex max-w-md flex-col gap-4">
            {{-- Brand header --}}
            <div class="flex flex-col items-center text-center">
                <x-logo class="text-xl" />
                <p class="mt-0.5 text-[10px] font-semibold tracking-widest text-sand-400 uppercase">Davao Oriental</p>
                <h1 class="mt-4 text-xl">Visitor Registration</h1>
                <p class="mt-2 font-display text-lg font-bold text-primary-700">{{ $establishmentName }}</p>
                <p class="mt-1 text-sm text-sand-600">You're checking in at this establishment today.</p>
            </div>

            @if ($refusalMessage)
                <div class="mb-8 flex flex-col items-center rounded-md border border-sand-200 bg-sand-0 p-8 text-center shadow-sm">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-danger-bg text-danger">
                        <i class="ti ti-ban text-3xl" aria-hidden="true"></i>
                    </span>
                    <p class="mt-4 font-display text-base font-bold text-sand-900">{{ $refusalMessage }}</p>
                    <p class="mt-1 text-sm text-sand-600">Please check with staff at {{ $establishmentName }} for assistance.</p>
                </div>
            @else
            @php
                $initialResidence = [];
                foreach ($residenceCategories as $category) {
                    $initialResidence[$category->value] = ['male' => '', 'female' => '', 'total' => ''];
                }

                $formConfig = [
                    'actionUrl' => $checkinAction,
                    'method' => 'POST',
                    'isEdit' => false,
                    'isPublic' => true,
                    'reasonRequired' => false,
                    'defaultDate' => null,
                    'openSections' => ['residence' => false],
                    'residenceLabels' => collect($residenceCategories)->mapWithKeys(fn ($category) => [$category->value => $category->label($municipalityName)])->all(),
                    'initial' => [
                        'visitType' => 'Daytour',
                        'total' => '',
                        'leadVisitorName' => '',
                        'visitorContact' => '',
                        'remarks' => '',
                        'website' => '',
                        'residence' => $initialResidence,
                        'originProvince' => '',
                        'foreignCountry' => '',
                    ],
                ];
            @endphp
            {{-- Js::from(), not @json() — @json() doesn't HTML-attribute-escape its output. --}}
            <form id="establishment-qr-form" x-data="arrivalForm({{ \Illuminate\Support\Js::from($formConfig) }})" @submit.prevent="submit" novalidate>
                {{-- Honeypot: left empty by real visitors, hidden from
                     screen readers and sighted users, but visible to naive
                     bots that fill in every field. CheckinController::store
                     rejects the submission if this is non-empty. --}}
                <input type="text" name="website" x-model="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute left-[-9999px] h-0 w-0 opacity-0">

                {{-- Form step --}}
                <div id="qr-form-step" x-show="! submitted" class="flex flex-col gap-4">
                    {{-- 1. Total Visitors: the one number that must be entered (DOT: "Total number must be reported"). --}}
                    <section class="rounded-md border-2 border-primary-700 bg-sand-0 p-4 shadow-sm" aria-labelledby="total-heading">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 id="total-heading" class="font-display text-base font-bold text-sand-900">Total Visitors <span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> (required)</span></h2>
                                <p id="total-help" class="mt-0.5 text-xs text-sand-500">Count everyone in the group, including the lead visitor. This is the only number you must enter.</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <button type="button" @click="stepTotal(-1)" class="flex h-10 w-10 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sand-700 hover:border-primary-300 hover:text-primary-700" aria-label="Decrease total visitors">
                                    <i class="ti ti-minus" aria-hidden="true"></i>
                                </button>
                                <label for="total-visitors" class="sr-only">Total visitors</label>
                                <input id="total-visitors" type="number" inputmode="numeric" min="1" max="999" step="1" x-model="total" required aria-describedby="total-help" class="h-10 w-16 rounded-sm border border-sand-300 text-center font-display text-lg font-bold text-sand-900 focus:border-primary-500 focus:outline-none">
                                <button type="button" @click="stepTotal(1)" class="flex h-10 w-10 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sand-700 hover:border-primary-300 hover:text-primary-700" aria-label="Increase total visitors">
                                    <i class="ti ti-plus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </section>

                    {{-- 2. Visit type --}}
                    <fieldset class="rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm">
                        <legend class="sr-only">Visit type</legend>
                        <p class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Visit Type</p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach ([
                                ['value' => 'Daytour', 'icon' => 'ti-sun', 'label' => 'Day Tour', 'caption' => 'Leaving today'],
                                ['value' => 'Overnight', 'icon' => 'ti-moon', 'label' => 'Overnight', 'caption' => 'Staying the night'],
                            ] as $visitType)
                                <label class="cursor-pointer">
                                    <input type="radio" name="visitType" value="{{ $visitType['value'] }}" x-model="visitType" class="peer sr-only">
                                    <span class="flex items-center gap-2.5 rounded-md border-2 border-sand-200 px-3 py-2.5 transition-colors peer-checked:border-primary-700 peer-checked:bg-primary-100/50 peer-focus-visible:ring-2 peer-focus-visible:ring-primary-300">
                                        <i class="ti {{ $visitType['icon'] }} text-xl text-primary-700" aria-hidden="true"></i>
                                        <span class="leading-tight">
                                            <span class="block text-sm font-bold text-sand-900">{{ $visitType['label'] }}</span>
                                            <span class="block text-[11px] text-sand-500">{{ $visitType['caption'] }}</span>
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>

                        {{-- Today's date, read-only: the server always stamps the arrival with today. --}}
                        <div class="mt-3">
                            <label for="qr-visit-date" class="mb-1 block text-xs font-semibold text-sand-700">Date</label>
                            <input id="qr-visit-date" type="date" value="{{ now()->toDateString() }}" readonly class="w-full rounded-sm border border-sand-300 bg-sand-100 px-3 py-2 text-sm text-sand-700">
                        </div>
                    </fieldset>

                    {{-- 3. Lead visitor (required on the public form) --}}
                    <section class="rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm" aria-labelledby="qr-details-heading">
                        <h2 id="qr-details-heading" class="font-display text-sm font-bold text-sand-900">Your Details</h2>
                        <p class="text-xs text-sand-500">The person filling in this form for the group.</p>

                        <div class="mt-3 flex flex-col gap-3">
                            <div>
                                <label for="qr-visitor-name" class="mb-1 block text-xs font-semibold text-sand-700">Full Name <span class="text-danger" aria-hidden="true">*</span></label>
                                <input id="qr-visitor-name" name="visitorName" type="text" x-model="leadVisitorName" required maxlength="255" autocomplete="name" placeholder="e.g. Juan Dela Cruz" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                            </div>
                            <div>
                                <label for="qr-visitor-contact" class="mb-1 block text-xs font-semibold text-sand-700">Contact Number <span class="text-danger" aria-hidden="true">*</span></label>
                                <input id="qr-visitor-contact" name="visitorContact" type="tel" x-model="visitorContact" required maxlength="255" autocomplete="tel" placeholder="e.g. 0912 345 6789" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                            </div>
                            <div>
                                <label for="qr-remarks" class="mb-1 block text-xs font-semibold text-sand-700">Remarks <span class="font-normal text-sand-500">(optional)</span></label>
                                <textarea id="qr-remarks" name="remarks" x-model="remarks" rows="2" maxlength="1000" placeholder="Anything you would like us to know" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"></textarea>
                            </div>
                        </div>
                    </section>

                    {{-- 4. Optional place of residence by sex (shared with Record Arrival) --}}
                    @include('establishment.arrivals.partials.residence-fields')

                    <p class="text-xs text-sand-500">
                        Your information is used for tourism statistics of the Provincial Tourism Office of Davao Oriental.
                        See our <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-semibold text-primary-700 hover:text-primary-900">Privacy Notice</a>.
                    </p>

                    {{-- Sticky submit bar: the total stays in view while scrolling --}}
                    <div class="sticky bottom-0 -mx-4 border-t border-sand-200 bg-sand-50/95 px-4 pt-3 pb-4 backdrop-blur">
                        <p id="qr-form-error" role="alert" x-show="serverError" x-text="serverError" x-cloak class="mb-2 rounded-sm bg-danger-bg px-3 py-2 text-sm text-danger"></p>
                        <button type="submit" id="qr-submit" :disabled="submitting" class="flex w-full items-center justify-center gap-2 rounded-md bg-primary-700 px-5 py-3.5 text-sm font-semibold text-sand-0 shadow-md transition-colors hover:bg-primary-900 disabled:cursor-not-allowed disabled:opacity-60">
                            <i class="ti text-lg" :class="submitting ? 'ti-loader-2 animate-spin' : 'ti-clipboard-check'" aria-hidden="true"></i>
                            <span x-text="submitting ? 'Submitting…' : 'Submit Registration'">Submit Registration</span>
                            <span class="rounded-sm bg-white/15 px-2 py-0.5 text-xs"><span id="qr-submit-total" x-text="totalNumber ?? 0">0</span> people</span>
                        </button>
                    </div>
                </div>

                {{-- Success step --}}
                <div id="qr-success-step" x-show="submitted" x-cloak class="mb-8 flex flex-col items-center rounded-md border border-sand-200 bg-sand-0 p-8 text-center shadow-sm">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-success-bg text-success">
                        <i class="ti ti-circle-check text-3xl" aria-hidden="true"></i>
                    </span>
                    <p class="mt-4 font-display text-base font-bold text-sand-900" x-text="savedOffline ? 'Saved on Your Device' : 'Registration Submitted'">Registration Submitted</p>
                    <p x-show="! savedOffline" class="mt-1 text-sm text-sand-600">Thanks! {{ $establishmentName }} will verify your registration.</p>
                    <p x-show="savedOffline" x-cloak class="mt-1 text-sm text-sand-600">No signal right now. Your check-in is saved on this phone and will be sent to {{ $establishmentName }} automatically once you are back on mobile data or Wi-Fi. Keep or reopen iTOUR to let it send.</p>
                    <p id="qr-success-summary" x-text="successSummary" class="mt-3 rounded-sm bg-sand-50 px-3 py-1.5 text-sm font-semibold text-sand-800"></p>

                    {{-- Objective 4: only when this establishment accepts public
                         feedback; the link carries the public slug only. --}}
                    @if ($feedbackUrl ?? null)
                        <div class="mt-6 w-full border-t border-sand-100 pt-5">
                            <p class="text-sm text-sand-600">Enjoying your visit? Tell us how it went — it helps improve tourism in Davao Oriental.</p>
                            <a href="{{ $feedbackUrl }}" class="btn-primary mt-3 justify-center">
                                <i class="ti ti-message-2" aria-hidden="true"></i>
                                Share Your Experience
                            </a>
                        </div>
                    @endif

                    <button type="button" id="qr-form-reset" @click="registerAnother()" class="mt-6 rounded-sm border border-sand-300 px-5 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                        Register Another Group
                    </button>
                </div>
            </form>
            @endif
        </div>
    </body>
</html>
