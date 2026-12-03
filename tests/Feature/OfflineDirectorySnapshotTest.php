<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verifies the offline directory snapshot: published listings only,
 * approved fields only, no session or cookies, and safe failure.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

function offlineSnapshotListing(string $strName, string $strStatus, string $strCategory = 'destinations', array $arrExtra = []): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => $strCategory === 'destinations' ? 'Tourist Destinations' : 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => false],
    );

    return Listing::query()->forceCreate(array_merge([
        'lst_slug' => Str::slug($strName).'-'.Str::lower(Str::random(5)),
        'lst_name' => $strName,
        'lst_category' => $strCategory,
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Brgy. Dahican',
        'lst_status' => $strStatus,
        'lst_description' => 'A published description.',
    ], $arrExtra));
}

test('only publicly visible destinations and establishments are included', function () {
    offlineSnapshotListing('Active Beach', 'Active');
    offlineSnapshotListing('Published Inn', 'PUBLISHED', 'accommodation');

    foreach (['DRAFT', 'FOR_PTO_REVIEW', 'FOR_CORRECTION', 'UNPUBLISHED', 'Archived', 'Suspended'] as $strStatus) {
        offlineSnapshotListing("Hidden Destination {$strStatus}", $strStatus);
        offlineSnapshotListing("Hidden Establishment {$strStatus}", $strStatus, 'accommodation');
    }

    offlineSnapshotListing('Hidden Establishment Review', 'FOR_LGU_REVIEW', 'accommodation');
    // The status that publishes one kind of listing does not publish the other.
    offlineSnapshotListing('Hidden Destination Published', 'PUBLISHED');
    offlineSnapshotListing('Hidden Establishment Active', 'Active', 'accommodation');

    $objResponse = $this->get('/offline-directory.json')->assertOk();

    expect(array_column($objResponse->json('listings'), 'name'))->toBe(['Active Beach', 'Published Inn']);
    expect($objResponse->getContent())->not->toContain('Hidden');
});

test('each listing carries exactly the approved public fields and no private or pending value', function () {
    $objListing = offlineSnapshotListing('Field Check Beach', 'Active', 'destinations', [
        'lst_type' => 'Beach',
        'lst_owner_name' => 'OWNER-SECRET',
        'lst_contact_office' => 'OFFICE-SECRET',
        'lst_contact_phone' => '09179999999',
        'lst_email' => 'secret@example.test',
        'lst_website' => 'https://secret.example.test',
        'lst_hours' => 'HOURS-SECRET',
        'lst_review_remarks' => 'REMARKS-SECRET',
        'lst_uuid' => '11111111-2222-3333-4444-555555555555',
        'lst_lat' => 6.9578,
        'lst_lng' => 126.2478,
        'lst_pending_changes' => ['lst_name' => 'PENDING-NAME', 'lst_description' => 'PENDING-DESCRIPTION'],
    ]);

    $objResponse = $this->get('/offline-directory.json')->assertOk();

    expect(array_keys($objResponse->json()))->toBe(['version', 'generatedAt', 'maxAgeHours', 'listings']);
    expect($objResponse->json('maxAgeHours'))->toBe(24);
    expect($objResponse->json('listings.0'))->toBe([
        'slug' => $objListing->lst_slug,
        'name' => 'Field Check Beach',
        'category' => 'Tourist Destinations',
        'type' => 'Beach',
        'municipality' => 'City of Mati',
        'barangay' => 'Brgy. Dahican',
        'description' => 'A published description.',
    ]);
    expect($objResponse->getContent())->not->toMatch('/SECRET|PENDING|secret\.example|09179999999|11111111-2222|6\.9578/');
});

test('the response has no cookies, is not tied to a session and must be revalidated', function () {
    offlineSnapshotListing('Cookie Check Beach', 'Active');

    $objResponse = $this->get('/offline-directory.json')->assertOk();

    expect($objResponse->headers->getCookies())->toBeEmpty();
    expect($objResponse->headers->get('Cache-Control'))->toContain('public')->toContain('no-cache')->not->toContain('private');
    expect($objResponse->headers->get('X-Robots-Tag'))->toBe('noindex');
    expect(Route::gatherRouteMiddleware(Route::getRoutes()->getByName('offlineDirectory')))
        ->toHaveCount(1)
        ->and(implode(',', Route::gatherRouteMiddleware(Route::getRoutes()->getByName('offlineDirectory'))))
        ->toContain('offline-directory');
});

