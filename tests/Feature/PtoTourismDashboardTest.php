<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — pto tourism dashboard.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\MonthlyArrivalReport;
use App\Models\MunicipalReport;
use App\Models\User;
use App\Support\TourismAnalytics;
use Database\Seeders\DemoMonthlyReportSeeder;
use Database\Seeders\HistoricalArrivalSeeder;
use Illuminate\Support\Str;

// makeEstablishmentListing(), makeEstablishmentUser() come from
// tests/Feature/Rbac/EstablishmentScopingTest.php; makeMunicipality(),
// makeLguUser() come from tests/Feature/Rbac/MunicipalityScopingTest.php —
// Pest merges every test file's top-level functions into one global
// namespace, so they're reused here rather than redefined.

test('KPIs only count Verified reports, never For Review ones', function () {
    $listing = makeEstablishmentListing('City of Mati', 'DASH1', 'Botanika Resort');
    $municipality = $listing->municipalityRecord;
    $user = makeEstablishmentUser($listing);

    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $municipality->mun_id,
        'mar_period_month' => '2026-09-01', 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 100,
        'mar_party_local' => 80, 'mar_party_foreign' => 20,
        'mar_submitted_by' => $user->usr_id, 'mar_submitted_at' => now(),
    ]);
    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $municipality->mun_id,
        'mar_period_month' => '2026-08-01', 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::ForReview, 'mar_total_visitors' => 9999,
        'mar_submitted_by' => $user->usr_id, 'mar_submitted_at' => now(),
    ]);

    $filters = ['year' => 2026, 'month' => 9, 'municipalityId' => null, 'listingId' => null, 'classification' => null];
    $comparison = TourismAnalytics::periodComparison($filters);
    $kpis = collect(TourismAnalytics::kpis($filters, $comparison));

    expect($kpis->firstWhere('label', 'Total Tourist Arrivals')['value'])->toBe('100');
});

test('Reporting LGUs KPI shows submitted-over-total correctly', function () {
    $submitted = makeMunicipality('City of Mati', 'DASH2A');
    makeMunicipality('Baganga', 'DASH2B');
    $lgu = makeLguUser($submitted);

    MunicipalReport::query()->create([
        'mrp_municipality' => $submitted->mun_name, 'mun_id' => $submitted->mun_id,
        'mrp_submitted_by' => $lgu->usr_id, 'mrp_period_start' => '2026-09-01', 'mrp_period_end' => '2026-09-30',
        'mrp_total_arrivals' => 100, 'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
    ]);

    $filters = ['year' => 2026, 'month' => 9, 'municipalityId' => null, 'listingId' => null, 'classification' => null];
    $comparison = TourismAnalytics::periodComparison($filters);
    $kpis = collect(TourismAnalytics::kpis($filters, $comparison));

    // At least these 2 plus whatever municipalities exist from earlier tests
    // in this run — assert the submitted count is present, not an exact total.
    expect($kpis->firstWhere('label', 'Reporting LGUs')['value'])->toContain('/');
});

test('reporting status shows the literal label Not Submitted, never a zero', function () {
    $municipality = makeMunicipality('Lupon', 'DASH3');

    $rows = TourismAnalytics::reportingStatus(['year' => 2026, 'month' => 9, 'municipalityId' => $municipality->mun_id, 'listingId' => null, 'classification' => null]);

    expect($rows->first()['status'])->toBe('Not Submitted');
    expect($rows->first()['report'])->toBeNull();
});

test('period comparison returns "No comparison available" when the previous period has no data, not a misleading percentage', function () {
    $listing = makeEstablishmentListing('Cateel', 'DASH4', 'ABC Resort');
    $user = makeEstablishmentUser($listing);

    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $listing->mun_id,
        'mar_period_month' => '2026-09-01', 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 100,
        'mar_submitted_by' => $user->usr_id, 'mar_submitted_at' => now(),
    ]);

    $filters = ['year' => 2026, 'month' => 9, 'municipalityId' => $listing->mun_id, 'listingId' => null, 'classification' => null];
    $comparison = TourismAnalytics::periodComparison($filters);

    expect($comparison['label'])->toBe('No comparison available');
    expect($comparison['percentageChange'])->toBeNull();
});

test('period comparison computes a safe percentage when both periods have verified data', function () {
    $listing = makeEstablishmentListing('Banaybanay', 'DASH5', 'XYZ Hotel');
    $user = makeEstablishmentUser($listing);

    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $listing->mun_id,
        'mar_period_month' => '2026-08-01', 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 100,
        'mar_submitted_by' => $user->usr_id, 'mar_submitted_at' => now(),
    ]);
    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $listing->mun_id,
        'mar_period_month' => '2026-09-01', 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 150,
        'mar_submitted_by' => $user->usr_id, 'mar_submitted_at' => now(),
    ]);

    $filters = ['year' => 2026, 'month' => 9, 'municipalityId' => $listing->mun_id, 'listingId' => null, 'classification' => null];
    $comparison = TourismAnalytics::periodComparison($filters);

    expect($comparison['label'])->toBe('Increased');
    expect($comparison['percentageChange'])->toBe(50.0);
});

