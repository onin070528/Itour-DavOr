<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — archived listings: the PTO can restore an archived establishment to Draft,
 * with its own QR switch turned off until the LGU or the establishment switches it on (Q1), the LGU Monthly Reports list hides archived establishments without reports (Q2), and
 * operational feedback analytics leave out archived DEMO listings' feedback without changing it (Q4).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\FeedbackAnalysisStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\SentimentClassification;
use App\Enums\UserRole;
use App\Http\Controllers\CheckinController;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\User;
use App\Support\TourismCatalog;
use Carbon\CarbonImmutable;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CategorySeeder::class);
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00:00'));

    $this->objMati = Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => 'MATI']);
    $this->objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $this->objLgu = User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => 'Mati City Tourism Office',
        'usr_organization_subtitle' => 'City of Mati',
        'mun_id' => $this->objMati->mun_id,
    ]);
});

function archivedListing(Municipality $objMunicipality, string $strName, string $strStatus, string $strCategoryName = 'Accommodation', ?string $strSlug = null): Listing
{
    $objCategory = Category::query()->where('cat_name', $strCategoryName)->firstOrFail();

    return Listing::query()->create([
        'lst_slug' => $strSlug ?? Str::slug($strName.'-'.Str::random(5)),
        'lst_name' => $strName,
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => $strStatus,
        'lst_uuid' => (string) Str::uuid(),
    ]);
}

/**
 * An Online establishment with an active linked account — one whose QR
 * check-in works while it is not Suspended or Archived and its switch is on.
 *
 * @return array{0: Listing, 1: User}
 */
function archivedQrEstablishment(Municipality $objMunicipality, string $strStatus): array
{
    $objListing = archivedListing($objMunicipality, 'QR Restore Resort', $strStatus);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    $objAccount = User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $objListing->lst_name,
        'usr_organization_subtitle' => 'Poblacion, City of Mati',
        'mun_id' => $objMunicipality->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);

    return [$objListing->fresh(), $objAccount];
}

/** @return array<string, mixed> */
function archivedCheckinPayload(): array
{
    return [
        'visitorName' => 'Jane Doe',
        'visitorContact' => '0912',
        'visitType' => 'Daytour',
        'totalVisitors' => 1,
        'submissionKey' => (string) Str::uuid(),
    ];
}

/**
 * A published Online establishment that recorded one QR check-in and was
 * then archived by the PTO.
 *
 * @return array{0: Listing, 1: User}
 */
function archivedQrEstablishmentWithHistory(Municipality $objMunicipality, User $objPto): array
{
    [$objListing, $objAccount] = archivedQrEstablishment($objMunicipality, 'PUBLISHED');
    test()->postJson(route('checkin.store', $objListing->lst_uuid), archivedCheckinPayload())->assertOk();
    test()->actingAs($objPto)->put(route('pto.directory.updateStatus', $objListing), ['status' => 'Archived', 'reason' => 'Demo listing.'])
        ->assertSessionHasNoErrors();
    auth()->logout();

    return [$objListing->fresh(), $objAccount];
}

function archivedListingReport(Listing $objListing, User $objLgu, string $strMonth): MonthlyArrivalReport
{
    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id,
        'mar_period_month' => $strMonth, 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Submitted, 'mar_total_visitors' => 12,
        'mar_submitted_by' => $objLgu->usr_id, 'mar_submitted_at' => now(),
    ]);
}

function archivedListingFeedback(Listing $objListing, string $strText): Feedback
{
    $objFeedback = $objListing->feedbacks()->make(['fbk_original_text' => $strText]);
    $objFeedback->forceFill([
        'fbk_consent_at' => now(),
        'fbk_content_hash' => hash('sha256', $strText.Str::random(4)),
        'fbk_status' => FeedbackAnalysisStatus::Analyzed,
        'fbk_sentiment' => SentimentClassification::Positive,
        'fbk_sentiment_score' => 0.5,
        'fbk_translated_text' => $strText,
        'fbk_detected_language' => 'en',
        'fbk_analyzed_at' => now(),
    ])->save();

    return $objFeedback;
}

/**
 * The listing names on the LGU Establishment Submissions list for September 2026.
 *
 * @return array<int, string>
 */
