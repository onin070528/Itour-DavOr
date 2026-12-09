<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — QA Phase 5 D2: an establishment's change request to its
 * published profile goes Establishment → LGU verification/return → PTO
 * approval/return → republication, for field-only, photo-only, and mixed
 * changes; the published version stays public until the PTO approves; one
 * open request per listing (P1); the LGU never edits the establishment's
 * values (P4); LGU contact edits still save at once (P5); unverified
 * changes are never merged by an unpublish (P6); plus audit history and
 * municipality authorization.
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
use App\Notifications\DestinationListingSubmittedForReview;
use App\Notifications\EstablishmentListingPublished;
use App\Notifications\EstablishmentListingReturned;
use App\Notifications\EstablishmentListingSubmittedToLgu;
use Database\Seeders\CategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

function changeRequestMunicipality(string $strName = 'City of Mati', string $strCode = 'MATI'): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

/**
 * A published establishment with its Online iTOUR account, an LGU user of
 * its municipality, and a PTO user.
 *
 * @return array{listing: Listing, owner: User, lgu: User, pto: User}
 */
function changeRequestSetup(?Municipality $objMunicipality = null): array
{
    test()->seed(CategorySeeder::class);
    $objMunicipality ??= changeRequestMunicipality();
    $objCategory = Category::query()->where('cat_name', 'Accommodation')->firstOrFail();

    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug('change-request-inn-'.Str::random(6)),
        'lst_name' => 'Dahican Beach Resort',
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Resort',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Dahican',
        'lst_description' => 'Beachfront resort on Dahican.',
        'lst_contact_phone' => '09171234567',
        'lst_hours' => '8 AM - 5 PM',
        'lst_status' => 'PUBLISHED',
    ]);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    return [
        'listing' => $objListing->fresh(),
        'owner' => User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMunicipality->mun_id, 'lst_id' => $objListing->lst_id]),
        'lgu' => User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]),
        'pto' => User::factory()->create(['usr_role' => UserRole::PtoAdministrator]),
    ];
}

/**
 * The establishment profile form for $objListing's live values with $arrOverrides applied.
 *
 * @return array<string, mixed>
 */
function changeRequestForm(Listing $objListing, array $arrOverrides = []): array
{
    return array_merge([
        'name' => $objListing->lst_name,
        'cat_id' => $objListing->cat_id,
        'type' => $objListing->lst_type,
        'address' => $objListing->lst_barangay,
        'description' => $objListing->lst_description,
        'phone' => $objListing->lst_contact_phone,
        'hours' => $objListing->lst_hours,
        'email' => $objListing->lst_email,
        'website' => $objListing->lst_website,
    ], $arrOverrides);
}

