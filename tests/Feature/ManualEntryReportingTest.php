<?php

/*
 * System     : iTOUR - Integrated Tourism Information and Monitoring System
 * Purpose    : Phase 4 — Tourism Reports: Manual Entry of paper reports (Manual/Paper establishments only,
 *              Save Draft -> Preview -> Submit), the shared verification workflow, and verified-only municipal totals.
 * Programmer : <name(s)>
 * Copyright  : 2026 University of Mindanao. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\ManualReportForm;
use App\Support\OfficialReportBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

function manualEntryMunicipality(string $strName, string $strCode): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function manualEntryLgu(Municipality $objMunicipality): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objMunicipality->mun_name} LGU",
        'usr_organization_subtitle' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);
}

/**
 * A Manual/Paper establishment (the default reporting method).
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function manualEntryEstablishment(Municipality $objMunicipality, string $strName, array $arrOverrides = []): Listing
{
    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug("{$strName}-".Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => 'accommodation',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ], $arrOverrides));
}

function manualEntryOnlineEstablishment(Municipality $objMunicipality, string $strName): Listing
{
    $objListing = manualEntryEstablishment($objMunicipality, $strName);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    return $objListing->fresh();
}

/**
 * A report row in the given state, for setting up a month directly.
 */
function manualEntryReport(Listing $objListing, MonthlyReportStatus $enmStatus, int $intTotal, ReportSubmissionSource $enmSource = ReportSubmissionSource::ManualPaper, ?User $objSubmitter = null): MonthlyArrivalReport
{
    $blnIsSubmitted = $enmStatus !== MonthlyReportStatus::Draft;

    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id,
        'mun_id' => $objListing->mun_id,
        'mar_period_month' => '2026-09-01',
        'mar_submission_source' => $enmSource,
        'mar_status' => $enmStatus,
        'mar_party_male' => $intTotal, 'mar_party_female' => 0,
        'mar_party_local' => $intTotal, 'mar_total_visitors' => $intTotal,
        'mar_submitted_by' => $blnIsSubmitted ? ($objSubmitter ?? User::factory()->create())->usr_id : null,
        'mar_submitted_at' => $blnIsSubmitted ? now() : null,
        'mar_verified_at' => $enmStatus === MonthlyReportStatus::Verified ? now() : null,
    ]);
}

/**
 * @return array<string, mixed>
 */
function manualEntryPayload(array $arrOverrides = []): array
{
    return array_merge([
        'period_month' => '2026-09',
        'total_visitors' => 100,
        'party_male' => 40, 'party_female' => 60,
        'res_this_mun_total' => 50, 'res_other_prov_total' => 40, 'res_foreign_total' => 10,
    ], $arrOverrides);
}

// --- Manual Entry is for Manual/Paper establishments only ---

test('the Manual Entry page lists only the LGU\'s own Manual/Paper establishments', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objBaganga = manualEntryMunicipality('Baganga', 'BAG');
    manualEntryEstablishment($objMati, 'Paper Inn');
    manualEntryOnlineEstablishment($objMati, 'Online Resort');
    manualEntryEstablishment($objMati, 'Mati Falls', ['lst_category' => 'destinations', 'lst_status' => 'Active']);
    manualEntryEstablishment($objBaganga, 'Baganga Paper Lodge');

    test()->actingAs(manualEntryLgu($objMati))->get(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-09']))
        ->assertOk()
        ->assertSee('Paper Inn')
        ->assertSee('Not encoded')
        ->assertSee('1 Online iTOUR establishment submits its own report and is not listed here.')
        ->assertDontSee('Online Resort')
        ->assertDontSee('Mati Falls')
        ->assertDontSee('Baganga Paper Lodge');
});

test('an Online iTOUR establishment cannot use Manual Entry — no second source for its month', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryOnlineEstablishment($objMati, 'Online Resort');

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))
        ->assertRedirect(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-09']))
        ->assertSessionHas('toast_tone', 'danger');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload())
        ->assertRedirect(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-09']))
        ->assertSessionHas('toast_tone', 'danger');

    expect(MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->exists())->toBeFalse();
});

