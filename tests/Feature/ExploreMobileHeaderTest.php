<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the Explore header on phones: a smaller existing photo
 * for small screens (the 1920px band image stays for tablets and desktops),
 * and the Ask Ori launcher yielding to the Explore header content without
 * changing Ori on any other page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Category;
use App\Models\Listing;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * One published destination so Explore renders its full header.
 */
function mobileHeaderListing(): Listing
{
    test()->seed(CategorySeeder::class);
    $objCategory = Category::query()->where('cat_name', 'Tourist Destinations')->firstOrFail();

    return Listing::query()->create([
        'lst_slug' => 'header-falls-'.Str::lower(Str::random(6)),
        'lst_name' => 'Header Falls',
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_description' => 'About Header Falls.',
        'lst_status' => 'Active',
    ]);
}

test('phones get the smaller existing photo and tablets and desktops keep the 1920px band image', function () {
    mobileHeaderListing();

    $strHtml = $this->get(route('explore'))->assertOk()->getContent();

    expect($strHtml)->toMatch('#<picture>\s*<source media="\(max-width: 767px\)" srcset="[^"]*/storage/itour-images/pujada-bay\.jpg">#')
        ->and($strHtml)->toMatch('#<img\s+src="[^"]*/storage/itour-images/slide4-1920\.webp"\s+alt=""\s+fetchpriority="high"#');

    $strDirectory = storage_path('app/public/itour-images/');
    [$intPhoneWidth] = getimagesize($strDirectory.'pujada-bay.jpg');

    expect($intPhoneWidth)->toBeGreaterThanOrEqual(720)
        ->and(filesize($strDirectory.'pujada-bay.jpg'))->toBeLessThan(filesize($strDirectory.'slide4-1920.webp'));
});

test('only the Explore header is marked for the Ori clearance; Home and the events page are not', function () {
    mobileHeaderListing();

    $this->get(route('explore'))->assertOk()->assertSee('data-explore-header', false);
    $this->get('/')->assertOk()->assertDontSee('data-explore-header', false);
    $this->get(route('events.index'))->assertOk()->assertDontSee('data-explore-header', false);
});

test('the Ori yield class is used only by the Explore clearance script and its one stylesheet rule', function () {
    $strClass = 'ori-launcher-wrap--yield';
    $arrUsers = collect(File::allFiles(resource_path()))
        ->filter(fn ($objFile) => str_contains($objFile->getContents(), $strClass))
        ->map(fn ($objFile) => str_replace('\\', '/', $objFile->getRelativePathname()))
        ->sort()
        ->values()
        ->all();

    expect($arrUsers)->toBe(['css/ori_launcher.css', 'js/explore_ori_clearance.js']);

    $strScript = File::get(resource_path('js/explore_ori_clearance.js'));
    $strApp = File::get(resource_path('js/app.js'));

    // The script returns early unless the Explore header is on the page, and
    // never moves Ori (no left/top/right/bottom writes).
    expect($strScript)->toContain("document.querySelector('[data-explore-header]')")
        ->and($strScript)->toContain('if (!objHeader || !objLauncher)')
        ->and($strScript)->not->toMatch('/style\.(left|top|right|bottom)\s*=/')
        ->and($strApp)->toContain("import { initExploreOriClearance } from './explore_ori_clearance';")
        ->and($strApp)->toContain('initExploreOriClearance();');
});
