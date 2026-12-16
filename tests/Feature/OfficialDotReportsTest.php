<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the Official DOT Reports pages (Establishment: Monthly
 * Tourist Arrival Report; LGU: Municipal Tourist Arrival Report; PTO:
 * Provincial Tourist Arrival Report): report and month selection, official
 * versus working copy, missing reports shown as gaps (never zero), the
 * preview on the form's own page, the PDF and Excel downloads, role and
 * municipality boundaries, export logging, the entry points on the
 * existing report pages, and that viewing or downloading never changes a
 * report's status.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// Own prefixed helpers, so this file runs on its own (Pest shares top-level
// functions across files only when the whole suite is loaded).

function dotMunicipality(string $strName = 'City of Mati', string $strCode = 'MATI'): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function dotListing(Municipality $objMunicipality, string $strName, ReportingMethod $objMethod = ReportingMethod::OnlineItour): Listing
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
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ]);
    $objListing->forceFill(['lst_reporting_mode' => $objMethod])->save();

    return $objListing;
}

function dotStaff(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $objListing->lst_name,
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

function dotLgu(Municipality $objMunicipality): User
{
    return User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objMunicipality->mun_id)->first()
        ?? User::factory()->create([
            'usr_role' => UserRole::Lgu,
            'usr_organization_name' => "{$objMunicipality->mun_name} Tourism Office",
            'usr_organization_subtitle' => $objMunicipality->mun_name,
            'mun_id' => $objMunicipality->mun_id,
        ]);
}

function dotPto(): User
{
    return User::query()->where('usr_role', UserRole::PtoAdministrator)->first()
        ?? User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_organization_name' => 'Provincial Tourism Office', 'usr_organization_subtitle' => 'Province of Davao Oriental']);
}

/**
 * An online establishment with August 2026 arrivals and its saved monthly
 * draft (18 visitors, partial breakdown).
 *
 * @return array{0: Listing, 1: User, 2: MonthlyArrivalReport}
 */
function dotEstablishmentMonth(string $strName = 'Dahican Cove Resort'): array
{
    $objListing = dotListing(dotMunicipality(), $strName);
    $objUser = dotStaff($objListing);

    $objListing->arrivals()->forceCreate([
        'arr_source' => ArrivalSource::Staff, 'arr_status' => ArrivalStatus::Recorded, 'arr_date' => '2026-08-01', 'arr_visit_type' => 'Daytour', 'arr_party_size' => 3,
        'arr_res_this_mun_male' => 1, 'arr_res_this_mun_female' => 1, 'arr_res_this_mun_total' => 2, 'arr_res_foreign_male' => 1, 'arr_res_foreign_total' => 1,
        'arr_party_male' => 2, 'arr_party_female' => 1, 'arr_party_local' => 2, 'arr_party_foreign' => 1,
    ]);
    $objListing->arrivals()->forceCreate([
        'arr_source' => ArrivalSource::Staff, 'arr_status' => ArrivalStatus::Recorded, 'arr_date' => '2026-08-15', 'arr_visit_type' => 'Daytour', 'arr_party_size' => 15,
    ]);

    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-08'])->assertRedirect();

    return [$objListing, $objUser, MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole()];
}

/**
 * An LGU-verified paper report for September 2026.
 */
function dotVerifiedReport(Municipality $objMunicipality, string $strName, int $intTotal): MonthlyArrivalReport
{
    $objLgu = dotLgu($objMunicipality);
    $objListing = dotListing($objMunicipality, $strName, ReportingMethod::ManualPaper);

    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objMunicipality->mun_id, 'mar_period_month' => '2026-09-01',
        'mar_submission_source' => ReportSubmissionSource::ManualPaper, 'mar_status' => MonthlyReportStatus::Verified,
        'mar_total_visitors' => $intTotal, 'mar_submitted_by' => $objLgu->usr_id, 'mar_submitted_at' => now(),
        'mar_verified_by' => $objLgu->usr_id, 'mar_verified_at' => now(),
        'mar_res_this_mun_total' => $intTotal, 'mar_party_local' => $intTotal,
    ]);
}

/**
 * The LGU's Submit to PTO for September 2026, then (optionally) the PTO's Verify.
 */