test('the Monthly Reports table offers Manual Entry only for Manual/Paper establishments', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objPaper = manualEntryEstablishment($objMati, 'Paper Inn');
    $objOnline = manualEntryOnlineEstablishment($objMati, 'Online Resort');

    test()->actingAs(manualEntryLgu($objMati))->get(route('lgu.monthlyReports.index', ['period' => '2026-09']))
        ->assertOk()
        ->assertSee(route('lgu.monthlyReports.manualEntry', ['listing' => $objPaper, 'period' => '2026-09']), false)
        ->assertDontSee(route('lgu.monthlyReports.manualEntry', ['listing' => $objOnline, 'period' => '2026-09']), false)
        ->assertSee('Awaiting establishment')
        ->assertSee('0 of 2 establishments verified');
});

// --- Draft -> Preview -> Submit -> existing verification ---

test('a paper report is saved as a Draft, previewed, submitted, then verified through the existing workflow', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Paper Inn');

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))
        ->assertOk()
        ->assertDontSee('Provisional fields')
        ->assertSee('This City/Municipality')
        ->assertSee('Foreign Country Residence')
        ->assertSee('Grand Total by sex')
        ->assertSee('Save Draft')
        ->assertSee('Save &amp; Preview', false);

    // Save Draft — stays on the form.
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [...manualEntryPayload(), 'intent' => 'draft'])
        ->assertRedirect(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))
        ->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objReport->mar_status)->toBe(MonthlyReportStatus::Draft);
    expect($objReport->mar_submission_source)->toBe(ReportSubmissionSource::ManualPaper);
    expect($objReport->mar_total_visitors)->toBe(100);
    expect($objReport->mar_submitted_by)->toBeNull();
    expect($objReport->mar_submitted_at)->toBeNull();
    expect(OperationLog::query()->where('opl_entity_type', 'monthly_arrival_report')->where('opl_entity_id', $objReport->mar_id)->where('opl_action', 'create')->value('usr_id'))->toBe($objLgu->usr_id);

    // Editing the draft updates the same report; Save & Preview opens the A4 preview.
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [...manualEntryPayload(['total_visitors' => 110, 'party_male' => 50]), 'intent' => 'preview'])
        ->assertRedirect(route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $objReport, 'view' => 'a4']));
    expect(MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->count())->toBe(1);
    expect($objReport->fresh()->mar_total_visitors)->toBe(110);
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $objReport, 'view' => 'a4']))
        ->assertOk()
        ->assertSee(route('lgu.monthlyReports.preview', $objReport), false)
        ->assertSee(route('lgu.monthlyReports.submit', $objReport), false);
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.preview', $objReport))->assertOk()->assertSee('Paper Inn');

    // A Draft is not in the review workflow yet.
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.review', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'warning');
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.verify', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'warning');

    // Submit — stamps the LGU encoder and time.
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.submit', $objReport))->assertRedirect(route('lgu.monthlyReports.show', $objReport));
    $objReport->refresh();
    expect($objReport->mar_status)->toBe(MonthlyReportStatus::Submitted);
    expect($objReport->mar_submitted_by)->toBe($objLgu->usr_id);
    expect($objReport->mar_submitted_at)->not->toBeNull();
    expect($objReport->mar_submission_source)->toBe(ReportSubmissionSource::ManualPaper);

    // The same Review -> Verify path as an online report.
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.review', $objReport))->assertRedirect();
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.verify', $objReport))->assertRedirect();
    $objReport->refresh();
    expect($objReport->mar_status)->toBe(MonthlyReportStatus::Verified);
    expect($objReport->mar_verified_by)->toBe($objLgu->usr_id);

    // A paper submission is a monthly report, never individual arrival records.
    expect($objListing->arrivals()->count())->toBe(0);
});

test('Manual Entry validates every paper-report field on the server', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Paper Inn');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload(['party_male' => -1, 'res_foreign_total' => 'many']))
        ->assertSessionHasErrors(['party_male', 'res_foreign_total']);

    // The reported total is required (DOT DTA-1); breakdown fields are not (D4).
    $arrMissing = manualEntryPayload();
    unset($arrMissing['total_visitors']);
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), $arrMissing)->assertSessionHasErrors('total_visitors');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload(['total_visitors' => 90]))
        ->assertSessionHasErrors(['party_male', 'residence'])
        ->assertSessionDoesntHaveErrors('party_adults');

    expect(MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->exists())->toBeFalse();
    expect(array_keys(ManualReportForm::rules()))->toBe(array_keys(ManualReportForm::fields()));
});

