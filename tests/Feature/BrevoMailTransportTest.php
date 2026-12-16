<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — sending email over Brevo's HTTPS API (MAIL_MAILER=brevo).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Mail\BrevoApiTransport;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config([
        'mail.default' => 'brevo',
        'services.brevo.key' => 'test-brevo-key',
        'mail.from.address' => 'sender@example.com',
        'mail.from.name' => 'iTOUR',
    ]);
});

test('an email is posted to the Brevo API with the key, sender, recipient and content', function () {
    Http::fake([BrevoApiTransport::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);

    Mail::raw('Hello from iTOUR', function ($objMessage) {
        $objMessage->to('tourist@example.com', 'Juan')->subject('Test subject');
    });

    Http::assertSent(function (Request $objRequest) {
        return $objRequest->url() === BrevoApiTransport::ENDPOINT
            && $objRequest->header('api-key')[0] === 'test-brevo-key'
            && $objRequest['sender'] === ['email' => 'sender@example.com', 'name' => 'iTOUR']
            && $objRequest['to'] === [['email' => 'tourist@example.com', 'name' => 'Juan']]
            && $objRequest['subject'] === 'Test subject'
            && $objRequest['textContent'] === 'Hello from iTOUR';
    });
});

test('forgot password sends the reset link through Brevo', function () {
    Http::fake([BrevoApiTransport::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->usr_email])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    Http::assertSent(function (Request $objRequest) use ($user) {
        return $objRequest['to'][0]['email'] === $user->usr_email
            && str_contains($objRequest['htmlContent'], '/reset-password/');
    });
});

test('a Brevo rejection shows the friendly error instead of a server error', function () {
    Http::fake([BrevoApiTransport::ENDPOINT => Http::response(['code' => 'unauthorized', 'message' => 'Key not found'], 401)]);
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->usr_email])
        ->assertSessionHasErrors(['email' => 'We couldn\'t send the reset email right now. Please try again later or contact your administrator.']);
});

test('a missing Brevo key fails clearly without calling the API', function () {
    config(['services.brevo.key' => null]);
    Http::fake();
    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->usr_email])
        ->assertSessionHasErrors('email');

    Http::assertNothingSent();
});
