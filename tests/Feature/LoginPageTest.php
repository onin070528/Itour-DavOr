<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — sign-in page layout: always-visible Turnstile widget,
 * field order, photo of the day and the server error message.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\User;

test('the login page renders an always-visible managed Turnstile widget and no Security Check box', function () {
    config(['services.turnstile.site_key' => 'site-key-login']);

    $strHtml = $this->get('/login')->assertOk()->getContent();

    expect($strHtml)
        ->toContain('data-sitekey="site-key-login"')
        ->toContain('data-appearance="always"')
        ->not->toContain('interaction-only')
        ->toContain('data-theme="light"')
        ->toContain('data-size="flexible"')
        ->toContain('challenges.cloudflare.com/turnstile/v0/api.js')
        ->toContain('data-expired-callback="itourLoginTurnstileExpired"')
        ->toContain('data-error-callback="itourLoginTurnstileFailed"')
        ->toMatch('#<p id="turnstile-error"[^>]*role="alert" hidden>#')
        ->toContain("We couldn't verify your connection. Refresh the page and try again.")
        ->not->toContain('Security Check')
        ->not->toContain('TURNSTILE_SECRET');
});

test('the login form keeps keyboard order email, password, show/hide, forgot password, keep signed in, Turnstile, sign in', function () {
    $strHtml = $this->get('/login')->assertOk()->getContent();

    $arrPositions = [
        strpos($strHtml, 'id="email"'),
        strpos($strHtml, 'id="password"'),
        strpos($strHtml, 'data-password-toggle'),
        strpos($strHtml, 'Forgot password?'),
        strpos($strHtml, 'name="remember"'),
        strpos($strHtml, 'class="cf-turnstile'),
        strpos($strHtml, 'id="turnstile-error"'),
        strpos($strHtml, 'id="login-submit"'),
    ];

    expect($arrPositions)->not->toContain(false)
        ->and($arrPositions)->toBe(collect($arrPositions)->sort()->values()->all())
        ->and($strHtml)->toContain('aria-label="Show password"')
        ->toContain('Welcome back')
        ->toContain('Data Privacy Notice')
        ->toContain(route('privacy'))
        ->not->toContain('Request access');
});

test('the login page shows a destination photo of the day', function () {
    $strHtml = $this->get('/login')->assertOk()->getContent();

    expect($strHtml)
        ->toContain('Photo of the day')
        ->toMatch('#/storage/itour-images/[a-z0-9-]+-1920\.webp#');
});

test('a failed sign-in shows one generic message in the alert', function () {
    $objUser = User::factory()->create();

    $this->from('/login')
        ->post('/login', ['email' => $objUser->usr_email, 'password' => 'wrong-password'])
        ->assertRedirect('/login');

    $strHtml = $this->get('/login')->getContent();

    expect($strHtml)->toMatch('#id="login-error"[^>]*role="alert"\s*>#')
        ->and($strHtml)->toContain(e(__('These credentials do not match our records.')));
});