test('a paper draft cannot be submitted once its establishment has switched to Online iTOUR', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Switching Inn');
    $objReport = manualEntryReport($objListing, MonthlyReportStatus::Draft, 25);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.submit', $objReport))->assertSessionHas('toast_tone', 'danger');

    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);
});

// --- One report per establishment per month ---

test('an establishment keeps one report per month — a submitted month cannot be re-encoded or duplicated', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Paper Inn');
    $objReport = manualEntryReport($objListing, MonthlyReportStatus::Submitted, 30, ReportSubmissionSource::ManualPaper, $objLgu);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload())->assertSessionHas('toast_tone', 'danger');

    expect(MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->count())->toBe(1);
    expect($objReport->fresh()->mar_total_visitors)->toBe(30);

    // The database itself refuses a second row for the same establishment and month.
    expect(fn () => manualEntryReport($objListing, MonthlyReportStatus::Draft, 1))->toThrow(UniqueConstraintViolationException::class);
});

test('a month already reported online is not re-encoded on paper after the establishment switches to Manual/Paper', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Former Online Inn');
    manualEntryReport($objListing, MonthlyReportStatus::Submitted, 12, ReportSubmissionSource::Digital);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload())->assertSessionHas('toast_tone', 'danger');

    $objOnly = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objOnly->mar_submission_source)->toBe(ReportSubmissionSource::Digital);
    expect($objOnly->mar_total_visitors)->toBe(12);
});

// --- Municipality scoping and forged IDs ---

test('an LGU cannot encode, view, or submit paper reports for another municipality (403 and a security log)', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objBaganga = manualEntryMunicipality('Baganga', 'BAG');
    $objMatiLgu = manualEntryLgu($objMati);
    $objBagangaListing = manualEntryEstablishment($objBaganga, 'Baganga Paper Lodge');
    $objBagangaDraft = manualEntryReport(manualEntryEstablishment($objBaganga, 'Baganga Draft Inn'), MonthlyReportStatus::Draft, 9);

    test()->actingAs($objMatiLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objBagangaListing, 'period' => '2026-09']))->assertForbidden();
    test()->actingAs($objMatiLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objBagangaListing), manualEntryPayload())->assertForbidden();
    test()->actingAs($objMatiLgu)->get(route('lgu.monthlyReports.show', $objBagangaDraft))->assertForbidden();
    test()->actingAs($objMatiLgu)->patch(route('lgu.monthlyReports.submit', $objBagangaDraft))->assertForbidden();

    expect(MonthlyArrivalReport::query()->where('lst_id', $objBagangaListing->lst_id)->exists())->toBeFalse();
    expect($objBagangaDraft->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);
    expect(SecurityLog::query()->where('usr_id', $objMatiLgu->usr_id)->where('sec_event_type', 'access_denied')->count())->toBeGreaterThanOrEqual(2);
});

test('forged establishment, municipality, source, status, and submitter fields are ignored', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objBaganga = manualEntryMunicipality('Baganga', 'BAG');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Paper Inn');
    $objOtherListing = manualEntryEstablishment($objBaganga, 'Baganga Paper Lodge');
    $objOtherUser = User::factory()->create();

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload([
        'listing_id' => $objOtherListing->lst_id,
        'municipality_id' => $objBaganga->mun_id,
        'submission_source' => ReportSubmissionSource::Digital->value,
        'status' => MonthlyReportStatus::Verified->value,
        'submitted_by' => $objOtherUser->usr_id,
        'verified_by' => $objOtherUser->usr_id,
        'mar_total_visitors' => 999999,
    ]))->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->sole();
    expect($objReport->lst_id)->toBe($objListing->lst_id);
    expect($objReport->mun_id)->toBe($objMati->mun_id);
    expect($objReport->mar_submission_source)->toBe(ReportSubmissionSource::ManualPaper);
    expect($objReport->mar_status)->toBe(MonthlyReportStatus::Draft);
    expect($objReport->mar_submitted_by)->toBeNull();
    expect($objReport->mar_verified_by)->toBeNull();
    expect($objReport->mar_total_visitors)->toBe(100);
});

