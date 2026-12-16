<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the LGU and Establishment dashboards show real figures
 * (Verified monthly reports, counted arrivals, directory records) scoped to
 * the signed-in account: an LGU sees only its own municipality and an
 * establishment only its own listing, whatever the request says. Also the
 * PTO dashboard's province-wide destination ranking.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\FeedbackAnalysisStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\SentimentClassification;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\OperationLog;
use App\Models\User;
use Carbon\CarbonImmutable;

// makeEstablishmentListing() / makeEstablishmentUser() come from
// tests/Feature/Rbac/EstablishmentScopingTest.php; makeMunicipality() /
// makeLguUser() / makeListing() from tests/Feature/Rbac/MunicipalityScopingTest.php;
// analyticsFeedback() / analyticsAnalyzed() from tests/Feature/FeedbackAnalyticsServiceTest.php.

/**
 * A Verified monthly report for $objListing in the current year.
 */
function dashboardVerifiedReport(Listing $objListing, User $objSubmitter, int $intVisitors, int $intMonth = 1): MonthlyArrivalReport
{
    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id,
        'mun_id' => $objListing->mun_id,
        'mar_period_month' => CarbonImmutable::create(CarbonImmutable::now()->year, $intMonth, 1)->toDateString(),
        'mar_submission_source' => ReportSubmissionSource::Digital,
        'mar_status' => MonthlyReportStatus::Verified,
        'mar_total_visitors' => $intVisitors,
        'mar_party_local' => $intVisitors - 1,
        'mar_party_foreign' => 1,
        'mar_submitted_by' => $objSubmitter->usr_id,
        'mar_submitted_at' => now(),
    ]);
}

/**
 * A counted Manual Entry arrival for $objListing dated today.
 */
function dashboardCountedArrival(Listing $objListing, int $intPartySize): Arrival
{
    $objArrival = new Arrival;
    $objArrival->forceFill([
        'lst_id' => $objListing->lst_id,
        'arr_date' => now()->toDateString(),
        'arr_visit_type' => 'Daytour',
        'arr_party_size' => $intPartySize,
        'arr_source' => 'staff',
        'arr_status' => 'Recorded',
    ])->save();

    return $objArrival;
}

/**
 * A destination-only listing in $strMunicipalityName.
 */
function dashboardDestination(string $strMunicipalityName, string $strCode, string $strName, string $strStatus = 'Active'): Listing
{
    return makeEstablishmentListing($strMunicipalityName, $strCode, $strName, [
        'lst_category' => 'destinations',
        'cat_id' => null,
        'lst_status' => $strStatus,
    ]);
}

function dashboardCard($objResponse, string $strLabel): ?array
{
    return collect($objResponse->viewData('summary'))->firstWhere('label', $strLabel);
}

test('the LGU dashboard counts only Verified arrivals from its own municipality', function () {
    $objOwnListing = makeEstablishmentListing('Baganga', 'RDS-BAG', 'Baganga Bay Inn');
    $objOtherListing = makeEstablishmentListing('Cateel', 'RDS-CAT', 'Cateel River Lodge');
    $objLgu = makeLguUser($objOwnListing->municipalityRecord);

    dashboardVerifiedReport($objOwnListing, makeEstablishmentUser($objOwnListing), 4321);
    dashboardVerifiedReport($objOtherListing, makeEstablishmentUser($objOtherListing), 8765);

    $strYear = (string) CarbonImmutable::now()->year;
    $objResponse = $this->actingAs($objLgu)->get(route('lgu.dashboard'))->assertOk();

    expect(dashboardCard($objResponse, "Verified Arrivals ({$strYear})")['value'])->toBe('4,321')
        ->and(collect($objResponse->viewData('arrivalTrend')['month'])->sum('value'))->toBe(4321);
    $objResponse->assertDontSee('8,765')->assertDontSee('8765');
});