function dotConsolidate(Municipality $objMunicipality, bool $blnApprove = true): MunicipalReport
{
    test()->actingAs(dotLgu($objMunicipality))->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09'])->assertRedirect();
    $objReport = MunicipalReport::query()->where('mun_id', $objMunicipality->mun_id)->whereDoesntHave('supersededBy')->sole();

    if ($blnApprove) {
        test()->actingAs(dotPto())->patch(route('pto.municipalReports.approve', $objReport))->assertRedirect();
    }

    return $objReport->fresh();
}

// --- Entry points ---

test('the LGU and PTO report pages link to Official DOT Reports; establishments have none and keep the form in each monthly report', function () {
    [$objListing, $objUser] = dotEstablishmentMonth();

    expect(Route::has('establishment.arrivals.officialReports'))->toBeFalse();
    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly'))
        ->assertOk()->assertDontSee('Official DOT Reports');
    test()->actingAs(dotLgu(dotMunicipality()))->get(route('lgu.monthlyReports.municipal'))
        ->assertOk()->assertSee('Official DOT Reports')->assertSee(route('lgu.monthlyReports.officialReports'), false);
    test()->actingAs(dotPto())->get(route('pto.monthlyReports.index'))
        ->assertOk()->assertSee('Official DOT Reports')->assertSee(route('pto.monthlyReports.officialReports'), false);
});

// --- Establishment: Monthly Tourist Arrival Report ---

test('the monthly report page offers its own form and marks an unverified report as a working copy', function () {
    [, $objUser, $objReport] = dotEstablishmentMonth();
    dotEstablishmentMonth('Other Bay Inn');

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()
        ->assertSee('Monthly Tourist Arrival Report (official DOT form)')
        ->assertSee('August 2026')
        ->assertSee('Working copy — not yet approved')
        ->assertSee(route('establishment.arrivals.monthly.dtaOne.preview', $objReport), false)
        ->assertSee(route('establishment.arrivals.monthly.dtaOne.pdf', $objReport), false)
        ->assertSee(route('establishment.arrivals.monthly.dtaOne', $objReport), false)
        ->assertDontSee('Other Bay Inn');
});

test('the establishment preview and PDF of a working copy are marked, logged, and change nothing', function () {
    [, $objUser, $objReport] = dotEstablishmentMonth();
    $strUpdatedBefore = (string) $objReport->fresh()->mar_updated_at;

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne.preview', $objReport))
        ->assertOk()
        ->assertSee('Form DTA-1')
        ->assertSee('Tourism Attraction Visitor Record')
        ->assertSee('WORKING COPY — NOT YET APPROVED (status: Draft)')
        ->assertSee('Note: Total number must be reported. Sex and Residence entries are optional.')
        ->assertSee('A4 portrait')
        ->assertSee('Dahican Cove Resort');

    $objPdf = test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne.pdf', $objReport));
    $objPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($objPdf->headers->get('content-disposition'))->toContain('_Monthly-Tourist-Arrival-Report_2026-08_WORKING-COPY.pdf')
        ->and(substr($objPdf->getContent(), 0, 4))->toBe('%PDF');

    $objLog = OperationLog::query()->where('opl_action', 'export_report')->sole();
    expect($objLog->opl_new_values['format'])->toBe('pdf')
        ->and($objLog->opl_new_values['working_copy'])->toBeTrue()
        ->and($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft)
        ->and((string) $objReport->fresh()->mar_updated_at)->toBe($strUpdatedBefore);
});

test('an LGU-verified establishment report is shown and downloaded as the official report', function () {
    [, $objUser, $objReport] = dotEstablishmentMonth();
    $objReport->forceFill(['mar_status' => MonthlyReportStatus::Verified, 'mar_verified_at' => now()])->save();

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()->assertSee('Official report')->assertDontSee('Working copy — not yet approved')
        // The verified banner opens the form itself.
        ->assertSee('href="'.route('establishment.arrivals.monthly.dtaOne.preview', $objReport).'" class="rounded-sm bg-primary-700', false);
    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne.preview', $objReport))
        ->assertOk()->assertDontSee('WORKING COPY');

    $objPdf = test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne.pdf', $objReport));
    expect($objPdf->headers->get('content-disposition'))->toContain('_Monthly-Tourist-Arrival-Report_2026-08.pdf')
        ->and($objPdf->headers->get('content-disposition'))->not->toContain('WORKING-COPY')
        ->and($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Verified);
});