function changeRequestPhoto(User $objActor, string $strRoute, ?Listing $objListing = null): void
{
    test()->actingAs($objActor)->post(route($strRoute), array_filter([
        'listing_id' => $objListing?->lst_id,
        'photos' => [UploadedFile::fake()->image('photo-'.uniqid().'.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ]))->assertSessionHasNoErrors();
}

test('field-only changes go Establishment → LGU → PTO and the published version stays public until approval', function () {
    ['listing' => $objListing, 'owner' => $objOwner, 'lgu' => $objLgu, 'pto' => $objPto] = changeRequestSetup();

    // 1. The establishment edits its published profile: held, not live.
    test()->actingAs($objOwner)->put(route('establishment.profile.update'), changeRequestForm($objListing, [
        'name' => 'Dahican Surf Resort', 'phone' => '09999999999', 'hours' => '24 hours',
    ]))->assertRedirect();
    $objListing->refresh();
    expect($objListing->lst_name)->toBe('Dahican Beach Resort')
        ->and($objListing->lst_contact_phone)->toBe('09171234567')
        ->and($objListing->lst_pending_stage)->toBe(Listing::PENDING_STAGE_ESTABLISHMENT)
        ->and($objListing->lst_pending_changes)->toBe(['lst_name' => 'Dahican Surf Resort', 'lst_contact_phone' => '0999 999 9999', 'lst_hours' => '24 hours']);
    test()->get(route('listings.show', $objListing))->assertOk()->assertSee('Dahican Beach Resort')->assertSee('09171234567')->assertDontSee('Dahican Surf Resort');
    test()->actingAs($objOwner)->get(route('establishment.profile'))->assertOk()->assertSee('value="Dahican Surf Resort"', false)->assertSee('not sent yet');
    // Not the LGU's business until it is submitted.
    expect($objLgu->notifications()->count())->toBe(0);
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.show', $objListing))->assertOk()->assertDontSee('Verify &amp; send to PTO', false);

    // 2. Submitted to the LGU.
    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing->withEstablishmentDraft()))->assertSessionHasNoErrors();
    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_LGU)
        ->and($objLgu->notifications()->where('type', EstablishmentListingSubmittedToLgu::class)->count())->toBe(1);
    test()->actingAs($objOwner)->get(route('establishment.profile'))->assertOk()->assertSee('with your LGU')->assertSee('disabled', false);
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.show', $objListing))->assertOk()
        ->assertSee('Changes from the establishment')->assertSee('Dahican Surf Resort')->assertSee('Contact number')->assertSee('Verify &amp; send to PTO', false);
    // The PTO has nothing to decide yet.
    expect(Listing::query()->awaitingPtoDecision()->whereKey($objListing->lst_id)->exists())->toBeFalse();

    // 3. The LGU verifies and forwards.
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertRedirect();
    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_PTO)
        ->and($objPto->notifications()->where('type', DestinationListingSubmittedForReview::class)->count())->toBe(1);
    test()->actingAs($objPto)->get(route('pto.destinationReviews.show', $objListing))->assertOk()
        ->assertSee('The establishment requested changes to this published listing')
        ->assertSee('Dahican Surf Resort')->assertSee('Contact number')->assertSee('24 hours');
    test()->get(route('listings.show', $objListing))->assertSee('Dahican Beach Resort')->assertDontSee('Dahican Surf Resort');

    // 4. The PTO approves: republished with every held field, request closed.
    test()->actingAs($objPto)->patch(route('pto.directory.publish', $objListing))->assertRedirect();
    $objListing->refresh();
    expect($objListing->lst_name)->toBe('Dahican Surf Resort')
        ->and($objListing->lst_contact_phone)->toBe('0999 999 9999')
        ->and($objListing->lst_hours)->toBe('24 hours')
        ->and($objListing->lst_status)->toBe('PUBLISHED')
        ->and($objListing->lst_pending_changes)->toBeNull()
        ->and($objListing->lst_pending_stage)->toBeNull()
        ->and($objOwner->notifications()->where('type', EstablishmentListingPublished::class)->first()?->data['message'])->toContain('changes');
    test()->get(route('listings.show', $objListing))->assertSee('Dahican Surf Resort')->assertSee('0999 999 9999');

    // Audit: establishment submit, LGU submit (forward), PTO publish, in that order.
    $arrTrail = OperationLog::query()->where('opl_entity_type', 'establishment')->where('opl_entity_id', $objListing->lst_id)
        ->whereIn('opl_action', ['submit', 'publish'])->orderBy('opl_id')->get(['opl_action', 'usr_id'])
        ->map(fn ($objLog) => [$objLog->opl_action, $objLog->usr_id])->all();
    expect($arrTrail)->toBe([['submit', $objOwner->usr_id], ['submit', $objLgu->usr_id], ['publish', $objPto->usr_id]]);
});

test('the LGU returns changes for correction, the establishment resubmits, the PTO returns to the LGU, and the LGU forwards again', function () {
    ['listing' => $objListing, 'owner' => $objOwner, 'lgu' => $objLgu, 'pto' => $objPto] = changeRequestSetup();

    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing, ['description' => 'Too short.']))->assertSessionHasNoErrors();
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.returnChanges', $objListing), ['reason' => ''])->assertSessionHasErrors('reason');
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.returnChanges', $objListing), ['reason' => 'Describe the rooms, please.'])->assertRedirect();

    $objListing->refresh();
    expect($objListing->lst_pending_stage)->toBe(Listing::PENDING_STAGE_ESTABLISHMENT)
        ->and($objListing->lst_review_remarks)->toBe('Describe the rooms, please.')
        ->and($objListing->lst_pending_changes)->toBe(['lst_description' => 'Too short.'])
        ->and($objListing->lst_description)->toBe('Beachfront resort on Dahican.')
        ->and($objOwner->notifications()->where('type', EstablishmentListingReturned::class)->count())->toBe(1);
    test()->actingAs($objOwner)->get(route('establishment.profile'))->assertOk()->assertSee('Describe the rooms, please.')->assertSee('Returned');

    // Corrected and resubmitted.
    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing, ['description' => 'Twelve sea-view rooms on Dahican.']))->assertSessionHasNoErrors();
    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_LGU)
        ->and($objListing->fresh()->lst_review_remarks)->toBeNull();
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertRedirect();

    // The PTO returns it to the LGU with remarks.
    test()->actingAs($objPto)->patch(route('pto.directory.returnToLgu', $objListing), ['reason' => 'Add the room count to the name? No — just confirm the rooms.'])->assertRedirect();
    $objListing->refresh();
    expect($objListing->lst_pending_stage)->toBe(Listing::PENDING_STAGE_LGU)
        ->and($objListing->lst_review_remarks)->toContain('confirm the rooms')
        ->and($objListing->lst_status)->toBe('PUBLISHED')
        ->and($objListing->lst_description)->toBe('Beachfront resort on Dahican.')
        ->and(Listing::query()->returnedForCorrection()->whereKey($objListing->lst_id)->exists())->toBeTrue();
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.show', $objListing))->assertOk()
        ->assertSee('PTO remarks')->assertSee('Verify &amp; send to PTO', false)->assertSee('Return changes to establishment');

    // The LGU forwards it again unchanged (it never edits the establishment's values) and the PTO approves.
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertRedirect();
    test()->actingAs($objPto)->patch(route('pto.directory.publish', $objListing))->assertRedirect();
    expect($objListing->fresh()->lst_description)->toBe('Twelve sea-view rooms on Dahican.')
        ->and($objListing->fresh()->lst_pending_stage)->toBeNull();
});

