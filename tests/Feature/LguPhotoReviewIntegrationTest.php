<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: LGU photo verification from the establishment and attraction pages,
 * and the controls offered on a destination account's Photos page.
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
 * A live listing with its own account, in the given municipality.
 *
 * @return array{0: Listing, 1: User}
 */
function lguReviewListing(string $strCategory = 'destinations', string $strCode = 'MATI', string $strStatus = 'Active'): array
{
    Storage::fake('local');
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => "Town {$strCode}"]);
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => $strCategory === 'destinations' ? Category::DESTINATION_CATEGORY_NAME : 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $objListing = Listing::query()->create([
        'lst_slug' => 'lgu-review-'.Str::random(8),
        'lst_name' => "Review Place {$strCode}",
        'lst_category' => $strCategory,
        'cat_id' => $objCategory->cat_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => $strStatus,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);

    return [$objListing, User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMunicipality->mun_id, 'lst_id' => $objListing->lst_id])];
}

function lguReviewOfficer(Listing $objListing): User
{
    return User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objListing->mun_id, 'usr_organization_subtitle' => $objListing->lst_municipality]);
}

function lguReviewUpload(User $objActor, Listing $objListing, string $strRoute = 'establishment.images.store'): EstablishmentImage
{
    test()->actingAs($objActor)->post(route($strRoute), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image(uniqid().'.jpg', 1600 + random_int(1, 400), 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors();

    return EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->latest('img_id')->firstOrFail();
}

test('an attraction page and its list row show the photos to verify, and Verify all works from there', function () {
    [$objListing, $objOwner] = lguReviewListing();
    $objLgu = lguReviewOfficer($objListing);
    $objImage = lguReviewUpload($objOwner, $objListing);
    $strList = route('lgu.directory.establishments', ['view' => 'attractions']);
    $strShow = route('lgu.directory.attractions.show', $objListing);

    test()->actingAs($objLgu)->get($strList)->assertOk()->assertSee('data-pending-photos="1"', false);
    test()->actingAs($objLgu)->get($strShow)->assertOk()
        ->assertSee('id="photo-review"', false)
        ->assertSee('Verify all')
        ->assertSee(route('lgu.images.approveBatch', $objListing), false)
        ->assertSee(route('lgu.images.returnBatch', $objListing), false);

    test()->actingAs($objLgu)->from($strShow)
        ->patch(route('lgu.images.approveBatch', $objListing), ['image_ids' => [$objImage->img_id]])
        ->assertRedirect($strShow);

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Pending)
        ->and($objImage->fresh()->isVerifiedByLgu())->toBeTrue();
    test()->actingAs($objLgu)->get($strShow)->assertDontSee('id="photo-review"', false);
    test()->actingAs($objLgu)->get($strList)->assertDontSee('data-pending-photos', false);
});

test('an establishment page returns a submitted photo with a reason and comes back to the same page', function () {
    [$objListing, $objOwner] = lguReviewListing('accommodation', 'MATI', 'DRAFT');
    $objLgu = lguReviewOfficer($objListing);
    $objImage = lguReviewUpload($objOwner, $objListing);
    $strShow = route('lgu.directory.establishments.show', $objListing);

    // Not yet submitted: nothing to review.
    test()->actingAs($objLgu)->get($strShow)->assertOk()->assertDontSee('id="photo-review"', false);

    $objListing->update(['lst_status' => 'FOR_LGU_REVIEW']);
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments'))->assertSee('data-pending-photos="1"', false);
    test()->actingAs($objLgu)->get($strShow)->assertSee('id="photo-review"', false);

    test()->actingAs($objLgu)->from($strShow)
        ->patch(route('lgu.images.returnBatch', $objListing), ['image_ids' => [$objImage->img_id], 'reason' => 'Too dark.'])
        ->assertRedirect($strShow);

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Rejected);
});

test('another municipality sees no indicator and cannot decide the photo', function () {
    [$objListing, $objOwner] = lguReviewListing();
    $objImage = lguReviewUpload($objOwner, $objListing);
    [$objElsewhere] = lguReviewListing('destinations', 'BAG');
    $objOtherLgu = lguReviewOfficer($objElsewhere);

    test()->actingAs($objOtherLgu)->get(route('lgu.directory.establishments', ['view' => 'attractions']))->assertDontSee('data-pending-photos', false);
    test()->actingAs($objOtherLgu)->get(route('lgu.directory.attractions.show', $objListing))->assertForbidden();
    test()->actingAs($objOtherLgu)->patch(route('lgu.images.approveBatch', $objListing), ['image_ids' => [$objImage->img_id]])->assertForbidden();
    expect($objImage->fresh()->isVerifiedByLgu())->toBeFalse();
});

test('a live destination account is offered Replace, but not cover, remove, or reorder, on published photos', function () {
    [$objListing, $objOwner] = lguReviewListing();
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objPublished = lguReviewUpload($objPto, $objListing, 'pto.images.store');
    $objPending = lguReviewUpload($objOwner, $objListing);

    test()->actingAs($objOwner)->get(route('establishment.photos'))->assertOk()
        ->assertSee(route('establishment.images.replace', $objPublished), false)
        ->assertDontSee(route('establishment.images.cover', $objPublished), false)
        ->assertDontSee(route('establishment.images.remove', $objPublished), false)
        ->assertDontSee('data-photo-reorder', false)
        ->assertSee(route('establishment.images.remove', $objPending), false);
});

test('a suspended destination account sees its photos without any change controls', function () {
    [$objListing, $objOwner] = lguReviewListing();
    $objPending = lguReviewUpload($objOwner, $objListing);
    $objListing->update(['lst_status' => 'Suspended']);

    test()->actingAs($objOwner)->get(route('establishment.photos'))->assertOk()
        ->assertDontSee('data-modal-open="add-photo-modal"', false)
        ->assertDontSee(route('establishment.images.remove', $objPending), false)
        ->assertDontSee('data-photo-reorder', false);
});
