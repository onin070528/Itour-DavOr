{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Municipality Map page (lgu), a Mapbox map with Satellite, Streets and 3D views.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')">
    <x-dashboard.page-header title="Municipality Map" description="The outlined area is the scope of your municipality, with the destinations and establishments inside it." />

    <x-dashboard.scope-map :map-data="$mapData" label="{{ $municipality }} Map" />
</x-layouts.dashboard>