test('a forged municipality_id query parameter never widens the LGU dashboard', function () {
    $objOwnListing = makeEstablishmentListing('Baganga', 'RDS-BAG2', 'Baganga Surf Camp');
    $objOtherListing = makeEstablishmentListing('Cateel', 'RDS-CAT2', 'Cateel Falls Homestay');
    $objLgu = makeLguUser($objOwnListing->municipalityRecord);

    dashboardVerifiedReport($objOwnListing, makeEstablishmentUser($objOwnListing), 111);
    dashboardVerifiedReport($objOtherListing, makeEstablishmentUser($objOtherListing), 9876);

    $objResponse = $this->actingAs($objLgu)
        ->get(route('lgu.dashboard', ['municipality_id' => $objOtherListing->mun_id, 'listing_id' => $objOtherListing->lst_id]))
        ->assertOk();

    expect(collect($objResponse->viewData('arrivalTrend')['year'])->sum('value'))->toBe(111);
    $objResponse->assertDontSee('9,876')->assertDontSee('9876');
});

test('the LGU dashboard directory counts cover only its own municipality and skip archived records', function () {
    $objOwn = makeMunicipality('Tarragona', 'RDS-TAR');
    $objOther = makeMunicipality('Manay', 'RDS-MAN');
    $objLgu = makeLguUser($objOwn);

    makeListing($objOwn, 'destinations');
    makeListing($objOwn, 'destinations')->forceFill(['lst_status' => 'Archived'])->save();
    makeEstablishmentListing('Tarragona', 'RDS-TAR', 'Tarragona Lodge');
    makeEstablishmentListing('Tarragona', 'RDS-TAR', 'Tarragona Diner', ['lst_category' => 'food-beverage', 'lst_status' => 'DRAFT']);
    makeListing($objOther, 'destinations');
    makeEstablishmentListing('Manay', 'RDS-MAN', 'Manay Pension');

    $objResponse = $this->actingAs($objLgu)->get(route('lgu.dashboard'))->assertOk();

    expect(dashboardCard($objResponse, 'Tourism Destinations'))->toMatchArray(['value' => '1', 'delta' => '1 published'])
        ->and(dashboardCard($objResponse, 'Tourism Establishments'))->toMatchArray(['value' => '2', 'delta' => '1 published'])
        ->and($objResponse->viewData('establishmentCount'))->toBe(2)
        ->and(collect($objResponse->viewData('establishmentCategories'))->sum('count'))->toBe(2);
    $objResponse->assertDontSee('Manay Pension');
});

test('the LGU dashboard recent activity lists only its own municipality\'s report events', function () {
    $objOwnListing = makeEstablishmentListing('Lupon', 'RDS-LUP', 'Lupon Garden Inn');
    $objOtherListing = makeEstablishmentListing('Banaybanay', 'RDS-BNY', 'Banaybanay Beach Huts');
    $objLgu = makeLguUser($objOwnListing->municipalityRecord);
    $objOwnUser = User::factory()->create(['usr_role' => UserRole::Establishment, 'usr_name' => 'Owner Of Lupon Inn', 'lst_id' => $objOwnListing->lst_id, 'mun_id' => $objOwnListing->mun_id]);
    $objOtherUser = User::factory()->create(['usr_role' => UserRole::Establishment, 'usr_name' => 'Owner Of Banaybanay Huts', 'lst_id' => $objOtherListing->lst_id, 'mun_id' => $objOtherListing->mun_id]);

    foreach ([[$objOwnListing, $objOwnUser], [$objOtherListing, $objOtherUser]] as [$objListing, $objUser]) {
        $objReport = dashboardVerifiedReport($objListing, $objUser, 10);
        OperationLog::query()->create([
            'usr_id' => $objUser->usr_id, 'opl_user_role' => 'establishment', 'opl_action' => 'create',
            'opl_entity_type' => 'monthly_arrival_report', 'opl_entity_id' => $objReport->mar_id, 'mun_id' => $objListing->mun_id,
        ]);
    }

    $this->actingAs($objLgu)->get(route('lgu.dashboard'))
        ->assertOk()
        ->assertSee('Owner Of Lupon Inn')
        ->assertDontSee('Owner Of Banaybanay Huts');
});