test('destinations never have Manual Entry (404)', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objDestination = manualEntryEstablishment($objMati, 'Mati Falls', ['lst_category' => 'destinations', 'lst_status' => 'Active']);

    test()->actingAs(manualEntryLgu($objMati))->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objDestination, 'period' => '2026-09']))->assertNotFound();
});

// --- Municipal Reports: verified only, missing is never zero ---

test('municipal totals count Verified reports only, and show "X of Y establishments verified"', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    manualEntryReport(manualEntryEstablishment($objMati, 'Verified Paper Inn'), MonthlyReportStatus::Verified, 10, ReportSubmissionSource::ManualPaper, $objLgu);
    manualEntryReport(manualEntryOnlineEstablishment($objMati, 'Verified Online Resort'), MonthlyReportStatus::Verified, 20, ReportSubmissionSource::Digital);
    manualEntryReport(manualEntryEstablishment($objMati, 'Draft Paper Inn'), MonthlyReportStatus::Draft, 100);
    manualEntryReport(manualEntryOnlineEstablishment($objMati, 'Submitted Resort'), MonthlyReportStatus::Submitted, 1000, ReportSubmissionSource::Digital);
    manualEntryReport(manualEntryOnlineEstablishment($objMati, 'For Review Resort'), MonthlyReportStatus::ForReview, 2000, ReportSubmissionSource::Digital);
    manualEntryReport(manualEntryOnlineEstablishment($objMati, 'For Correction Resort'), MonthlyReportStatus::ForCorrection, 4000, ReportSubmissionSource::Digital);
    manualEntryEstablishment($objMati, 'Missing Report Inn');

    $objResponse = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.show', '2026-09'));

    $objResponse->assertOk()->assertSee('2 of 7 establishments verified');
    $arrSummary = $objResponse->viewData('summary');
    expect($arrSummary['verifiedTotal'])->toBe(30);
    expect($arrSummary['verifiedCount'])->toBe(2);
    expect($arrSummary['notSubmittedCount'])->toBe(1);
    expect($arrSummary['canSubmit'])->toBeFalse();
});

test('consolidating sums Verified reports only and never turns a missing report into a zero row', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    manualEntryReport(manualEntryEstablishment($objMati, 'Verified Paper Inn'), MonthlyReportStatus::Verified, 10, ReportSubmissionSource::ManualPaper, $objLgu);
    manualEntryReport(manualEntryOnlineEstablishment($objMati, 'Verified Online Resort'), MonthlyReportStatus::Verified, 20, ReportSubmissionSource::Digital);
    $objMissing = manualEntryEstablishment($objMati, 'Missing Report Inn');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09'])
        ->assertRedirect(route('lgu.monthlyReports.municipal.show', '2026-09'));

    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    expect($objMunicipalReport->mrp_total_arrivals)->toBe(30);
    expect(MonthlyArrivalReport::query()->where('lst_id', $objMissing->lst_id)->exists())->toBeFalse();
    expect(MonthlyArrivalReport::query()->where('mrp_id', $objMunicipalReport->mrp_id)->count())->toBe(2);
});

test('an unsubmitted paper draft keeps the month from being sent to PTO', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    manualEntryReport(manualEntryEstablishment($objMati, 'Verified Paper Inn'), MonthlyReportStatus::Verified, 10, ReportSubmissionSource::ManualPaper, $objLgu);
    manualEntryReport(manualEntryEstablishment($objMati, 'Draft Paper Inn'), MonthlyReportStatus::Draft, 100);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09'])->assertSessionHas('toast_tone', 'danger');

    expect(MunicipalReport::query()->where('mun_id', $objMati->mun_id)->exists())->toBeFalse();
});

// --- Navigation ---

test('the LGU sidebar Reports section has Monthly Reports, Encode Report, Municipal Reports, and Official DOT Reports', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');

    test()->actingAs(manualEntryLgu($objMati))->get(route('lgu.monthlyReports.manualEntry.index'))
        ->assertOk()
        ->assertSee('Monthly Reports')
        ->assertSee('Encode Report')
        ->assertSee('Official DOT Reports')
        ->assertDontSee('Establishment Submissions')
        ->assertSee(route('lgu.monthlyReports.index'), false)
        ->assertSee(route('lgu.monthlyReports.municipal'), false)
        ->assertSee(route('lgu.monthlyReports.manualEntry.index'), false)
        ->assertSee(route('lgu.monthlyReports.officialReports'), false);
});

