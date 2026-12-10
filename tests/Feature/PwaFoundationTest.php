<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verifies the installable-app foundation: manifest, icons, head tags,
 * a service worker configuration that caches no page, and no offline claims.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\User;

function pwaAssertHeadTags(string $strHtml): void
{
    expect($strHtml)->toContain('<link rel="manifest" href="/manifest.webmanifest">')
        ->toContain('href="/favicon.ico"')
        ->toContain('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">')
        ->toContain('<meta name="theme-color" content="#125d5a">');
}

test('the manifest is root scoped and every listed icon has the declared size', function () {
    $arrManifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($arrManifest)->toMatchArray(['id' => '/', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'short_name' => 'iTOUR']);
    expect(array_column($arrManifest['icons'], 'purpose'))->toContain('maskable');

    foreach ($arrManifest['icons'] as $arrIcon) {
        [$intWidth, $intHeight, $intType] = getimagesize(public_path($arrIcon['src']));

        expect("{$intWidth}x{$intHeight}")->toBe($arrIcon['sizes']);
        expect($intType)->toBe(IMAGETYPE_PNG);
    }
});

test('the maskable artwork stays inside the central 80% and the Apple icon is opaque', function () {
    $objMaskable = imagecreatefrompng(public_path('icons/maskable-512.png'));
    $intBackground = imagecolorat($objMaskable, 0, 0);
    $fltFarthest = 0.0;

    for ($intY = 0; $intY < 512; $intY += 2) {
        for ($intX = 0; $intX < 512; $intX += 2) {
            if (imagecolorat($objMaskable, $intX, $intY) !== $intBackground) {
                $fltFarthest = max($fltFarthest, hypot($intX - 256, $intY - 256));
            }
        }
    }

    expect($fltFarthest)->toBeGreaterThan(100)->toBeLessThanOrEqual(0.4 * 512);

    [$intWidth, $intHeight] = getimagesize(public_path('icons/apple-touch-icon.png'));
    $strHeader = file_get_contents(public_path('icons/apple-touch-icon.png'), length: 26);

    expect([$intWidth, $intHeight])->toBe([180, 180]);
    // PNG colour type 2 is RGB without an alpha channel.
    expect(ord($strHeader[25]))->toBe(2);
});

test('the favicon is a real icon with 32px and 48px images', function () {
    $strIcon = file_get_contents(public_path('favicon.ico'));

    expect(unpack('vreserved/vtype/vcount', $strIcon))->toBe(['reserved' => 0, 'type' => 1, 'count' => 2]);
    expect([ord($strIcon[6]), ord($strIcon[22])])->toBe([32, 48]);
});

test('public and sign-in pages carry the installable app head tags', function (string $strUrl) {
    pwaAssertHeadTags($this->get($strUrl)->assertOk()->getContent());
})->with(['/', '/hotlines', '/privacy', '/login']);

test('dashboards carry the installable app head tags', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    pwaAssertHeadTags($this->actingAs($objPto)->get(route('pto.dashboard'))->assertOk()->getContent());
});

test('every view that loads app.js includes the shared head tags', function (string $strView) {
    expect(file_get_contents(resource_path("views/{$strView}")))->toContain('<x-pwa-head />');
})->with([
    'components/layouts/public.blade.php',
    'components/layouts/auth.blade.php',
    'components/layouts/dashboard.blade.php',
    'feedback/form.blade.php',
    'lgu/establishmentQR.blade.php',
]);

test('the service worker caches only the two arrival form pages and their assets, and never syncs in the background', function () {
    $strConfig = file_get_contents(base_path('vite.config.js'));

    expect($strConfig)->toContain("registerType: 'prompt'")
        ->toContain("buildBase: '/'")
        ->toContain("scope: '/'")
        ->toContain('manifest: false')
        ->toContain("globPatterns: ['icons/icon-192.png', 'offline.html']")
        ->toContain("handler: 'NetworkOnly'")
        ->toContain("precacheFallback: { fallbackURL: 'offline.html' }")
        ->toContain("cacheName: 'itour-checkin-form'")
        ->toContain("cacheName: 'itour-establishment-record'")
        ->not->toContain('NetworkFirst, ')
        ->not->toContain('navigationPreload')
        ->not->toContain('backgroundSync')
        ->not->toContain('skipWaiting')
        ->not->toContain('selfDestroying');
});

