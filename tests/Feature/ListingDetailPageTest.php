<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — listing detail page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function listingDetailFixture(array $overrides = []): Listing
{
    $category = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug('detail-page-fixture-'.Str::random(6)),
        'lst_name' => 'Detail Page Resort',
        'lst_category' => 'accommodation',
        'cat_id' => $category->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
        'lst_image' => 'resort.jpg',
    ], $overrides));
}

test('the detail page shows the published cover image and a gallery of published photos only', function () {
    Storage::fake('local');
    Storage::disk('local')->put('cover.jpg', 'full-bytes');
    Storage::disk('local')->put('cover_thumb.jpg', 'thumb-bytes');
    $listing = listingDetailFixture();
    $uploader = User::factory()->create(['usr_role' => UserRole::Establishment, 'lst_id' => $listing->lst_id]);

    $cover = EstablishmentImage::query()->create([
        'lst_id' => $listing->lst_id,
        'img_path' => 'cover.jpg', 'img_thumbnail_path' => 'cover_thumb.jpg', 'img_alt_text' => 'Pool view',
        'img_credit' => 'Photo by Jane', 'img_source_role' => ImageSourceRole::Establishment,
        'img_status' => ImageStatus::Published, 'img_is_cover' => true, 'img_sort_order' => 1,
        'img_hash' => hash('sha256', uniqid()), 'img_uploaded_by' => $uploader->usr_id, 'img_has_ownership_declared' => true,
    ]);
    EstablishmentImage::query()->create([
        'lst_id' => $listing->lst_id,
        'img_path' => 'pending.jpg', 'img_thumbnail_path' => 'pending_thumb.jpg', 'img_alt_text' => 'Lobby',
        'img_source_role' => ImageSourceRole::Establishment, 'img_status' => ImageStatus::Pending,
        'img_is_cover' => false, 'img_sort_order' => 2, 'img_hash' => hash('sha256', uniqid()),
        'img_uploaded_by' => $uploader->usr_id, 'img_has_ownership_declared' => true,
    ]);

    $response = $this->get(route('listings.show', $listing));

    $response->assertOk();
    $response->assertSee($listing->lst_name);
    $response->assertSee(route('establishmentImages.file', [$cover, 'full']), false);
    $response->assertSee('Photo by Jane');
    $response->assertDontSee('Lobby');
});

test('a listing with no establishment images falls back to its legacy image, never a dead link', function () {
    $listing = listingDetailFixture();

    $response = $this->get(route('listings.show', $listing));

    $response->assertOk();
    $response->assertSee(asset('storage/itour-images/resort.jpg'), false);
});

test('a listing with no image at all shows a category placeholder icon, not a third-party photo', function () {
    $listing = listingDetailFixture(['lst_image' => null]);

    $response = $this->get(route('listings.show', $listing));

    $response->assertOk();
    $response->assertSee('ti-bed', false);
});

test('a suspended listing has no public detail page', function () {
    $listing = listingDetailFixture(['lst_status' => 'Suspended']);

    $this->get(route('listings.show', $listing))->assertNotFound();
});

test('the Explore hub links each listing to its real detail page, not a dead link', function () {
    $listing = listingDetailFixture();

    $response = $this->get(route('explore'));

    $response->assertOk();
    $response->assertSee(route('listings.show', $listing), false);
    $response->assertDontSee('href="#"', false);
});

/*
 * Objective 3, Phase 4 — destination detail page and the Find Nearby page (behavior that needs no
 * SQL distance; the PostgreSQL nearby tests are in tests/Feature/Geospatial).
 */

test('a destination detail page shows its type, visitor information, entrance fee, and managing office — and no private data', function () {
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $listing = listingDetailFixture([
        'lst_name' => 'Detail Falls',
        'lst_category' => 'destinations',
        'cat_id' => $destinations->cat_id,
        'lst_status' => 'Active',
        'lst_type' => 'Waterfall',
        'lst_visitor_information' => 'Wear water shoes; the stairs are slippery.',
        'lst_entrance_fee' => 'PHP 50 adults',
        'lst_contact_office' => 'Cateel Municipal Tourism Office',
        'lst_owner_name' => 'Hidden Owner',
    ]);

    $response = $this->get(route('listings.show', $listing));

    $response->assertOk()
        ->assertSee('Waterfall')
        ->assertSee('Wear water shoes; the stairs are slippery.')
        ->assertSee('PHP 50 adults')
        ->assertSee('Managing office')
        ->assertSee('Cateel Municipal Tourism Office')
        ->assertSee('<link rel="canonical" href="'.route('listings.show', $listing).'">', false)
        ->assertDontSee('Hidden Owner')
        ->assertDontSee($listing->lst_uuid)
        ->assertDontSee('Active');
});