function archivedListingSubmissionNames(User $objLgu): array
{
    $objResponse = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-09']))->assertOk();

    return collect($objResponse->viewData('rows'))->map(fn (array $arrRow) => $arrRow['listing']->lst_name)->values()->all();
}

// Q1 — restore path for archived establishments.

test('an archived establishment can only be restored to Draft, and the restore is audit-logged', function () {
    $objResort = archivedListing($this->objMati, 'Archived Resort', 'Archived');

    expect($objResort->statusChangeOptions())->toBe(['DRAFT']);

    foreach (['PUBLISHED', 'Suspended', 'Archived'] as $strTarget) {
        $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objResort), ['status' => $strTarget, 'reason' => 'Shortcut attempt'])
            ->assertSessionHasErrors('status');
        expect($objResort->fresh()->lst_status)->toBe('Archived');
    }

    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objResort), ['status' => 'DRAFT', 'reason' => 'Confirmed still operating.'])
        ->assertSessionHasNoErrors();

    $objRestored = $objResort->fresh();
    expect($objRestored->lst_status)->toBe('DRAFT');
    expect($objRestored->isPubliclyVisible())->toBeFalse();

    $objLog = OperationLog::query()->where('opl_entity_id', $objResort->lst_id)->where('opl_reason', 'Confirmed still operating.')->first();
    expect($objLog)->not->toBeNull();
    expect($objLog->usr_id)->toBe($this->objPto->usr_id);
    expect($objLog->opl_old_values)->toBe(['lst_status' => 'Archived', 'lst_is_qr_enabled' => true]);
    expect($objLog->opl_new_values)->toBe(['lst_status' => 'DRAFT', 'lst_is_qr_enabled' => false]);
});

test('establishments that are not archived keep their Suspend and Archive options', function (string $strStatus) {
    $objResort = archivedListing($this->objMati, 'Open Resort', $strStatus);

    expect($objResort->statusChangeOptions())->toBe(Listing::INACTIVE_ESTABLISHMENT_STATUSES);
})->with(['PUBLISHED', 'DRAFT', 'UNPUBLISHED', 'Suspended']);

test('an LGU cannot restore an archived establishment', function () {
    $objResort = archivedListing($this->objMati, 'Archived Resort', 'Archived');

    $this->actingAs($this->objLgu)->put(route('pto.directory.updateStatus', $objResort), ['status' => 'DRAFT', 'reason' => 'x'])->assertForbidden();

    expect($objResort->fresh()->lst_status)->toBe('Archived');
});

// Q1 — QR check-in after restoring an archived establishment.

test('restoring an archived establishment turns its QR switch off and keeps its QR code, arrivals, and other settings', function () {
    [$objListing] = archivedQrEstablishmentWithHistory($this->objMati, $this->objPto);
    expect($objListing->lst_is_qr_enabled)->toBeTrue();
    $arrListingBefore = $objListing->getAttributes();
    $arrArrivalsBefore = Arrival::query()->where('lst_id', $objListing->lst_id)->orderBy('arr_id')->get()->map->getAttributes()->all();
    expect($arrArrivalsBefore)->toHaveCount(1);

    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objListing), ['status' => 'DRAFT', 'reason' => 'Reopened.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', 'QR Restore Resort is back in Draft and can go through review again. QR check-in stays off until its LGU or establishment account turns it back on.');

    $objRestored = $objListing->fresh();
    expect($objRestored->lst_status)->toBe('DRAFT');
    expect($objRestored->lst_is_qr_enabled)->toBeFalse();
    expect($objRestored->lst_uuid)->toBe($arrListingBefore['lst_uuid']);

    // Only the status, the QR switch, and the update time changed.
    $arrIgnored = ['lst_status', 'lst_is_qr_enabled', 'lst_updated_at'];
    expect(array_diff_key($objRestored->getAttributes(), array_flip($arrIgnored)))->toBe(array_diff_key($arrListingBefore, array_flip($arrIgnored)));
    expect(Arrival::query()->where('lst_id', $objListing->lst_id)->orderBy('arr_id')->get()->map->getAttributes()->all())->toBe($arrArrivalsBefore);

    $objLog = OperationLog::query()->where('opl_entity_id', $objListing->lst_id)->where('opl_reason', 'Reopened.')->sole();
    expect($objLog->usr_id)->toBe($this->objPto->usr_id);
    expect($objLog->opl_new_values)->toBe(['lst_status' => 'DRAFT', 'lst_is_qr_enabled' => false]);
});

