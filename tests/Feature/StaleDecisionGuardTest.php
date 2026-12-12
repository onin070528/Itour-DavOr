<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests that report and photo decisions are re-checked under a row
 * lock: a record someone already decided is never changed again, the user
 * gets a friendly notice instead of an error, and a genuine refusal stays 403.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\EstablishmentImage;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\User;
use App\Services\EstablishmentImageReviewer;
use App\Support\LockedDecision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * An establishment photo in the City of Mati, already verified by its LGU
 * (so the PTO is its approver), with the given stored status.
 */
function staleGuardVerifiedPhoto(ImageStatus $enmStatus): EstablishmentImage
{
    $objMati = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objImage = establishmentImageFixture(['listing_overrides' => ['lst_municipality' => 'City of Mati']]);
    $objImage->listing->update(['mun_id' => $objMati->mun_id]);
    $objImage->forceFill([
        'img_status' => $enmStatus,
        'img_lgu_verified_at' => now(),
    ])->save();

    return $objImage->fresh();
}

/**
 * Another photo on the same listing as $objImage, with the given status,
 * LGU-verified or not.
 */
function staleGuardSiblingPhoto(EstablishmentImage $objImage, ImageStatus $enmStatus, bool $blnIsVerified): EstablishmentImage
{
    $objSibling = EstablishmentImage::query()->create([
        'lst_id' => $objImage->lst_id,
        'img_path' => 'establishment-images/'.$objImage->lst_id.'/sibling-'.uniqid().'.jpg',
        'img_thumbnail_path' => 'establishment-images/'.$objImage->lst_id.'/sibling-'.uniqid().'_thumb.jpg',
        'img_alt_text' => 'Sibling photo',
        'img_source_role' => $objImage->img_source_role,
        'img_status' => ImageStatus::Pending,
        'img_is_cover' => false,
        'img_sort_order' => 2,
        'img_hash' => hash('sha256', 'sibling-'.uniqid()),
        'img_uploaded_by' => $objImage->img_uploaded_by,
        'img_has_ownership_declared' => true,
    ]);
    $objSibling->forceFill([
        'img_status' => $enmStatus,
        'img_lgu_verified_at' => $blnIsVerified ? now() : null,
        'img_review_note' => $enmStatus === ImageStatus::Rejected ? 'Original note.' : null,
    ])->save();

    return $objSibling->fresh();
}

test('LockedDecision re-reads the record under the lock and changes nothing when it was already decided', function () {
    $objReport = makeMunicipalReport(['mrp_status' => MunicipalReport::STATUS_SUBMITTED]);
    $objStale = MunicipalReport::query()->findOrFail($objReport->mrp_id);

    // Someone else verifies it after this page was loaded.
    $objReport->forceFill(['mrp_status' => MunicipalReport::STATUS_APPROVED])->save();

    $blnApplied = false;
    $objResult = LockedDecision::run(
        $objStale,
        fn (MunicipalReport $objLocked) => $objLocked->mrp_status === MunicipalReport::STATUS_SUBMITTED,
        function (MunicipalReport $objLocked) use (&$blnApplied): void {
            $blnApplied = true;
            $objLocked->update(['mrp_status' => MunicipalReport::STATUS_RETURNED]);
        },
    );

    expect($objResult)->toBeNull()
        ->and($blnApplied)->toBeFalse()
        ->and($objReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_APPROVED);
});

test('LockedDecision applies the change and returns the locked record when it is still allowed', function () {
    $objReport = makeMunicipalReport(['mrp_status' => MunicipalReport::STATUS_SUBMITTED]);

    $objResult = LockedDecision::run(
        $objReport,
        fn (MunicipalReport $objLocked) => $objLocked->mrp_status === MunicipalReport::STATUS_SUBMITTED,
        fn (MunicipalReport $objLocked) => $objLocked->update(['mrp_status' => MunicipalReport::STATUS_RETURNED]),
    );

    expect($objResult)->toBeInstanceOf(MunicipalReport::class)
        ->and($objReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_RETURNED);
});