test('another establishment cannot preview or download the report, and the attempt is security-logged', function () {
    [, , $objReport] = dotEstablishmentMonth();
    [, $objIntruder] = dotEstablishmentMonth('Other Bay Inn');

    test()->actingAs($objIntruder)->get(route('establishment.arrivals.monthly.dtaOne.preview', $objReport))->assertForbidden();
    test()->actingAs($objIntruder)->get(route('establishment.arrivals.monthly.dtaOne.pdf', $objReport))->assertForbidden();

    expect(SecurityLog::query()->where('usr_id', $objIntruder->usr_id)->where('sec_event_type', 'access_denied')->count())->toBe(2)
        ->and(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);
});

test('a paper report has no daily records, so the establishment report is shown as not available', function () {
    $objListing = dotListing(dotMunicipality(), 'Paper Lodge', ReportingMethod::ManualPaper);
    $objUser = dotStaff($objListing);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id, 'mar_period_month' => '2026-08-01',
        'mar_submission_source' => ReportSubmissionSource::ManualPaper, 'mar_status' => MonthlyReportStatus::ForReview,
        'mar_total_visitors' => 40, 'mar_submitted_by' => $objUser->usr_id, 'mar_submitted_at' => now(),
    ]);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()->assertSee('Not available')->assertDontSee(route('establishment.arrivals.monthly.dtaOne.preview', $objReport), false);
    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne.preview', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne.pdf', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
});

test('the establishment sidebar has no Official DOT Reports item, only Monthly Reports', function () {
    $objUser = dotStaff(dotListing(dotMunicipality(), 'New Inn'));

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly'))
        ->assertOk()->assertSee('Monthly Reports')->assertDontSee('Official DOT Reports');
});

// --- LGU: Municipal Tourist Arrival Report ---

