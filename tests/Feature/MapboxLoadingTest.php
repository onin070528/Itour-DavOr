<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verifies pages no longer render Mapbox GL tags; resources/js/mapbox_loader.js loads it on demand.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\User;
use App\Support\TourismCatalog;
use Illuminate\Support\Facades\File;

test('public pages render no Mapbox GL script or stylesheet', function (string $strUrl) {
    $this->get($strUrl)->assertOk()->assertDontSee('mapbox-gl-js', false);
})->with(['/', '/explore', '/explore?view=map', '/nearby', '/hotlines', '/privacy', '/feedback']);

test('the PTO directory renders no Mapbox GL tag in either view and keeps its map markup', function (string $strQuery) {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $this->actingAs($objPto)->get(route('pto.directory.index').$strQuery)
        ->assertOk()
        ->assertDontSee('mapbox-gl-js', false)
        ->assertSee('id="tourism-map"', false)
        ->assertSee('id="tourism-map-data"', false)
        ->assertSee('data-location-picker', false);
})->with(['', '?tab=map']);

test('Mapbox GL is referenced only by the on-demand loader', function () {
    $arrFiles = array_map(
        fn ($objFile) => $objFile->getPathname(),
        [...File::allFiles(resource_path('js')), ...File::allFiles(resource_path('views'))],
    );
    $arrReferencing = array_values(array_filter($arrFiles, fn (string $strFile) => str_contains(file_get_contents($strFile), 'mapbox-gl-js')));

    expect(array_map('basename', $arrReferencing))->toBe(['mapbox_loader.js']);
});

test('the PTO map page carries the municipality fare data', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $this->actingAs($objPto)->get(route('pto.directory.index').'?tab=map')
        ->assertOk()
        ->assertSee('id="municipality-fare-data"', false)
        ->assertSee('data-tourism-map-style="3d"', false);
});

test('every Explore municipality has a fare entry with a known basis', function () {
    $arrFares = config('municipality_fares.municipalities');

    foreach (array_column(TourismCatalog::municipalities(), 'name') as $strName) {
        expect($arrFares)->toHaveKey($strName);
        expect($arrFares[$strName]['basis'])->toBeIn(['reported', 'dated', 'partial']);
    }
});

test('Explore shows the fare notice of the chosen municipality', function () {
    $this->get(route('explore', ['municipality' => 'City of Mati']))
        ->assertOk()
        ->assertSee('data-fare-notice', false)
        ->assertSee('Minimum fare notice');

    $this->get(route('explore'))->assertOk()->assertDontSee('data-fare-notice', false);
});
