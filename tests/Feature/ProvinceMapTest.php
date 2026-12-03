<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the About section's static province map (official HDX
 * boundaries), its Explore links, landmark pins, accessibility, and the
 * boundary data credit in the footer.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Municipality;
use App\Support\ProvinceMap;

/**
 * The 11 municipalities with their approved HDX P-codes.
 *
 * @return array<string, Municipality>
 */
function mapMunicipalities(): array
{
    $arrRows = [
        'PH1102501' => ['Baganga', 'BAG'], 'PH1102502' => ['Banaybanay', 'BNB'], 'PH1102503' => ['Boston', 'BOS'],
        'PH1102504' => ['Caraga', 'CAR'], 'PH1102505' => ['Cateel', 'CAT'], 'PH1102506' => ['Governor Generoso', 'GOV'],
        'PH1102507' => ['Lupon', 'LUP'], 'PH1102508' => ['Manay', 'MAN'], 'PH1102509' => ['City of Mati', 'MATI'],
        'PH1102510' => ['San Isidro', 'SAN'], 'PH1102511' => ['Tarragona', 'TAR'],
    ];
    $arrMunicipalities = [];

    foreach ($arrRows as $strPcode => [$strName, $strCode]) {
        $objMunicipality = Municipality::query()->create(['mun_name' => $strName, 'mun_code' => $strCode]);
        $objMunicipality->forceFill(['mun_pcode' => $strPcode])->save();
        $arrMunicipalities[$strPcode] = $objMunicipality;
    }

    return $arrMunicipalities;
}

/**
 * Rings of an SVG path written by scripts/build_province_map.mjs
 * (absolute M, relative l, z).
 *
 * @return array<int, array<int, array{0: float, 1: float}>>
 */
function mapRings(string $strPath): array
{
    $arrRings = [];
    preg_match_all('/([Mlz])([^Mlz]*)/', $strPath, $arrMatches, PREG_SET_ORDER);
    $arrRing = [];
    $arrAt = [0.0, 0.0];

    foreach ($arrMatches as [, $strCommand, $strNumbers]) {
        preg_match_all('/-?\d+(?:\.\d+)?/', $strNumbers, $arrNumbers);
        $arrValues = array_map('floatval', $arrNumbers[0]);

        if ($strCommand === 'M') {
            $arrAt = [$arrValues[0], $arrValues[1]];
            $arrRing = [$arrAt];
        } elseif ($strCommand === 'l') {
            $arrAt = [$arrAt[0] + $arrValues[0], $arrAt[1] + $arrValues[1]];
            $arrRing[] = $arrAt;
        } else {
            $arrRings[] = $arrRing;
        }
    }

    return $arrRings;
}

/**
 * Even-odd point-in-path test, like the browser's fill rule for these shapes.
 */
function mapContains(string $strPath, float $fltX, float $fltY): bool
{
    $blnInside = false;

    foreach (mapRings($strPath) as $arrRing) {
        $intCount = count($arrRing);
        for ($intI = 0, $intJ = $intCount - 1; $intI < $intCount; $intJ = $intI++) {
            [$fltXi, $fltYi] = $arrRing[$intI];
            [$fltXj, $fltYj] = $arrRing[$intJ];
            if (($fltYi > $fltY) !== ($fltYj > $fltY) && $fltX < ($fltXj - $fltXi) * ($fltY - $fltYi) / ($fltYj - $fltYi) + $fltXi) {
                $blnInside = ! $blnInside;
            }
        }
    }

    return $blnInside;
}

