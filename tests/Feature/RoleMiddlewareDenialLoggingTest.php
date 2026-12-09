<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — a refused role check (the role: middleware) keeps its 403
 * response and is recorded in tbl_security_logs through
 * SecurityLogger::accessDenied(), without request data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * An LGU user bound to a fresh municipality.
 */
function roleDenialLguUser(): User
{
    $objMunicipality = Municipality::query()->create(['mun_name' => 'Role Check Town', 'mun_code' => strtoupper(Str::random(6))]);

    return User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
}

/**
 * The access_denied rows written for one user.
 */
function roleDenialRows(User $objUser): Collection
{
    return SecurityLog::query()->where('usr_id', $objUser->usr_id)->where('sec_event_type', 'access_denied')->get();
}

test('an LGU user opening /pto/travel-tips gets 403 and a security log row', function () {
    if (! Route::has('pto.travelTips.index')) {
        $this->markTestSkipped('Travel Tips is not on this branch.');
    }

    $objLgu = roleDenialLguUser();

    $this->actingAs($objLgu)->get('/pto/travel-tips')->assertForbidden();

    $colRows = roleDenialRows($objLgu);

    expect($colRows)->toHaveCount(1);

    $objRow = $colRows->first();

    expect($objRow->mun_id)->toBe($objLgu->mun_id)
        ->and($objRow->sec_ip_address)->not->toBeNull()
        ->and($objRow->sec_details)->toMatchArray([
            'ability' => 'role_required',
            'user_role' => 'lgu',
            'required_roles' => ['pto_administrator'],
            'route' => 'pto.travelTips.index',
        ]);
});

test('a refused role check on a PTO page keeps the 403 and logs the route, role, and IP', function () {
    $objLgu = roleDenialLguUser();

    $this->actingAs($objLgu)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->get(route('pto.dashboard'))
        ->assertForbidden();

    $objRow = roleDenialRows($objLgu)->sole();

    expect($objRow->sec_ip_address)->toBe('203.0.113.7')
        ->and($objRow->sec_details)->toMatchArray([
            'ability' => 'role_required',
            'user_role' => 'lgu',
            'required_roles' => ['pto_administrator'],
            'route' => 'pto.dashboard',
        ]);
});

test('the log never holds request data such as query strings or form fields', function () {
    $objLgu = roleDenialLguUser();

    $this->actingAs($objLgu)->get(route('pto.dashboard').'?secret=hunter2&lat=6.95')->assertForbidden();

    $strDetails = json_encode(roleDenialRows($objLgu)->sole()->sec_details);

    expect($strDetails)->not->toContain('hunter2')
        ->and($strDetails)->not->toContain('6.95')
        ->and($strDetails)->not->toContain('secret');
});

test('an allowed role is not logged', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $this->actingAs($objPto)->get(route('pto.dashboard'))->assertOk();

    expect(roleDenialRows($objPto))->toHaveCount(0);
});

test('a guest is redirected to login and not logged by the role check', function () {
    $this->get(route('pto.dashboard'))->assertRedirect();

    expect(SecurityLog::query()->where('sec_event_type', 'access_denied')->count())->toBe(0);
});
