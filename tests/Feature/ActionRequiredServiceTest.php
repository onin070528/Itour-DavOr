<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests App\Services\ActionRequiredService, the single source of
 * the action-required counts: each role's queues, municipality scoping,
 * no double counting, and decisions R2 (due drafts), R3 (an
 * establishment's returned photos) and R5 (an LGU's photos returned by
 * the PTO).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\ManagingLevel;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\TourismEvent;
use App\Models\User;
use App\Services\ActionRequiredService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

// Own prefixed helpers, so this file runs on its own.

function arMunicipality(string $strCode = 'MATI', string $strName = 'City of Mati'): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function arListing(Municipality $objMunicipality, string $strName, array $arrOverrides = []): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Resort',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
    ]);
    $objListing->forceFill($arrOverrides)->save();

    return $objListing->fresh();
}

function arDestination(Municipality $objMunicipality, string $strName, string $strStatus, ManagingLevel $enmLevel = ManagingLevel::Lgu): Listing
{
    return arListing($objMunicipality, $strName, [
        'lst_category' => 'destinations',
        'lst_status' => $strStatus,
        'lst_managing_level' => $enmLevel,
    ]);
}

function arEstablishmentUser(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $objListing->lst_name,
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

/**
 * The municipality's LGU account (one per municipality).
 */
function arLgu(Municipality $objMunicipality): User
{
    return User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objMunicipality->mun_id)->first()
        ?? User::factory()->create([
            'usr_role' => UserRole::Lgu,
            'usr_organization_subtitle' => $objMunicipality->mun_name,
            'mun_id' => $objMunicipality->mun_id,
        ]);
}

function arEvent(Municipality $objMunicipality, string $strStatus, string $strTitle): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => $strTitle,
        'evt_description' => 'A sample description.',
        'evt_venue' => 'Municipal Plaza',
        'evt_start_date' => '2027-01-10',
        'evt_end_date' => '2027-01-11',
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($strTitle).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = $objMunicipality->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->save();

    return $objEvent;
}

function arPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

function arImage(Listing $objListing, ImageSourceRole $enmSource, ImageStatus $enmStatus, User $objUploader, array $arrOverrides = []): EstablishmentImage
{
    return EstablishmentImage::query()->create(array_merge([
        'lst_id' => $objListing->lst_id,
        'img_path' => 'x.jpg', 'img_thumbnail_path' => 'x_thumb.jpg', 'img_alt_text' => $objListing->lst_name,
        'img_source_role' => $enmSource, 'img_status' => $enmStatus,
        'img_is_cover' => false, 'img_sort_order' => 1, 'img_hash' => hash('sha256', uniqid('', true)),
        'img_uploaded_by' => $objUploader->usr_id, 'img_has_ownership_declared' => true,
    ], $arrOverrides));
}

function arReport(Listing $objListing, MonthlyReportStatus $enmStatus, string $strMonth, ReportSubmissionSource $enmSource = ReportSubmissionSource::Digital): MonthlyArrivalReport
{
    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id,
        'mar_period_month' => CarbonImmutable::parse($strMonth.'-01'), 'mar_submission_source' => $enmSource,
        'mar_status' => $enmStatus, 'mar_total_visitors' => 5,
        'mar_party_male' => 5, 'mar_party_female' => 0, 'mar_party_local' => 5, 'mar_party_foreign' => 0,
    ]);
}

function arArrival(Listing $objListing, ArrivalStatus $enmStatus, string $strDate): Arrival
{
    return $objListing->arrivals()->forceCreate([
        'arr_source' => ArrivalSource::SelfCheckin,
        'arr_status' => $enmStatus,
        'arr_date' => $strDate,
        'arr_visit_type' => 'Daytour',
        'arr_party_size' => 2,
    ]);
}

function arMunicipalReport(Municipality $objMunicipality, string $strStatus, array $arrOverrides = []): MunicipalReport
{
    $objSubmitter = arLgu($objMunicipality);

    return MunicipalReport::query()->create(array_merge([
        'mrp_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'mrp_submitted_by' => $objSubmitter->usr_id,
        'mrp_period_start' => '2026-10-01',
        'mrp_period_end' => '2026-10-31',
        'mrp_total_arrivals' => 10,
        'mrp_status' => $strStatus,
    ], $arrOverrides));
}