test('the LGU page shows a working copy until the PTO verifies the municipal report, then the official report', function () {
    $objMati = dotMunicipality();
    $objLgu = dotLgu($objMati);
    dotVerifiedReport($objMati, 'Blue Lagoon Resort', 10);
    dotListing($objMati, 'Silent Inn', ReportingMethod::ManualPaper);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.officialReports', ['period' => '2026-09']))
        ->assertOk()
        ->assertSee('Municipal Tourist Arrival Report')
        ->assertDontSee('DTA-2M')
        ->assertSee('Working copy — not yet approved')
        ->assertSee('1 verified of 2 establishments')
        ->assertSee('1 establishment(s) have no report for this month. They are not listed and are not counted as zero.')
        ->assertSee(route('lgu.monthlyReports.municipal.dta.preview', '2026-09'), false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta.preview', '2026-09'))
        ->assertOk()->assertSee('Form DTA-2M')->assertSee('WORKING COPY — NOT YET APPROVED')->assertSee('Blue Lagoon Resort');

    $objMunicipalReport = dotConsolidate($objMati);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.officialReports', ['period' => '2026-09']))
        ->assertOk()->assertSee('Official report')->assertDontSee('Working copy — not yet approved');

    $objPdf = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta.pdf', '2026-09'));
    $objPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($objPdf->headers->get('content-disposition'))->toContain('Municipal-Tourist-Arrival-Report_City-of-Mati_2026-09.pdf')
        ->and($objMunicipalReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_APPROVED)
        ->and(OperationLog::query()->where('opl_action', 'export_report')->where('usr_id', $objLgu->usr_id)->get()->last()->opl_new_values['working_copy'])->toBeFalse();
});

test('an LGU only ever sees its own municipality, and a month without verified reports is not available', function () {
    $objMati = dotMunicipality();
    $objBaganga = dotMunicipality('Baganga', 'BAG');
    dotVerifiedReport($objMati, 'Blue Lagoon Resort', 10);
    dotVerifiedReport($objBaganga, 'Baganga Bay Resort', 6);

    test()->actingAs(dotLgu($objBaganga))->get(route('lgu.monthlyReports.municipal.dta.preview', '2026-09'))
        ->assertOk()->assertSee('Baganga Bay Resort')->assertDontSee('Blue Lagoon Resort');

    test()->actingAs(dotLgu($objMati))->get(route('lgu.monthlyReports.officialReports', ['period' => '2026-07']))
        ->assertOk()->assertSee('Not available')->assertSee('There are no verified establishment reports for July 2026 yet.');
    test()->actingAs(dotLgu($objMati))->get(route('lgu.monthlyReports.municipal.dta.preview', '2026-07'))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs(dotLgu($objMati))->get(route('lgu.monthlyReports.municipal.dta.pdf', '2026-07'))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
});

// --- PTO: Provincial Tourist Arrival Report ---

test('the PTO page uses only PTO-verified reports and lists the LGUs still missing', function () {
    $objMati = dotMunicipality();
    $objBaganga = dotMunicipality('Baganga', 'BAG');
    dotMunicipality('Boston', 'BOS');
    dotVerifiedReport($objMati, 'Blue Lagoon Resort', 10);
    dotVerifiedReport($objBaganga, 'Baganga Bay Resort', 6);
    dotConsolidate($objMati);
    $objPending = dotConsolidate($objBaganga, false);

    test()->actingAs(dotPto())->get(route('pto.monthlyReports.officialReports', ['period' => '2026-09']))
        ->assertOk()
        ->assertSee('Provincial Tourist Arrival Report')
        ->assertDontSee('DTA-2P')
        ->assertSee('Official report')
        ->assertSee('1 of 3')
        ->assertSee('No PTO-verified report yet (not listed, not counted as zero): Baganga, Boston.');

    test()->actingAs(dotPto())->get(route('pto.monthlyReports.dtaProvincial.preview', ['period' => '2026-09']))
        ->assertOk()
        ->assertSee('Form DTA-2P')
        ->assertSee('VAR-2P')
        ->assertSee('8.5in 13in landscape')
        ->assertSee('Blue Lagoon Resort')
        ->assertDontSee('Baganga Bay Resort')
        ->assertDontSee('WORKING COPY');

    $objPdf = test()->actingAs(dotPto())->get(route('pto.monthlyReports.dtaProvincial.pdf', ['period' => '2026-09']));
    $objPdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($objPdf->headers->get('content-disposition'))->toContain('Provincial-Tourist-Arrival-Report_Davao-Oriental_2026-09.pdf')
        ->and($objPending->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_SUBMITTED);
});

test('a month without PTO-verified reports has no provincial report', function () {
    test()->actingAs(dotPto())->get(route('pto.monthlyReports.officialReports', ['period' => '2026-07']))
        ->assertOk()->assertSee('Not available')->assertSee('No LGU report for July 2026 has been verified by the PTO yet.');
    test()->actingAs(dotPto())->get(route('pto.monthlyReports.dtaProvincial.preview', ['period' => '2026-07']))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs(dotPto())->get(route('pto.monthlyReports.dtaProvincial.pdf', ['period' => '2026-07']))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
});

// --- Role boundaries ---

test('each Official DOT Reports page and its downloads are reachable only by its own role', function () {
    [$objListing, $objUser, $objReport] = dotEstablishmentMonth();
    $objLgu = dotLgu(dotMunicipality());
    $objPto = dotPto();

    test()->actingAs($objUser)->get(route('lgu.monthlyReports.officialReports'))->assertForbidden();
    test()->actingAs($objUser)->get(route('pto.monthlyReports.officialReports'))->assertForbidden();
    test()->actingAs($objUser)->get(route('pto.monthlyReports.dtaProvincial.pdf', ['period' => '2026-09']))->assertForbidden();
    test()->actingAs($objLgu)->get(route('pto.monthlyReports.officialReports'))->assertForbidden();
    test()->actingAs($objLgu)->get(route('establishment.arrivals.monthly.dtaOne.preview', $objReport))->assertForbidden();
    test()->actingAs($objPto)->get(route('lgu.monthlyReports.officialReports'))->assertForbidden();
    test()->actingAs($objPto)->get(route('lgu.monthlyReports.municipal.dta.pdf', '2026-09'))->assertForbidden();

    Auth::logout();

    test()->get(route('lgu.monthlyReports.officialReports'))->assertRedirect(route('login'));
    test()->get(route('pto.monthlyReports.officialReports'))->assertRedirect(route('login'));

    expect(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0)
        ->and($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);
});