test('the Establishment dashboard shows only its own listing\'s verified and recorded arrivals', function () {
    // Same municipality, so a municipality-wide query would leak.
    $objOwnListing = makeEstablishmentListing('City of Mati', 'RDS-MATI', 'Mati Seaside Resort');
    $objOtherListing = makeEstablishmentListing('City of Mati', 'RDS-MATI', 'Mati Hilltop Resort');
    $objOwnUser = makeEstablishmentUser($objOwnListing);
    $objOtherUser = makeEstablishmentUser($objOtherListing);

    dashboardVerifiedReport($objOwnListing, $objOwnUser, 1234);
    dashboardVerifiedReport($objOtherListing, $objOtherUser, 5678);
    dashboardCountedArrival($objOwnListing, 7);
    dashboardCountedArrival($objOtherListing, 93);

    $strYear = (string) CarbonImmutable::now()->year;
    $objResponse = $this->actingAs($objOwnUser)->get(route('establishment.dashboard'))->assertOk();

    expect(dashboardCard($objResponse, "Verified Arrivals ({$strYear})")['value'])->toBe('1,234')
        ->and(dashboardCard($objResponse, 'Visitors Recorded This Month')['value'])->toBe('7')
        ->and($objResponse->viewData('classificationBreakdown')->sum())->toBe(1234)
        ->and(collect($objResponse->viewData('arrivalTrend')['year'])->sum('value'))->toBe(1234);
    $objResponse->assertDontSee('5,678')->assertDontSee('5678');
});

test('the Establishment dashboard recent activity lists only its own reports', function () {
    $objOwnListing = makeEstablishmentListing('Governor Generoso', 'RDS-GOV', 'Generoso Cove');
    $objOtherListing = makeEstablishmentListing('Governor Generoso', 'RDS-GOV', 'Generoso Point');
    $objOwnUser = makeEstablishmentUser($objOwnListing);
    $objOtherUser = User::factory()->create(['usr_role' => UserRole::Establishment, 'usr_name' => 'Owner Of Generoso Point', 'lst_id' => $objOtherListing->lst_id, 'mun_id' => $objOtherListing->mun_id]);

    $objReport = dashboardVerifiedReport($objOtherListing, $objOtherUser, 10);
    OperationLog::query()->create([
        'usr_id' => $objOtherUser->usr_id, 'opl_user_role' => 'establishment', 'opl_action' => 'create',
        'opl_entity_type' => 'monthly_arrival_report', 'opl_entity_id' => $objReport->mar_id, 'mun_id' => $objOtherListing->mun_id,
    ]);

    $objResponse = $this->actingAs($objOwnUser)->get(route('establishment.dashboard'))->assertOk();

    expect($objResponse->viewData('recentActivity'))->toHaveCount(0);
    $objResponse->assertDontSee('Owner Of Generoso Point');
});

test('an Establishment account with no linked listing sees zeros, never other listings\' figures', function () {
    $objListing = makeEstablishmentListing('Caraga', 'RDS-CAR', 'Caraga Mountain Lodge');
    dashboardVerifiedReport($objListing, makeEstablishmentUser($objListing), 2468);
    dashboardCountedArrival($objListing, 55);

    $objUnlinked = User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => 'Unlinked Business',
        'mun_id' => $objListing->mun_id,
        'lst_id' => null,
    ]);

    $strYear = (string) CarbonImmutable::now()->year;
    $objResponse = $this->actingAs($objUnlinked)->get(route('establishment.dashboard'))->assertOk();

    expect(dashboardCard($objResponse, "Verified Arrivals ({$strYear})")['value'])->toBe('0')
        ->and(dashboardCard($objResponse, 'Visitors Recorded This Month')['value'])->toBe('0')
        ->and($objResponse->viewData('arrivalTrend'))->toBe(['month' => [], 'year' => []])
        ->and($objResponse->viewData('recentActivity'))->toHaveCount(0);
    $objResponse->assertDontSee('2,468')->assertDontSee('2468');
});

