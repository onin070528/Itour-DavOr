<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — a name typed by one user (for example a listing name
 * such as "<img src=x onerror=alert(1)>") reaches the dashboard toast only
 * as escaped text: the flashed message is HTML-escaped in the page, and the
 * toast script shows it as plain text (resources/js/toast.js; the browser
 * side is covered by tests/js/toast.test.js).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Str;

const STR_TOAST_ATTACK = '<img src=x onerror=alert(1)>';

test('a flashed toast with HTML is escaped in the PTO and LGU dashboards', function () {
    $objMunicipality = Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => strtoupper(Str::random(6))]);
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'usr_organization_subtitle' => 'City of Mati', 'mun_id' => $objMunicipality->mun_id]);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $strEscaped = e(STR_TOAST_ATTACK);
    $strMessage = STR_TOAST_ATTACK.' was sent to the Provincial Tourism Office for review.';

    foreach ([[$objPto, 'pto.dashboard'], [$objLgu, 'lgu.dashboard']] as [$objUser, $strRoute]) {
        $strPage = test()->actingAs($objUser)
            ->withSession(['toast' => $strMessage])
            ->get(route($strRoute))
            ->assertOk()
            ->getContent();

        expect($strPage)->toContain('data-flash-toast="'.$strEscaped.' was sent to the Provincial Tourism Office for review."')
            ->and($strPage)->not->toContain(STR_TOAST_ATTACK);
    } // end foreach dashboard
});

test('the dashboard toast script sets the message as text, never as HTML', function () {
    $strDashboardScript = file_get_contents(resource_path('js/dashboard.js'));
    $strToastScript = file_get_contents(resource_path('js/toast.js'));

    expect($strDashboardScript)->toContain('buildToastElement(document, message, tone)')
        ->and($strDashboardScript)->not->toContain('toast.innerHTML')
        ->and($strToastScript)->toContain('textContent')
        ->and($strToastScript)->not->toMatch('/\.innerHTML\s*=/');
});
