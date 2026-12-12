<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — provincial official report.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Exports\OfficialReportExport;
use App\Models\MonthlyArrivalReport;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;

test('the Provincial Reports Official Report previews as a live Draft when the period is not yet verified', function () {
    $mati = makeMunicipalityFixture('City of Mati', 'MATI');
    $listing = makeEstablishmentListing('City of Mati', 'MATI', 'Provincial Test Resort');
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $mati->mun_id,
        'mar_period_month' => now()->startOfMonth(), 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 10,
        'mar_party_male' => 6, 'mar_party_female' => 4,
        'mar_party_local' => 9, 'mar_party_foreign' => 1,
        'mar_submitted_by' => $pto->usr_id, 'mar_submitted_at' => now(),
    ]);

    $response = test()->actingAs($pto)->get(route('pto.monthlyReports.officialReport', [
        'period' => now()->format('Y-m'), 'municipality_id' => $mati->mun_id,
    ]));

    $response->assertOk();
    $response->assertSee('DRAFT');
    $response->assertSee('Working draft — not approved');
    $response->assertSee('Provincial Test Resort');
});

test('the Provincial Reports Official Report redirects to the frozen Municipal Report once one is Verified for that period', function () {
    $mati = makeMunicipalityFixture('City of Mati', 'MATI');
    $listing = makeEstablishmentListing('City of Mati', 'MATI', 'Already Verified Resort');
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $report = makeMunicipalReport(['mun_id' => $mati->mun_id]);

    $submitter = User::factory()->create(['usr_role' => UserRole::Establishment]);
    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $mati->mun_id,
        'mar_period_month' => $report->mrp_period_start, 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 10,
        'mar_party_male' => 6, 'mar_party_female' => 4,
        'mar_party_local' => 9, 'mar_party_foreign' => 1,
        'mar_submitted_by' => $submitter->usr_id, 'mar_submitted_at' => now(),
        'mrp_id' => $report->mrp_id,
    ]);

    test()->actingAs($pto)->patch(route('pto.municipalReports.approve', $report))->assertRedirect();

    $response = test()->actingAs($pto)->get(route('pto.monthlyReports.officialReport', [
        'period' => $report->mrp_period_start->format('Y-m'), 'municipality_id' => $mati->mun_id,
    ]));

    $response->assertRedirect(route('pto.municipalReports.officialReport', $report));
});

test('a non-PTO user cannot access the Provincial Reports official report routes', function () {
    $mati = makeMunicipalityFixture('City of Mati', 'MATI');
    $lgu = User::factory()->create(['usr_role' => UserRole::Lgu]);

    test()->actingAs($lgu)->get(route('pto.monthlyReports.officialReport', ['municipality_id' => $mati->mun_id]))->assertForbidden();
});

// --- Decision R1: the PTO working draft counts verified reports only ---

/**
 * One establishment report for the current month with the given status
 * and Total (Male + Female = Local + Foreign = Total).
 */
function provincialDraftReport(string $strName, MonthlyReportStatus $enmStatus, int $intTotal): MonthlyArrivalReport
{
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', $strName);
    $objSubmitter = User::factory()->create(['usr_role' => UserRole::Establishment]);

    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id,
        'mar_period_month' => now()->startOfMonth(), 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => $enmStatus, 'mar_total_visitors' => $intTotal,
        'mar_party_male' => $intTotal, 'mar_party_female' => 0,
        'mar_party_local' => $intTotal, 'mar_party_foreign' => 0,
        'mar_submitted_by' => $objSubmitter->usr_id, 'mar_submitted_at' => now(),
    ]);
}

/**
 * A month with one report in every status: only the Verified one (10)
 * may reach the totals.
 */
function provincialDraftMonth(): array
{
    $objMati = makeMunicipalityFixture('City of Mati', 'MATI');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    provincialDraftReport('Verified Resort', MonthlyReportStatus::Verified, 10);
    provincialDraftReport('Submitted Inn', MonthlyReportStatus::Submitted, 200);
    provincialDraftReport('Reviewing Lodge', MonthlyReportStatus::ForReview, 300);
    provincialDraftReport('Correction Cottages', MonthlyReportStatus::ForCorrection, 400);
    provincialDraftReport('Draft Hostel', MonthlyReportStatus::Draft, 500);

    return [$objMati, $objPto, ['period' => now()->format('Y-m'), 'municipality_id' => $objMati->mun_id]];
}

test('the working draft totals count only Verified establishment reports', function () {
    [, $objPto, $arrQuery] = provincialDraftMonth();

    $objResponse = test()->actingAs($objPto)->get(route('pto.monthlyReports.officialReport', $arrQuery))->assertOk();
    $arrReport = $objResponse->viewData('report');
    $arrCountedNames = collect($arrReport['groups'])->flatMap(fn (array $arrGroup) => collect($arrGroup['rows'])->pluck('establishment'))->all();

    expect($arrReport['grand_total']['total'])->toBe(10)
        ->and($arrCountedNames)->toBe(['Verified Resort']);
});