/**
 * A fresh service, so nothing is remembered from an earlier call.
 */
function arService(): ActionRequiredService
{
    app()->forgetScopedInstances();

    return app(ActionRequiredService::class);
}

// --- Establishment ---

test('an establishment counts Pending and Returned check-ins only while their month is open', function () {
    CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    $objListing = arListing(arMunicipality(), 'Counting Resort');
    $objUser = arEstablishmentUser($objListing);

    arArrival($objListing, ArrivalStatus::Pending, '2026-12-03');
    arArrival($objListing, ArrivalStatus::Pending, '2026-11-03');
    arArrival($objListing, ArrivalStatus::Returned, '2026-12-04');
    arArrival($objListing, ArrivalStatus::Returned, '2026-11-04');
    arArrival($objListing, ArrivalStatus::Recorded, '2026-12-05');
    arArrival($objListing, ArrivalStatus::UnderReview, '2026-12-06');
    // November's report is sent: its pending check-in can no longer be
    // approved (it is simply not counted), and its returned one can't be resent.
    arReport($objListing, MonthlyReportStatus::Submitted, '2026-11');

    $objService = arService();

    expect($objService->countFor($objUser, 'arrivals_pending'))->toBe(1)
        ->and($objService->countFor($objUser, 'arrivals_returned'))->toBe(1)
        ->and($objService->navCountsFor($objUser)['arrivals'])->toBe(2);
});

test('R2: a Draft for month M is due from the 12th of M+1 and stays due until it is sent; the current month never is', function () {
    $objListing = arListing(arMunicipality(), 'Due Draft Inn');
    $objUser = arEstablishmentUser($objListing);
    $objNovember = arReport($objListing, MonthlyReportStatus::Draft, '2026-11');
    arReport($objListing, MonthlyReportStatus::Draft, '2026-12');

    CarbonImmutable::setTestNow('2026-12-11 23:00:00');
    expect(arService()->countFor($objUser, 'monthly_reports'))->toBe(0);

    CarbonImmutable::setTestNow('2026-12-12 08:00:00');
    expect(arService()->countFor($objUser, 'monthly_reports'))->toBe(1);

    CarbonImmutable::setTestNow('2026-12-31 08:00:00');
    expect(arService()->countFor($objUser, 'monthly_reports'))->toBe(1);

    // From January 12, December's Draft is due as well; November's still is.
    CarbonImmutable::setTestNow('2027-01-30 08:00:00');
    expect(arService()->countFor($objUser, 'monthly_reports'))->toBe(2);

    $objNovember->forceFill(['mar_status' => MonthlyReportStatus::Submitted])->save();
    expect(arService()->countFor($objUser, 'monthly_reports'))->toBe(1);
});

test('R2: an older unsent Draft is still due, a report For Correction counts, and paper reports never count for the establishment', function () {
    CarbonImmutable::setTestNow('2026-12-05 08:00:00');
    $objListing = arListing(arMunicipality(), 'Older Draft Lodge');
    $objUser = arEstablishmentUser($objListing);

    arReport($objListing, MonthlyReportStatus::Draft, '2026-09');
    arReport($objListing, MonthlyReportStatus::Draft, '2026-11');
    arReport($objListing, MonthlyReportStatus::ForCorrection, '2026-08');
    arReport($objListing, MonthlyReportStatus::Draft, '2026-07', ReportSubmissionSource::ManualPaper);
    arReport($objListing, MonthlyReportStatus::Submitted, '2026-06');

    // September (due since Oct 12) and August (For Correction); November is
    // not due before Dec 12; the paper draft is the LGU's.
    expect(arService()->countFor($objUser, 'monthly_reports'))->toBe(2)
        ->and(ActionRequiredService::latestDueDraftPeriod()->format('Y-m'))->toBe('2026-10');
});