test('a restored establishment rejects QR check-in while its QR switch is off', function () {
    [$objListing] = archivedQrEstablishmentWithHistory($this->objMati, $this->objPto);
    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objListing), ['status' => 'DRAFT', 'reason' => 'Reopened.']);
    auth()->logout();
    $objRestored = $objListing->fresh();
    $intArrivalsBefore = Arrival::query()->where('lst_id', $objListing->lst_id)->count();

    expect($objRestored->isQrEnabled())->toBeTrue();
    expect($objRestored->isAcceptingRegistrations())->toBeFalse();
    expect($objRestored->getQrStatus())->toBe(Listing::QR_STATUS_SWITCHED_OFF);

    $this->get(route('lgu.establishmentQr', $objRestored->lst_uuid))
        ->assertOk()
        ->assertSee('not accepting registrations')
        ->assertDontSee('establishment-qr-form', false);
    $this->postJson(route('checkin.store', $objRestored->lst_uuid), archivedCheckinPayload())
        ->assertStatus(422)
        ->assertJson(['message' => CheckinController::NOT_ACCEPTING_MESSAGE]);

    expect(Arrival::query()->where('lst_id', $objListing->lst_id)->count())->toBe($intArrivalsBefore);
});

test('the LGU or the establishment account can switch QR check-in on again after a restore', function (string $strActor) {
    [$objListing, $objAccount] = archivedQrEstablishmentWithHistory($this->objMati, $this->objPto);
    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objListing), ['status' => 'DRAFT', 'reason' => 'Reopened.']);
    $objActor = $strActor === 'lgu' ? $this->objLgu : $objAccount;

    // The PTO stays read-only for QR switches (ListingPolicy::manageQr()).
    $this->actingAs($this->objPto)->patch(route('qrCodes.updateStatus', $objListing), ['is_enabled' => true])->assertForbidden();
    expect($objListing->fresh()->lst_is_qr_enabled)->toBeFalse();

    $this->actingAs($objActor)->patch(route('qrCodes.updateStatus', $objListing), ['is_enabled' => true])->assertRedirect();
    auth()->logout();

    $objEnabled = $objListing->fresh();
    expect($objEnabled->lst_is_qr_enabled)->toBeTrue();
    expect($objEnabled->isAcceptingRegistrations())->toBeTrue();
    expect(OperationLog::query()->where('opl_entity_id', $objListing->lst_id)->where('opl_reason', 'QR check-in switched on')->value('usr_id'))->toBe($objActor->usr_id);

    $this->postJson(route('checkin.store', $objEnabled->lst_uuid), archivedCheckinPayload())->assertOk();
    expect(Arrival::query()->where('lst_id', $objListing->lst_id)->count())->toBe(2);
})->with(['lgu', 'establishment']);

test('an ordinary Draft establishment keeps accepting QR check-in with its switch on', function () {
    [$objListing] = archivedQrEstablishment($this->objMati, 'DRAFT');

    expect($objListing->lst_is_qr_enabled)->toBeTrue();
    expect($objListing->isAcceptingRegistrations())->toBeTrue();
    expect($objListing->getQrStatus())->toBe(Listing::QR_STATUS_ACTIVE);

    $this->get(route('lgu.establishmentQr', $objListing->lst_uuid))->assertOk()->assertSee('establishment-qr-form', false);
    $this->postJson(route('checkin.store', $objListing->lst_uuid), archivedCheckinPayload())->assertOk();
    expect(Arrival::query()->where('lst_id', $objListing->lst_id)->count())->toBe(1);
});

