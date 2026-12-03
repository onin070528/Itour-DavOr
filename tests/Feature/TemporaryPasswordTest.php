<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verifies the temporary password format and the guarded welcome email resend.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Mail\WelcomeAccountCreated;
use App\Models\Municipality;
use App\Models\User;
use App\Support\PassphraseGenerator;
use Illuminate\Support\Facades\Mail;

const STR_TEMPORARY_PASSWORD = 'Tx7mQp2RkW9zLd';

function temporaryPasswordMunicipality(string $strName, string $strCode): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function temporaryPasswordAccount(Municipality $objMunicipality, bool $blnMustChange = true): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'mun_id' => $objMunicipality->mun_id,
        'usr_password' => STR_TEMPORARY_PASSWORD,
        'usr_must_change_password' => $blnMustChange,
    ]);
}

function temporaryPasswordActor(string $strRole, Municipality $objMunicipality): User
{
    return $strRole === 'pto'
        ? User::factory()->create(['usr_role' => UserRole::PtoAdministrator])
        : User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
}

test('temporary passwords are 14 characters with upper, lower and numbers, and symbols stay optional', function () {
    $arrPasswords = array_map(fn () => PassphraseGenerator::generate(), range(1, 500));

    foreach ($arrPasswords as $strPassword) {
        expect($strPassword)->toHaveLength(14)
            ->toMatch('/[A-Z]/')
            ->toMatch('/[a-z]/')
            ->toMatch('/[0-9]/')
            ->toMatch('/^[A-HJ-NP-Za-km-z2-9!@#$%*?]+$/');
    }

    expect(array_unique($arrPasswords))->toHaveCount(500);
    expect(preg_grep('/[!@#$%*?]/', $arrPasswords))->not->toBeEmpty();
    expect(preg_grep('/^[A-Za-z0-9]+$/', $arrPasswords))->not->toBeEmpty();
    // No fixed position: the first character is not always from one group.
    expect(count(array_unique(array_map(fn (string $strPassword) => $strPassword[0], $arrPasswords))))->toBeGreaterThan(20);
});

test('the welcome email shows symbols in a temporary password unescaped', function () {
    $objUser = temporaryPasswordAccount(temporaryPasswordMunicipality('Cateel', 'CAT'));

    (new WelcomeAccountCreated($objUser, 'Ab2!@#$%*?cdEf'))->assertSeeInText('Ab2!@#$%*?cdEf');
});

test('the welcome email is resent only with the matching temporary password', function (string $strRole) {
    Mail::fake();
    $objMunicipality = temporaryPasswordMunicipality('Cateel', 'CAT');
    $objAccount = temporaryPasswordAccount($objMunicipality);
    $objActor = temporaryPasswordActor($strRole, $objMunicipality);

    $this->actingAs($objActor)
        ->postJson(route("{$strRole}.users.resendWelcomeEmail"), ['user_id' => $objAccount->usr_id, 'passphrase' => 'Wrong-Text-123'])
        ->assertStatus(422)
        ->assertJson(['sent' => false]);

    Mail::assertNothingSent();

    $this->actingAs($objActor)
        ->postJson(route("{$strRole}.users.resendWelcomeEmail"), ['user_id' => $objAccount->usr_id, 'passphrase' => STR_TEMPORARY_PASSWORD])
        ->assertOk()
        ->assertJson(['sent' => true]);

    Mail::assertSent(WelcomeAccountCreated::class, 1);
})->with(['pto', 'lgu']);

test('the welcome email cannot be resent after the temporary password was changed', function (string $strRole) {
    Mail::fake();
    $objMunicipality = temporaryPasswordMunicipality('Cateel', 'CAT');
    $objAccount = temporaryPasswordAccount($objMunicipality, false);

    $this->actingAs(temporaryPasswordActor($strRole, $objMunicipality))
        ->postJson(route("{$strRole}.users.resendWelcomeEmail"), ['user_id' => $objAccount->usr_id, 'passphrase' => STR_TEMPORARY_PASSWORD])
        ->assertStatus(422);

    Mail::assertNothingSent();
})->with(['pto', 'lgu']);

test('an LGU cannot resend for another municipality even with the correct password', function () {
    Mail::fake();
    $objAccount = temporaryPasswordAccount(temporaryPasswordMunicipality('Baganga', 'BAG'));
    $objLgu = temporaryPasswordActor('lgu', temporaryPasswordMunicipality('Cateel', 'CAT'));

    $this->actingAs($objLgu)
        ->postJson(route('lgu.users.resendWelcomeEmail'), ['user_id' => $objAccount->usr_id, 'passphrase' => STR_TEMPORARY_PASSWORD])
        ->assertForbidden();

    Mail::assertNothingSent();
});

test('resending the welcome email is rate limited per signed-in user', function (string $strRole) {
    Mail::fake();
    $objMunicipality = temporaryPasswordMunicipality('Cateel', 'CAT');
    $objAccount = temporaryPasswordAccount($objMunicipality);
    $objActor = temporaryPasswordActor($strRole, $objMunicipality);
    $arrPayload = ['user_id' => $objAccount->usr_id, 'passphrase' => STR_TEMPORARY_PASSWORD];

    foreach (range(1, 5) as $intAttempt) {
        $this->actingAs($objActor)->postJson(route("{$strRole}.users.resendWelcomeEmail"), $arrPayload)->assertOk();
    }

    $this->actingAs($objActor)->postJson(route("{$strRole}.users.resendWelcomeEmail"), $arrPayload)->assertTooManyRequests();

    Mail::assertSent(WelcomeAccountCreated::class, 5);
})->with(['pto', 'lgu']);