test('R3: a returned photo counts while the profile is editable, stays after a replacement, and clears when removed', function () {
    $objListing = arListing(arMunicipality(), 'Photo Resort', ['lst_status' => 'DRAFT']);
    $objUser = arEstablishmentUser($objListing);
    $objReturned = arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Rejected, $objUser);

    expect(arService()->countFor($objUser, 'photos_returned'))->toBe(1);

    arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Pending, $objUser);
    expect(arService()->countFor($objUser, 'photos_returned'))->toBe(1);

    $objReturned->forceFill(['img_status' => ImageStatus::Archived])->save();
    expect(arService()->countFor($objUser, 'photos_returned'))->toBe(0);
});

test('R3: a returned photo does not count while the profile is locked for review, nor another establishment\'s or an LGU upload', function () {
    $objMati = arMunicipality();
    $objListing = arListing($objMati, 'Locked Resort', ['lst_status' => 'FOR_LGU_REVIEW']);
    $objUser = arEstablishmentUser($objListing);
    $objOther = arListing($objMati, 'Other Resort', ['lst_status' => 'DRAFT']);
    $objOtherUser = arEstablishmentUser($objOther);
    $objLgu = arLgu($objMati);

    arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Rejected, $objUser);
    arImage($objOther, ImageSourceRole::Establishment, ImageStatus::Rejected, $objOtherUser);
    arImage($objOther, ImageSourceRole::Lgu, ImageStatus::Rejected, $objLgu);

    expect(arService()->countFor($objUser, 'photos_returned'))->toBe(0)
        ->and(arService()->countFor($objOtherUser, 'photos_returned'))->toBe(1);
});

test('an unsent change request to the live profile counts once for the establishment', function () {
    $objListing = arListing(arMunicipality(), 'Change Resort', ['lst_pending_stage' => Listing::PENDING_STAGE_ESTABLISHMENT, 'lst_pending_changes' => ['lst_description' => 'New']]);
    $objUser = arEstablishmentUser($objListing);

    expect(arService()->countFor($objUser, 'change_request_unsent'))->toBe(1)
        ->and(arService()->navCountsFor($objUser)['establishment.profile'])->toBe(1);
});

// --- LGU ---

test('LGU listing queues never count one listing twice, and skip other municipalities and PTO-managed destinations', function () {
    $objMati = arMunicipality();
    $objBaganga = arMunicipality('BAGANGA', 'Baganga');
    $objLgu = arLgu($objMati);

    arListing($objMati, 'Waiting Inn', ['lst_status' => 'FOR_LGU_REVIEW']);
    arListing($objMati, 'Sent Change Inn', ['lst_pending_stage' => Listing::PENDING_STAGE_LGU, 'lst_pending_changes' => ['lst_description' => 'x']]);
    // Returned by the PTO to the LGU: stage LGU with remarks — a change request, not also "returned".
    arListing($objMati, 'Returned Change Inn', ['lst_pending_stage' => Listing::PENDING_STAGE_LGU, 'lst_pending_changes' => ['lst_description' => 'x'], 'lst_review_remarks' => 'Fix it']);
    arDestination($objMati, 'Returned Falls', Listing::STATUS_FOR_CORRECTION);
    arListing($objMati, 'Returned Held Changes Inn', ['lst_pending_changes' => ['lst_description' => 'x'], 'lst_review_remarks' => 'Fix it']);
    arDestination($objMati, 'PTO Falls', Listing::STATUS_FOR_CORRECTION, ManagingLevel::Pto);
    arListing($objBaganga, 'Baganga Inn', ['lst_status' => 'FOR_LGU_REVIEW']);
    arListing($objMati, 'Unsent Change Inn', ['lst_pending_stage' => Listing::PENDING_STAGE_ESTABLISHMENT, 'lst_pending_changes' => ['lst_description' => 'x']]);

    $objService = arService();

    expect($objService->countFor($objLgu, 'listings_lgu_review'))->toBe(1)
        ->and($objService->countFor($objLgu, 'change_requests_lgu'))->toBe(2)
        ->and($objService->countFor($objLgu, 'listings_returned'))->toBe(2)
        ->and($objService->navCountsFor($objLgu)['directory'])->toBe(5);
});

