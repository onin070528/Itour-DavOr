<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — photo credits on the public pages and who may edit them.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\PhotoCredit;

test('the landing page shows hero credits for sourced slides only and the footer line with its link', function () {
    $objResponse = $this->get('/')->assertOk();

    // Slide A (hero-dahican-sunrise) is our own photo and has no badge.
    foreach (range(1, 4) as $intSlide) {
        $objResponse->assertSee('data-hero-credit="'.$intSlide.'"', false);
    }

    $objResponse
        ->assertDontSee('data-hero-credit="0"', false)
        ->assertSee('data-photo-attribution', false)
        ->assertSee('Pending approval for use.')
        ->assertSee('>Department of Tourism (tourism.gov.ph)</a>', false);
});

test('no footer line when every photo is our own, and the footer text is escaped', function () {
    config(['photo_credits.hero_slides' => []]);
    $this->get('/')->assertOk()->assertDontSee('data-photo-attribution', false);

    config(['photo_credits.hero_slides' => ['x' => ['status' => 'sourced']]]);
    SiteSetting::query()->where('sts_key', SiteSetting::FOOTER_ATTRIBUTION)->update(['sts_value' => '<b>bold</b>']);
    $this->get('/')->assertOk()->assertSee('&lt;b&gt;bold&lt;/b&gt;', false);
});

test('own photos have no badge and only https sources become links', function () {
    expect(PhotoCredit::forDisplay('Someone', 'S', 'https://example.com', 'own'))->toBeNull()
        ->and(PhotoCredit::forDisplay('Someone', null, 'http://example.com', 'sourced'))->toBe(['credit' => 'Someone', 'short' => 'Someone', 'url' => null]);
});

test('the PTO and the own-municipality LGU can save a credit, another LGU cannot', function () {
    $objMunicipality = Municipality::query()->create(['mun_code' => 'MATI', 'mun_name' => 'City of Mati']);
    $objOther = Municipality::query()->create(['mun_code' => 'BAGA', 'mun_name' => 'Baganga']);
    $objListing = Listing::query()->create([
        'lst_slug' => 'credit-cove',
        'lst_name' => 'Credit Cove',
        'lst_category' => 'destinations',
        'lst_municipality' => $objMunicipality->mun_name,
        'lst_barangay' => 'Dahican',
        'mun_id' => $objMunicipality->mun_id,
        'lst_status' => 'Active',
        'lst_image' => 'cove.jpg',
        'lst_managing_level' => 'LGU',
    ]);
    $arrData = ['photo_status' => 'sourced', 'credit' => 'Some Office', 'credit_short' => 'SO', 'source_url' => 'https://example.com/a'];

    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $this->actingAs($objPto)->patch(route('pto.images.listingCredit', $objListing), ['photo_status' => 'sourced'])->assertSessionHasErrors('credit');
    $this->actingAs($objPto)->patch(route('pto.images.listingCredit', $objListing), ['source_url' => 'http://example.com'] + $arrData)->assertSessionHasErrors('source_url');
    $this->actingAs($objPto)->patch(route('pto.images.listingCredit', $objListing), $arrData)->assertSessionHasNoErrors();
    expect($objListing->refresh()->lst_photo_credit)->toBe('Some Office');

    $objOutsider = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objOther->mun_id]);
    $this->actingAs($objOutsider)->patch(route('lgu.images.listingCredit', $objListing), $arrData)->assertForbidden();

    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
    $this->actingAs($objLgu)->patch(route('lgu.images.listingCredit', $objListing), ['photo_status' => 'own'])->assertSessionHasNoErrors();

    $this->get('/')->assertOk();
});

test('only the PTO can edit the footer text', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $this->actingAs($objPto)->put(route('pto.settings.footerAttribution'), ['footer_attribution' => 'New line'])->assertSessionHasNoErrors();
    expect(SiteSetting::valueOf(SiteSetting::FOOTER_ATTRIBUTION))->toBe('New line');
    $this->actingAs($objPto)->get(route('pto.settings'))->assertOk()->assertSee('New line');

    $this->actingAs(User::factory()->create(['usr_role' => UserRole::Lgu]))
        ->put(route('pto.settings.footerAttribution'), ['footer_attribution' => 'No'])->assertForbidden();
});
