<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — establishment names with special characters are stored
 * as plain text and escaped exactly once when rendered (no "&#039;").
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Str;

/*
 * A component prop written as title="{{ $name }}" is escaped once where it
 * is passed and again where the component echoes {{ $title }}, so
 * "Pilot's View Resort" showed as "Pilot&#039;s View Resort". Props now use
 * bound attributes (:title="$name"), which the component escapes once.
 */

/**
 * Fails when the HTML holds an entity that was escaped a second time.
 */
function assertNotDoubleEscaped(string $strHtml): void
{
    foreach (['&amp;#039;', '&amp;#39;', '&amp;amp;', '&amp;quot;', '&amp;lt;', '&amp;gt;'] as $strDoubleEntity) {
        expect(str_contains($strHtml, $strDoubleEntity))->toBeFalse("Found double-escaped entity {$strDoubleEntity}");
    }
}

function encodingMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
}

function encodingLgu(Municipality $objMunicipality): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objMunicipality->mun_name} LGU",
        'usr_organization_subtitle' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);
}

dataset('special establishment names', [
    'apostrophe' => "Pilot's View Resort",
    'ampersand' => 'Dahican Surf Guides & Tours',
    'quotation marks' => 'The "Blue" Lagoon Inn',
    'accented characters' => 'Café Niño Beach Résort',
    'ordinary name' => 'Botanika Nature Resort',
]);

test('the establishment dashboard heading shows the name exactly once-escaped', function (string $strName) {
    $objUser = actingAsEstablishment($strName);

    $objResponse = test()->actingAs($objUser)->get(route('establishment.dashboard'));

    $objResponse->assertOk();
    $objResponse->assertSee('<h1 class="text-2xl sm:text-3xl">'.e($strName).'</h1>', false);
    assertNotDoubleEscaped($objResponse->getContent());
})->with('special establishment names');

test('establishment pages show the name without double escaping', function (string $strRouteName) {
    $strName = "Pilot's View Resort & \"Café\"";
    $objUser = actingAsEstablishment($strName);

    $objResponse = test()->actingAs($objUser)->get(route($strRouteName));

    $objResponse->assertOk();
    $objResponse->assertSee($strName);
    assertNotDoubleEscaped($objResponse->getContent());
})->with([
    'establishment.dashboard',
    'establishment.profile',
    'establishment.qr',
    'establishment.feedback.index',
    'establishment.feedback.analytics',
    'establishment.arrivals.monthly',
]);

test('user-supplied HTML in a name is still escaped, never rendered as markup', function () {
    $strName = '<script>alert(1)</script> Inn';
    $objUser = actingAsEstablishment($strName);

    $objResponse = test()->actingAs($objUser)->get(route('establishment.dashboard'));

    $objResponse->assertOk();
    $objResponse->assertDontSee('<script>alert(1)</script>', false);
    $objResponse->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Inn', false);
    assertNotDoubleEscaped($objResponse->getContent());
});

test('the LGU establishment details page shows special characters in its header once-escaped', function () {
    test()->seed(CategorySeeder::class);
    $objMati = encodingMunicipality();
    $objCategory = Category::query()->where('cat_name', 'Accommodation')->firstOrFail();
    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug('pilots-view-resort-'.Str::random(6)),
        'lst_name' => "Pilot's View Resort",
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Bed & Breakfast',
        'lst_municipality' => $objMati->mun_name,
        'mun_id' => $objMati->mun_id,
        'lst_barangay' => "Sta. Niña's Cove",
        'lst_status' => 'DRAFT',
    ]);

    $objResponse = test()->actingAs(encodingLgu($objMati))->get(route('lgu.directory.establishments.show', $objListing));

    $objResponse->assertOk();
    $objResponse->assertSee("Pilot's View Resort");
    $objResponse->assertSee("Bed & Breakfast · Sta. Niña's Cove, City of Mati");
    assertNotDoubleEscaped($objResponse->getContent());
});

test('registering and editing an establishment stores names as plain text, never HTML entities', function () {
    test()->seed(CategorySeeder::class);
    $objMati = encodingMunicipality();
    $objLgu = encodingLgu($objMati);
    $objCategory = Category::query()->where('cat_name', 'Accommodation')->firstOrFail();
    $arrForm = [
        'name' => "Pilot's View Resort",
        'cat_id' => $objCategory->cat_id,
        'type' => 'Hotel',
        'barangay' => 'Brgy. Dahican',
        'email' => 'pilots-view@example.test',
        'owner_name' => 'Juan Dela Cruz',
        'contact_office' => 'Front Desk',
        'contact_phone' => '09171234567',
        'opening_time' => '08:00',
        'closing_time' => '17:00',
    ];

    test()->actingAs($objLgu)->post(route('lgu.directory.establishments.store'), $arrForm)
        ->assertSessionHasNoErrors();

    $objListing = Listing::query()->where('lst_name', "Pilot's View Resort")->sole();
    expect($objListing->getRawOriginal('lst_name'))->toBe("Pilot's View Resort");

    test()->actingAs($objLgu)->put(route('lgu.directory.establishments.update', $objListing), array_merge($arrForm, [
        'name' => 'D&D "Café" Resort',
    ]))->assertSessionHasNoErrors();

    expect($objListing->fresh()->getRawOriginal('lst_name'))->toBe('D&D "Café" Resort');

    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.show', $objListing))
        ->assertOk()
        ->assertSee('D&D "Café" Resort');
});
