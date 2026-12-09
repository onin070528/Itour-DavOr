<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — testing-readiness Phase 1: the destination page's restored
 * Location map, the "Loading map…" placeholder, portrait hero images, card
 * thumbnails, and time limits on browser requests.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Category;
use App\Models\Listing;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

test('a destination page shows its Location map with the loading placeholder and the fallback message', function () {
    test()->seed(CategorySeeder::class);
    $objCategory = Category::query()->where('cat_name', 'Tourist Destinations')->firstOrFail();
    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug('Readiness Falls '.Str::random(6)),
        'lst_name' => 'Readiness Falls',
        'lst_category' => 'destinations',
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_lat' => 6.9578,
        'lst_lng' => 126.2478,
        'lst_status' => 'Active',
    ]);

    $strHtml = $this->get(route('listings.show', $objListing))->assertOk()->getContent();

    expect($strHtml)->toContain('id="listing-map"')
        ->toContain('id="listing-map-data"')
        ->toContain('data-map-loading')
        ->toContain('data-map-fallback')
        ->toContain('Nearby Tourism Services')
        ->not->toContain('google.com/maps');
});

test('a destination without a location says so instead of drawing a map', function () {
    test()->seed(CategorySeeder::class);
    $objCategory = Category::query()->where('cat_name', 'Tourist Destinations')->firstOrFail();
    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug('Unmapped Falls '.Str::random(6)),
        'lst_name' => 'Unmapped Falls',
        'lst_category' => 'destinations',
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_status' => 'Active',
    ]);

    $this->get(route('listings.show', $objListing))->assertOk()
        ->assertSee('Map location not set yet.')
        ->assertDontSee('id="listing-map"', false);
});

test('portrait screens get a portrait crop of each hero slide, deferred slides included', function () {
    $strHtml = $this->get('/')->assertOk()->getContent();
    preg_match_all('#<source\s+media="\(max-aspect-ratio: 3/4\)".*?>#s', $strHtml, $arrSources);

    expect($arrSources[0])->toHaveCount(5);
    expect($arrSources[0][0])->toContain(' srcset=')->toContain('hero-dahican-sunrise-portrait.webp');

    foreach (array_slice($arrSources[0], 1) as $strSource) {
        expect($strSource)->toContain('data-srcset=')->not->toMatch('/\ssrcset=/');
    }
});

test('the portrait crops exist, are WebP, and are smaller than the full hero copies', function (string $strName) {
    $strDirectory = storage_path('app/public/itour-images/');
    [$intWidth, $intHeight, $intType] = getimagesize($strDirectory.$strName.'-portrait.webp');

    expect($intType)->toBe(IMAGETYPE_WEBP);
    expect($intWidth / $intHeight)->toEqualWithDelta(0.75, 0.01);
    expect(filesize($strDirectory.$strName.'-portrait.webp'))->toBeLessThan(filesize($strDirectory.$strName.'-1920.webp'));
})->with(['hero-dahican-sunrise', 'slide1', 'slide3', 'slide4', 'slide5']);

test('a card photo offers its small copy next to the full photo, and a legacy photo stays a plain src', function () {
    $arrUploaded = [
        'name' => 'Card Resort', 'categoryIcon' => 'ti-bed',
        'displayImageUrl' => 'https://itour.test/full.webp', 'displayThumbnailUrl' => 'https://itour.test/thumb.webp',
    ];
    $arrLegacy = ['name' => 'Old Resort', 'categoryIcon' => 'ti-bed', 'displayImageUrl' => 'https://itour.test/resort.jpg', 'displayThumbnailUrl' => null];

    $strUploaded = Blade::render('<x-listing-photo :listing="$listing" sizes="44px" />', ['listing' => $arrUploaded]);
    $strLegacy = Blade::render('<x-listing-photo :listing="$listing" />', ['listing' => $arrLegacy]);

    expect($strUploaded)->toContain('srcset="https://itour.test/thumb.webp 400w, https://itour.test/full.webp 1920w"')
        ->toContain('sizes="44px"')
        ->toContain('src="https://itour.test/full.webp"');
    expect($strLegacy)->toContain('src="https://itour.test/resort.jpg"')->not->toContain('srcset=');
});

// user_account.js is left out on purpose: its "resend welcome email" request is
// not time-limited, because stopping it early could report an email as not sent
// when the mail server is only slow. Its establishment list does use the helper.
test('browser requests use the time-limited fetch helper', function (string $strScript) {
    $strCode = file_get_contents(resource_path("js/{$strScript}.js"));

    expect($strCode)->toContain("from './fetch_timeout'")
        ->not->toMatch('/(?<![\w.])fetch\(/');
})->with(['app', 'find_near_me', 'weather_chip', 'establishment', 'dashboard']);

test('the fetch helper aborts with AbortController and reports a timeout separately', function () {
    $strHelper = file_get_contents(resource_path('js/fetch_timeout.js'));

    expect($strHelper)->toContain('new AbortController()')
        ->toContain('RequestTimeoutError')
        ->toContain('clearTimeout')
        ->not->toContain('AbortSignal.timeout(');
});
