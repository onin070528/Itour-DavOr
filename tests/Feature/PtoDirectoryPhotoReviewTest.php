<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO access to pending photo decisions from the Tourism Directory:
 * counts, indicators, filter, decisions on Manage Photos, and PTO-managed destinations.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function ptoPhotoMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
}

function ptoPhotoListing(string $strName, string $strCategory = 'accommodation', string $strStatus = 'PUBLISHED'): Listing
{
    Storage::fake('local');
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => $strCategory === 'destinations' ? Category::DESTINATION_CATEGORY_NAME : 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create([
        'lst_slug' => Str::slug($strName).'-'.Str::random(6),
        'lst_name' => $strName,
        'lst_category' => $strCategory,
        'cat_id' => $objCategory->cat_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => $strStatus,
        'lst_municipality' => ptoPhotoMunicipality()->mun_name,
        'mun_id' => ptoPhotoMunicipality()->mun_id,
    ]);
}

function ptoPhotoUser(UserRole $objRole, array $arrExtra = []): User
{
    return User::factory()->create(['usr_role' => $objRole, 'mun_id' => $objRole === UserRole::PtoAdministrator ? null : ptoPhotoMunicipality()->mun_id, ...$arrExtra]);
}

function ptoPhotoUpload(User $objActor, Listing $objListing, string $strRoute): EstablishmentImage
{
    test()->actingAs($objActor)->post(route($strRoute), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image(uniqid().'.jpg', 1600 + random_int(1, 400), 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors();

    return EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->latest('img_id')->firstOrFail();
}

test('the directory counts and filters only photos the PTO can decide, whatever the listing status', function () {
    $objPto = ptoPhotoUser(UserRole::PtoAdministrator);
    $objLgu = ptoPhotoUser(UserRole::Lgu);
    $objWaiting = ptoPhotoListing('Waiting Inn');
    $objWithLgu = ptoPhotoListing('Unverified Lodge', 'destinations', 'Active');
    ptoPhotoListing('Quiet Resort');

    ptoPhotoUpload($objLgu, $objWaiting, 'lgu.images.store');
    ptoPhotoUpload($objLgu, $objWaiting, 'lgu.images.store');
    ptoPhotoUpload(ptoPhotoUser(UserRole::Establishment, ['lst_id' => $objWithLgu->lst_id]), $objWithLgu, 'establishment.images.store');

    test()->actingAs($objPto)->get(route('pto.directory.index'))->assertOk()
        ->assertSee('data-pending-photo-total="2"', false)
        ->assertSee('data-pending-photos="2"', false)
        ->assertSee(route('pto.images.manage', $objWaiting).'#photo-review', false)
        ->assertDontSee(route('pto.images.manage', $objWithLgu).'#photo-review', false)
        ->assertSee('Quiet Resort');

    test()->actingAs($objPto)->get(route('pto.directory.index', ['photos' => 'pending']))->assertOk()
        ->assertViewHas('listings', fn ($objListings) => $objListings->pluck('lst_id')->all() === [$objWaiting->lst_id]);

    test()->actingAs($objPto)->get(route('pto.directory.index', ['photos' => 'nonsense']))->assertOk()
        ->assertViewHas('listings', fn ($objListings) => $objListings->total() === 3);

    test()->actingAs($objPto)->get(route('pto.images.manage', $objWithLgu))
        ->assertSee('data-awaiting-lgu="1"', false)
        ->assertDontSee('id="photo-review"', false);
});

test('the PTO approves an LGU-verified photo from Manage Photos, and it is logged', function () {
    $objPto = ptoPhotoUser(UserRole::PtoAdministrator);
    $objLgu = ptoPhotoUser(UserRole::Lgu);
    $objListing = ptoPhotoListing('Live Falls', 'destinations', 'Active');
    $objImage = ptoPhotoUpload(ptoPhotoUser(UserRole::Establishment, ['lst_id' => $objListing->lst_id]), $objListing, 'establishment.images.store');
    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))->assertRedirect();
    $strManage = route('pto.images.manage', $objListing);
    $intLogs = OperationLog::query()->count();

    test()->actingAs($objPto)->get($strManage)->assertSee('id="photo-review"', false)->assertSee('Approve all');
    test()->actingAs($objPto)->from($strManage)
        ->patch(route('pto.images.approveBatch', $objListing), ['image_ids' => [$objImage->img_id]])
        ->assertRedirect($strManage);

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and(OperationLog::query()->count())->toBeGreaterThan($intLogs);
    test()->actingAs($objPto)->get($strManage)->assertDontSee('id="photo-review"', false);
    test()->actingAs($objPto)->get(route('pto.directory.index'))->assertDontSee('data-pending-photo', false);
});