test('photo-only changes: unsent, then LGU-verified, then published with the PTO approval — never public before', function () {
    ['listing' => $objListing, 'owner' => $objOwner, 'lgu' => $objLgu, 'pto' => $objPto] = changeRequestSetup();

    changeRequestPhoto($objOwner, 'establishment.images.store', $objListing);
    $objImage = EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_ESTABLISHMENT)
        ->and($objImage->fresh()->statusLabel())->toBe('Not yet submitted')
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(0);
    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))->assertForbidden();

    // Submitting with no field change sends the photo.
    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing))->assertSessionHasNoErrors();
    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_LGU)
        ->and($objListing->fresh()->lst_pending_changes)->toBeNull()
        ->and(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(1);
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.show', $objListing))->assertOk()->assertSee('photo changes only')->assertSee('1 new photo to verify');

    // LGU verification does not publish it.
    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))->assertRedirect();
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Pending)
        ->and($objImage->fresh()->statusLabel())->toBe('Verified by LGU — waiting for PTO')
        ->and(EstablishmentImage::query()->awaitingPtoDecision()->whereKey($objImage->img_id)->exists())->toBeTrue()
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(0);

    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertRedirect();
    test()->actingAs($objPto)->get(route('pto.destinationReviews.show', $objListing))->assertOk()->assertSee('Verified by the LGU — published when you approve');
    expect($objListing->fresh()->publishedGalleryImages())->toHaveCount(0);

    // The PTO's Approve & Publish publishes the verified photo with the request.
    test()->actingAs($objPto)->patch(route('pto.directory.publish', $objListing))->assertRedirect();
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and($objImage->fresh()->img_reviewed_by)->toBe($objPto->usr_id)
        ->and($objImage->fresh()->img_lgu_verified_by)->toBe($objLgu->usr_id)
        ->and($objListing->fresh()->publishedGalleryImages())->toHaveCount(1)
        ->and($objListing->fresh()->lst_pending_stage)->toBeNull();
});