test('a verified municipal report keeps its one verification code and snapshot when verified again', function () {
    $objReport = makeMunicipalReport([
        'mrp_status' => MunicipalReport::STATUS_APPROVED,
        'mrp_verification_code' => 'KEEP-THIS-CODE',
        'mrp_frozen_snapshot' => ['reference_number' => 'FROZEN'],
    ]);
    $objPto = actingAsPtoAdministrator();

    test()->actingAs($objPto)->patch(route('pto.municipalReports.approve', $objReport))
        ->assertRedirect(route('pto.municipalReports.show', $objReport))
        ->assertSessionHas('toast_tone', 'warning');

    $objReport->refresh();
    expect($objReport->mrp_verification_code)->toBe('KEEP-THIS-CODE')
        ->and($objReport->mrp_frozen_snapshot)->toBe(['reference_number' => 'FROZEN'])
        ->and(OperationLog::query()->where('opl_entity_type', 'municipal_report')->exists())->toBeFalse();
});

test('a returned, archived or already-published photo is never approved again by the PTO', function (ImageStatus $enmStatus) {
    $objImage = staleGuardVerifiedPhoto($enmStatus);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($objPto)->patch(route('pto.images.approve', $objImage))
        ->assertRedirect()
        ->assertSessionHas('toast_tone', 'warning');

    $objImage->refresh();
    expect($objImage->img_status)->toBe($enmStatus)
        ->and($objImage->img_reviewed_by)->toBeNull()
        ->and(OperationLog::query()->where('opl_entity_type', 'establishment_image')->where('opl_action', 'approve')->exists())->toBeFalse();
})->with([
    'returned' => [ImageStatus::Rejected],
    'archived' => [ImageStatus::Archived],
    'published' => [ImageStatus::Published],
]);

test('a returned, archived or already-published photo is never returned again by the PTO', function (ImageStatus $enmStatus) {
    $objImage = staleGuardVerifiedPhoto($enmStatus);
    $objImage->forceFill(['img_review_note' => 'Original note.'])->save();
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($objPto)->patch(route('pto.images.return', $objImage), ['reason' => 'Late return.'])
        ->assertRedirect()
        ->assertSessionHas('toast_tone', 'warning');

    $objImage->refresh();
    expect($objImage->img_status)->toBe($enmStatus)
        ->and($objImage->img_review_note)->toBe('Original note.')
        ->and(OperationLog::query()->where('opl_entity_type', 'establishment_image')->where('opl_action', 'return')->exists())->toBeFalse();
})->with([
    'returned' => [ImageStatus::Rejected],
    'archived' => [ImageStatus::Archived],
    'published' => [ImageStatus::Published],
]);

test('a photo that is no longer pending is not verified or returned by the LGU', function (ImageStatus $enmStatus) {
    $objMati = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objImage = establishmentImageFixture(['listing_overrides' => ['lst_municipality' => 'City of Mati']]);
    $objImage->listing->update(['mun_id' => $objMati->mun_id]);
    $objImage->forceFill(['img_status' => $enmStatus, 'img_review_note' => 'Too dark.'])->save();
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMati->mun_id]);

    test()->actingAs($objLgu)->patch(route('lgu.images.approve', $objImage))
        ->assertRedirect()
        ->assertSessionHas('toast_tone', 'warning');
    test()->actingAs($objLgu)->patch(route('lgu.images.return', $objImage), ['reason' => 'Again.'])
        ->assertRedirect()
        ->assertSessionHas('toast_tone', 'warning');

    $objImage->refresh();
    expect($objImage->img_status)->toBe($enmStatus)
        ->and($objImage->img_lgu_verified_at)->toBeNull()
        ->and($objImage->img_review_note)->toBe('Too dark.');
})->with([
    'returned' => [ImageStatus::Rejected],
    'archived' => [ImageStatus::Archived],
]);

test('LGU batch decisions act only on photos still pending; returned and archived ones are skipped', function (string $strRoute, array $arrExtra) {
    $objMati = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objPending = establishmentImageFixture(['listing_overrides' => ['lst_municipality' => 'City of Mati']]);
    $objPending->listing->update(['mun_id' => $objMati->mun_id]);
    $objReturned = staleGuardSiblingPhoto($objPending, ImageStatus::Rejected, false);
    $objArchived = staleGuardSiblingPhoto($objPending, ImageStatus::Archived, false);
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMati->mun_id]);

    test()->actingAs($objLgu)->patch(route($strRoute, $objPending->listing), [
        'image_ids' => [$objPending->img_id, $objReturned->img_id, $objArchived->img_id],
        ...$arrExtra,
    ])->assertRedirect()->assertSessionHas('toast', fn (string $strToast) => str_contains($strToast, '2 photos were already decided'));

    expect($objReturned->fresh()->img_status)->toBe(ImageStatus::Rejected)
        ->and($objReturned->fresh()->img_lgu_verified_at)->toBeNull()
        ->and($objReturned->fresh()->img_review_note)->toBe('Original note.')
        ->and($objArchived->fresh()->img_status)->toBe(ImageStatus::Archived)
        ->and($objArchived->fresh()->img_lgu_verified_at)->toBeNull();
})->with([
    'approve (verify) all' => ['lgu.images.approveBatch', []],
    'return all' => ['lgu.images.returnBatch', ['reason' => 'Too dark.']],
]);