test('suspending or archiving an establishment and restoring a destination leave the QR switch unchanged', function () {
    [$objSuspended] = archivedQrEstablishment($this->objMati, 'PUBLISHED');
    [$objArchived] = archivedQrEstablishment($this->objMati, 'PUBLISHED');
    $objDestination = archivedListing($this->objMati, 'Archived Falls', 'Archived', 'Tourist Destinations');

    // The other status messages are unchanged.
    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objSuspended), ['status' => 'Suspended', 'reason' => 'Inspection.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', 'QR Restore Resort is now Suspended.');
    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objArchived), ['status' => 'Archived', 'reason' => 'Closed.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', 'QR Restore Resort is now Archived.');
    $this->actingAs($this->objPto)->put(route('pto.directory.updateStatus', $objDestination), ['status' => 'DRAFT', 'reason' => 'Reopened.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', 'Archived Falls is back in Draft. It must be submitted and approved again before it is public.');

    expect($objSuspended->fresh()->lst_is_qr_enabled)->toBeTrue();
    expect($objArchived->fresh()->lst_is_qr_enabled)->toBeTrue();
    expect($objDestination->fresh()->lst_status)->toBe('DRAFT');
    expect($objDestination->fresh()->lst_is_qr_enabled)->toBeTrue();
});

// Q2 — LGU Monthly Reports list.

test('the LGU submissions list hides an archived establishment without reports but keeps one that has a report', function () {
    archivedListing($this->objMati, 'Open Inn', 'PUBLISHED');
    archivedListing($this->objMati, 'Suspended Inn', 'Suspended');
    archivedListing($this->objMati, 'Archived Inn Without Reports', 'Archived');
    $objArchivedWithReport = archivedListing($this->objMati, 'Archived Inn With Report', 'Archived');
    archivedListingReport($objArchivedWithReport, $this->objLgu, '2026-08-01');

    $arrNames = archivedListingSubmissionNames($this->objLgu);

    expect($arrNames)->toContain('Open Inn');
    expect($arrNames)->toContain('Suspended Inn');
    expect($arrNames)->toContain('Archived Inn With Report');
    expect($arrNames)->not->toContain('Archived Inn Without Reports');
});

// Q4 — operational feedback analytics leave out archived DEMO listings only.

test('operational feedback analytics leave out archived demo listings but keep archived real and open demo listings', function () {
    [$strArchivedDemoSlug, $strOpenDemoSlug] = TourismCatalog::demoListingSlugs();
    $objOpenReal = archivedListing($this->objMati, 'Open Harbor Inn', 'PUBLISHED');
    $objArchivedReal = archivedListing($this->objMati, 'Archived Real Lodge', 'Archived');
    $objArchivedDemo = archivedListing($this->objMati, 'Archived Demo Resort', 'Archived', 'Accommodation', $strArchivedDemoSlug);
    $objOpenDemo = archivedListing($this->objMati, 'Open Demo Seafront', 'PUBLISHED', 'Accommodation', $strOpenDemoSlug);
    archivedListingFeedback($objOpenReal, 'Open inn feedback text');
    archivedListingFeedback($objArchivedReal, 'Archived real lodge feedback text');
    archivedListingFeedback($objArchivedDemo, 'Archived demo resort feedback text');
    archivedListingFeedback($objOpenDemo, 'Open demo seafront feedback text');
    $arrBefore = Feedback::query()->orderBy('fbk_id')->get()->map->getAttributes()->all();

    foreach ([[$this->objPto, 'pto'], [$this->objLgu, 'lgu']] as [$objUser, $strPrefix]) {
        $this->actingAs($objUser)->get(route("{$strPrefix}.feedback.index"))
            ->assertOk()
            ->assertSee('Open inn feedback text')
            ->assertSee('Archived real lodge feedback text')
            ->assertSee('Open demo seafront feedback text')
            ->assertDontSee('Archived demo resort feedback text');

        $this->actingAs($objUser)->get(route("{$strPrefix}.feedback.analytics"))
            ->assertOk()
            ->assertSee('Open Harbor Inn')
            ->assertSee('Archived Real Lodge')
            ->assertSee('Open Demo Seafront')
            ->assertDontSee('Archived Demo Resort');
    } // end foreach role

    expect(Feedback::query()->orderBy('fbk_id')->get()->map->getAttributes()->all())->toBe($arrBefore);
});

test('an archived demo listing\'s own feedback report still shows its history', function () {
    $objArchivedDemo = archivedListing($this->objMati, 'Archived Demo Resort', 'Archived', 'Accommodation', TourismCatalog::DEMO_FIXTURE_SLUGS[0]);
    archivedListingFeedback($objArchivedDemo, 'Archived demo resort feedback text');

    $this->actingAs($this->objPto)->get(route('pto.feedback.listing', $objArchivedDemo))
        ->assertOk()
        ->assertSee('Archived demo resort feedback text');
});