test('mixed changes with a replacement keep the old photo and fields public until the PTO approves, then swap together', function () {
    ['listing' => $objListing, 'owner' => $objOwner, 'lgu' => $objLgu, 'pto' => $objPto] = changeRequestSetup();
    $objOld = EstablishmentImage::query()->create([
        'lst_id' => $objListing->lst_id, 'img_path' => 'old.jpg', 'img_thumbnail_path' => 'old_thumb.jpg', 'img_alt_text' => $objListing->lst_name,
        'img_source_role' => ImageSourceRole::Establishment, 'img_status' => ImageStatus::Published, 'img_is_cover' => true, 'img_sort_order' => 1,
        'img_hash' => hash('sha256', 'old'), 'img_uploaded_by' => $objOwner->usr_id, 'img_has_ownership_declared' => true,
    ]);

    test()->actingAs($objOwner)->post(route('establishment.images.replace', $objOld), ['photo' => UploadedFile::fake()->image('new.jpg', 1600, 1200)])->assertSessionHasNoErrors();
    $objNew = EstablishmentImage::query()->where('img_replaces_id', $objOld->img_id)->sole();
    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing, ['website' => 'https://dahican.example']))->assertSessionHasNoErrors();

    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objNew))->assertRedirect();
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertRedirect();
    expect($objOld->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and($objOld->fresh()->img_is_cover)->toBeTrue()
        ->and($objNew->fresh()->img_status)->toBe(ImageStatus::Pending)
        ->and($objListing->fresh()->lst_website)->toBeNull();

    test()->actingAs($objPto)->patch(route('pto.directory.publish', $objListing))->assertRedirect();
    expect($objNew->fresh()->img_status)->toBe(ImageStatus::Published)
        ->and($objNew->fresh()->img_is_cover)->toBeTrue()
        ->and($objOld->fresh()->img_status)->toBe(ImageStatus::Archived)
        ->and($objListing->fresh()->lst_website)->toBe('https://dahican.example');
});

test('one open request per listing: the LGU cannot overwrite the establishment request, and the establishment cannot edit while it is sent or while LGU changes wait', function () {
    ['listing' => $objListing, 'owner' => $objOwner, 'lgu' => $objLgu, 'pto' => $objPto] = changeRequestSetup();
    // The LGU form requires email and opening/closing times (95ffdbd) and
    // pre-fills them from the record, so the record carries values the form
    // sends back unchanged ("8:00 AM - 5:00 PM" is how the form stores hours).
    $objListing->forceFill(['lst_email' => 'resort@example.test', 'lst_hours' => '8:00 AM - 5:00 PM'])->save();
    $fnLguForm = fn (array $arrOverrides = []) => array_merge([
        'name' => $objListing->lst_name, 'cat_id' => $objListing->cat_id, 'type' => $objListing->lst_type,
        'barangay' => $objListing->lst_barangay, 'description' => $objListing->lst_description,
        'contact_phone' => $objListing->lst_contact_phone, 'owner_name' => 'Juan Dela Cruz',
        'contact_office' => 'Front Desk', 'email' => $objListing->lst_email, 'opening_time' => '08:00', 'closing_time' => '17:00',
    ], $arrOverrides);

    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing, ['name' => 'Owner Proposed Name']))->assertSessionHasNoErrors();

    // The LGU's own edit to a field of the open request is refused; the request is untouched.
    test()->actingAs($objLgu)->put(route('lgu.directory.establishments.update', $objListing), $fnLguForm(['name' => 'LGU Name', 'contact_phone' => '09000000000']))
        ->assertSessionHas('toast_tone', 'danger');
    $objListing->refresh();
    expect($objListing->lst_name)->toBe('Dahican Beach Resort')
        ->and($objListing->lst_contact_phone)->toBe('09171234567')
        ->and($objListing->lst_pending_changes)->toBe(['lst_name' => 'Owner Proposed Name']);
    test()->actingAs($objLgu)->get(route('lgu.directory.establishments.edit', $objListing))->assertOk()->assertSee("can't be edited here", false);

    // While the request is with the LGU the establishment's form is read-only.
    test()->actingAs($objOwner)->put(route('establishment.profile.update'), changeRequestForm($objListing, ['name' => 'Again']))->assertForbidden();

    // Once it is decided, LGU contact edits save at once again (QA P5).
    test()->actingAs($objLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertRedirect();
    test()->actingAs($objPto)->patch(route('pto.directory.publish', $objListing))->assertRedirect();
    $objListing->refresh();
    test()->actingAs($objLgu)->put(route('lgu.directory.establishments.update', $objListing), $fnLguForm(['name' => $objListing->lst_name, 'contact_phone' => '09000000000']))->assertRedirect();
    // A new number is stored grouped (App\Support\ContactNumber).
    expect($objListing->fresh()->lst_contact_phone)->toBe('0900 000 0000');

    // LGU-held public changes waiting for the PTO block a new establishment request.
    test()->actingAs($objLgu)->put(route('lgu.directory.establishments.update', $objListing), $fnLguForm(['name' => 'LGU Held Name', 'contact_phone' => '09000000000']))->assertRedirect();
    expect($objListing->fresh()->hasLguHeldChanges())->toBeTrue();
    test()->actingAs($objOwner)->put(route('establishment.profile.update'), changeRequestForm($objListing->fresh(), ['hours' => '9 AM']))->assertForbidden();
    expect($objListing->fresh()->lst_pending_changes)->toBe(['lst_name' => 'LGU Held Name']);
});

