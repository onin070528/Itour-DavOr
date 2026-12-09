<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the PTO-managed Explore "Know before you go" travel tips
 * (tbl_travel_tips): PTO-only management, the icon and link allowlists,
 * publish/unpublish, ordering, delete, and operation logging.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\TravelTip;
use App\Models\User;
use Illuminate\Support\Str;

function tipPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

/**
 * A tip saved directly.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function makeTip(string $strTitle, array $arrOverrides = []): TravelTip
{
    $objTip = new TravelTip([
        'tip_title' => $strTitle,
        'tip_icon' => $arrOverrides['tip_icon'] ?? 'ti-route',
        'tip_content' => $arrOverrides['tip_content'] ?? "Content of {$strTitle}.",
        'tip_link_route' => $arrOverrides['tip_link_route'] ?? null,
        'tip_sort_order' => $arrOverrides['tip_sort_order'] ?? 0,
    ]);
    $objTip->tip_is_published = $arrOverrides['tip_is_published'] ?? true;
    $objTip->save();

    return $objTip;
}

/**
 * A valid create/edit form payload.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function tipPayload(array $arrOverrides = []): array
{
    return array_merge([
        'tip_title' => 'Getting here',
        'tip_icon' => 'ti-route',
        'tip_content' => "Buses leave Davao City for Mati every hour.\nTravel time is about four hours.",
        'tip_link_route' => '',
        'tip_sort_order' => '1',
        'tip_is_published' => '0',
    ], $arrOverrides);
}

test('a PTO administrator can create, edit, publish, unpublish, and delete a tip, and each step is logged', function () {
    $objPto = tipPto();

    test()->actingAs($objPto)->get(route('pto.travelTips.index'))->assertOk()->assertSee('Travel Tips');
    test()->actingAs($objPto)->get(route('pto.travelTips.create'))->assertOk()->assertSee('Emergency Hotlines page');

    test()->actingAs($objPto)->post(route('pto.travelTips.store'), tipPayload())->assertRedirect(route('pto.travelTips.index'));
    $objTip = TravelTip::query()->sole();
    expect($objTip->tip_is_published)->toBeFalse()
        ->and($objTip->tip_created_by)->toBe($objPto->usr_id);

    test()->actingAs($objPto)->get(route('pto.travelTips.edit', $objTip))->assertOk()->assertSee('Getting here');
    test()->actingAs($objPto)->put(route('pto.travelTips.update', $objTip), tipPayload(['tip_title' => 'Emergency hotlines', 'tip_icon' => 'ti-phone-call', 'tip_link_route' => 'hotlines', 'tip_sort_order' => '4']))
        ->assertRedirect(route('pto.travelTips.index'));
    $objTip->refresh();
    expect($objTip->tip_title)->toBe('Emergency hotlines')
        ->and($objTip->tip_link_route)->toBe('hotlines')
        ->and($objTip->linkUrl())->toBe(route('hotlines'));

    test()->actingAs($objPto)->put(route('pto.travelTips.togglePublish', $objTip))->assertRedirect();
    expect($objTip->refresh()->tip_is_published)->toBeTrue();
    test()->actingAs($objPto)->put(route('pto.travelTips.togglePublish', $objTip))->assertRedirect();
    expect($objTip->refresh()->tip_is_published)->toBeFalse();

    test()->actingAs($objPto)->delete(route('pto.travelTips.destroy', $objTip))->assertRedirect(route('pto.travelTips.index'));
    expect(TravelTip::query()->count())->toBe(0);

    $arrActions = OperationLog::query()->where('opl_entity_type', 'travel_tip')->orderBy('opl_id')->pluck('opl_action')->all();
    expect($arrActions)->toBe(['create', 'update', 'update', 'update', 'delete']);
});

test('LGU and establishment users get 403 on every travel tip route, and guests are sent to log in', function () {
    $objTip = makeTip('Best time to visit');
    $objMunicipality = Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => strtoupper(Str::random(6))]);
    $arrUsers = [
        User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]),
        User::factory()->create(['usr_role' => UserRole::Establishment]),
    ];

    foreach ($arrUsers as $objUser) {
        test()->actingAs($objUser)->get(route('pto.travelTips.index'))->assertForbidden();
        test()->actingAs($objUser)->get(route('pto.travelTips.create'))->assertForbidden();
        test()->actingAs($objUser)->post(route('pto.travelTips.store'), tipPayload())->assertForbidden();
        test()->actingAs($objUser)->get(route('pto.travelTips.edit', $objTip))->assertForbidden();
        test()->actingAs($objUser)->put(route('pto.travelTips.update', $objTip), tipPayload())->assertForbidden();
        test()->actingAs($objUser)->put(route('pto.travelTips.togglePublish', $objTip))->assertForbidden();
        test()->actingAs($objUser)->delete(route('pto.travelTips.destroy', $objTip))->assertForbidden();
    }

    expect($objTip->refresh()->tip_title)->toBe('Best time to visit')
        ->and(TravelTip::query()->count())->toBe(1);

    auth()->logout();
    test()->get(route('pto.travelTips.index'))->assertRedirect(route('login'));
});

test('title, icon, and content are required, and the icon and link must come from the allowlists', function () {
    $objPto = tipPto();

    test()->actingAs($objPto)->post(route('pto.travelTips.store'), tipPayload(['tip_title' => '', 'tip_icon' => '', 'tip_content' => '']))
        ->assertSessionHasErrors(['tip_title', 'tip_icon', 'tip_content']);
    test()->actingAs($objPto)->post(route('pto.travelTips.store'), tipPayload(['tip_title' => str_repeat('a', 101)]))
        ->assertSessionHasErrors('tip_title');
    test()->actingAs($objPto)->post(route('pto.travelTips.store'), tipPayload(['tip_icon' => 'ti-x" onmouseover="alert(1)']))
        ->assertSessionHasErrors('tip_icon');
    test()->actingAs($objPto)->post(route('pto.travelTips.store'), tipPayload(['tip_link_route' => 'pto.users']))
        ->assertSessionHasErrors('tip_link_route');

    expect(TravelTip::query()->count())->toBe(0);
});

test('published tips come in sort order, and a stored icon or link outside the allowlists is never used', function () {
    makeTip('Third', ['tip_sort_order' => 3]);
    makeTip('First', ['tip_sort_order' => 1]);
    makeTip('Hidden draft', ['tip_sort_order' => 0, 'tip_is_published' => false]);
    $objOdd = makeTip('Second', ['tip_sort_order' => 2, 'tip_icon' => 'ti-not-allowed', 'tip_link_route' => 'pto.users']);

    expect(TravelTip::query()->publishedInOrder()->pluck('tip_title')->all())->toBe(['First', 'Second', 'Third'])
        ->and($objOdd->iconClass())->toBe('ti-info-circle')
        ->and($objOdd->linkUrl())->toBeNull();
});
