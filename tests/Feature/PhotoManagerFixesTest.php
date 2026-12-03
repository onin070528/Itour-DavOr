<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Photo manager display fixes (returned replacements, archived photos,
 * credit editing) and the upload message shown to each kind of account.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A listing with its own account, its LGU, and a PTO administrator.
 *
 * @return array{0: Listing, 1: User, 2: User, 3: User}
 */
function photoFixFixture(string $strCategory = 'accommodation', string $strStatus = 'PUBLISHED'): array
{
    Storage::fake('local');
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => $strCategory === 'destinations' ? Category::DESTINATION_CATEGORY_NAME : 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $objListing = Listing::query()->create([
        'lst_slug' => 'photo-fix-'.Str::random(8),
        'lst_name' => 'Photo Fix Place',
        'lst_category' => $strCategory,
        'cat_id' => $objCategory->cat_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => $strStatus,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);
    $fnUser = fn (UserRole $objRole, array $arrExtra = []) => User::factory()->create(['usr_role' => $objRole, 'mun_id' => $objMunicipality->mun_id, ...$arrExtra]);

    return [
        $objListing,
        $fnUser(UserRole::Establishment, ['lst_id' => $objListing->lst_id]),
        $fnUser(UserRole::Lgu),
        $fnUser(UserRole::PtoAdministrator, ['mun_id' => null]),
    ];
}

function photoFixUpload(User $objActor, Listing $objListing, string $strRoute): EstablishmentImage
{
    test()->actingAs($objActor)->post(route($strRoute), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image(uniqid().'.jpg', 1600 + random_int(1, 400), 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();

    return EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->latest('img_id')->firstOrFail();
}

test('"Replacement waiting for approval" shows only while the replacement is pending', function () {
    [$objListing, , $objLgu, $objPto] = photoFixFixture();
    $objOld = photoFixUpload($objPto, $objListing, 'pto.images.store');
    test()->actingAs($objLgu)->post(route('lgu.images.replace', $objOld), [
        'photo' => UploadedFile::fake()->image('new.jpg', 2100, 1300),
    ])->assertSessionHasNoErrors();
    $objNew = EstablishmentImage::query()->where('img_replaces_id', $objOld->img_id)->sole();

    test()->actingAs($objPto)->get(route('pto.images.manage', $objListing))->assertSee('Replacement waiting for approval');

    test()->actingAs($objPto)->patch(route('pto.images.return', $objNew), ['reason' => 'Blurry photo.'])->assertRedirect();

    test()->actingAs($objPto)->get(route('pto.images.manage', $objListing))
        ->assertDontSee('Replacement waiting for approval')
        ->assertSee('Returned')
        ->assertSee('Blurry photo.');
});

test('an archived photo is hidden from the grid but its record and files are kept', function () {
    [$objListing, , , $objPto] = photoFixFixture();
    $objImage = photoFixUpload($objPto, $objListing, 'pto.images.store');

    test()->actingAs($objPto)->patch(route('pto.images.remove', $objImage))->assertRedirect();

    test()->actingAs($objPto)->get(route('pto.images.manage', $objListing))
        ->assertDontSee('data-image-id="'.$objImage->img_id.'"', false)
        ->assertSee('No photos yet');
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Archived);
    Storage::disk('local')->assertExists([$objImage->img_path, $objImage->img_thumbnail_path]);
});

test('the PTO and LGU manage pages offer credit editing through the existing route', function () {
    [$objListing, , $objLgu, $objPto] = photoFixFixture();
    $objImage = photoFixUpload($objPto, $objListing, 'pto.images.store');

    test()->actingAs($objPto)->get(route('pto.images.manage', $objListing))->assertSee(route('pto.images.credit', $objImage), false);
    test()->actingAs($objLgu)->get(route('lgu.images.manage', $objListing))->assertSee(route('lgu.images.credit', $objImage), false);

    test()->actingAs($objPto)->patch(route('pto.images.credit', $objImage), ['credit' => 'Photo by Ana'])->assertRedirect();

    expect($objImage->fresh()->img_credit)->toBe('Photo by Ana')
        ->and($objImage->fresh()->img_status)->toBe(ImageStatus::Published);
});

test('credit editing is offered only where the account may already manage the photo', function () {
    [$objListing, $objOwner, , $objPto] = photoFixFixture('destinations', 'Active');
    $objPublished = photoFixUpload($objPto, $objListing, 'pto.images.store');
    $objPending = photoFixUpload($objOwner, $objListing, 'establishment.images.store');
    $intDenials = SecurityLog::query()->count();

    test()->actingAs($objOwner)->get(route('establishment.photos'))
        ->assertSee(route('establishment.images.credit', $objPending), false)
        ->assertDontSee(route('establishment.images.credit', $objPublished), false);

    expect(SecurityLog::query()->count())->toBe($intDenials);
    test()->actingAs($objOwner)->patch(route('establishment.images.credit', $objPublished), ['credit' => 'x'])->assertForbidden();
});

test('the upload message matches how each account sends photos for review', function (string $strCategory, string $strStatus, string $strExpected) {
    [$objListing, $objOwner] = photoFixFixture($strCategory, $strStatus);

    photoFixUpload($objOwner, $objListing, 'establishment.images.store');

    expect(session('toast'))->toBe($strExpected);
})->with([
    'live destination' => ['destinations', 'Active', "Photo added. It is now waiting for your LGU's approval."],
    'draft destination' => ['destinations', 'DRAFT', 'Photo added. It is sent to your LGU once this destination is submitted for review.'],
    'establishment' => ['accommodation', 'DRAFT', 'Photo added. It is sent for review when you submit to the LGU.'],
]);