test('returning from Manage Photos requires a reason', function () {
    $objPto = ptoPhotoUser(UserRole::PtoAdministrator);
    $objListing = ptoPhotoListing('Return Inn');
    $objImage = ptoPhotoUpload(ptoPhotoUser(UserRole::Lgu), $objListing, 'lgu.images.store');

    test()->actingAs($objPto)->patch(route('pto.images.returnBatch', $objListing), ['image_ids' => [$objImage->img_id]])
        ->assertSessionHasErrors('reason');
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Pending);

    test()->actingAs($objPto)->patch(route('pto.images.returnBatch', $objListing), ['image_ids' => [$objImage->img_id], 'reason' => 'Watermarked.'])
        ->assertRedirect();
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Rejected);
});

test('only the PTO reaches these pages and decisions', function () {
    $objListing = ptoPhotoListing('Guarded Inn');
    $objLgu = ptoPhotoUser(UserRole::Lgu);
    $objImage = ptoPhotoUpload($objLgu, $objListing, 'lgu.images.store');
    $objOwner = ptoPhotoUser(UserRole::Establishment, ['lst_id' => $objListing->lst_id]);

    foreach ([$objLgu, $objOwner] as $objUser) {
        test()->actingAs($objUser)->get(route('pto.directory.index', ['photos' => 'pending']))->assertForbidden();
        test()->actingAs($objUser)->get(route('pto.images.manage', $objListing))->assertForbidden();
        test()->actingAs($objUser)->patch(route('pto.images.approveBatch', $objListing), ['image_ids' => [$objImage->img_id]])->assertForbidden();
    }

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Pending);
});

test('a PTO-managed destination still publishes PTO uploads and replacements at once', function () {
    $objPto = ptoPhotoUser(UserRole::PtoAdministrator);
    $objListing = ptoPhotoListing('Provincial Park', 'destinations', 'Active');
    $objListing->forceFill(['lst_managing_level' => 'pto'])->save();
    expect($objListing->fresh()->isManagedByPto())->toBeTrue();

    $objImage = ptoPhotoUpload($objPto, $objListing, 'pto.images.store');
    test()->actingAs($objPto)->post(route('pto.images.replace', $objImage), [
        'photo' => UploadedFile::fake()->image('park-new.jpg', 2100, 1300),
    ])->assertSessionHasNoErrors();
    $objNew = EstablishmentImage::query()->where('img_replaces_id', $objImage->img_id)->sole();

    expect($objNew->img_status)->toBe(ImageStatus::Published)
        ->and($objImage->fresh()->img_status)->toBe(ImageStatus::Archived);
    test()->actingAs($objPto)->get(route('pto.directory.index'))->assertDontSee('data-pending-photo', false);
});

test('the review screen links to individual photo decisions', function () {
    $objPto = ptoPhotoUser(UserRole::PtoAdministrator);
    $objListing = ptoPhotoListing('Review Hotel', 'accommodation', 'FOR_PTO_REVIEW');
    ptoPhotoUpload(ptoPhotoUser(UserRole::Lgu), $objListing, 'lgu.images.store');

    test()->actingAs($objPto)->get(route('pto.destinationReviews.show', $objListing))->assertOk()
        ->assertSee('Decide on 1 photo individually')
        ->assertSee(route('pto.images.manage', $objListing).'#photo-review', false);
});

test('the PTO Photos upload shows the error for every rejected file, not only the first (E12)', function () {
    $objPto = ptoPhotoUser(UserRole::PtoAdministrator);
    $objListing = ptoPhotoListing('Error Display Inn');

    test()->actingAs($objPto)
        ->from(route('pto.images.index'))
        ->followingRedirects()
        ->post(route('pto.images.store'), [
            'listing_id' => $objListing->lst_id,
            'photos' => [
                UploadedFile::fake()->image('good.jpg', 1600, 1200),
                UploadedFile::fake()->image('tiny.jpg', 300, 200),
                UploadedFile::fake()->image('narrow.jpg', 500, 900),
            ],
            'ownership_declared' => '1',
        ])
        ->assertOk()
        ->assertSee('data-photo-server-errors', false)
        ->assertSee('tiny.jpg: This photo is 300 × 200 pixels')
        ->assertSee('narrow.jpg: This photo is 500 × 900 pixels')
        ->assertSee('Please choose the photos again.');

    expect(EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->count())->toBe(0);
});
