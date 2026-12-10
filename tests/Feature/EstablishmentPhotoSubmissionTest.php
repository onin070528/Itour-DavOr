<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — QA Phase 5 photo rules: an establishment's photo on a
 * profile it has not sent is shown as "Not yet submitted" and stays out of
 * the LGU queue (QA D1); and the LGU may upload photos for any
 * establishment in its own municipality, including one with an Online
 * iTOUR account, still approved by the PTO before it is public (QA D3).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

function photoSubmissionMunicipality(string $strName = 'City of Mati', string $strCode = 'MATI'): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

/**
 * A complete Draft profile (passes the Ready-to-submit checklist) with its
 * Online iTOUR establishment account.
 *
 * @return array{0: Listing, 1: User}
 */
function photoSubmissionEstablishment(Municipality $objMunicipality, array $arrOverrides = []): array
{
    $objCategory = Category::query()->firstOrCreate(['cat_name' => 'Accommodation'], ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]);
    $objListing = Listing::query()->create(array_merge([
        'lst_slug' => Str::slug('upload-test-resort-'.Str::random(6)),
        'lst_name' => 'Upload Test Resort',
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => 'DRAFT',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_description' => 'A quiet beachfront inn.',
        'lst_contact_phone' => '0917-000-0000',
    ], $arrOverrides));
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();
    $objOwner = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMunicipality->mun_id, 'lst_id' => $objListing->lst_id]);

    return [$objListing->fresh(), $objOwner];
}

function photoSubmissionLgu(Municipality $objMunicipality): User
{
    return User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
}

function photoSubmissionUpload(User $objActor, Listing $objListing, string $strRoute): void
{
    test()->actingAs($objActor)->post(route($strRoute), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image('photo-'.uniqid().'.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors();
}

test('a photo on an unsent profile is "Not yet submitted", stays out of the LGU queue, and cannot be decided yet', function () {
    $objMati = photoSubmissionMunicipality();
    [$objListing, $objOwner] = photoSubmissionEstablishment($objMati);
    $objLgu = photoSubmissionLgu($objMati);

    photoSubmissionUpload($objOwner, $objListing, 'establishment.images.store');
    $objImage = EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->sole();

    // The stored status is unchanged; only the label differs.
    expect($objImage->img_status)->toBe(ImageStatus::Pending)
        ->and($objImage->statusLabel())->toBe('Not yet submitted');
    test()->actingAs($objOwner)->get(route('establishment.profile'))->assertOk()->assertSee('Not yet submitted')->assertDontSee('Waiting for approval');

    // Not in the LGU queue or badge, and the server refuses a decision.
    test()->actingAs($objLgu)->get(route('lgu.images.index', ['tab' => 'approval']))->assertOk()->assertViewHas('cards', fn ($objCards) => $objCards->isEmpty());
    expect(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(0);
    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))->assertForbidden();
    test()->actingAs($objLgu)->patch(route('lgu.images.return', $objImage), ['reason' => 'Too dark.'])->assertForbidden();
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Pending);
});

test('submitting the profile sends its photos to the LGU, and a return to the establishment takes them back', function () {
    $objMati = photoSubmissionMunicipality();
    [$objListing, $objOwner] = photoSubmissionEstablishment($objMati);
    $objLgu = photoSubmissionLgu($objMati);

    photoSubmissionUpload($objOwner, $objListing, 'establishment.images.store');
    $objImage = EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->sole();

    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), [
        'name' => $objListing->lst_name, 'address' => 'Dahican', 'description' => 'A quiet beachfront inn.', 'phone' => '0917-000-0000',
    ])->assertSessionHasNoErrors();
    expect($objListing->fresh()->lst_status)->toBe('FOR_LGU_REVIEW')
        ->and($objImage->fresh()->statusLabel())->toBe('Waiting for approval');

    test()->actingAs($objLgu)->get(route('lgu.images.index', ['tab' => 'approval']))->assertOk()->assertViewHas('cards', fn ($objCards) => $objCards->count() === 1 && $objCards->first()['listing']->lst_id === $objListing->lst_id);
    expect(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(1);

    // The LGU returns the whole profile to the establishment: the photo is unsent again.
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.return', $objListing), ['reason' => 'Add a clearer photo.'])->assertRedirect();
    expect($objListing->fresh()->lst_status)->toBe('DRAFT')
        ->and($objImage->fresh()->statusLabel())->toBe('Not yet submitted')
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(0);
});

test('the LGU can upload for an Online iTOUR establishment in its municipality; the PTO approves it before it is public', function () {
    $objMati = photoSubmissionMunicipality();
    [$objListing] = photoSubmissionEstablishment($objMati, ['lst_status' => 'PUBLISHED']);
    $objLgu = photoSubmissionLgu($objMati);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    // Offered on the establishment's edit page (decision D2, 2026-12-08: the
    // LGU uploads from each establishment's or attraction's edit page, not a
    // separate picker on the Photos page).
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.edit', $objListing))
        ->assertOk()
        ->assertViewHas('blnCanUploadPhotos', true)
        ->assertSee(route('lgu.images.store'), false);

    photoSubmissionUpload($objLgu, $objListing, 'lgu.images.store');
    $objImage = EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->sole();

    expect($objImage->img_status)->toBe(ImageStatus::Pending)
        ->and($objImage->img_source_role)->toBe(ImageSourceRole::Lgu)
        ->and($objImage->img_uploaded_by)->toBe($objLgu->usr_id)
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(0);
    expect(OperationLog::query()->where('opl_entity_type', 'establishment_image')->where('opl_entity_id', $objImage->img_id)->where('opl_action', 'create')->value('usr_id'))->toBe($objLgu->usr_id);

    // The LGU cannot approve its own upload; the PTO can.
    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))->assertForbidden();
    test()->actingAs($objPto)->patch(route('pto.images.approve', $objImage))->assertRedirect();
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(1);
});

test('the LGU cannot upload for an establishment in another municipality (403 and a security log)', function () {
    $objMati = photoSubmissionMunicipality();
    $objBaganga = photoSubmissionMunicipality('Baganga', 'BAG');
    [$objBagangaListing] = photoSubmissionEstablishment($objBaganga, ['lst_status' => 'PUBLISHED']);
    $objMatiLgu = photoSubmissionLgu($objMati);

    test()->actingAs($objMatiLgu)->post(route('lgu.images.store'), [
        'listing_id' => $objBagangaListing->lst_id,
        'photos' => [UploadedFile::fake()->image('x.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertForbidden();

    expect(EstablishmentImage::query()->where('lst_id', $objBagangaListing->lst_id)->exists())->toBeFalse()
        ->and(SecurityLog::query()->where('usr_id', $objMatiLgu->usr_id)->where('sec_event_type', 'access_denied')->exists())->toBeTrue();
    test()->actingAs($objMatiLgu)->get(route('lgu.images.index'))->assertOk()->assertDontSee($objBagangaListing->lst_name);
});