test('the About section shows the map with an Explore link per municipality, pins, and the screen-reader list', function () {
    $arrMunicipalities = mapMunicipalities();

    $strHtml = $this->get('/')->assertOk()->getContent();
    $intStart = strpos($strHtml, 'data-province-map');
    $strMap = substr($strHtml, $intStart, strpos($strHtml, '</figure>', $intStart) - $intStart);

    expect($strMap)->toContain('role="img"')
        ->toContain('aria-label="Map of Davao Oriental\'s 11 municipalities"')
        ->toContain('<ul class="sr-only"')
        ->toContain('href="'.e(route('nearby')).'"')
        ->toContain('Tap a municipality to explore')
        ->and(substr_count($strMap, 'data-map-pin '))->toBe(4)
        ->and(substr_count($strMap, 'data-map-label'))->toBe(11)
        // The province alone: no sea fill, no frame, no neighbouring land; a decorative ocean name.
        ->and($strMap)->not->toContain('<rect')
        ->not->toContain('data-role="neighbour"')
        ->toContain('data-map-ocean')
        ->and(preg_match('/aria-hidden="true"\s+data-map-ocean/', $strMap))->toBe(1)
        ->and($strMap)->toContain('<tspan', 'Pacific</tspan>', 'Ocean</tspan>')
        // Leader lines for the labels moved outside the shape (Governor Generoso, Mt. Hamiguitan).
        ->and(substr_count($strMap, '<line '))->toBe(2);

    foreach ($arrMunicipalities as $objMunicipality) {
        $strLink = 'href="'.e(route('explore', ['municipality' => $objMunicipality->mun_name])).'"';
        // Once on the map, once in the screen-reader list.
        expect(substr_count($strMap, $strLink))->toBe(2)
            ->and($strMap)->toContain('<title>'.e($objMunicipality->mun_name).'</title>')
            ->toContain('data-mun-id="'.$objMunicipality->mun_id.'"');
    }

    // Only the capital's name is bold.
    expect(substr_count($strMap, 'font-bold'))->toBe(1)
        ->and(preg_match('/font-bold"\s+data-map-label\s*>City of Mati</', $strMap))->toBe(1);
});

test('the built SVG is under 60 KB and holds the 11 official municipalities and the projection', function () {
    $strPath = base_path(config('tourism_directory.province_map.svg_path'));
    $strSvg = file_get_contents($strPath);

    expect(filesize($strPath))->toBeLessThan(60 * 1024)
        ->and($strSvg)->toContain('data-source="PSA and NAMRIA via OCHA/HDX cod-ab-phl v03 (CC BY-IGO)"')
        ->toContain('data-scale="')
        ->not->toContain('<script')
        ->not->toContain('http://www.w3.org/1999/xlink');

    foreach (range(1, 11) as $intCode) {
        expect($strSvg)->toContain(sprintf('data-pcode="PH11025%02d"', $intCode));
    }
});

test('landmark pins land in the right places on the official boundaries', function () {
    mapMunicipalities();
    $arrMap = ProvinceMap::forPage();
    $arrPathByName = collect($arrMap['municipalities'])->pluck('d', 'name');
    $arrPins = collect($arrMap['landmarks'])->keyBy('name');

    $fnIn = fn (string $strPin) => $arrPathByName->filter(fn ($strD) => mapContains($strD, $arrPins[$strPin]['x'], $arrPins[$strPin]['y']))->keys()->all();

    expect($fnIn('Pusan Point'))->toBe(['Caraga'])
        ->and($fnIn('Mt. Hamiguitan'))->toBe(['San Isidro'])
        // A bay is water: inside no municipality.
        ->and($fnIn('Pujada Bay'))->toBe([]);

    // The cape is the peninsula's tip: within a few map units of the coast.
    $arrCape = $arrPins['Cape San Agustin'];
    $fltNearest = collect(mapRings($arrPathByName['Governor Generoso'].$arrPathByName['City of Mati']))->flatten(1)
        ->map(fn ($arrPoint) => hypot($arrPoint[0] - $arrCape['x'], $arrPoint[1] - $arrCape['y']))->min();
    expect($fltNearest)->toBeLessThan(6);
});

test('the footer credits the boundary data while the map file exists', function () {
    $this->get('/hotlines')->assertOk()->assertSee('Map boundaries: PSA and NAMRIA, via OCHA/HDX (CC BY-IGO).');

    config(['tourism_directory.province_map.svg_path' => 'resources/svg/missing_map.svg']);
    $this->get('/hotlines')->assertOk()->assertDontSee('Map boundaries:');
});

test('without the map file or the P-codes the landing page still works and shows no map', function () {
    $this->get('/')->assertOk()->assertDontSee('data-province-map', false)->assertSee('data-about-section', false);

    mapMunicipalities();
    config(['tourism_directory.province_map.svg_path' => 'resources/svg/missing_map.svg']);
    $this->get('/')->assertOk()->assertDontSee('data-province-map', false);
});