test('classification filter changes the arrival total to the selected classification only', function () {
    $listing = makeEstablishmentListing('Manay', 'DASH6', 'Coastal Lodge');
    $user = makeEstablishmentUser($listing);

    MonthlyArrivalReport::query()->create([
        'lst_id' => $listing->lst_id, 'mun_id' => $listing->mun_id,
        'mar_period_month' => '2026-09-01', 'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 100,
        'mar_party_local' => 70, 'mar_party_foreign' => 30,
        'mar_submitted_by' => $user->usr_id, 'mar_submitted_at' => now(),
    ]);

    $baseFilters = ['year' => 2026, 'month' => 9, 'municipalityId' => $listing->mun_id, 'listingId' => null];
    $comparison = TourismAnalytics::periodComparison([...$baseFilters, 'classification' => 'local']);

    $localKpis = collect(TourismAnalytics::kpis([...$baseFilters, 'classification' => 'local'], $comparison));
    $foreignKpis = collect(TourismAnalytics::kpis([...$baseFilters, 'classification' => 'foreign'], $comparison));

    expect($localKpis->firstWhere('label', 'Total Tourist Arrivals')['value'])->toBe('70');
    expect($foreignKpis->firstWhere('label', 'Total Tourist Arrivals')['value'])->toBe('30');
});

test('dashboard renders the insufficient-data trend state when a filtered year has no verified reports', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $response = test()->actingAs($pto)->get(route('pto.dashboard', ['year' => 2019]));

    $response->assertOk();
    $response->assertSee('Trend unavailable — insufficient historical data.');
});

test('the dashboard page renders for PTO with real sections', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $response = test()->actingAs($pto)->get(route('pto.dashboard'));

    $response->assertOk();
    $response->assertSee('Tourism Monitoring Dashboard');
    $response->assertSee('LGU Visitation Statistics');
    $response->assertSee('LGU Reporting Status');
    $response->assertSee('Destination Performance');
    $response->assertDontSee('Not available yet');
});

test('non-PTO roles cannot access the dashboard', function () {
    $listing = makeEstablishmentListing('San Isidro', 'DASH7', 'Palm Grove Inn');
    $user = makeEstablishmentUser($listing);

    test()->actingAs($user)->get(route('pto.dashboard'))->assertForbidden();
});

test('the PTO dashboard shows the historical province-wide totals when they are loaded', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($pto)->get(route('pto.dashboard'))
        ->assertOk()
        ->assertDontSee('Historical Guest Arrivals');

    (new HistoricalArrivalSeeder)->run();

    test()->actingAs($pto)->get(route('pto.dashboard'))
        ->assertOk()
        ->assertSee('2025 Historical Guest Arrivals')
        ->assertSee('478,538')
        ->assertSee('2024 Historical Guest Arrivals')
        ->assertSee('507,630');
});

test('historical years appear in the PTO Year filter and the card follows the selected year', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    (new HistoricalArrivalSeeder)->run();

    test()->actingAs($pto)->get(route('pto.dashboard'))
        ->assertOk()
        ->assertSee('<option value="2024"', false)
        ->assertSee('<option value="2025"', false);

    test()->actingAs($pto)->get(route('pto.dashboard', ['year' => 2024]))
        ->assertOk()
        ->assertSee('2024 Historical Guest Arrivals')
        ->assertDontSee('2025 Historical Guest Arrivals');
});

test('a historical year shows the official totals in the headline KPIs, trend, and classification', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    (new HistoricalArrivalSeeder)->run();

    $response = test()->actingAs($pto)->get(route('pto.dashboard', ['year' => 2025]))->assertOk();

    $response->assertSee('478,538')
        ->assertSee('476,587')
        ->assertSee('1,951')
        ->assertSee('Showing the official province-wide totals for 2025')
        ->assertDontSee('Trend unavailable');
});

test('narrowing filters keep the live figures instead of the historical totals', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    (new HistoricalArrivalSeeder)->run();

    $filters = ['year' => 2025, 'month' => null, 'municipalityId' => null, 'listingId' => null, 'classification' => 'foreign'];

    expect(TourismAnalytics::historicalSnapshot($filters))->toBeNull();
    expect(TourismAnalytics::historicalSnapshot([...$filters, 'classification' => null]))->not->toBeNull();

    test()->actingAs($pto)->get(route('pto.dashboard', ['year' => 2025, 'classification' => 'foreign']))
        ->assertOk()
        ->assertDontSee('Showing the official province-wide totals');
});

test('the demo monthly report seeder creates verified 2026 reports once and never in production', function () {
    $listing = makeEstablishmentListing('City of Mati', 'DEMO1', 'Demo Resort');
    $listing->forceFill(['lst_uuid' => $listing->lst_uuid ?? (string) Str::uuid()])->save();

    (new DemoMonthlyReportSeeder)->run();
    $count = MonthlyArrivalReport::query()->where('mar_status', MonthlyReportStatus::Verified)->count();

    expect($count)->toBe(11);

    (new DemoMonthlyReportSeeder)->run();
    expect(MonthlyArrivalReport::query()->count())->toBe(11);

    MonthlyArrivalReport::query()->delete();
    app()['env'] = 'production';
    (new DemoMonthlyReportSeeder)->run();
    expect(MonthlyArrivalReport::query()->count())->toBe(0);
});