// --- D4: incomplete paper breakdowns ---

test('a paper report with an incomplete breakdown keeps its reported total and shows Not Specified on the official report', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Partial Paper Inn');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [
        'period_month' => '2026-09',
        'intent' => 'draft',
        'total_visitors' => 50,
        'party_male' => 20, 'party_female' => 10,
        'res_this_mun_total' => 45,
    ])->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objReport->only(['mar_total_visitors', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign']))
        ->toBe(['mar_total_visitors' => 50, 'mar_party_male' => 20, 'mar_party_female' => 10, 'mar_party_local' => 45, 'mar_party_foreign' => 0]);

    $arrRow = OfficialReportBuilder::breakdownRows(collect([$objReport->load('listing.categoryRecord')]))->first();
    expect(OfficialReportBuilder::validateColumnSums(collect([$arrRow])))->toBe([])
        ->and(OfficialReportBuilder::unspecifiedCounts($arrRow))->toBe(['sex' => 20, 'residence' => 5]);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.preview', $objReport))
        ->assertOk()
        ->assertSee('<th>Not Specified</th>', false)
        ->assertSee('<table class="report-table report-table--wide">', false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))
        ->assertOk()
        ->assertSee('name="total_visitors"', false)
        ->assertSee('value="50"', false);
});

test('the paper breakdown rule is shared with the LGU correction form', function () {
    expect(ManualReportForm::breakdownErrors(['total_visitors' => 10, 'party_male' => 6, 'party_female' => 3]))->toBe([])
        // Obsolete age keys are not checked and not stored.
        ->and(ManualReportForm::breakdownErrors(['total_visitors' => 10, 'party_adults' => 8, 'party_children' => 3]))->toBe([])
        ->and(ManualReportForm::figures(['total_visitors' => 10, 'party_adults' => 8, 'party_children' => 3, 'party_seniors' => 1]))
        ->not->toHaveKeys(['mar_party_adults', 'mar_party_children', 'mar_party_seniors'])
        ->and(array_keys(ManualReportForm::fields()))->not->toContain('party_adults')
        ->and(array_keys(ManualReportForm::groups()))->not->toContain('By age group')
        ->and(ManualReportForm::figures(['total_visitors' => 7, 'party_male' => 2]))
        ->toMatchArray(['mar_total_visitors' => 7, 'mar_party_male' => 2, 'mar_party_female' => 0]);
});

// --- Manual Entry usability (QA Phase 2): presentation only, same rules and data ---

test('Manual Entry lists every problem in an error summary linked to its box, and marks the boxes invalid', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Summary Inn');
    $strFormUrl = route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']);

    // A box that is not a whole number.
    test()->actingAs($objLgu)->from($strFormUrl)
        ->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload(['res_foreign_total' => 'many']))
        ->assertRedirect($strFormUrl);

    test()->actingAs($objLgu)->get($strFormUrl)
        ->assertOk()
        ->assertSee('data-error-summary', false)
        ->assertSee('href="#res_foreign_total"', false)
        ->assertSee('id="res_foreign_total-error"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('data-breakdown-check', false);

    // Breakdowns larger than the total: each message links to its section or box.
    test()->actingAs($objLgu)->from($strFormUrl)
        ->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload(['total_visitors' => 90]))
        ->assertRedirect($strFormUrl);

    test()->actingAs($objLgu)->get($strFormUrl)
        ->assertOk()
        ->assertSee('href="#residence-breakdown"', false)
        ->assertSee('id="residence-breakdown"', false)
        ->assertDontSee('href="#party_adults"', false)
        ->assertSee('href="#party_male"', false);

    expect(MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->exists())->toBeFalse();
});

