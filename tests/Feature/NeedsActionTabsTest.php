<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the "Needs action" tabs of the report pages (decision
 * R4): they list records from every month, their count equals the
 * sidebar badge, they show only the current user's work, and the other
 * tabs keep their month/year filters.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

function natMunicipality(string $strCode = 'MATI', string $strName = 'City of Mati'): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function natListing(Municipality $objMunicipality, string $strName): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create([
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
}

function natReport(Listing $objListing, MonthlyReportStatus $enmStatus, string $strMonth, ReportSubmissionSource $enmSource = ReportSubmissionSource::Digital): MonthlyArrivalReport
{
    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id,
        'mar_period_month' => CarbonImmutable::parse($strMonth.'-01'), 'mar_submission_source' => $enmSource,
        'mar_status' => $enmStatus, 'mar_total_visitors' => 5,
        'mar_party_male' => 5, 'mar_party_female' => 0, 'mar_party_local' => 5, 'mar_party_foreign' => 0,
    ]);
}

function natLgu(Municipality $objMunicipality): User
{
    return User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objMunicipality->mun_id)->first()
        ?? User::factory()->create(['usr_role' => UserRole::Lgu, 'usr_organization_subtitle' => $objMunicipality->mun_name, 'mun_id' => $objMunicipality->mun_id]);
}

function natMunicipalReport(Municipality $objMunicipality, string $strStatus, string $strMonth): MunicipalReport
{
    $dtmMonth = CarbonImmutable::parse($strMonth.'-01');

    return MunicipalReport::query()->create([
        'mrp_municipality' => $objMunicipality->mun_name, 'mun_id' => $objMunicipality->mun_id,
        'mrp_submitted_by' => natLgu($objMunicipality)->usr_id,
        'mrp_period_start' => $dtmMonth->toDateString(), 'mrp_period_end' => $dtmMonth->endOfMonth()->toDateString(),
        'mrp_total_arrivals' => 10, 'mrp_status' => $strStatus, 'mrp_remarks' => 'Please check the totals.',
    ]);
}

test('LGU Establishment Submissions: Needs action lists every month and its count equals the badge', function () {
    CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    $objMati = natMunicipality();
    $objLgu = natLgu($objMati);
    natReport(natListing($objMati, 'October Inn'), MonthlyReportStatus::Submitted, '2026-10');
    natReport(natListing($objMati, 'March Lodge'), MonthlyReportStatus::ForReview, '2026-03');
    natReport(natListing($objMati, 'Verified Resort'), MonthlyReportStatus::Verified, '2026-11');
    natReport(natListing(natMunicipality('BAGANGA', 'Baganga'), 'Baganga Inn'), MonthlyReportStatus::Submitted, '2026-11');

    $objResponse = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['tab' => 'needs-action']))->assertOk();

    expect(substr_count($objResponse->getContent(), 'data-needs-action-row'))->toBe(2);
    $objResponse->assertSee('October Inn')
        ->assertSee('March Lodge')
        ->assertDontSee('Baganga Inn')
        ->assertSee('data-count-badge="2" data-nav-badge="reports.monthly">2<', false)
        ->assertSee('data-count-badge="2">2<', false);
});

test('LGU Establishment Submissions: the By month tab keeps the selected month and status filter', function () {
    $objMati = natMunicipality();
    $objLgu = natLgu($objMati);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-09', 'show' => 'review']))
        ->assertOk()
        ->assertSee(route('lgu.monthlyReports.index', ['period' => '2026-09', 'show' => 'review']))
        ->assertDontSee('data-needs-action-list', false);
});

test('LGU Municipal Reports: Needs action lists returned reports of every year and matches the badge', function () {
    $objMati = natMunicipality();
    $objLgu = natLgu($objMati);
    natMunicipalReport($objMati, MunicipalReport::STATUS_RETURNED, '2025-06');
    natMunicipalReport($objMati, MunicipalReport::STATUS_RETURNED, '2026-09');
    natMunicipalReport($objMati, MunicipalReport::STATUS_SUBMITTED, '2026-10');

    $objResponse = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal', ['tab' => 'needs-action']))->assertOk();

    expect(substr_count($objResponse->getContent(), 'data-needs-action-row'))->toBe(2);
    $objResponse->assertSee('June 2025')
        ->assertSee('September 2026')
        ->assertSee('data-count-badge="2" data-nav-badge="reports.municipal">2<', false);
});

test('PTO LGU Submissions: Needs action lists every waiting month and matches the badge; By month keeps its filters', function () {
    $objMati = natMunicipality();
    $objBaganga = natMunicipality('BAGANGA', 'Baganga');
    natMunicipalReport($objMati, MunicipalReport::STATUS_SUBMITTED, '2026-04');
    natMunicipalReport($objBaganga, MunicipalReport::STATUS_SUBMITTED, '2026-10');
    natMunicipalReport($objMati, MunicipalReport::STATUS_APPROVED, '2026-10');
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $objResponse = test()->actingAs($objPto)->get(route('pto.municipalReports.index', ['tab' => 'needs-action']))->assertOk();

    expect(substr_count($objResponse->getContent(), 'data-needs-action-row'))->toBe(2);
    $objResponse->assertSee('April 2026')
        ->assertSee('data-count-badge="2" data-nav-badge="municipalReports">2<', false);

    test()->actingAs($objPto)->get(route('pto.municipalReports.index', ['year' => 2026, 'month' => 4, 'status' => 'for_review']))
        ->assertOk()
        ->assertSee(route('pto.municipalReports.index', ['year' => 2026, 'month' => 4, 'status' => 'for_review']))
        ->assertDontSee('data-needs-action-list', false);
});

test('Establishment Monthly Reports: Needs action shows its due and returned reports of every month and matches the badge', function () {
    CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    $objListing = natListing(natMunicipality(), 'Own Resort');
    $objUser = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objListing->mun_id, 'lst_id' => $objListing->lst_id, 'usr_organization_name' => 'Own Resort']);
    natReport($objListing, MonthlyReportStatus::ForCorrection, '2025-11');
    natReport($objListing, MonthlyReportStatus::Draft, '2026-11');
    natReport($objListing, MonthlyReportStatus::Draft, '2026-12');
    natReport($objListing, MonthlyReportStatus::Draft, '2026-08', ReportSubmissionSource::ManualPaper);

    $objResponse = test()->actingAs($objUser)->get(route('establishment.arrivals.monthly', ['tab' => 'needs-action']))->assertOk();

    expect(substr_count($objResponse->getContent(), 'data-needs-action-row'))->toBe(2);
    $objResponse->assertSee('November 2025')
        ->assertSee('November 2026')
        ->assertSee('data-count-badge="2" data-nav-badge="reports.monthly">2<', false);
});
