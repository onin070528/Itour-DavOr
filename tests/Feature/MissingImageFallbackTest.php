<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — when a saved photo's file is missing from storage (for
 * example after a container restart), public pages show their normal
 * placeholder instead of a broken image, staff see a "file missing" note,
 * and the database row is left exactly as it was.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\TourismEvent;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function missingImageEvent(?string $strImage): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => 'Missing Photo Festival '.Str::random(4),
        'evt_description' => 'A sample description.',
        'evt_start_date' => today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => today()->addDays(7)->format('Y-m-d'),
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($objEvent->evt_title).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati'])->mun_id;
    $objEvent->evt_status = TourismEvent::STATUS_PUBLISHED;
    $objEvent->evt_image = $strImage;
    $objEvent->save();

    return $objEvent->refresh();
}

test('an event whose photo file is missing shows the placeholder publicly and keeps its record', function () {
    Storage::fake('public');
    $strMissing = TourismEvent::IMAGE_FOLDER.'/gone-after-restart.jpg';
    $objEvent = missingImageEvent($strMissing);

    expect($objEvent->hasImageFile())->toBeFalse();
    expect($objEvent->imageUrl())->toBeNull();

    test()->get(route('events.show', $objEvent->evt_slug))
        ->assertOk()
        ->assertDontSee('gone-after-restart.jpg');
    test()->get(route('events.index'))
        ->assertOk()
        ->assertDontSee('gone-after-restart.jpg');

    expect($objEvent->refresh()->evt_image)->toBe($strMissing);
});

test('an event whose photo file exists still shows it', function () {
    Storage::fake('public');
    $strPath = TourismEvent::IMAGE_FOLDER.'/present.jpg';
    Storage::disk('public')->put($strPath, 'photo-bytes');
    $objEvent = missingImageEvent($strPath);

    expect($objEvent->hasImageFile())->toBeTrue();
    test()->get(route('events.show', $objEvent->evt_slug))->assertOk()->assertSee('present.jpg');
});

test('staff see a "file missing" note on the event page and the edit form', function () {
    Storage::fake('public');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objEvent = missingImageEvent(TourismEvent::IMAGE_FOLDER.'/gone.jpg');

    test()->actingAs($objPto)->get(route('pto.events.show', $objEvent))
        ->assertOk()
        ->assertSee('The saved photo file can no longer be found in storage');
    test()->actingAs($objPto)->get(route('pto.events.edit', $objEvent))
        ->assertOk()
        ->assertSee('The saved photo file can no longer be found in storage')
        ->assertSee('name="remove_image"', false)
        ->assertSee('data-has-photo="false"', false);
});

test('an activity whose photo file is missing has no image URL and keeps its record', function () {
    Storage::fake('public');
    $objActivity = new Activity;
    $objActivity->act_image = Activity::IMAGE_FOLDER.'/gone.jpg';

    expect($objActivity->hasImageFile())->toBeFalse();
    expect($objActivity->imageUrl())->toBeNull();
    expect($objActivity->act_image)->toBe(Activity::IMAGE_FOLDER.'/gone.jpg');

    Storage::disk('public')->put(Activity::IMAGE_FOLDER.'/here.jpg', 'photo-bytes');
    $objActivity->act_image = Activity::IMAGE_FOLDER.'/here.jpg';
    expect($objActivity->imageUrl())->toEndWith('activity-images/here.jpg');
});

test('a published cover whose file is missing is skipped for the original image or the placeholder', function () {
    Storage::fake('local');
    $objUser = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objListing = Listing::query()->create([
        'lst_slug' => 'missing-cover-inn-'.Str::lower(Str::random(5)),
        'lst_name' => 'Missing Cover Inn',
        'lst_category' => 'accommodation',
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ]);
    $objCover = EstablishmentImage::query()->create([
        'lst_id' => $objListing->lst_id,
        'img_path' => 'establishment-images/'.$objListing->lst_id.'/cover.jpg',
        'img_thumbnail_path' => 'establishment-images/'.$objListing->lst_id.'/cover_thumb.jpg',
        'img_alt_text' => 'Missing Cover Inn',
        'img_source_role' => ImageSourceRole::Pto,
        'img_status' => ImageStatus::Published,
        'img_is_cover' => true,
        'img_sort_order' => 1,
        'img_hash' => hash('sha256', 'cover-'.uniqid()),
        'img_uploaded_by' => $objUser->usr_id,
        'img_has_ownership_declared' => true,
    ]);

    expect($objListing->publicCoverImageUrl())->toBeNull();
    expect($objListing->publicCoverThumbnailUrl())->toBeNull();

    Storage::disk('local')->put($objCover->img_path, 'full-bytes');
    Storage::disk('local')->put($objCover->img_thumbnail_path, 'thumb-bytes');
    $objFresh = $objListing->fresh();

    expect($objFresh->publicCoverImageUrl())->toBe(route('establishmentImages.file', [$objCover, 'full']));
    expect($objFresh->publicCoverThumbnailUrl())->toBe(route('establishmentImages.file', [$objCover, 'thumbnail']));
});