test('Manual Entry keeps a blank box blank and an entered 0 as 0, with the same stored figures as before', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Blank Zero Inn');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [
        'period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 20,
        'res_this_mun_male' => 0, 'res_this_mun_female' => 12, 'res_this_mun_total' => 12,
        'res_foreign_total' => '',
    ])->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objReport->mar_res_this_mun_male)->toBe(0);
    expect($objReport->mar_res_this_mun_total)->toBe(12);
    expect($objReport->mar_res_foreign_total)->toBeNull();
    expect($objReport->mar_res_other_prov_male)->toBeNull();
    expect($objReport->mar_total_visitors)->toBe(20);
    expect($objReport->mar_status)->toBe(MonthlyReportStatus::Draft);

    $strPage = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))->assertOk()->getContent();
    expect($strPage)->toMatch('/id="res_this_mun_male"[^>]*value="0"/s');
    expect($strPage)->toMatch('/id="res_foreign_total"[^>]*value=""/s');
    expect($strPage)->toContain('Both buttons save a draft.');
    expect($strPage)->toContain('data-button-label');
});

// --- Place-of-residence Total calculated as Male + Female (resources/js/manual_entry_form.js) ---

test('a residence Total calculated in the form as Male + Female stores the same figures as the server\'s own default', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objCalculated = manualEntryEstablishment($objMati, 'Calculated Total Inn');
    $objBlank = manualEntryEstablishment($objMati, 'Blank Total Inn');
    $arrPayload = ['period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 300, 'res_this_mun_male' => 123, 'res_this_mun_female' => 43, 'res_other_prov_male' => 100, 'res_other_prov_female' => 0];

    // As the form submits it (the read-only Total boxes filled in) ...
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objCalculated), [...$arrPayload, 'res_this_mun_total' => 166, 'res_other_prov_total' => 100])
        ->assertSessionHasNoErrors();
    // ... and with the Total boxes blank (no JavaScript).
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objBlank), $arrPayload)
        ->assertSessionHasNoErrors();

    $arrColumns = ['mar_res_this_mun_male', 'mar_res_this_mun_female', 'mar_res_this_mun_total', 'mar_res_other_prov_total', 'mar_res_foreign_total', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign', 'mar_total_visitors'];
    $arrCalculated = MonthlyArrivalReport::query()->where('lst_id', $objCalculated->lst_id)->sole()->only($arrColumns);

    expect($arrCalculated)->toBe([
        'mar_res_this_mun_male' => 123, 'mar_res_this_mun_female' => 43, 'mar_res_this_mun_total' => 166,
        'mar_res_other_prov_total' => 100, 'mar_res_foreign_total' => null,
        'mar_party_male' => 223, 'mar_party_female' => 43, 'mar_party_local' => 266, 'mar_party_foreign' => 0,
        'mar_total_visitors' => 300,
    ])->and(MonthlyArrivalReport::query()->where('lst_id', $objBlank->lst_id)->sole()->only($arrColumns))->toBe($arrCalculated);
});

test('the derived Grand Total by sex the form submits saves exactly what the server derives on its own', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $arrColumns = ['mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign', 'mar_res_this_mun_total', 'mar_res_other_mun_total', 'mar_res_other_prov_total', 'mar_res_foreign_total', 'mar_total_visitors'];
    $arrCases = [
        'fully populated' => [['res_this_mun_male' => 1, 'res_this_mun_female' => 5, 'res_other_mun_male' => 2, 'res_other_mun_female' => 6, 'res_other_prov_male' => 3, 'res_other_prov_female' => 7, 'res_foreign_male' => 4, 'res_foreign_female' => 8], ['party_male' => 10, 'party_female' => 26]],
        'partial' => [['res_this_mun_male' => 10, 'res_other_mun_female' => 5, 'res_other_prov_female' => 0], ['party_male' => 10, 'party_female' => 5]],
        'zeros' => [['res_this_mun_male' => 0, 'res_this_mun_female' => 0], ['party_male' => 0, 'party_female' => 0]],
        'all blank' => [[], ['party_male' => '', 'party_female' => '']],
    ];

    foreach ($arrCases as $strCase => [$arrResidence, $arrDerived]) {
        // The residence Totals as the form fills them in.
        foreach (['this_mun', 'other_mun', 'other_prov', 'foreign'] as $strGroup) {
            $arrParts = array_filter([$arrResidence["res_{$strGroup}_male"] ?? null, $arrResidence["res_{$strGroup}_female"] ?? null], fn ($mixValue) => $mixValue !== null);
            $arrResidence["res_{$strGroup}_total"] = $arrParts === [] ? '' : array_sum($arrParts);
        }

        $arrPayload = ['period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 100, ...$arrResidence];
        $objWithDerived = manualEntryEstablishment($objMati, "Derived {$strCase}");
        $objWithoutSex = manualEntryEstablishment($objMati, "Server {$strCase}");

        test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objWithDerived), [...$arrPayload, ...$arrDerived])->assertSessionHasNoErrors();
        test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objWithoutSex), $arrPayload)->assertSessionHasNoErrors();

        expect(MonthlyArrivalReport::query()->where('lst_id', $objWithDerived->lst_id)->sole()->only($arrColumns))
            ->toBe(MonthlyArrivalReport::query()->where('lst_id', $objWithoutSex->lst_id)->sole()->only($arrColumns), $strCase);
    }

    $objFull = MonthlyArrivalReport::query()->where('lst_id', Listing::query()->where('lst_name', 'Derived fully populated')->value('lst_id'))->sole();
    expect($objFull->only(['mar_party_male', 'mar_party_female']))->toBe(['mar_party_male' => 10, 'mar_party_female' => 26]);
});