test('the LGU establishment ranking orders own arrival-recording establishments by verified arrivals and shows No report instead of zero', function () {
    $objInn = makeEstablishmentListing('Mati Ranking', 'RDS-RANK', 'Ranking Inn');
    $objResort = makeEstablishmentListing('Mati Ranking', 'RDS-RANK', 'Ranking Resort');
    $objLodge = makeEstablishmentListing('Mati Ranking', 'RDS-RANK', 'Ranking Lodge');
    $objArchived = makeEstablishmentListing('Mati Ranking', 'RDS-RANK', 'Ranking Old Pension', ['lst_status' => 'Archived']);
    $objGuide = makeEstablishmentListing('Mati Ranking', 'RDS-RANK', 'Ranking Guide Service', ['lst_type' => config('establishment_categories.tour_guide_type')]);
    $objFalls = dashboardDestination('Mati Ranking', 'RDS-RANK', 'Ranking Falls');
    $objElsewhere = makeEstablishmentListing('Other Ranking Town', 'RDS-RANK2', 'Elsewhere Hotel');
    $objLgu = makeLguUser($objInn->municipalityRecord);
    $objSubmitter = makeEstablishmentUser($objInn);

    dashboardVerifiedReport($objInn, $objSubmitter, 300, 1);
    dashboardVerifiedReport($objInn, $objSubmitter, 200, 2);
    dashboardVerifiedReport($objResort, $objSubmitter, 900, 1);
    dashboardVerifiedReport($objArchived, $objSubmitter, 7777, 1);
    dashboardVerifiedReport($objElsewhere, $objSubmitter, 4444, 1);
    dashboardVerifiedReport($objFalls, $objSubmitter, 6666, 1);
    // A report still For Review is not verified data: the lodge has "No report".
    dashboardVerifiedReport($objLodge, $objSubmitter, 5000, 1)->forceFill(['mar_status' => MonthlyReportStatus::ForReview])->save();

    analyticsAnalyzed($objInn, SentimentClassification::Positive, 0.8);
    analyticsAnalyzed($objInn, SentimentClassification::Positive, 0.6);
    analyticsAnalyzed($objInn, SentimentClassification::Negative, -0.5);
    analyticsFeedback($objInn, ['fbk_status' => FeedbackAnalysisStatus::Pending]);
    analyticsAnalyzed($objElsewhere, SentimentClassification::Positive, 0.9);

    $objResponse = $this->actingAs($objLgu)->get(route('lgu.dashboard'))->assertOk();

    expect($objResponse->viewData('topEstablishments'))->toBe([
        ['rank' => 1, 'destination' => 'Ranking Resort', 'municipality' => 'Mati Ranking', 'total' => 900, 'feedbackCount' => 0, 'positivePercent' => null, 'category' => 'Accommodation'],
        ['rank' => 2, 'destination' => 'Ranking Inn', 'municipality' => 'Mati Ranking', 'total' => 500, 'feedbackCount' => 4, 'positivePercent' => 67, 'category' => 'Accommodation'],
        ['rank' => null, 'destination' => 'Ranking Lodge', 'municipality' => 'Mati Ranking', 'total' => null, 'feedbackCount' => 0, 'positivePercent' => null, 'category' => 'Accommodation'],
    ]);
    $objResponse->assertSee('Establishment Performance')
        ->assertDontSee('Destination Performance')
        ->assertSee('No report')
        ->assertDontSee('Ranking Old Pension')
        ->assertDontSee('Ranking Guide Service')
        ->assertDontSee('Elsewhere Hotel')
        ->assertDontSee('6,666')
        ->assertDontSee('7,777')
        ->assertDontSee('4,444');
});

