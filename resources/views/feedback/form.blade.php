{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Notice page for a listing's feedback QR code when the listing
    is not accepting feedback. An open listing's QR scan never reaches
    this view: FeedbackController::show() redirects it to the shared
    feedback form (x-feedback-form on /feedback).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Visitor Feedback Form · iTOUR Davao Oriental</title>
        <x-pwa-head />

        @fonts
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.46.0/tabler-icons.min.css">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-sand-50 px-4 py-8 text-sand-900 sm:py-12">
        <div class="mx-auto flex max-w-xl flex-col gap-4">
            <div class="flex flex-col items-center text-center">
                <x-logo class="text-xl" />
                <p class="mt-0.5 text-[10px] font-semibold tracking-widest text-sand-400 uppercase">Davao Oriental Provincial Tourism Office</p>
                <h1 class="mt-4 text-xl">Visitor Feedback Form</h1>
                <p class="mt-2 font-display text-lg font-bold text-primary-700">{{ $listing->lst_name }}</p>
                <p class="mt-1 text-sm text-sand-600">{{ $listing->lst_municipality }}</p>
            </div>

            <div class="flex flex-col items-center rounded-md border border-sand-200 bg-sand-0 p-8 text-center shadow-sm">
                <span class="flex h-14 w-14 items-center justify-center rounded-full bg-danger-bg text-danger">
                    <i class="ti ti-ban text-3xl" aria-hidden="true"></i>
                </span>
                <p class="mt-4 font-display text-base font-bold text-sand-900">This place is not accepting feedback right now.</p>
            </div>
        </div>
    </body>
</html>
