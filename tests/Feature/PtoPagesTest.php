<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — pto pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\User;

test('every PTO page renders for an authenticated PTO administrator', function (string $routeName) {
    $user = User::factory()->create([
        'usr_role' => UserRole::PtoAdministrator,
        'usr_organization_name' => 'Provincial Tourism Office',
        'usr_organization_subtitle' => 'Province of Davao Oriental',
    ]);

    $this->actingAs($user)->get(route($routeName))->assertOk();
})->with([
    'pto.dashboard',
    'pto.municipalReports.index',
    'pto.monthlyReports.index',
    'pto.directory.index',
    'pto.hotlines.index',
    'pto.announcements.index',
    'pto.feedback.index',
    'pto.feedback.analytics',
    'pto.images.index',
    'pto.users',
    'pto.settings',
]);

test('the Provincial Reports page hides the redundant role/page breadcrumb', function () {
    $user = User::factory()->create([
        'usr_role' => UserRole::PtoAdministrator,
        'usr_organization_name' => 'Provincial Tourism Office',
        'usr_organization_subtitle' => 'Province of Davao Oriental',
    ]);

    $this->actingAs($user)->get(route('pto.monthlyReports.index'))
        ->assertOk()
        ->assertDontSee('PTO Administrator <span class="mx-1 text-sand-300">/</span>', false);
});

test('other PTO pages still show the role/page breadcrumb', function (string $routeName) {
    $user = User::factory()->create([
        'usr_role' => UserRole::PtoAdministrator,
        'usr_organization_name' => 'Provincial Tourism Office',
        'usr_organization_subtitle' => 'Province of Davao Oriental',
    ]);

    $this->actingAs($user)->get(route($routeName))
        ->assertOk()
        ->assertSee('PTO Administrator <span class="mx-1 text-sand-300">/</span>', false);
})->with([
    'pto.directory.index',
]);

// The dashboard names its section itself (pto/dashboard.blade.php, 4afb20e)
// instead of the default role label.
test('the PTO dashboard shows its own "Provincial Tourism Admin / Dashboard" breadcrumb', function () {
    $user = User::factory()->create([
        'usr_role' => UserRole::PtoAdministrator,
        'usr_organization_name' => 'Provincial Tourism Office',
        'usr_organization_subtitle' => 'Province of Davao Oriental',
    ]);

    $this->actingAs($user)->get(route('pto.dashboard'))
        ->assertOk()
        ->assertSee('Provincial Tourism Admin <span class="mx-1 text-sand-300">/</span> <span class="font-semibold text-sand-900">Dashboard</span>', false);
});

test('the old Photo Approvals URL redirects to the Photos page\'s approval tab', function () {
    $user = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $this->actingAs($user)->get(route('pto.images.queue'))
        ->assertRedirect(route('pto.images.index', ['tab' => 'approval']));
});

test('a non-PTO user gets a 403 on every PTO page', function (string $routeName) {
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu]);

    $this->actingAs($lgu)->get(route($routeName))->assertForbidden();
})->with([
    'pto.dashboard',
    'pto.municipalReports.index',
    'pto.monthlyReports.index',
    'pto.directory.index',
    'pto.hotlines.index',
    'pto.announcements.index',
    'pto.feedback.index',
    'pto.images.index',
    'pto.images.queue',
    'pto.users',
    'pto.settings',
]);

test('PTO Settings is in the account menu, not in the sidebar', function () {
    $user = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $strHtml = $this->actingAs($user)->get(route('pto.dashboard'))->assertOk()->getContent();
    $strSidebar = substr($strHtml, strpos($strHtml, '<aside'), strpos($strHtml, '</aside>') - strpos($strHtml, '<aside'));
    $intMenu = strpos($strHtml, 'data-tour="profile-menu"');
    $strMenu = substr($strHtml, $intMenu, strpos($strHtml, route('logout'), $intMenu) - $intMenu);

    expect($strSidebar)->toContain('Audit Logs')->not->toContain('ti-settings')
        ->and($strMenu)->toContain('href="'.route('pto.settings').'"')->toContain('Settings');
});