test('a destination without a map location explains that nearby services cannot be shown', function () {
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $listing = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => null, 'lst_lng' => null]);

    $this->get(route('listings.show', $listing))->assertOk()->assertSee("map location hasn't been set yet", false)->assertDontSee(route('listings.nearby', $listing), false);
    $this->get(route('listings.nearby', $listing))->assertOk()->assertSee("map location hasn't been set yet", false);
});

test('a failed nearby search shows a friendly message instead of breaking the destination page', function () {
    // SQLite has no trigonometric functions, so the Haversine query fails here — exactly the failure the page must survive.
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $listing = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => 6.9578, 'lst_lng' => 126.2478]);

    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Only meaningful where the Haversine query cannot run.');
    }

    $this->get(route('listings.show', $listing))->assertOk()->assertSee("Nearby services can't be shown right now", false);
    $this->get(route('listings.nearby', $listing))->assertOk()->assertSee("Nearby services can't be shown right now", false);
});

test('Find Nearby exists only for published destinations', function () {
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $establishment = listingDetailFixture();
    $draftDestination = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'DRAFT']);
    $archivedDestination = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Archived']);

    $this->get(route('listings.nearby', $establishment))->assertNotFound();
    $this->get(route('listings.nearby', $draftDestination))->assertNotFound();
    $this->get(route('listings.nearby', $archivedDestination))->assertNotFound();
    $this->get(route('listings.show', $draftDestination))->assertNotFound();
});

test('the public directory pages are rate-limited per visitor', function () {
    expect(RateLimiter::limiter('public-directory'))->not->toBeNull();

    $route = app('router')->getRoutes()->getByName('listings.nearby');
    expect($route->gatherMiddleware())->toContain('throttle:public-directory');
    expect(app('router')->getRoutes()->getByName('explore')->gatherMiddleware())->toContain('throttle:public-directory');
});

/*
 * Objective 3, Phase 5 — the listing detail Location map (destinations and
 * establishments) and the management location picker.
 */

