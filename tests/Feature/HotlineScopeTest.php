<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the hotline scope is picked from Province-wide or a
 * municipality and validated on the server, a scope saved earlier is kept
 * on edit, the 24/7 flag survives an edit, and the "Available 24/7" label.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Hotline;
use App\Models\Municipality;
use App\Models\User;

function hotlineScopePto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function hotlineScopeHotline(array $arrOverrides = []): Hotline
{
    return Hotline::query()->create(array_merge([
        'hot_agency_name' => 'Provincial Disaster Office',
        'hot_agency_type' => 'Disaster Office',
        'hot_contact_number' => '09985987121',
        'hot_scope' => 'Province-wide',
        'hot_is_24_7' => false,
        'hot_is_active' => true,
        'hot_sort_order' => 1,
    ], $arrOverrides));
}

/**
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function hotlineScopePayload(array $arrOverrides = []): array
{
    return array_merge([
        'hot_agency_name' => 'Baganga Police Station',
        'hot_agency_type' => 'Police',
        'hot_contact_number' => '09985987121',
    ], $arrOverrides);
}

test('the PTO form offers Province-wide and every municipality as a dropdown', function () {
    Municipality::query()->firstOrCreate(['mun_code' => 'BAG'], ['mun_name' => 'Baganga']);
    Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);

    test()->actingAs(hotlineScopePto())->get(route('pto.hotlines.index'))
        ->assertOk()
        ->assertSee('<select id="hotline-scope" name="hot_scope"', false)
        ->assertSee('<option value="Province-wide">Province-wide</option>', false)
        ->assertSee('<option value="Baganga">Baganga</option>', false)
        ->assertSee('<option value="City of Mati">City of Mati</option>', false)
        ->assertSee('Available 24/7')
        ->assertDontSee('Open 24/7');
});

test('a municipality scope is saved, and a scope outside the list is refused', function () {
    Municipality::query()->firstOrCreate(['mun_code' => 'BAG'], ['mun_name' => 'Baganga']);
    $pto = hotlineScopePto();

    test()->actingAs($pto)->post(route('pto.hotlines.store'), hotlineScopePayload(['hot_scope' => 'Baganga']))
        ->assertSessionHasNoErrors();
    expect(Hotline::query()->where('hot_agency_name', 'Baganga Police Station')->value('hot_scope'))->toBe('Baganga');

    test()->actingAs($pto)->post(route('pto.hotlines.store'), hotlineScopePayload(['hot_agency_name' => 'Fake', 'hot_scope' => 'Atlantis']))
        ->assertSessionHasErrors('hot_scope');
    expect(Hotline::query()->where('hot_agency_name', 'Fake')->exists())->toBeFalse();
});

test('an empty scope still means Province-wide', function () {
    test()->actingAs(hotlineScopePto())->post(route('pto.hotlines.store'), hotlineScopePayload(['hot_scope' => '']))
        ->assertSessionHasNoErrors();

    expect(Hotline::query()->value('hot_scope'))->toBe(Hotline::SCOPE_PROVINCE_WIDE);
});

test('a scope saved before the dropdown is kept on edit and offered in the list, but not given to another hotline', function () {
    $pto = hotlineScopePto();
    $legacy = hotlineScopeHotline(['hot_scope' => 'Mati and nearby barangays']);
    $other = hotlineScopeHotline(['hot_agency_name' => 'Other Office', 'hot_sort_order' => 2]);

    test()->actingAs($pto)->get(route('pto.hotlines.index'))
        ->assertOk()
        ->assertSee('<option value="Mati and nearby barangays">Mati and nearby barangays</option>', false);

    test()->actingAs($pto)->put(route('pto.hotlines.update', $legacy), hotlineScopePayload(['hot_agency_name' => 'Renamed Office', 'hot_scope' => 'Mati and nearby barangays']))
        ->assertSessionHasNoErrors();
    expect($legacy->refresh()->hot_scope)->toBe('Mati and nearby barangays');
    expect($legacy->hot_agency_name)->toBe('Renamed Office');

    test()->actingAs($pto)->put(route('pto.hotlines.update', $other), hotlineScopePayload(['hot_scope' => 'Mati and nearby barangays']))
        ->assertSessionHasErrors('hot_scope');
    expect($other->refresh()->hot_scope)->toBe('Province-wide');
});

test('the edit button carries the 24/7 flag so an edit does not clear it', function () {
    $hotline = hotlineScopeHotline(['hot_is_24_7' => true]);

    $strHtml = test()->actingAs(hotlineScopePto())->get(route('pto.hotlines.index'))->assertOk()->getContent();

    expect($strHtml)->toContain(e(json_encode([
        'hot_agency_name' => $hotline->hot_agency_name,
        'hot_agency_type' => $hotline->hot_agency_type,
        'hot_contact_number' => $hotline->hot_contact_number,
        'hot_scope' => $hotline->hot_scope,
        'hot_is_24_7' => true,
    ])));
});

test('the public page labels round-the-clock hotlines "Available 24/7"', function () {
    hotlineScopeHotline(['hot_is_24_7' => true]);

    test()->get(route('hotlines'))
        ->assertOk()
        ->assertSee('Available 24/7')
        ->assertDontSee('Open 24/7');
});