test('Submitted, For Review and For Correction reports are listed as not counted; Drafts are not listed', function () {
    [, $objPto, $arrQuery] = provincialDraftMonth();

    $objResponse = test()->actingAs($objPto)->get(route('pto.monthlyReports.officialReport', $arrQuery))->assertOk();
    $arrNotCounted = $objResponse->viewData('report')['not_counted'];

    expect(collect($arrNotCounted)->pluck('establishment')->all())->toBe(['Correction Cottages', 'Reviewing Lodge', 'Submitted Inn'])
        ->and(collect($arrNotCounted)->pluck('status')->all())->toBe(['For Correction', 'For Review', 'Submitted'])
        ->and(collect($arrNotCounted)->pluck('municipality')->unique()->all())->toBe(['City of Mati'])
        ->and(collect($arrNotCounted)->pluck('note')->unique()->all())->toBe(['Not yet verified — not counted']);

    $objResponse->assertSee('Not yet verified — not counted in the totals above')
        ->assertSee('data-not-counted', false)
        ->assertDontSee('Draft Hostel');
});

test('the working draft is labelled "Working draft — not approved", keeps the DRAFT watermark, and explains what is counted', function () {
    [, $objPto, $arrQuery] = provincialDraftMonth();

    $arrReport = test()->actingAs($objPto)->get(route('pto.monthlyReports.officialReport', $arrQuery))
        ->assertOk()
        ->assertSee('Working draft — not approved')
        ->assertSee('DRAFT')
        ->viewData('report');

    expect($arrReport['is_draft'])->toBeTrue()
        ->and($arrReport['status_label'])->toBe('Working draft — not approved')
        ->and($arrReport['submission_summary'])->toContain('1 of 5 establishments verified by the LGU')
        ->and($arrReport['submission_summary'])->toContain('2 awaiting LGU review and 1 returned for correction are not counted')
        ->and($arrReport['remarks'])->toContain('only establishment reports the LGU has verified')
        ->and($arrReport['verification_code'])->toBeNull();
});

test('the working draft Excel follows the same rule and lists the not-counted reports below the grand total', function () {
    [$objMati, $objPto, $arrQuery] = provincialDraftMonth();
    Excel::fake();

    test()->actingAs($objPto)->get(route('pto.monthlyReports.officialReport.excel', $arrQuery))->assertOk();

    $strFile = sprintf('PTR-%03d-%s.xlsx', $objMati->mun_id, now()->format('Ym'));
    Excel::assertDownloaded($strFile, function (OfficialReportExport $objExport): bool {
        $arrRows = $objExport->collection()->all();
        $intGrandTotalIndex = collect($arrRows)->search(fn (array $arrRow) => ($arrRow[0] ?? null) === 'GRAND TOTAL');
        $arrAfterTotal = array_slice($arrRows, $intGrandTotalIndex + 1);

        return $arrRows[$intGrandTotalIndex][5] === 10
            && collect($arrRows)->take($intGrandTotalIndex)->pluck(0)->contains('Verified Resort')
            && ! collect($arrRows)->take($intGrandTotalIndex)->pluck(0)->contains('Submitted Inn')
            && collect($arrAfterTotal)->pluck(0)->contains('Not yet verified — not counted in the totals above')
            && collect($arrAfterTotal)->pluck(0)->contains('Correction Cottages');
    });
});

test('the working draft PDF downloads with the same verified-only data', function () {
    [, $objPto, $arrQuery] = provincialDraftMonth();

    test()->actingAs($objPto)->get(route('pto.monthlyReports.officialReport.pdf', $arrQuery))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('a frozen Verified municipal report shows no not-counted section and keeps its verification code', function () {
    $objMati = makeMunicipalityFixture('City of Mati', 'MATI');
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Frozen Resort');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $objReport = makeMunicipalReport(['mun_id' => $objMati->mun_id]);
    $objSubmitter = User::factory()->create(['usr_role' => UserRole::Establishment]);

    MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objMati->mun_id,
        'mar_period_month' => $objReport->mrp_period_start, 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 10,
        'mar_party_male' => 6, 'mar_party_female' => 4, 'mar_party_local' => 9, 'mar_party_foreign' => 1,
        'mar_submitted_by' => $objSubmitter->usr_id, 'mar_submitted_at' => now(), 'mrp_id' => $objReport->mrp_id,
    ]);

    test()->actingAs($objPto)->patch(route('pto.municipalReports.approve', $objReport))->assertRedirect();
    $strCode = $objReport->fresh()->mrp_verification_code;

    test()->actingAs($objPto)->get(route('pto.municipalReports.officialReport', $objReport))
        ->assertOk()
        ->assertSee($strCode)
        ->assertDontSee('data-not-counted', false)
        ->assertDontSee('Working draft — not approved');
});