test('R5: an LGU photo the PTO returned counts for that LGU until it is removed, never on a PTO-managed destination', function () {
    $objMati = arMunicipality();
    $objBaganga = arMunicipality('BAGANGA', 'Baganga');
    $objLgu = arLgu($objMati);
    $objOwnListing = arListing($objMati, 'LGU Photo Inn');
    $objPtoFalls = arDestination($objMati, 'PTO Managed Falls', 'Active', ManagingLevel::Pto);
    $objBagangaListing = arListing($objBaganga, 'Baganga Photo Inn');
    $objEstablishmentUser = arEstablishmentUser($objOwnListing);

    $objReturned = arImage($objOwnListing, ImageSourceRole::Lgu, ImageStatus::Rejected, $objLgu, ['img_review_note' => 'Blurry']);
    arImage($objPtoFalls, ImageSourceRole::Lgu, ImageStatus::Rejected, $objLgu);
    arImage($objBagangaListing, ImageSourceRole::Lgu, ImageStatus::Rejected, arLgu($objBaganga));
    // An establishment upload the LGU returned is the establishment's to fix.
    arImage($objOwnListing, ImageSourceRole::Establishment, ImageStatus::Rejected, $objEstablishmentUser);

    expect(arService()->countFor($objLgu, 'photos_returned_lgu'))->toBe(1)
        ->and(arService()->countFor(arLgu($objBaganga), 'photos_returned_lgu'))->toBe(1);

    $objReturned->forceFill(['img_status' => ImageStatus::Archived])->save();
    expect(arService()->countFor($objLgu, 'photos_returned_lgu'))->toBe(0);
});

test('LGU photos awaiting verification are counted one by one', function () {
    $objMati = arMunicipality();
    $objLgu = arLgu($objMati);
    $objListing = arListing($objMati, 'Two Photo Inn');
    $objUser = arEstablishmentUser($objListing);

    arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Pending, $objUser);
    arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Pending, $objUser);

    expect(arService()->countFor($objLgu, 'photos_lgu_review'))->toBe(2);
});

test('R5: photos on a PTO-managed destination never count for the LGU, while its own establishment and destination photos do', function () {
    $objMati = arMunicipality();
    $objLgu = arLgu($objMati);
    $objInn = arListing($objMati, 'Counted Inn');
    $objLguFalls = arDestination($objMati, 'LGU Falls', 'Active');
    $objPtoMuseum = arDestination($objMati, 'PTO Museum', 'Active', ManagingLevel::Pto);

    arImage($objInn, ImageSourceRole::Establishment, ImageStatus::Pending, arEstablishmentUser($objInn));
    arImage($objLguFalls, ImageSourceRole::Establishment, ImageStatus::Pending, arEstablishmentUser($objLguFalls));
    arImage($objPtoMuseum, ImageSourceRole::Establishment, ImageStatus::Pending, arEstablishmentUser($objPtoMuseum));

    expect(arService()->countFor($objLgu, 'photos_lgu_review'))->toBe(2)
        ->and(arService()->navCountsFor($objLgu)['directory'] ?? 0)->toBe(2);

    // The approval workflow is unchanged: the queue scope still holds all three.
    expect(EstablishmentImage::query()->awaitingLguDecision($objLgu)->count())->toBe(3);
});

