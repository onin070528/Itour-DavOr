<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — a hotline keeps hot_contact_number as its primary number
 * and may have up to Hotline::MAX_EXTRA_NUMBERS extra numbers
 * (tbl_hotline_numbers) with optional labels: validation, duplicates,
 * editing, operation logging, and the PTO and public pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Hotline;
use App\Models\HotlineNumber;
use App\Models\OperationLog;
use App\Models\User;

function hotlineNumbersPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function hotlineNumbersHotline(array $arrOverrides = []): Hotline
{
    return Hotline::query()->create(array_merge([
        'hot_agency_name' => 'Provincial Disaster Office',
        'hot_agency_type' => 'Disaster Office',
        'hot_contact_number' => '0998 598 7121',
        'hot_scope' => 'Province-wide',
        'hot_is_24_7' => true,
        'hot_is_active' => true,
        'hot_sort_order' => 1,
    ], $arrOverrides));
}

/**
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function hotlineNumbersPayload(array $arrOverrides = []): array
{
    return array_merge([
        'hot_agency_name' => 'Mati City Police Station',
        'hot_agency_type' => 'Police',
        'hot_contact_number' => '09985987121',
        'hot_scope' => 'Province-wide',
    ], $arrOverrides);
}

test('a hotline is created with extra numbers in order, its primary number unchanged, and the log lists them', function () {
    $objPto = hotlineNumbersPto();

    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload([
        'numbers' => [
            ['label' => 'Smart', 'number' => '09191234567'],
            ['label' => '', 'number' => '(087) 388 1234'],
            ['label' => '', 'number' => ''],
        ],
    ]))->assertSessionHasNoErrors();

    $objHotline = Hotline::query()->sole();
    expect($objHotline->hot_contact_number)->toBe('0998 598 7121');
    expect($objHotline->extraNumberList())->toBe([
        ['label' => 'Smart', 'number' => '0919 123 4567'],
        ['label' => null, 'number' => '(087) 388 1234'],
    ]);

    $objLog = OperationLog::query()->where('opl_entity_type', 'hotline')->where('opl_action', 'create')->sole();
    expect($objLog->opl_new_values['extra_numbers'])->toHaveCount(2);
});

test('an existing hotline without extra numbers keeps working and is saved unchanged', function () {
    $objPto = hotlineNumbersPto();
    $objHotline = hotlineNumbersHotline();

    test()->actingAs($objPto)->put(route('pto.hotlines.update', $objHotline), hotlineNumbersPayload([
        'hot_agency_name' => $objHotline->hot_agency_name,
        'hot_agency_type' => $objHotline->hot_agency_type,
        'hot_contact_number' => $objHotline->hot_contact_number,
        'hot_is_24_7' => '1',
    ]))->assertSessionHasNoErrors();

    expect($objHotline->refresh()->hot_contact_number)->toBe('0998 598 7121');
    expect($objHotline->extraNumbers)->toHaveCount(0);
    test()->get(route('hotlines'))->assertOk()->assertSee('0998 598 7121');
});

test('a number that repeats the primary or another extra number is refused, compared by digits', function () {
    $objPto = hotlineNumbersPto();

    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload([
        'numbers' => [['label' => 'Same', 'number' => '0998-598-7121']],
    ]))->assertSessionHasErrors('numbers.0.number');

    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload([
        'numbers' => [
            ['label' => 'Smart', 'number' => '09191234567'],
            ['label' => 'Smart again', 'number' => '0919 123 4567'],
        ],
    ]))->assertSessionHasErrors('numbers.1.number');

    expect(Hotline::query()->count())->toBe(0);
    expect(HotlineNumber::query()->count())->toBe(0);
});

test('extra numbers are validated: format, missing number, label length, and the limit', function () {
    $objPto = hotlineNumbersPto();
    $arrTooMany = array_map(fn (int $intIndex) => ['label' => null, 'number' => '0917000000'.$intIndex], range(0, Hotline::MAX_EXTRA_NUMBERS));

    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload(['numbers' => [['label' => '', 'number' => 'call me']]]))
        ->assertSessionHasErrors('numbers.0.number');
    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload(['numbers' => [['label' => 'Smart', 'number' => '']]]))
        ->assertSessionHasErrors('numbers.0.number');
    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload(['numbers' => [['label' => str_repeat('x', 61), 'number' => '09191234567']]]))
        ->assertSessionHasErrors('numbers.0.label');
    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload(['numbers' => $arrTooMany]))
        ->assertSessionHasErrors('numbers');
    test()->actingAs($objPto)->post(route('pto.hotlines.store'), hotlineNumbersPayload(['numbers' => 'not-a-list']))
        ->assertSessionHasErrors('numbers');

    expect(Hotline::query()->count())->toBe(0);
});

test('editing replaces, reorders, and removes extra numbers, and logs the before and after lists', function () {
    $objPto = hotlineNumbersPto();
    $objHotline = hotlineNumbersHotline();
    $objHotline->extraNumbers()->create(['hln_label' => 'Globe', 'hln_contact_number' => '0917 111 2222', 'hln_sort_order' => 1]);
    $objHotline->extraNumbers()->create(['hln_label' => 'Landline', 'hln_contact_number' => '(087) 388 1234', 'hln_sort_order' => 2]);

    test()->actingAs($objPto)->put(route('pto.hotlines.update', $objHotline), hotlineNumbersPayload([
        'hot_contact_number' => $objHotline->hot_contact_number,
        'numbers' => [['label' => 'Landline', 'number' => '(087) 388 1234']],
    ]))->assertSessionHasNoErrors();

    expect($objHotline->refresh()->extraNumberList())->toBe([['label' => 'Landline', 'number' => '(087) 388 1234']]);

    $objLog = OperationLog::query()->where('opl_entity_type', 'hotline')->where('opl_action', 'update')->latest('opl_id')->first();
    expect($objLog->opl_old_values['extra_numbers'])->toHaveCount(2);
    expect($objLog->opl_new_values['extra_numbers'])->toHaveCount(1);

    test()->actingAs($objPto)->put(route('pto.hotlines.update', $objHotline), hotlineNumbersPayload([
        'hot_contact_number' => $objHotline->hot_contact_number,
    ]))->assertSessionHasNoErrors();
    expect($objHotline->refresh()->extraNumbers)->toHaveCount(0);
});

test('saving an unchanged list keeps the same number rows', function () {
    $objPto = hotlineNumbersPto();
    $objHotline = hotlineNumbersHotline();
    $objNumber = $objHotline->extraNumbers()->create(['hln_label' => 'Globe', 'hln_contact_number' => '0917 111 2222', 'hln_sort_order' => 1]);

    test()->actingAs($objPto)->put(route('pto.hotlines.update', $objHotline), hotlineNumbersPayload([
        'hot_agency_name' => 'Renamed Office',
        'hot_contact_number' => $objHotline->hot_contact_number,
        'numbers' => [['label' => 'Globe', 'number' => '09171112222']],
    ]))->assertSessionHasNoErrors();

    expect(HotlineNumber::query()->sole()->hln_id)->toBe($objNumber->hln_id);
    $objLog = OperationLog::query()->where('opl_entity_type', 'hotline')->where('opl_action', 'update')->latest('opl_id')->first();
    expect($objLog->opl_new_values)->not->toHaveKey('extra_numbers');
});

test('the PTO page lists extra numbers and the edit button carries them; the public page shows them escaped', function () {
    $objHotline = hotlineNumbersHotline();
    $objHotline->extraNumbers()->create(['hln_label' => '<b>Smart</b>', 'hln_contact_number' => '0919 123 4567', 'hln_sort_order' => 1]);
    $objHidden = hotlineNumbersHotline(['hot_agency_name' => 'Closed Office', 'hot_is_active' => false, 'hot_contact_number' => '0920 000 0000']);
    $objHidden->extraNumbers()->create(['hln_label' => null, 'hln_contact_number' => '0921 999 8888', 'hln_sort_order' => 1]);

    test()->actingAs(hotlineNumbersPto())->get(route('pto.hotlines.index'))
        ->assertOk()
        ->assertSee('0919 123 4567')
        ->assertSee('data-hotline-numbers="'.e(json_encode($objHotline->extraNumberList())).'"', false)
        ->assertSee('Other contact numbers');

    test()->get(route('hotlines'))
        ->assertOk()
        ->assertSee('href="tel:0919 123 4567"', false)
        ->assertSee('&lt;b&gt;Smart&lt;/b&gt;', false)
        ->assertDontSee('<b>Smart</b>', false)
        ->assertDontSee('0921 999 8888');
});

test('a non-PTO user cannot add extra numbers', function () {
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu]);
    $objHotline = hotlineNumbersHotline();

    test()->actingAs($objLgu)->put(route('pto.hotlines.update', $objHotline), hotlineNumbersPayload([
        'numbers' => [['label' => 'X', 'number' => '09191234567']],
    ]))->assertForbidden();

    expect(HotlineNumber::query()->count())->toBe(0);
});