test('PTO batch decisions act only on photos still pending; returned and archived ones are never published', function (string $strRoute, array $arrExtra) {
    $objPending = staleGuardVerifiedPhoto(ImageStatus::Pending);
    $objReturned = staleGuardSiblingPhoto($objPending, ImageStatus::Rejected, true);
    $objArchived = staleGuardSiblingPhoto($objPending, ImageStatus::Archived, true);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($objPto)->patch(route($strRoute, $objPending->listing), [
        'image_ids' => [$objPending->img_id, $objReturned->img_id, $objArchived->img_id],
        ...$arrExtra,
    ])->assertRedirect()->assertSessionHas('toast', fn (string $strToast) => str_contains($strToast, '2 photos were already decided'));

    expect($objPending->fresh()->img_status)->not->toBe(ImageStatus::Pending)
        ->and($objReturned->fresh()->img_status)->toBe(ImageStatus::Rejected)
        ->and($objReturned->fresh()->img_review_note)->toBe('Original note.')
        ->and($objArchived->fresh()->img_status)->toBe(ImageStatus::Archived)
        ->and($objReturned->fresh()->img_reviewed_by)->toBeNull()
        ->and($objArchived->fresh()->img_reviewed_by)->toBeNull();
})->with([
    'approve all' => ['pto.images.approveBatch', []],
    'return all' => ['pto.images.returnBatch', ['reason' => 'Too dark.']],
]);

test('a returned photo stays visible to its uploader and its LGU, but not to another municipality', function () {
    Storage::fake('local');
    $objImage = staleGuardVerifiedPhoto(ImageStatus::Pending);
    Storage::disk('local')->put($objImage->img_path, 'fake-bytes');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objImage->listing->mun_id]);
    $objOther = Municipality::query()->firstOrCreate(['mun_code' => 'BAGA'], ['mun_name' => 'Baganga']);
    $objOtherLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objOther->mun_id]);

    test()->actingAs($objPto)->patch(route('pto.images.return', $objImage), ['reason' => 'Too dark.'])->assertRedirect();
    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Rejected);

    test()->actingAs($objImage->uploadedBy)->get(route('establishmentImages.file', [$objImage, 'full']))->assertOk();
    test()->actingAs($objLgu)->get(route('establishmentImages.file', [$objImage, 'full']))->assertOk();
    test()->actingAs($objPto)->get(route('establishmentImages.file', [$objImage, 'full']))->assertOk();
    test()->actingAs($objOtherLgu)->get(route('establishmentImages.file', [$objImage, 'full']))->assertNotFound();
});

test('the reviewer re-checks a photo under its lock, so a stale copy decided elsewhere is not published', function () {
    $objImage = staleGuardVerifiedPhoto(ImageStatus::Pending);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objStale = EstablishmentImage::query()->findOrFail($objImage->img_id);

    // Another officer returns it after this copy was loaded.
    $objImage->forceFill(['img_status' => ImageStatus::Rejected])->save();

    $objReviewer = app(EstablishmentImageReviewer::class);

    expect($objReviewer->approve($objPto, $objStale))->toBeNull()
        ->and($objReviewer->returnImage($objPto, $objStale, 'Late.'))->toBeFalse()
        ->and($objImage->fresh()->img_status)->toBe(ImageStatus::Rejected);
});

test('another municipality still gets a 403 on a photo decision', function () {
    $objMati = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objOther = Municipality::query()->firstOrCreate(['mun_code' => 'BAGA'], ['mun_name' => 'Baganga']);
    $objImage = establishmentImageFixture(['listing_overrides' => ['lst_municipality' => 'City of Mati']]);
    $objImage->listing->update(['mun_id' => $objMati->mun_id]);
    $objOtherLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objOther->mun_id]);

    test()->actingAs($objOtherLgu)->patch(route('lgu.images.approve', $objImage))->assertForbidden();
    test()->actingAs($objOtherLgu)->patch(route('lgu.images.return', $objImage), ['reason' => 'x'])->assertForbidden();

    expect($objImage->fresh()->img_status)->toBe(ImageStatus::Pending)
        ->and($objImage->fresh()->img_lgu_verified_at)->toBeNull();
});