test('a destination with a valid location gets a map of its stored coordinates and public data only', function () {
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $listing = listingDetailFixture(['lst_name' => 'Mapped Falls', 'lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => 7.7947, 'lst_lng' => 126.355, 'lst_owner_name' => 'Hidden Owner']);
    config(['services.mapbox.token' => 'pk.test-public-value']);

    $response = $this->get(route('listings.show', $listing));
    preg_match('#<script type="application/json" id="listing-map-data">(.*?)</script>#s', $response->getContent(), $match);
    $mapData = json_decode($match[1] ?? '{}', true);

    $response->assertOk()
        ->assertSee('id="listing-map"', false)
        ->assertSee('data-mapbox-token="pk.test-public-value"', false)
        ->assertSee('This destination')
        ->assertSee('data-map-fallback', false);
    expect($mapData['reference'])->toBe(['name' => 'Mapped Falls', 'label' => 'This destination', 'lat' => 7.7947, 'lng' => 126.355]);
    expect(array_keys($mapData))->toBe(['reference', 'places']);
    expect($match[1])->not->toContain('Hidden Owner')->not->toContain($listing->lst_uuid);
});

test('an establishment detail page puts contact before the map, then Get Directions (Mapbox, never Google Maps), then the description', function () {
    $listing = listingDetailFixture([
        'lst_name' => 'Layout Resort', 'lst_lat' => 6.9578, 'lst_lng' => 126.2478,
        'lst_hours' => 'Open daily 8 AM', 'lst_contact_phone' => '0917 000 1111', 'lst_contact_office' => 'Front Desk',
        'lst_description' => 'A quiet resort by the bay.',
    ]);
    config(['services.mapbox.token' => 'pk.test-public-value']);

    $strHtml = $this->get(route('listings.show', $listing))->assertOk()->getContent();
    // The page body only: the description also fills the <head> meta description.
    $strHtml = substr($strHtml, strpos($strHtml, '<body'));

    // Summary comment: source order is the mobile order — name, hours, phone, office, map, button, description.
    $arrPositions = array_map(fn (string $strNeedle) => strpos($strHtml, $strNeedle), [
        '>Layout Resort</h1>', 'Open daily 8 AM', '0917 000 1111', 'Front Desk', 'id="listing-map"', 'data-listing-route', 'A quiet resort by the bay.',
    ]);
    expect($arrPositions)->not->toContain(false)
        ->and($arrPositions)->toBe(collect($arrPositions)->sort()->values()->all());
    expect($strHtml)->toContain('Get Directions')->not->toContain('google.com/maps');
});

test('a listing without a usable location has no Get Directions button', function () {
    $listing = listingDetailFixture(['lst_lat' => null, 'lst_lng' => null]);

    $this->get(route('listings.show', $listing))->assertOk()->assertDontSee('data-listing-route', false);
});

test('a destination without a valid location shows no map and no fabricated point', function () {
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $missing = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => null, 'lst_lng' => null]);
    $invalid = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => 95.0, 'lst_lng' => 126.355]);

    foreach ([$missing, $invalid] as $listing) {
        $this->get(route('listings.show', $listing))
            ->assertOk()
            ->assertSee('Map location not set yet.')
            ->assertDontSee('id="listing-map"', false)
            ->assertDontSee('listing-map-data');
    } // end foreach destination without a usable location
});

/**
 * The decoded #listing-map-data JSON of a listing's detail page, or null when the page has no map.
 *
 * @return array<string, mixed>|null
 */
function listingDetailMapData(Listing $objListing): ?array
{
    $strHtml = test()->get(route('listings.show', $objListing))->assertOk()->getContent();

    if (preg_match('#<script type="application/json" id="listing-map-data">(.*?)</script>#s', $strHtml, $arrMatch) !== 1) {
        return null;
    }

    return json_decode($arrMatch[1], true);
}

