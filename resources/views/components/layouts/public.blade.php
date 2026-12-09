{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Layout for the public pages — navbar, footer and chatbot.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['title' => null, 'description' => null, 'canonical' => null, 'robots' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? "{$title} · iTOUR Davao Oriental" : 'Welcome to iTOUR' }}</title>
        <x-pwa-head />
        <meta name="description" content="{{ $description ?: 'iTOUR is the official tourism information platform of the Provincial Tourism Office of Davao Oriental — explore destinations, accommodations, restaurants, and tourism establishments across the province.' }}">
        @if ($canonical)
            <link rel="canonical" href="{{ $canonical }}">
        @endif
        @if ($robots)
            <meta name="robots" content="{{ $robots }}">
        @endif

        {{-- Fonts are self-hosted by Vite (vite.config.js), including Outfit for
             the landing hero headline only (resources/views/components/
             hero-section.blade.php); every other heading keeps Manrope. --}}
        @fonts
        {{-- The icon font file is found only after the icon CSS is read, so the
             connection to its CDN is opened early (fonts are fetched with CORS). --}}
        <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.46.0/tabler-icons.min.css">

        @vite(['resources/css/app.css', 'resources/css/ori_launcher.css', 'resources/js/app.js', 'resources/js/storage_notice.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-sand-50 text-sand-900" data-offline-snapshot-url="{{ route('offlineDirectory', [], false) }}">
        <x-advisory-banner />
        <x-navbar />

        <main class="flex-1">
            {{ $slot }}
        </main>

        <x-footer />
        <x-chatbot />
        <x-storage-notice />
    </body>
</html>
