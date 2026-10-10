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

    Layout puts the headcount first: visit type, then the group size (the
    one required count — DOT DTA-1: the total number must be reported), then
    the optional DTA-1 place of residence by sex and age groups, then the
    lead visitor's details, with a sticky submit bar showing the total. The
    registration waits for the establishment's verification before it
    counts. Same fields as staff Arrival Recording
    (resources/views/establishment/arrivals/record.blade.php); both are
    validated and saved by App\Services\ArrivalRecorder.

    Counters and the submit are wired up client-side in resources/js/app.js
    (initEstablishmentQrForm), which posts to CheckinController::store and
    then shows the success step rather than reloading the page.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Visitor Registration · iTOUR Davao Oriental</title>

        @fonts
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.46.0/tabler-icons.min.css">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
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
            <form id="establishment-qr-form" data-action-url="{{ $checkinAction }}" novalidate>
                {{-- Honeypot: left empty by real visitors, hidden from
                     screen readers and sighted users, but visible to naive
                     bots that fill in every field. CheckinController::store
                     rejects the submission if this is non-empty. --}}
                <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute left-[-9999px] h-0 w-0 opacity-0">

                {{-- Form step --}}
                <div id="qr-form-step" class="flex flex-col gap-4">
                    {{-- 1. Visit type --}}
                    <fieldset class="rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm">
                        <legend class="sr-only">Visit type</legend>
                        <p class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Visit Type</p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach ([
                                ['value' => 'Daytour', 'icon' => 'ti-sun', 'label' => 'Day Tour', 'caption' => 'Leaving today'],
                                ['value' => 'Overnight', 'icon' => 'ti-moon', 'label' => 'Overnight', 'caption' => 'Staying the night'],
                            ] as $visitType)
                                <label class="cursor-pointer">
                                    <input type="radio" name="visitType" value="{{ $visitType['value'] }}" class="peer sr-only" @checked($loop->first)>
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
                    </fieldset>

                    {{-- 2. Group size — the one required count (DOT DTA-1: the
                         total number must be reported). --}}
                    <div class="rounded-md border-2 border-primary-700 bg-sand-0 p-4 shadow-sm">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="font-display text-base font-bold text-sand-900">How many are in your group?</h2>
                                <p class="mt-0.5 text-xs text-sand-500">Count everyone, <b>including yourself</b>.</p>
                            </div>
                            <div data-counter="total" class="flex shrink-0 items-center gap-2">
                                <button type="button" data-counter-decrement class="flex h-10 w-10 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sand-700 hover:border-primary-300 hover:text-primary-700" aria-label="Decrease group size">
                                    <i class="ti ti-minus" aria-hidden="true"></i>
                                </button>
                                <span id="qr-total-value" data-counter-value class="flex h-10 min-w-12 items-center justify-center rounded-md bg-primary-100 px-2 font-display text-2xl font-extrabold text-primary-900" aria-live="polite">0</span>
                                <button type="button" data-counter-increment class="flex h-10 w-10 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sand-700 hover:border-primary-300 hover:text-primary-700" aria-label="Increase group size">
                                    <i class="ti ti-plus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- 3. Where the group lives — optional, by DOT DTA-1 place of
                         residence and sex, plus optional age groups. A counter
                         left at 0 means "not given", never "zero visitors". --}}
                    <div class="rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm">
                        <h2 class="font-display text-sm font-bold text-sand-900">Where does your group live? <span class="font-normal text-sand-500">(optional)</span></h2>
                        <p class="mt-0.5 text-xs text-sand-500">Skip anything you would rather not say.</p>

                        <div class="mt-3 overflow-hidden rounded-sm border border-sand-200">
                            {{-- Label on its own line, Male / Female counters under it: the
                             form is phone-width at every screen size, and a label beside
                             two counters either wraps mid-word or pushes the Female
                             counter past the card edge at 360px. --}}
                            @foreach ($residenceCategories as $category)
                                <div @class(['px-3 py-2', 'border-t border-sand-200' => ! $loop->first])>
                                    <p class="text-xs leading-tight font-semibold text-sand-900">{{ $category->label($municipalityName) }}</p>
                                    <div class="mt-1.5 grid grid-cols-2 gap-2">
                                        @foreach (['male' => 'Male', 'female' => 'Female'] as $part => $partLabel)
                                            <div class="flex min-w-0 flex-col items-center gap-1 rounded-sm bg-sand-50 px-1 py-1.5">
                                                <span class="text-[10px] font-semibold tracking-wide text-sand-500 uppercase" aria-hidden="true">{{ $partLabel }}</span>
                                                <x-lgu.qr-counter
                                                    compact
                                                    name="residence-{{ $category->value }}-{{ $part }}"
                                                    label="{{ $partLabel }} · {{ $category->label($municipalityName) }}"
                                                />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div id="qr-origin-province-wrap" class="mt-3 hidden">
                            <label for="qr-origin-province" class="mb-1 block text-xs font-semibold text-sand-700">Home Province <span class="font-normal text-sand-500">(optional)</span></label>
                            <input id="qr-origin-province" type="text" list="province-options" maxlength="100" placeholder="e.g. Davao del Sur" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                        </div>

                        <div id="qr-foreign-country-wrap" class="mt-3 hidden">
                            <label for="qr-foreign-country" class="mb-1 block text-xs font-semibold text-sand-700">Country of Residence <span class="font-normal text-sand-500">(optional)</span></label>
                            <input id="qr-foreign-country" type="text" list="country-options" maxlength="100" placeholder="e.g. Japan" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                        </div>

                        {{-- One row per age group with a compact counter, like the
                             residence rows — three full counters side by side are too
                             narrow on a phone. --}}
                        <h3 class="mt-4 text-xs font-semibold text-sand-700">Age groups <span class="font-normal text-sand-500">(optional)</span></h3>
                        <div class="mt-2 overflow-hidden rounded-sm border border-sand-200">
                            @foreach ([
                                ['key' => 'adults', 'label' => 'Adults', 'caption' => '18 to 59'],
                                ['key' => 'children', 'label' => 'Kids', 'caption' => 'Under 18'],
                                ['key' => 'seniors', 'label' => 'Seniors', 'caption' => '60 & above'],
                            ] as $row)
                                <div @class(['grid grid-cols-[minmax(0,1fr)_auto] items-center', 'border-t border-sand-200' => ! $loop->first])>
                                    <p class="min-w-0 px-3 py-2 text-xs leading-tight">
                                        <span class="block font-semibold text-sand-900">{{ $row['label'] }}</span>
                                        <span class="block text-[10px] text-sand-500">{{ $row['caption'] }}</span>
                                    </p>
                                    <div class="flex w-[6.5rem] justify-center py-2">
                                        <x-lgu.qr-counter compact name="age-{{ $row['key'] }}" label="{{ $row['label'] }} ({{ $row['caption'] }})" />
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <datalist id="province-options">
                            @foreach ($provinces as $province)
                                <option value="{{ $province }}"></option>
                            @endforeach
                        </datalist>
                        <datalist id="country-options">
                            @foreach ($countries as $country)
                                <option value="{{ $country }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    {{-- 4. Lead visitor --}}
                    <div class="rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm">
                        <h2 class="font-display text-sm font-bold text-sand-900">Your Details</h2>
                        <p class="text-xs text-sand-500">The person filling in this form for the group.</p>

                        <div class="mt-3 flex flex-col gap-3">
                            <div>
                                <label for="qr-visitor-name" class="mb-1 block text-xs font-semibold text-sand-700">Full Name <span class="text-danger" aria-hidden="true">*</span></label>
                                <input id="qr-visitor-name" name="visitorName" type="text" required maxlength="255" autocomplete="name" placeholder="e.g. Juan Dela Cruz" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                            </div>
                            <div>
                                <label for="qr-visitor-contact" class="mb-1 block text-xs font-semibold text-sand-700">Contact Number <span class="text-danger" aria-hidden="true">*</span></label>
                                <input id="qr-visitor-contact" name="visitorContact" type="tel" required maxlength="255" autocomplete="tel" placeholder="e.g. 0912 345 6789" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <p class="text-xs text-sand-500">
                        Your information is used for tourism statistics of the Provincial Tourism Office of Davao Oriental.
                        See our <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-semibold text-primary-700 hover:text-primary-900">Privacy Notice</a>.
                    </p>

                    {{-- Sticky submit bar: the total stays in view while scrolling --}}
                    <div class="sticky bottom-0 -mx-4 border-t border-sand-200 bg-sand-50/95 px-4 pt-3 pb-4 backdrop-blur">
                        <p id="qr-form-error" role="alert" class="mb-2 hidden rounded-sm bg-danger-bg px-3 py-2 text-sm text-danger"></p>
                        <button type="submit" id="qr-submit" class="flex w-full items-center justify-center gap-2 rounded-md bg-primary-700 px-5 py-3.5 text-sm font-semibold text-sand-0 shadow-md transition-colors hover:bg-primary-900 disabled:cursor-not-allowed disabled:opacity-60">
                            <i class="ti ti-clipboard-check text-lg" aria-hidden="true" data-submit-icon></i>
                            <span data-submit-label>Submit Registration</span>
                            <span class="rounded-sm bg-white/15 px-2 py-0.5 text-xs"><span id="qr-submit-total">0</span> people</span>
                        </button>
                    </div>
                </div>

                {{-- Success step --}}
                <div id="qr-success-step" class="mb-8 hidden flex-col items-center rounded-md border border-sand-200 bg-sand-0 p-8 text-center shadow-sm">
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-success-bg text-success">
                        <i class="ti ti-circle-check text-3xl" aria-hidden="true"></i>
                    </span>
                    <p class="mt-4 font-display text-base font-bold text-sand-900">Registration Submitted</p>
                    <p class="mt-1 text-sm text-sand-600">Thanks! {{ $establishmentName }} will verify your registration.</p>
                    <p id="qr-success-summary" class="mt-3 rounded-sm bg-sand-50 px-3 py-1.5 text-sm font-semibold text-sand-800"></p>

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

                    <button type="button" id="qr-form-reset" class="mt-6 rounded-sm border border-sand-300 px-5 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                        Register Another Group
                    </button>
                </div>
            </form>
            @endif
        </div>
    </body>
</html>