test('unpublishing never merges unverified establishment changes; verified ones are folded as before', function () {
    ['listing' => $objListing, 'owner' => $objOwner, 'lgu' => $objLgu, 'pto' => $objPto] = changeRequestSetup();

    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing, ['name' => 'Unverified Name']))->assertSessionHasNoErrors();
    test()->actingAs($objPto)->patch(route('pto.directory.unpublish', $objListing), ['reason' => 'Under renovation.'])->assertRedirect();

    $objListing->refresh();
    expect($objListing->lst_status)->toBe('UNPUBLISHED')
        ->and($objListing->lst_name)->toBe('Dahican Beach Resort')
        ->and($objListing->lst_pending_changes)->toBe(['lst_name' => 'Unverified Name'])
        ->and($objListing->lst_pending_stage)->toBe(Listing::PENDING_STAGE_ESTABLISHMENT);

    // The establishment sees its kept changes; saving its unsent profile applies them and closes the request.
    test()->actingAs($objOwner)->get(route('establishment.profile'))->assertOk()->assertSee('value="Unverified Name"', false);
    test()->actingAs($objOwner)->put(route('establishment.profile.update'), changeRequestForm($objListing->withEstablishmentDraft()))->assertRedirect();
    expect($objListing->fresh()->lst_name)->toBe('Unverified Name')
        ->and($objListing->fresh()->lst_pending_stage)->toBeNull()
        ->and($objListing->fresh()->lst_pending_changes)->toBeNull()
        ->and($objListing->fresh()->isPubliclyVisible())->toBeFalse();

    // A request the LGU verified is folded on unpublish, as LGU-held changes always were.
    ['listing' => $objOther, 'owner' => $objOtherOwner] = changeRequestSetup(changeRequestMunicipality('Baganga', 'BAG'));
    $objBagangaLgu = User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objOther->mun_id)->sole();
    test()->actingAs($objOtherOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objOther, ['name' => 'Verified Name']))->assertSessionHasNoErrors();
    test()->actingAs($objBagangaLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objOther))->assertRedirect();
    test()->actingAs($objPto)->patch(route('pto.directory.unpublish', $objOther), ['reason' => 'Review again.'])->assertRedirect();
    expect($objOther->fresh()->lst_name)->toBe('Verified Name')
        ->and($objOther->fresh()->lst_pending_stage)->toBeNull();
});

test('another municipality cannot verify or return the request, and an establishment cannot use the LGU actions', function () {
    ['listing' => $objListing, 'owner' => $objOwner] = changeRequestSetup();
    $objBaganga = changeRequestMunicipality('Baganga', 'BAG');
    $objBagangaLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objBaganga->mun_id]);

    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing, ['name' => 'Proposed']))->assertSessionHasNoErrors();

    test()->actingAs($objBagangaLgu)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertForbidden();
    test()->actingAs($objBagangaLgu)->patch(route('lgu.directory.establishments.returnChanges', $objListing), ['reason' => 'x'])->assertForbidden();
    expect(SecurityLog::query()->where('usr_id', $objBagangaLgu->usr_id)->where('sec_event_type', 'access_denied')->count())->toBeGreaterThanOrEqual(2);
    test()->actingAs($objOwner)->patch(route('lgu.directory.establishments.forwardChanges', $objListing))->assertForbidden();
    test()->actingAs($objOwner)->patch(route('pto.directory.publish', $objListing))->assertForbidden();
    expect($objListing->fresh()->lst_pending_stage)->toBe(Listing::PENDING_STAGE_LGU);
});

test('submitting a published profile with no changes is refused without opening a request', function () {
    ['listing' => $objListing, 'owner' => $objOwner] = changeRequestSetup();

    test()->actingAs($objOwner)->patch(route('establishment.profile.submit'), changeRequestForm($objListing))
        ->assertSessionHas('toast', 'There are no changes to submit yet.');
    expect($objListing->fresh()->lst_pending_stage)->toBeNull()
        ->and($objListing->fresh()->lst_pending_changes)->toBeNull();
});
