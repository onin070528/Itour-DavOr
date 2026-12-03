<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — hotline and establishment contact numbers: digits only,
 * at most 11, saved in their grouped form; and the LGU establishment form's
 * optional description.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Hotline;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use App\Support\ContactNumber;
use App\Support\TourismCatalog;
use Database\Seeders\CategorySeeder;

function contactPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

/**
 * A complete LGU "Add establishment" form for Mati.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function contactEstablishmentForm(array $arrOverrides = []): array
{
    test()->seed(CategorySeeder::class);

    return array_merge([
        'name' => 'Sunrise Bay Inn',
        'cat_id' => Category::query()->where('cat_name', 'Accommodation')->value('cat_id'),
        'type' => 'Resort',
        'barangay' => TourismCatalog::barangaysFor('City of Mati')[0],
        'owner_name' => 'Ana Cruz',
        'contact_office' => 'Front desk',
        'contact_phone' => '09985987121',
        'email' => 'inn@example.com',
        'opening_time' => '08:00',
        'closing_time' => '17:00',
    ], $arrOverrides);
}

function contactLgu(): User
{
    $objMati = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);

    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_subtitle' => 'City of Mati',
        'mun_id' => $objMati->mun_id,
    ]);
}

test('numbers are grouped by type and never padded or cut', function (string $strInput, string $strExpected) {
    expect(ContactNumber::normalize($strInput))->toBe($strExpected);
})->with([
    'mobile' => ['09985987121', '0998 598 7121'],
    'mobile typed with hyphens' => ['0998-598-7121', '0998 598 7121'],
    'mobile, partly typed' => ['09985', '0998 5'],
    'provincial landline' => ['0873883611', '(087) 388 3611'],
    'landline already formatted' => ['(087) 388 3611', '(087) 388 3611'],
    'Metro Manila landline' => ['0281234567', '(02) 8123 4567'],
    'local number' => ['3883611', '388 3611'],
    'emergency short code' => ['911', '911'],
]);

test('a hotline number is saved grouped, and more than 11 digits or letters are refused', function () {
    $objPto = contactPto();
    $arrHotline = ['hot_agency_name' => 'Mati Police', 'hot_agency_type' => 'Police'];

    $this->actingAs($objPto)->post(route('pto.hotlines.store'), $arrHotline + ['hot_contact_number' => '09985987121'])->assertSessionHasNoErrors();
    expect(Hotline::query()->sole()->hot_contact_number)->toBe('0998 598 7121');

    $this->actingAs($objPto)->post(route('pto.hotlines.store'), $arrHotline + ['hot_contact_number' => '0998 598 71212'])
        ->assertSessionHasErrors(['hot_contact_number' => 'The contact number can have at most 11 digits.']);
    $this->actingAs($objPto)->post(route('pto.hotlines.store'), $arrHotline + ['hot_contact_number' => 'call 117'])
        ->assertSessionHasErrors(['hot_contact_number' => 'The contact number may contain numbers only.']);
    $this->actingAs($objPto)->post(route('pto.hotlines.store'), $arrHotline + ['hot_contact_number' => ''])
        ->assertSessionHasErrors('hot_contact_number');

    expect(Hotline::query()->count())->toBe(1);
});

test('re-saving a hotline with the same digits keeps the saved number as it is', function () {
    $objPto = contactPto();
    $objHotline = Hotline::query()->create(['hot_agency_name' => 'Old Office', 'hot_agency_type' => 'Police', 'hot_contact_number' => '09431321231', 'hot_scope' => 'Province-wide']);
    $arrForm = ['hot_agency_name' => 'Old Office', 'hot_agency_type' => 'Police'];

    $this->actingAs($objPto)->put(route('pto.hotlines.update', $objHotline), $arrForm + ['hot_contact_number' => '0943 132 1231'])->assertSessionHasNoErrors();
    expect($objHotline->fresh()->hot_contact_number)->toBe('09431321231');

    $this->actingAs($objPto)->put(route('pto.hotlines.update', $objHotline), $arrForm + ['hot_contact_number' => '09431321232'])->assertSessionHasNoErrors();
    expect($objHotline->fresh()->hot_contact_number)->toBe('0943 132 1232');
});

test('the LGU establishment form saves the contact number grouped, refuses 12 digits, and does not need a description', function () {
    $objLgu = contactLgu();

    $this->actingAs($objLgu)->post(route('lgu.directory.establishments.store'), contactEstablishmentForm(['contact_phone' => '099859871212']))
        ->assertSessionHasErrors(['contact_phone' => 'The contact number can have at most 11 digits.']);

    // No description sent at all.
    $this->actingAs($objLgu)->post(route('lgu.directory.establishments.store'), contactEstablishmentForm())->assertSessionHasNoErrors();

    $objListing = Listing::query()->where('lst_name', 'Sunrise Bay Inn')->sole();
    expect($objListing->lst_contact_phone)->toBe('0998 598 7121')
        ->and($objListing->lst_description)->toBeNull();
});

test('contact number inputs carry the browser formatting hooks and the description is optional on the form', function () {
    $this->actingAs(contactPto())->get(route('pto.hotlines.index'))->assertOk()
        ->assertSee('name="hot_contact_number" type="text" required inputmode="numeric" autocomplete="tel" maxlength="16" data-contact-number', false);

    $this->actingAs(contactLgu())->get(route('lgu.directory.establishments.create'))->assertOk()
        ->assertSee('data-contact-number', false)
        ->assertSee('Description <span class="font-normal text-sand-500">(optional)</span>', false);
});
