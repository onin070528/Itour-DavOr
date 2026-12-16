<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The PTO sidebar carries the photo badge on Tourism Directory and has
 * no Photos entry, while the photo pages stay reachable. The LGU sidebar follows the same rule.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use App\Support\DashboardNavigation;
use Illuminate\Support\Str;

/**
 * @return array<string, array<string, mixed>> Sidebar items keyed by nav key.
 */
function photoNavItems(User $objUser, string $strActive, int $intCount): array
{
    return collect(DashboardNavigation::sections($objUser, $strActive, ['directory' => $intCount]))
        ->flatten(1)
        ->flatMap(fn (array $arrItem) => [$arrItem, ...($arrItem['children'] ?? [])])
        ->keyBy('key')
        ->all();
}

test('the PTO sidebar shows the photo badge on Tourism Directory and has no Photos entry', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $arrItems = photoNavItems($objPto, 'directory', 3);

    expect($arrItems)->not->toHaveKey('images.index')
        ->and($arrItems['directory']['badge'])->toBe(3)
        ->and($arrItems['directory']['active'])->toBeTrue()
        ->and(photoNavItems($objPto, 'dashboard', 0)['directory']['badge'])->toBeNull();
    // Inside the closed Explore menu, the menu itself carries the count.
    expect(photoNavItems($objPto, 'dashboard', 3)['tourismGuide']['badge'])->toBe(3);
});

test('Manage Photos highlights Tourism Directory, and the fallback photo pages still open', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objListing = Listing::query()->create([
        'lst_slug' => 'nav-'.Str::random(8),
        'lst_name' => 'Navigation Inn',
        'lst_category' => 'accommodation',
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);

    test()->actingAs($objPto)->get(route('pto.images.manage', $objListing))->assertOk()
        ->assertViewHas('navSections', fn (array $arrSections) => collect($arrSections)->flatten(1)->flatMap(fn (array $arrItem) => [$arrItem, ...($arrItem['children'] ?? [])])->firstWhere('key', 'directory')['active']);
    test()->actingAs($objPto)->get(route('pto.images.index'))->assertOk();
    test()->actingAs($objPto)->get(route('pto.images.index', ['tab' => 'approval']))->assertOk();
});

test('the LGU sidebar has no Photos entry and carries the badge on Tourism Directory', function () {
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu]);
    $arrItems = photoNavItems($objLgu, 'directory.establishments', 2);

    expect($arrItems)->not->toHaveKey('images.index')
        ->and($arrItems['directory']['badge'])->toBe(2)
        ->and($arrItems['directory']['active'])->toBeTrue();
});
