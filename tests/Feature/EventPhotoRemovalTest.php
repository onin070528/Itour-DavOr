<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the event form shows its save buttons once (the PTO
 * sees only "Save changes" on a published event), the hidden Enter-key
 * button never publishes, and "Remove photo" clears the saved photo safely
 * (after the save, never a replacement or another event's photo, and
 * without failing when the file is already gone).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\TourismEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function photoRemovalMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_name' => 'City of Mati'], ['mun_code' => 'MATI']);
}

/**
 * An event saved directly with the given status, creator, and photo path.
 */
function photoRemovalEvent(string $strStatus, User $objCreator, ?string $strImage = null): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => 'Photo Festival '.Str::random(4),
        'evt_description' => 'A sample description.',
        'evt_start_date' => today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => today()->addDays(7)->format('Y-m-d'),
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($objEvent->evt_title).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = photoRemovalMunicipality()->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->evt_created_by = $objCreator->usr_id;
    $objEvent->evt_image = $strImage;
    $objEvent->save();

    return $objEvent->refresh();
}

/**
 * A stored fake event photo; returns its path on the public disk.
 */
function photoRemovalStoredImage(): string
{
    $strPath = TourismEvent::IMAGE_FOLDER.'/'.Str::random(40).'.jpg';
    Storage::disk('public')->put($strPath, 'photo-bytes');

    return $strPath;
}