test('signed-in staff get exactly the same listings as a guest', function (UserRole $objRole, bool $blnMustChangePassword) {
    offlineSnapshotListing('Same For All Beach', 'Active');
    offlineSnapshotListing('Hidden Draft', 'DRAFT');
    $arrGuest = $this->get('/offline-directory.json')->json('listings');
    $objUser = User::factory()->create([
        'usr_role' => $objRole,
        'mun_id' => Municipality::query()->where('mun_code', 'MATI')->value('mun_id'),
        'usr_must_change_password' => $blnMustChangePassword,
    ]);

    $objResponse = $this->actingAs($objUser)->get('/offline-directory.json')->assertOk();

    expect($objResponse->json('listings'))->toBe($arrGuest);
    expect($objResponse->headers->getCookies())->toBeEmpty();
})->with([
    'PTO' => [UserRole::PtoAdministrator, false],
    'LGU' => [UserRole::Lgu, false],
    'account that must change its password' => [UserRole::PtoAdministrator, true],
]);

test('an archived listing leaves the next snapshot', function () {
    $objListing = offlineSnapshotListing('Soon Archived', 'Active');
    expect($this->get('/offline-directory.json')->json('listings'))->toHaveCount(1);

    $objListing->forceFill(['lst_status' => 'Archived'])->save();

    expect($this->get('/offline-directory.json')->json('listings'))->toBe([]);
});

test('text is returned as data, not as markup', function () {
    offlineSnapshotListing('<script>alert(1)</script>', 'Active', 'destinations', ['lst_description' => "Line one\nPiña & <b>two</b>"]);

    $objResponse = $this->get('/offline-directory.json')->assertOk();

    expect($objResponse->headers->get('Content-Type'))->toStartWith('application/json');
    expect($objResponse->json('listings.0.description'))->toBe("Line one\nPiña & <b>two</b>");
});

test('switching the snapshot off answers 410 without listings', function () {
    offlineSnapshotListing('Switched Off Beach', 'Active');
    config(['tourism_directory.offline_snapshot.enabled' => false]);

    $this->get('/offline-directory.json')->assertStatus(410)->assertExactJson(['enabled' => false]);
});

test('a snapshot over the size limit is refused rather than cut short', function () {
    offlineSnapshotListing('Large Beach', 'Active', 'destinations', ['lst_description' => str_repeat('a', 2000)]);
    config(['tourism_directory.offline_snapshot.max_bytes' => 500]);

    $objResponse = $this->get('/offline-directory.json')->assertStatus(503);

    expect($objResponse->json())->toHaveKey('message')->not->toHaveKey('listings');
});

test('only public pages ask the browser to keep a copy of the snapshot', function () {
    $this->get('/hotlines')->assertOk()->assertSee('data-offline-snapshot-url="/offline-directory.json"', false);
    $this->get('/login')->assertOk()->assertDontSee('data-offline-snapshot-url', false);

    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $this->actingAs($objPto)->get(route('pto.dashboard'))->assertOk()->assertDontSee('data-offline-snapshot-url', false);
});

test('the browser keeps one versioned copy, without cookies, with hard age and size limits', function () {
    $strScript = file_get_contents(resource_path('js/offline_snapshot.js'));

    expect($strScript)->toContain("credentials: 'omit'")
        ->toContain("cache: 'no-store'")
        ->toContain('const MAX_AGE_MS = 24 * 60 * 60 * 1000;')
        ->toContain('const MAX_BYTES = 1048576;')
        ->toContain("const CACHE_PREFIX = 'itour-offline-directory';")
        ->toContain('objResponse.status === 410')
        ->not->toContain('POST')
        ->not->toMatch('/localStorage|indexedDB|\.addAll\(|\.add\(/');
    // The copy is started only after the service worker registers, and matches the server's fields.
    expect(file_get_contents(resource_path('js/app.js')))->toContain('onRegisteredSW: () => startOfflineSnapshot()');
    expect($strScript)->toContain("['slug', 'name', 'category', 'type', 'municipality', 'barangay', 'description']");
});

test('the endpoint is read-only and rate limited per visitor', function () {
    config(['tourism_directory.offline_snapshot.requests_per_minute' => 2]);

    $this->post('/offline-directory.json')->assertStatus(405);
    $this->get('/offline-directory.json')->assertOk();
    $this->get('/offline-directory.json')->assertOk();
    $this->get('/offline-directory.json')->assertTooManyRequests();
});