test('the LGU establishment ranking counts only the current year, so last year\'s report shows No report', function () {
    $objEstablishment = makeEstablishmentListing('Prior Year Town', 'RDS-PRIOR', 'Prior Year Inn');
    $objLgu = makeLguUser($objEstablishment->municipalityRecord);

    dashboardVerifiedReport($objEstablishment, makeEstablishmentUser($objEstablishment), 321)
        ->forceFill(['mar_period_month' => CarbonImmutable::create(CarbonImmutable::now()->year - 1, 6, 1)->toDateString()])
        ->save();

    $objResponse = $this->actingAs($objLgu)->get(route('lgu.dashboard'))->assertOk();

    expect($objResponse->viewData('topEstablishments'))->toBe([
        ['rank' => null, 'destination' => 'Prior Year Inn', 'municipality' => 'Prior Year Town', 'total' => null, 'feedbackCount' => 0, 'positivePercent' => null, 'category' => 'Accommodation'],
    ]);
});

test('the PTO destination ranking covers every municipality and follows the municipality and month filters but not the establishment filter', function () {
    $objLagoon = dashboardDestination('Pto Rank North', 'RDS-PTO1', 'Pto Rank Lagoon');
    $objPeak = dashboardDestination('Pto Rank South', 'RDS-PTO2', 'Pto Rank Peak');
    $objRetired = dashboardDestination('Pto Rank South', 'RDS-PTO2', 'Pto Rank Retired Pier', 'Archived');
    $objInn = makeEstablishmentListing('Pto Rank North', 'RDS-PTO1', 'Pto Rank Inn');
    $objSubmitter = makeEstablishmentUser($objLagoon);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    dashboardVerifiedReport($objLagoon, $objSubmitter, 600, 1);
    dashboardVerifiedReport($objPeak, $objSubmitter, 800, 2);
    dashboardVerifiedReport($objRetired, $objSubmitter, 9191, 1);
    analyticsAnalyzed($objPeak, SentimentClassification::Positive, 0.7);

    $fnRows = fn (array $arrQuery) => collect($this->actingAs($objPto)->get(route('pto.dashboard', $arrQuery))->assertOk()->viewData('topDestinations'))
        ->filter(fn (array $arrRow) => str_starts_with($arrRow['destination'], 'Pto Rank'))
        ->values()
        ->all();

    // Province-wide: both municipalities, ranked; the archived pier is left out.
    expect($fnRows([]))->toBe([
        ['rank' => 1, 'destination' => 'Pto Rank Peak', 'municipality' => 'Pto Rank South', 'total' => 800, 'feedbackCount' => 1, 'positivePercent' => 100],
        ['rank' => 2, 'destination' => 'Pto Rank Lagoon', 'municipality' => 'Pto Rank North', 'total' => 600, 'feedbackCount' => 0, 'positivePercent' => null],
    ]);

    // The municipality filter narrows the table to that municipality.
    expect(array_column($fnRows(['municipality_id' => $objLagoon->mun_id]), 'destination'))->toBe(['Pto Rank Lagoon']);

    // The month filter: in February only the peak has a verified report.
    expect(array_column($fnRows(['month' => 2]), 'total', 'destination'))->toBe(['Pto Rank Peak' => 800, 'Pto Rank Lagoon' => null]);

    // Choosing an establishment does not blank the destination totals.
    expect(array_column($fnRows(['listing_id' => $objInn->lst_id]), 'total', 'destination'))->toBe(['Pto Rank Peak' => 800, 'Pto Rank Lagoon' => 600]);

    $this->actingAs($objPto)->get(route('pto.dashboard'))
        ->assertSee('Pto Rank Peak')
        ->assertDontSee('Pto Rank Retired Pier')
        ->assertDontSee('Not available yet');
});

test('the unrouted mock controllers are gone', function () {
    expect(class_exists('App\Http\Controllers\Lgu\MonitoringController'))->toBeFalse()
        ->and(class_exists('App\Http\Controllers\Establishment\StatisticsController'))->toBeFalse()
        ->and(class_exists('App\Http\Controllers\Establishment\ReportsController'))->toBeFalse()
        ->and(class_exists('App\Http\Controllers\Lgu\ReportsController'))->toBeFalse();
});