test('LGU report queues: Submitted and For Review reports, the latest returned municipal report, and returned events, in its own municipality only', function () {
    $objMati = arMunicipality();
    $objBaganga = arMunicipality('BAGANGA', 'Baganga');
    $objLgu = arLgu($objMati);
    $objListing = arListing($objMati, 'Report Inn');
    $objOther = arListing($objMati, 'Report Lodge');
    $objBagangaListing = arListing($objBaganga, 'Baganga Report Inn');

    arReport($objListing, MonthlyReportStatus::Submitted, '2026-10');
    arReport($objOther, MonthlyReportStatus::ForReview, '2026-10');
    arReport($objListing, MonthlyReportStatus::Draft, '2026-09', ReportSubmissionSource::ManualPaper);
    arReport($objListing, MonthlyReportStatus::ForCorrection, '2026-08');
    arReport($objBagangaListing, MonthlyReportStatus::Submitted, '2026-10');

    $objOld = arMunicipalReport($objMati, MunicipalReport::STATUS_RETURNED, ['mrp_period_start' => '2026-09-01', 'mrp_period_end' => '2026-09-30']);
    arMunicipalReport($objMati, MunicipalReport::STATUS_SUBMITTED, ['mrp_period_start' => '2026-09-01', 'mrp_period_end' => '2026-09-30', 'mrp_supersedes_id' => $objOld->mrp_id]);
    arMunicipalReport($objMati, MunicipalReport::STATUS_RETURNED);
    arMunicipalReport($objBaganga, MunicipalReport::STATUS_RETURNED);

    arEvent($objMati, TourismEvent::STATUS_FOR_CORRECTION, 'Returned Fest');
    arEvent($objBaganga, TourismEvent::STATUS_FOR_CORRECTION, 'Baganga Fest');
    arEvent($objMati, TourismEvent::STATUS_FOR_PTO_REVIEW, 'Waiting Fest');

    $objService = arService();

    expect($objService->countFor($objLgu, 'establishment_reports'))->toBe(2)
        ->and($objService->countFor($objLgu, 'municipal_reports_returned'))->toBe(1)
        ->and($objService->countFor($objLgu, 'events_returned'))->toBe(1);
});

// --- PTO ---

test('PTO queues count listings, individual photos, events and the latest municipal reports waiting for it', function () {
    $objMati = arMunicipality();
    $objLgu = arLgu($objMati);
    $objPto = arPto();
    $objListing = arListing($objMati, 'PTO Inn', ['lst_status' => 'FOR_PTO_REVIEW']);
    arListing($objMati, 'Published Inn');

    arImage($objListing, ImageSourceRole::Lgu, ImageStatus::Pending, $objLgu);
    arImage($objListing, ImageSourceRole::Lgu, ImageStatus::Pending, $objLgu);
    arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Pending, $objLgu)->forceFill(['img_lgu_verified_at' => now()])->save();
    arImage($objListing, ImageSourceRole::Establishment, ImageStatus::Pending, $objLgu);

    arEvent($objMati, TourismEvent::STATUS_FOR_PTO_REVIEW, 'Review Fest');
    arEvent($objMati, TourismEvent::STATUS_FOR_CORRECTION, 'Returned Fest');

    arMunicipalReport($objMati, MunicipalReport::STATUS_SUBMITTED);
    arMunicipalReport($objMati, MunicipalReport::STATUS_REVIEWED, ['mrp_period_start' => '2026-09-01', 'mrp_period_end' => '2026-09-30']);
    arMunicipalReport($objMati, MunicipalReport::STATUS_RETURNED, ['mrp_period_start' => '2026-08-01', 'mrp_period_end' => '2026-08-31']);
    arMunicipalReport($objMati, MunicipalReport::STATUS_APPROVED, ['mrp_period_start' => '2026-07-01', 'mrp_period_end' => '2026-07-31']);

    $objService = arService();

    expect($objService->countFor($objPto, 'listings_pto_review'))->toBe(1)
        ->and($objService->countFor($objPto, 'photos_pto_review'))->toBe(3)
        ->and($objService->countFor($objPto, 'events_pto_review'))->toBe(1)
        ->and($objService->countFor($objPto, 'municipal_reports_pto_review'))->toBe(2)
        ->and($objService->navCountsFor($objPto))->toBe(['directory' => 4, 'events' => 1, 'municipalReports' => 2])
        ->and($objService->totalFor($objPto))->toBe(7);
});

test('each role sees only its own queues, and empty queues are left out', function () {
    $objMati = arMunicipality();
    $objListing = arListing($objMati, 'Role Inn', ['lst_status' => 'FOR_PTO_REVIEW']);
    $objUser = arEstablishmentUser($objListing);
    $objLgu = arLgu($objMati);
    $objPto = arPto();

    $objService = arService();

    expect(collect($objService->itemsFor($objPto))->pluck('key')->all())->toBe(['listings_pto_review'])
        ->and($objService->itemsFor($objLgu))->toBe([])
        ->and($objService->itemsFor($objUser))->toBe([])
        ->and(collect($objService->itemsFor($objPto))->pluck('key')->contains('municipal_reports_returned'))->toBeFalse();
});
