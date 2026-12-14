<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — public Terms and Conditions page and the links to it.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */
test('the terms and conditions page loads and links to the privacy notice', function () {
    test()->get(route('terms'))
        ->assertOk()
        ->assertSee('Terms and Conditions')
        ->assertSee('About these terms')
        ->assertSee('QR check-in')
        ->assertSee('Feedback and reviews')
        ->assertSee('Staff and establishment accounts')
        ->assertSee('Limitation of liability')
        ->assertSee(route('privacy'), false);
});

test('the public footer and the login page link to the terms page', function (string $strPath) {
    test()->get($strPath)
        ->assertOk()
        ->assertSee(route('terms'), false);
})->with(['/', '/privacy', '/login']);
