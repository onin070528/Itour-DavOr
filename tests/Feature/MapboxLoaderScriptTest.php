<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — runs the Node tests for whenNearViewport()
 * (tests/js/mapbox_loader.test.js): the listing and event page maps load
 * Mapbox only when they come near the screen, and only once. Also checks that
 * the Explore map view and the Nearby page still load their maps at once.
 * The Node part is skipped when Node.js is not installed.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Support\Facades\Process;

test('a map below the first screen starts only near the screen, once (node --test)', function () {
    try {
        $blnHasNode = Process::run(['node', '--version'])->successful();
    } catch (Throwable) {
        $blnHasNode = false;
    }

    if (! $blnHasNode) {
        $this->markTestSkipped('Node.js is not installed.');
    }

    $objResult = Process::path(base_path())->run(['node', '--test', 'tests/js/mapbox_loader.test.js']);

    expect($objResult->successful())->toBeTrue($objResult->output().$objResult->errorOutput())
        ->and($objResult->output())->toContain('# pass 4')
        ->and($objResult->output())->toContain('# fail 0');
});

test('only the listing and event page maps wait; Explore and Nearby maps load at once', function () {
    $strScript = file_get_contents(resource_path('js/app.js'));

    expect(substr_count($strScript, 'whenNearViewport('))->toBe(2)
        ->and($strScript)->toContain('whenNearViewport(mapContainer, () => renderListingDetailMap(mapContainer, dataEl));')
        ->and($strScript)->toContain("whenNearViewport(mapContainer, () => renderVenueMap(mapContainer, JSON.parse(dataEl.textContent), '[event-map]'));");

    // Explore Map view and the Nearby page: the map is the main content.
    preg_match('/async function initExploreMap\(\) \{.*?\n\}/s', $strScript, $arrExplore);
    preg_match('/function initNearbyMap\(\) \{.*?\n\}/s', $strScript, $arrNearby);

    expect($arrExplore[0] ?? '')->toContain('await ensureMapbox(mapboxToken)')
        ->not->toContain('whenNearViewport')
        ->and($arrNearby[0] ?? '')->not->toContain('whenNearViewport');
});
