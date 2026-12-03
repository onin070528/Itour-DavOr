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

        <title>{{ $title ? "{$title} · iTOUR Davao Oriental" : 'iTOUR — Discover Davao Oriental' }}</title>
        <meta name="description" content="{{ $description ?: 'iTOUR is the official tourism information platform of the Provincial Tourism Office of Davao Oriental — explore destinations, accommodations, restaurants, and tourism establishments across the province.' }}">
        @if ($canonical)
            <link rel="canonical" href="{{ $canonical }}">
        @endif
        @if ($robots)
            <meta name="robots" content="{{ $robots }}">
        @endif

        @fonts
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.46.0/tabler-icons.min.css">
        <link rel="stylesheet" href="https://api.mapbox.com/mapbox-gl-js/v3.7.0/mapbox-gl.css">
        <script src="https://api.mapbox.com/mapbox-gl-js/v3.7.0/mapbox-gl.js"></script>
        {{-- Outfit, for the landing hero headline only (resources/views/
             components/hero-section.blade.php) — every other heading on
             the site keeps this app's existing Manrope display font. --}}
        <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@800;900&display=swap" rel="stylesheet">

        @vite(['resources/css/app.css', 'resources/css/ori_launcher.css', 'resources/js/app.js', 'resources/js/storage_notice.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-sand-50 text-sand-900">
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