test('an establishment with a valid location gets a Location map of its own coordinates, without nearby services', function () {
    config(['services.mapbox.token' => 'pk.test-public-value']);
    $listing = listingDetailFixture(['lst_name' => 'Playa Test Resort', 'lst_lat' => 7.53333, 'lst_lng' => 126.58759, 'lst_owner_name' => 'Hidden Owner']);
    // A published destination right next to it: an establishment's map must still not list nearby places.
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    listingDetailFixture(['lst_name' => 'Next Door Falls', 'lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => 7.5334, 'lst_lng' => 126.5876]);

    $response = $this->get(route('listings.show', $listing))->assertOk();
    preg_match('#<script type="application/json" id="listing-map-data">(.*?)</script>#s', $response->getContent(), $match);
    $mapData = json_decode($match[1] ?? '{}', true);

    $response->assertSee('id="location"', false)
        ->assertSee('id="listing-map"', false)
        ->assertSee('aria-label="Map of Playa Test Resort"', false)
        ->assertSee('data-mapbox-token="pk.test-public-value"', false)
        ->assertSee('This establishment')
        ->assertSee('The address above still works.')
        ->assertSee('data-map-loading', false)
        ->assertSee('data-map-fallback', false)
        ->assertDontSee('This destination')
        ->assertDontSee('Nearby Tourism Services')
        ->assertDontSee('Next Door Falls');
    expect($mapData)->toBe([
        'reference' => ['name' => 'Playa Test Resort', 'label' => 'This establishment', 'lat' => 7.53333, 'lng' => 126.58759],
        'places' => [],
    ]);
    expect($match[1])->not->toContain('Hidden Owner')->not->toContain($listing->lst_uuid);
});

test('each listing\'s map marker uses that listing\'s own saved coordinates', function () {
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $first = listingDetailFixture(['lst_name' => 'First Resort', 'lst_lat' => 6.9512, 'lst_lng' => 126.2201]);
    $second = listingDetailFixture(['lst_name' => 'Second Resort', 'lst_lat' => 7.3101, 'lst_lng' => 126.5402]);
    $falls = listingDetailFixture(['lst_name' => 'Own Falls', 'lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'Active', 'lst_lat' => 7.7947, 'lst_lng' => 126.355]);

    expect(listingDetailMapData($first)['reference'])->toBe(['name' => 'First Resort', 'label' => 'This establishment', 'lat' => 6.9512, 'lng' => 126.2201]);
    expect(listingDetailMapData($second)['reference'])->toBe(['name' => 'Second Resort', 'label' => 'This establishment', 'lat' => 7.3101, 'lng' => 126.5402]);
    expect(listingDetailMapData($falls)['reference'])->toBe(['name' => 'Own Falls', 'label' => 'This destination', 'lat' => 7.7947, 'lng' => 126.355]);
});

test('an establishment without a valid location has no Location map and no fabricated point', function (?float $fltLat, ?float $fltLng) {
    $listing = listingDetailFixture(['lst_lat' => $fltLat, 'lst_lng' => $fltLng]);

    $this->get(route('listings.show', $listing))
        ->assertOk()
        ->assertDontSee('id="location"', false)
        ->assertDontSee('id="listing-map"', false)
        ->assertDontSee('listing-map-data')
        ->assertDontSee('Nearby Tourism Services');
})->with([
    'no coordinates' => [null, null],
    'latitude only' => [7.5, null],
    'longitude only' => [null, 126.5],
    'latitude out of range' => [95.0, 126.355],
    'longitude out of range' => [7.5, 190.0],
]);

test('the LGU and PTO forms render the location picker with the configured bounds, locked under review', function () {
    $mati = Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => 'MATI']);
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'usr_organization_subtitle' => 'City of Mati', 'mun_id' => $mati->mun_id]);
    $destinations = Category::query()->firstOrCreate(['cat_name' => 'Tourist Destinations'], ['cat_sort_order' => 0, 'cat_is_active' => true]);
    $underReview = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'FOR_PTO_REVIEW', 'mun_id' => $mati->mun_id]);
    $draft = listingDetailFixture(['lst_category' => 'destinations', 'cat_id' => $destinations->cat_id, 'lst_status' => 'DRAFT', 'mun_id' => $mati->mun_id]);
    $bounds = config('tourism_directory.coordinate_bounds');

    $this->actingAs($lgu)->get(route('lgu.directory.attractions.create'))
        ->assertOk()
        ->assertSee('data-location-picker', false)
        ->assertSee('data-latitude-input="attraction-lat"', false)
        ->assertSee('data-min-latitude="'.$bounds['min_latitude'].'"', false)
        ->assertSee('data-max-longitude="'.$bounds['max_longitude'].'"', false)
        ->assertSee('data-disabled="false"', false);

    $this->actingAs($lgu)->get(route('lgu.directory.attractions.edit', $draft))->assertOk()->assertSee('data-disabled="false"', false);
    $this->actingAs($lgu)->get(route('lgu.directory.attractions.edit', $underReview))->assertOk()->assertSee('data-disabled="true"', false);

    // Summary comment: with both the tourism map and the picker on the page, no Mapbox GL tag is rendered — resources/js/mapbox_loader.js adds it on demand.
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $content = $this->actingAs($pto)->get(route('pto.directory.index'))->assertOk()->assertSee('data-latitude-input="listing-form-lat"', false)->getContent();
    expect($content)->not->toContain('mapbox-gl-js');
});

test('the picker never bypasses server validation: a point outside Davao Oriental is still rejected', function () {
    $mati = Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => 'MATI']);
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'usr_organization_subtitle' => 'City of Mati', 'mun_id' => $mati->mun_id]);

    $this->actingAs($lgu)->post(route('lgu.directory.attractions.store'), ['name' => 'Picked Too Far', 'barangay' => 'Nowhere', 'lat' => '14.599512', 'lng' => '120.984222'])
        ->assertSessionHasErrors(['lat', 'lng']);
    expect(Listing::query()->where('lst_name', 'Picked Too Far')->exists())->toBeFalse();
});
