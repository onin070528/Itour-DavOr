{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Shared layout for the error pages (403, 404, 419, 422, 500): a
    plain message and safe links, never internal details. An error page can
    render before the session exists (an unknown URL, an early failure), so
    the signed-in links are offered only when a session is available, and
    the public home page is always the fallback.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    // Summary comment: only pages that allow it (and only with a live
    // session) look up the signed-in user; any failure here just hides the
    // account link, so the error page itself never fails.
    $strErrorDashboardUrl = null;
    $blnErrorIsSignedIn = false;

    if (($blnShowAccountLinks ?? false) === true) {
        try {
            $objErrorUser = request()->hasSession() ? auth()->user() : null;
            $blnErrorIsSignedIn = $objErrorUser !== null;
            $strErrorDashboardUrl = $objErrorUser?->usr_role ? route($objErrorUser->usr_role->dashboardRouteName()) : null;
        } catch (\Throwable) {
            $strErrorDashboardUrl = null;
            $blnErrorIsSignedIn = false;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        <title>@yield('title') · iTOUR Davao Oriental</title>

        @vite(['resources/css/app.css'])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-sand-50 px-4 py-12 text-sand-900">
        <main class="w-full max-w-lg rounded-md border border-sand-200 bg-white p-8 text-center shadow-sm" aria-labelledby="error-title">
            <p class="text-sm font-semibold tracking-wide text-primary-700">Error @yield('code')</p>
            <h1 id="error-title" class="mt-2 text-2xl font-bold text-sand-900">@yield('title')</h1>
            <p class="mt-3 text-base leading-relaxed text-sand-700">@yield('message')</p>

            <nav class="mt-6 flex flex-wrap items-center justify-center gap-3" aria-label="Where to go next">
                @if ($strErrorDashboardUrl)
                    <a href="{{ $strErrorDashboardUrl }}" class="btn-primary">Go to my dashboard</a>
                @elseif (($blnOfferSignIn ?? false) && ! $blnErrorIsSignedIn)
                    <a href="{{ url('/login') }}" class="btn-primary">Sign in</a>
                @endif
                <a href="{{ url('/') }}" class="{{ $strErrorDashboardUrl || (($blnOfferSignIn ?? false) && ! $blnErrorIsSignedIn) ? 'btn-secondary' : 'btn-primary' }}">iTOUR home page</a>
            </nav>
        </main>
    </body>
</html>