test('the server rules for the Grand Total by sex are unchanged (for requests not sent by the form)', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Server Rule Inn');
    $strFormUrl = route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']);
    $arrPayload = ['period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 200, 'res_this_mun_male' => 123, 'res_this_mun_female' => 43, 'res_this_mun_total' => 166];

    // Less than the residence groups' Male: refused, as before.
    test()->actingAs($objLgu)->from($strFormUrl)
        ->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [...$arrPayload, 'party_male' => 100])
        ->assertSessionHasErrors(['party_male']);

    // Given for Male, blank for Female: Male as given, Female from the residence groups.
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [...$arrPayload, 'party_male' => 150, 'party_female' => ''])
        ->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objReport->only(['mar_party_male', 'mar_party_female', 'mar_res_this_mun_total']))
        ->toBe(['mar_party_male' => 150, 'mar_party_female' => 43, 'mar_res_this_mun_total' => 166]);

    // The saved figure comes back as saved, in a read-only box (kept by the form's script until a residence figure is edited).
    $strPage = test()->actingAs($objLgu)->get($strFormUrl)->assertOk()->getContent();
    expect($strPage)->toMatch('/<input[^>]*id="party_male"[^>]*value="150"[^>]*\sreadonly\s/s');
});

test('Manual Entry and Correct Report show read-only, calculated Totals for each residence group and the Grand Total by sex, with no override', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objNewListing = manualEntryEstablishment($objMati, 'Total Note Inn');
    $objReport = manualEntryReport(manualEntryEstablishment($objMati, 'Correct Total Inn'), MonthlyReportStatus::ForReview, 20);

    $arrPages = [
        'Manual Entry' => route('lgu.monthlyReports.manualEntry', ['listing' => $objNewListing, 'period' => '2026-09']),
        'Correct Report' => route('lgu.monthlyReports.edit', $objReport),
    ];

    foreach ($arrPages as $strForm => $strUrl) {
        $strPage = test()->actingAs($objLgu)->get($strUrl)
            ->assertOk()
            ->assertSee('id="residence-total-note"', false)
            ->assertSee('Each group\'s Total is calculated from its Male and Female: their sum, or the one figure entered. It can\'t be typed.', false)
            ->assertDontSee('data-total-override', false)
            ->assertDontSee('Paper report gives a different total')
            ->getContent();

        // Residence Totals: read-only in the page itself, still submitted (named) so the saved figure is what was shown.
        foreach (['this_mun', 'other_mun', 'other_prov', 'foreign'] as $strGroup) {
            expect($strPage)->toMatch("/<input[^>]*id=\"res_{$strGroup}_total\"[^>]*name=\"res_{$strGroup}_total\"[^>]*data-part=\"total\"[^>]*residence-total-note[^>]*\sreadonly\s[^>]*read-only:bg-sand-50/s", "{$strForm}: {$strGroup}");
        }

        // Residence Male / Female stay editable.
        expect($strPage)->not->toMatch('/<input[^>]*id="res_this_mun_male"[^>]*\sreadonly[\s>]/U', $strForm)
            ->and($strPage)->not->toMatch('/<input[^>]*id="res_this_mun_female"[^>]*\sreadonly[\s>]/U', $strForm);

        // Grand Total by sex: derived, read-only Male and Female (submitted) and Total (no name, never submitted).
        expect($strPage)->toMatch('/<input[^>]*id="party_male"[^>]*name="party_male"[^>]*sex-total-note[^>]*\sreadonly\s[^>]*read-only:bg-sand-50/s', $strForm)
            ->and($strPage)->toMatch('/<input[^>]*id="party_female"[^>]*name="party_female"[^>]*sex-total-note[^>]*\sreadonly\s[^>]*read-only:bg-sand-50/s', $strForm)
            ->and($strPage)->toMatch('/<input id="party_total" type="number" placeholder="—" readonly data-sex-total aria-describedby="sex-total-note"/', $strForm)
            ->and($strPage)->not->toMatch('/<input[^>]*name="party_total"/', $strForm)
            ->and($strPage)->toContain('id="sex-total-note"')
            ->and($strPage)->toContain('Calculated from the place-of-residence figures above')
            ->and($strPage)->not->toContain('Leave blank to use the Male and Female figures');

        // No age groups.
        expect($strPage)->not->toContain('By age group')
            ->and($strPage)->not->toContain('party_adults')
            ->and($strPage)->not->toContain('data-breakdown-group="age"')
            ->and($strPage)->not->toMatch('/>\s*(Adults|Children|Seniors)\s*</', $strForm);
    }
});