test('the cleanup and rollback workers handle no requests and reload nothing', function () {
    $strCleanup = file_get_contents(public_path('sw-cleanup.js'));
    $strRemoval = file_get_contents(resource_path('pwa/sw_remove.js'));

    expect($strCleanup)->toContain('itour-hotlines-page')->toContain('itour-storage-notice-assets');
    expect($strRemoval)->toContain('self.registration.unregister()');

    foreach ([$strCleanup, $strRemoval] as $strScript) {
        expect($strScript)->not->toContain("addEventListener('fetch'")->not->toContain('navigate(')->not->toContain('reload(');
    }
});

test('registration never reloads an open page', function () {
    expect(file_get_contents(resource_path('js/app.js')))->toContain('onNeedReload: () => {}');
});

test('the offline page is static, self-contained and holds no data', function () {
    $strPage = file_get_contents(public_path('offline.html'));

    expect($strPage)->toContain('An internet connection is required')
        ->toContain('id="retry"')
        ->toContain('window.location.reload()')
        ->toContain('name="viewport"')
        ->not->toMatch('#<link\s|<script\s+src|https?://|csrf|<form#i');
});

test('the offline page reads the saved directory with the same limits and fields as the pages that store it', function () {
    $strPage = file_get_contents(public_path('offline.html'));
    $strStore = file_get_contents(resource_path('js/offline_snapshot.js'));

    foreach (['SNAPSHOT_VERSION = 1;', "STORED_AT_HEADER = 'X-Itour-Stored-At';", "LISTING_FIELDS = ['slug', 'name', 'category', 'type', 'municipality', 'barangay', 'description'];", 'MAX_AGE_MS = 24 * 60 * 60 * 1000;', 'MAX_BYTES = 1048576;', "CACHE_PREFIX = 'itour-offline-directory';"] as $strRule) {
        expect($strPage)->toContain($strRule);
        expect($strStore)->toContain($strRule);
    }

    expect($strPage)->toContain('Saved on this device on')->toContain('may have changed');
});

test('saved text can only ever be written as text, and the offline page fetches and stores nothing', function () {
    $strPage = file_get_contents(public_path('offline.html'));

    expect($strPage)->toContain('textContent')
        ->not->toMatch('/innerHTML|outerHTML|insertAdjacentHTML|document\.write|eval\(|new Function/')
        ->not->toMatch('/fetch\(|XMLHttpRequest|\.put\(|cache\.add\(|\.addAll\(|localStorage|indexedDB|mapbox/i');
});

test('the connection indicator follows browser events and is announced politely', function () {
    $strScript = file_get_contents(resource_path('js/connection_status.js'));

    expect($strScript)->toContain("addEventListener('online'")
        ->toContain("addEventListener('offline'")
        ->toContain("'aria-live', 'polite'")
        ->toContain('pointer-events-none')
        ->not->toContain('fetch(');
    expect(file_get_contents(resource_path('js/app.js')))->toContain('initConnectionStatus();');
});

test('no page or chatbot answer claims that the whole system works offline', function () {
    $this->get('/hotlines')->assertOk()
        ->assertDontSee('without a signal')
        ->assertDontSee('cached on your device');

    $arrAnswers = file_get_contents(config_path('chatbot.php'));

    expect($arrAnswers)->not->toContain('weak connection')->toContain('Live chatbot answers, maps, directions, photos, feedback, QR check-in and other features need a connection.');

    // Answers only: the keyword lists hold the visitors' own phrasings.
    expect(implode(' ', array_column(config('chatbot.knowledge'), 'answer')))
        ->not->toMatch('/works? offline|fully offline|offline mode/i');
});
