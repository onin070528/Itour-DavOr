<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the styled error pages (403, 404, 419, 422, 500): correct
 * status codes, a plain message without internal details, and safe links —
 * the dashboard only for a signed-in user with a session, the public home
 * page always, and nothing session-dependent when there is no session.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);

    // Test-only routes that fail on purpose, with "internal" text that
    // must never reach the page.
    Route::middleware('web')->group(function () {
        Route::get('/_error-test/403', fn () => abort(403, 'internal-403-detail'));
        Route::get('/_error-test/419', fn () => abort(419, 'internal-419-detail'));
        Route::get('/_error-test/422', fn () => abort(422, 'internal-422-detail'));
        Route::get('/_error-test/500', fn () => throw new RuntimeException('internal-500-detail at /var/www/secret.php'));
    });
    // No web middleware: no session at all, as for a very early failure.
    Route::get('/_error-test/500-no-session', fn () => throw new RuntimeException('internal-500-detail'));
});

function errorPageLgu(): User
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);

    return User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
}

test('each error page keeps its status code and shows a plain message without internal details', function (string $strCode, string $strTitle) {
    $objResponse = test()->get("/_error-test/{$strCode}");

    $objResponse->assertStatus((int) $strCode)
        ->assertSee($strTitle)
        ->assertSee("Error {$strCode}")
        ->assertSee(url('/'), false)
        ->assertDontSee('internal-')
        ->assertDontSee('secret.php');
})->with([
    '403' => ['403', 'Access denied'],
    '419' => ['419', 'Page expired'],
    '422' => ['422', 'Request could not be processed'],
    '500' => ['500', 'Something went wrong'],
]);

test('an unknown address shows the 404 page with only the public home link', function () {
    test()->actingAs(errorPageLgu())->get('/no-such-page-here')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee(url('/'), false)
        ->assertDontSee('Go to my dashboard')
        ->assertDontSee('Sign in');
});

test('a signed-in user gets a link to their own dashboard on the 403, 419 and 500 pages', function (string $strCode) {
    test()->actingAs(errorPageLgu())->get("/_error-test/{$strCode}")
        ->assertStatus((int) $strCode)
        ->assertSee('Go to my dashboard')
        ->assertSee(route('lgu.dashboard'), false);
})->with(['403', '419', '500']);

test('the 419 page offers Sign in to a visitor who is signed out', function () {
    test()->get('/_error-test/419')
        ->assertStatus(419)
        ->assertSee('Sign in')
        ->assertDontSee('Go to my dashboard');
});

test('a failure before any session exists still renders the 500 page with the home link', function () {
    test()->get('/_error-test/500-no-session')
        ->assertStatus(500)
        ->assertSee('Something went wrong')
        ->assertSee(url('/'), false)
        ->assertDontSee('Go to my dashboard')
        ->assertDontSee('internal-500-detail');
});

test('the existing upload-too-large page is unchanged', function () {
    expect(view()->exists('errors.413'))->toBeTrue()
        ->and(file_get_contents(resource_path('views/errors/413.blade.php')))->toContain("@extends('errors::minimal')");
});
