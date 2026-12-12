{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Province Map page (pto), a Mapbox map with Satellite, Streets and 3D views and
    municipality, status and type filters (resources/js/scope_map.js).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $arrMunicipalityNames = array_column(\App\Support\TourismCatalog::municipalities(), 'name');
    sort($arrMunicipalityNames);
    $arrStatuses = collect($mapData['pins'])->pluck('status')->filter()->unique()->sort()->values();
    $strSelectClass = 'rounded-sm border border-sand-300 bg-sand-0 px-3 py-2 text-sm text-sand-800';
@endphp
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')">
    <x-dashboard.page-header title="Province Map" description="Every registered destination and establishment with a saved map location, across all 11 municipalities." />

    <div class="mt-6 flex flex-wrap items-end gap-3 rounded-md border border-sand-200 bg-sand-0 p-4">
        <label class="text-xs font-semibold text-sand-600">
            Municipality
            <select data-scope-filter="municipality" class="{{ $strSelectClass }} mt-1 block">
                <option value="">All municipalities</option>
                @foreach ($arrMunicipalityNames as $strName)
                    <option value="{{ $strName }}">{{ $strName }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-sand-600">
            Type
            <select data-scope-filter="type" class="{{ $strSelectClass }} mt-1 block">
                <option value="">Destinations and establishments</option>
                <option value="destination">Destinations only</option>
                <option value="establishment">Establishments only</option>
            </select>
        </label>
        <label class="text-xs font-semibold text-sand-600">
            Status
            <select data-scope-filter="status" class="{{ $strSelectClass }} mt-1 block">
                <option value="">All statuses</option>
                @foreach ($arrStatuses as $strStatus)
                    <option value="{{ $strStatus }}">{{ $strStatus }}</option>
                @endforeach
            </select>
        </label>
        <a href="{{ route('pto.map') }}" class="rounded-sm border border-sand-300 px-3 py-2 text-sm font-semibold text-sand-700 hover:border-primary-300">Clear filters</a>
    </div>

    <x-dashboard.scope-map :map-data="$mapData" label="Davao Oriental Map" />
</x-layouts.dashboard>
