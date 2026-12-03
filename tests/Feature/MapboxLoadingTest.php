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