/**
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function photoRemovalPayload(TourismEvent $objEvent, array $arrOverrides = []): array
{
    return array_merge([
        'evt_title' => $objEvent->evt_title,
        'evt_description' => $objEvent->evt_description,
        'evt_start_date' => $objEvent->evt_start_date->format('Y-m-d'),
        'evt_end_date' => $objEvent->evt_end_date->format('Y-m-d'),
        'photo_status' => 'own',
        'mun_id' => $objEvent->mun_id,
        'after_save' => 'draft',
    ], $arrOverrides);
}

test('the PTO edit page shows each save button once: only "Save changes" on a published event', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $strPublished = test()->actingAs($objPto)->get(route('pto.events.edit', photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto)))->assertOk()->getContent();
    expect(substr_count($strPublished, '>Save changes</button>'))->toBe(1);
    expect($strPublished)->not->toContain('Save and publish');

    $strDraft = test()->actingAs($objPto)->get(route('pto.events.edit', photoRemovalEvent(TourismEvent::STATUS_DRAFT, $objPto)))->assertOk()->getContent();
    expect(substr_count($strDraft, '>Save and publish</button>'))->toBe(1);
    expect(substr_count($strDraft, '>Save changes</button>'))->toBe(1);

    $strNew = test()->actingAs($objPto)->get(route('pto.events.create'))->assertOk()->getContent();
    expect(substr_count($strNew, '>Save and publish</button>'))->toBe(1);
});

test('the hidden Enter-key button is a plain save that comes before any publish button', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $strHtml = test()->actingAs($objPto)->get(route('pto.events.edit', photoRemovalEvent(TourismEvent::STATUS_DRAFT, $objPto)))->getContent();

    $intHidden = strpos($strHtml, 'name="after_save" value="draft" class="sr-only"');
    $intPublish = strpos($strHtml, 'value="publish"');

    expect($intHidden)->not->toBeFalse();
    expect($intPublish)->not->toBeFalse();
    expect($intHidden)->toBeLessThan($intPublish);
});

test('"Remove photo" is offered only when the event has a photo', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($objPto)->get(route('pto.events.edit', photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto, photoRemovalStoredImage())))
        ->assertOk()
        ->assertSee('name="remove_image"', false);
    test()->actingAs($objPto)->get(route('pto.events.edit', photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto)))
        ->assertOk()
        ->assertDontSee('name="remove_image"', false);
});

test('the photo field shows Choose, Change and Remove buttons that match the saved photo', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $fnButtonIsHidden = fn (string $strHtml, string $strButton): bool => (bool) preg_match('/<button[^>]*data-photo-'.$strButton.'[^>]*\shidden[\s>]/', $strHtml);

    $strNew = test()->actingAs($objPto)->get(route('pto.events.create'))->assertOk()->getContent();
    expect($strNew)->toContain('No photo chosen')->toContain('data-photo-change')->toContain('data-photo-remove');
    expect($fnButtonIsHidden($strNew, 'choose'))->toBeFalse();
    expect($fnButtonIsHidden($strNew, 'change'))->toBeTrue();
    expect($fnButtonIsHidden($strNew, 'remove'))->toBeTrue();
    expect($strNew)->not->toContain('name="remove_image"');

    $strWithPhoto = test()->actingAs($objPto)->get(route('pto.events.edit', photoRemovalEvent(TourismEvent::STATUS_DRAFT, $objPto, photoRemovalStoredImage())))->getContent();
    expect($strWithPhoto)->toContain('Current photo')->toContain('data-photo-undo-remove');
    expect($fnButtonIsHidden($strWithPhoto, 'choose'))->toBeTrue();
    expect($fnButtonIsHidden($strWithPhoto, 'change'))->toBeFalse();
    expect($fnButtonIsHidden($strWithPhoto, 'remove'))->toBeFalse();

    // Summary comment: the old visible checkbox is gone; it stays only as a hidden field the buttons set.
    expect($strWithPhoto)->toMatch('/<input type="checkbox" name="remove_image" value="1" data-remove-photo\s+hidden>/');
});

test('removing a photo clears it after the save, deletes only that file, and logs the change', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $strImage = photoRemovalStoredImage();
    $strOtherImage = photoRemovalStoredImage();
    $objEvent = photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto, $strImage);
    $objOther = photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto, $strOtherImage);

    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), photoRemovalPayload($objEvent, ['remove_image' => '1']))
        ->assertSessionHasNoErrors();

    expect($objEvent->refresh()->evt_image)->toBeNull();
    expect($objEvent->evt_status)->toBe(TourismEvent::STATUS_PUBLISHED);
    Storage::disk('public')->assertMissing($strImage);
    Storage::disk('public')->assertExists($strOtherImage);
    expect($objOther->refresh()->evt_image)->toBe($strOtherImage);

    $objLog = OperationLog::query()->where('opl_entity_type', 'event')->where('opl_entity_id', $objEvent->evt_id)->where('opl_action', 'update')->latest('opl_id')->first();
    expect($objLog)->not->toBeNull();
    expect($objLog->opl_old_values['evt_image'])->toBe($strImage);
    expect($objLog->opl_new_values['evt_image'])->toBeNull();
});

test('a new photo in the same request replaces the old one instead of being removed', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $strImage = photoRemovalStoredImage();
    $objEvent = photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto, $strImage);

    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), photoRemovalPayload($objEvent, [
        'remove_image' => '1',
        'image' => UploadedFile::fake()->image('poster.jpg', 1200, 800),
    ]))->assertSessionHasNoErrors();

    $strNewImage = $objEvent->refresh()->evt_image;
    expect($strNewImage)->not->toBeNull()->not->toBe($strImage);
    Storage::disk('public')->assertExists($strNewImage);
    Storage::disk('public')->assertMissing($strImage);
});

test('removing a photo whose file is already missing still clears the record without an error', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objEvent = photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto, TourismEvent::IMAGE_FOLDER.'/already-gone.jpg');

    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), photoRemovalPayload($objEvent, ['remove_image' => '1']))
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('toast_tone');

    expect($objEvent->refresh()->evt_image)->toBeNull();
});

test('saving without "Remove photo" keeps the photo, and the field is validated', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $strImage = photoRemovalStoredImage();
    $objEvent = photoRemovalEvent(TourismEvent::STATUS_PUBLISHED, $objPto, $strImage);

    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), photoRemovalPayload($objEvent, ['evt_title' => 'Renamed Festival']))
        ->assertSessionHasNoErrors();
    expect($objEvent->refresh()->evt_image)->toBe($strImage);
    Storage::disk('public')->assertExists($strImage);

    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), photoRemovalPayload($objEvent, ['remove_image' => 'yes please']))
        ->assertSessionHasErrors('remove_image');
    expect($objEvent->refresh()->evt_image)->toBe($strImage);
});

test('an LGU can remove the photo of its own draft event', function () {
    Storage::fake('public');
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => photoRemovalMunicipality()->mun_id, 'usr_organization_subtitle' => 'City of Mati']);
    $strImage = photoRemovalStoredImage();
    $objEvent = photoRemovalEvent(TourismEvent::STATUS_DRAFT, $objLgu, $strImage);

    test()->actingAs($objLgu)->put(route('lgu.events.update', $objEvent), photoRemovalPayload($objEvent, ['remove_image' => '1']))
        ->assertSessionHasNoErrors();

    expect($objEvent->refresh()->evt_image)->toBeNull();
    Storage::disk('public')->assertMissing($strImage);
});
