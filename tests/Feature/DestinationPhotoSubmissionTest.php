<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: A destination account's photo uploads and replacements reach its LGU,
 * and become public only after PTO approval. Establishment behaviour is unchanged.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A live listing with its own account, its LGU, and a PTO administrator.
 *
 * @return array{0: Listing, 1: User, 2: User, 3: User}
 */
function destinationPhotoFixture(string $strCategory = 'destinations', string $strStatus = 'Active'): array
{
    Storage::fake('local');
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => $strCategory === 'destinations' ? Category::DESTINATION_CATEGORY_NAME : 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $objListing = Listing::query()->create([
        'lst_slug' => 'photo-fixture-'.Str::random(8),
        'lst_name' => 'Photo Fixture Place',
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

function destinationPhotoUpload(User $objActor, Listing $objListing, string $strRoute = 'establishment.images.store'): EstablishmentImage
{
    test()->actingAs($objActor)->post(route($strRoute), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image('photo-'.uniqid().'.jpg', 1600 + random_int(1, 400), 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();

    return EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->latest('img_id')->firstOrFail();
}

function destinationPhotoReplace(User $objActor, EstablishmentImage $objOld): EstablishmentImage
{
    test()->actingAs($objActor)->post(route('establishment.images.replace', $objOld), [
        'photo' => UploadedFile::fake()->image('replacement.jpg', 1700, 1300),
    ])->assertSessionHasNoErrors()->assertRedirect();

    return EstablishmentImage::query()->where('img_replaces_id', $objOld->img_id)->firstOrFail();
}

test('a destination upload goes to the LGU queue, and only PTO approval makes it public', function () {
    [$objListing, $objOwner, $objLgu, $objPto] = destinationPhotoFixture();

    $objImage = destinationPhotoUpload($objOwner, $objListing);

    expect($objListing->fresh()->lst_pending_stage)->toBeNull()
        ->and($objImage->img_status)->toBe(ImageStatus::Pending)
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->pluck('img_id')->all())->toBe([$objImage->img_id])
        ->and(EstablishmentImage::query()->awaitingPtoDecision()->count())->toBe(0)
        ->and($objPto->can('approve', $objImage))->toBeFalse();

    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))->assertRedirect();
    $objImage->refresh();

    expect($objImage->img_status)->toBe(ImageStatus::Pending)
        ->and($objImage->isVerifiedByLgu())->toBeTrue()
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(0)
        ->and(EstablishmentImage::query()->awaitingPtoDecision()->pluck('img_id')->all())->toBe([$objImage->img_id]);

    test()->actingAs($objPto)->patch(route('pto.images.approve', $objImage))->assertRedirect();

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(1);
});

test('a destination replacement keeps the old photo public until the PTO approves the new one', function () {
    [$objListing, $objOwner, $objLgu, $objPto] = destinationPhotoFixture();
    $objOld = destinationPhotoUpload($objPto, $objListing, 'pto.images.store');

    test()->actingAs($objPto)->patch(route('pto.images.cover', $objOld))->assertRedirect();

    $objNew = destinationPhotoReplace($objOwner, $objOld);

    expect($objListing->fresh()->lst_pending_stage)->toBeNull()
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->pluck('img_id')->all())->toBe([$objNew->img_id]);

    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objNew))->assertRedirect();

    expect($objNew->fresh()->img_status)->toBe(ImageStatus::Pending)
        ->and($objOld->fresh()->img_status)->toBe(ImageStatus::Published);

    test()->actingAs($objPto)->patch(route('pto.images.approve', $objNew))->assertRedirect();

    expect($objNew->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and($objNew->fresh()->img_is_cover)->toBeTrue()
        ->and($objOld->fresh()->img_status)->toBe(ImageStatus::Archived);
});

test('an LGU return of a destination photo requires a reason and publishes nothing', function () {
    [$objListing, $objOwner, $objLgu] = destinationPhotoFixture();
    $objImage = destinationPhotoUpload($objOwner, $objListing);

    test()->actingAs($objLgu)->patch(route('lgu.images.return', $objImage), [])->assertSessionHasErrors('reason');
    test()->actingAs($objLgu)->patch(route('lgu.images.return', $objImage), ['reason' => 'Blurry.'])->assertRedirect();

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Rejected)
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(0);
});

test('a Draft destination photo stays held until the record is submitted', function () {
    [$objDraft, $objDraftOwner, $objLgu] = destinationPhotoFixture(strStatus: 'DRAFT');
    $objImage = destinationPhotoUpload($objDraftOwner, $objDraft);

    expect($objImage->statusLabel())->toBe('Not yet submitted')
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(0);
});

test('a Suspended destination cannot upload', function () {
    [$objSuspended, $objSuspendedOwner] = destinationPhotoFixture(strStatus: 'Suspended');

    test()->actingAs($objSuspendedOwner)->post(route('establishment.images.store'), [
        'listing_id' => $objSuspended->lst_id,
        'photos' => [UploadedFile::fake()->image('blocked.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertForbidden();
});

test('a published establishment still holds uploads and replacements until it submits its changes', function () {
    [$objListing, $objOwner, $objLgu, $objPto] = destinationPhotoFixture('accommodation', 'PUBLISHED');
    $objOld = destinationPhotoUpload($objPto, $objListing, 'pto.images.store');

    $objNew = destinationPhotoReplace($objOwner, $objOld);
    $objAdded = destinationPhotoUpload($objOwner, $objListing);

    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_ESTABLISHMENT)
        ->and($objNew->fresh()->statusLabel())->toBe('Not yet submitted')
        ->and($objAdded->statusLabel())->toBe('Not yet submitted')
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(0);
});