test('the server still saves a residence Total as submitted (e.g. a paper total saved earlier), also when it is more than Male + Female or one of them is blank', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Paper Total Inn');
    $strFormUrl = route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [
        'period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 200,
        'res_this_mun_male' => 20, 'res_this_mun_female' => 25, 'res_this_mun_total' => 50,
        'res_other_prov_male' => 25, 'res_other_prov_female' => '', 'res_other_prov_total' => 60,
    ])->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objReport->only(['mar_res_this_mun_male', 'mar_res_this_mun_female', 'mar_res_this_mun_total', 'mar_res_other_prov_male', 'mar_res_other_prov_female', 'mar_res_other_prov_total', 'mar_party_male', 'mar_party_female']))
        ->toBe([
            'mar_res_this_mun_male' => 20, 'mar_res_this_mun_female' => 25, 'mar_res_this_mun_total' => 50,
            'mar_res_other_prov_male' => 25, 'mar_res_other_prov_female' => null, 'mar_res_other_prov_total' => 60,
            'mar_party_male' => 45, 'mar_party_female' => 25,
        ]);

    // The saved figures come back unchanged when the report is opened again.
    $strPage = test()->actingAs($objLgu)->get($strFormUrl)->assertOk()->getContent();
    expect($strPage)->toMatch('/id="res_this_mun_total"[^>]*value="50"/s')
        ->and($strPage)->toMatch('/id="res_other_prov_female"[^>]*value=""/s')
        ->and($strPage)->toMatch('/id="res_other_prov_total"[^>]*value="60"/s');

    // A Total less than Male + Female is still refused, as before.
    test()->actingAs($objLgu)->from($strFormUrl)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [
        'period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 200,
        'res_this_mun_male' => 20, 'res_this_mun_female' => 25, 'res_this_mun_total' => 40,
    ])->assertSessionHasErrors(['res_this_mun_total']);
});

test('the report review pages and the official report preview show no age groups', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'No Ages Inn');
    $objReport = manualEntryReport($objListing, MonthlyReportStatus::ForReview, 12);

    $arrPages = [
        'LGU report page' => route('lgu.monthlyReports.show', $objReport),
        'LGU report preview' => route('lgu.monthlyReports.preview', $objReport),
        'LGU reports list (with its modal)' => route('lgu.monthlyReports.index', ['period' => '2026-09']),
        'LGU municipal page' => route('lgu.monthlyReports.municipal.show', '2026-09'),
    ];

    foreach ($arrPages as $strPage => $strUrl) {
        $strContent = test()->actingAs($objLgu)->get($strUrl)->assertOk()->getContent();

        expect($strContent)->not->toMatch('/age group|age not specified/i', $strPage)
            ->and($strContent)->not->toMatch('/>\s*(Adults|Children|Kids|Seniors)\s*</', $strPage)
            ->and($strContent)->not->toContain('mar_party_adults', $strPage);
    }
});
