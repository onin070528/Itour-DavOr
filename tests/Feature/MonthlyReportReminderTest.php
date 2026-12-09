<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — establishment monthly-report deadline reminders.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\MunicipalReport;
use App\Support\MonthlyReportReminder;
use Carbon\CarbonImmutable;

// makeEstablishmentListing()/makeEstablishmentUser() come from
// tests/Feature/Rbac/EstablishmentScopingTest.php (shared Pest namespace).

test('the reminder stage follows the 15th-of-month deadline', function (string $strToday, ?string $strStage) {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');

    $arrReminder = MonthlyReportReminder::forListing($objListing, CarbonImmutable::parse($strToday));

    expect($arrReminder['stage'] ?? null)->toBe($strStage);
    if ($arrReminder) {
        expect($arrReminder['period']->format('Y-m'))->toBe('2026-09');
    }
})->with([
    'too early' => ['2026-10-11', null],
    'three days before' => ['2026-10-12', 'upcoming'],
    'day before' => ['2026-10-14', 'upcoming'],
    'due day' => ['2026-10-15', 'due'],
    'overdue' => ['2026-10-20', 'overdue'],
]);

test('no reminder once the month has been submitted', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objUser = makeEstablishmentUser($objListing);

    // Save Draft -> Submit, the same two steps the establishment follows.
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09']);
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);

    expect(MonthlyReportReminder::forListing($objListing, CarbonImmutable::parse('2026-10-16')))->toBeNull();
});

test('an LGU is reminded about the 15th deadline until its municipal report reaches the PTO', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $intMunicipalityId = $objListing->mun_id;

    expect(MonthlyReportReminder::forMunicipality($intMunicipalityId, CarbonImmutable::parse('2026-10-11')))->toBeNull();
    expect(MonthlyReportReminder::forMunicipality($intMunicipalityId, CarbonImmutable::parse('2026-10-13'))['stage'])->toBe('upcoming');
    expect(MonthlyReportReminder::forMunicipality($intMunicipalityId, CarbonImmutable::parse('2026-10-15'))['stage'])->toBe('due');
    expect(MonthlyReportReminder::forMunicipality($intMunicipalityId, CarbonImmutable::parse('2026-10-20'))['stage'])->toBe('overdue');

    // A municipal report always records the LGU user who submitted it
    // (mrp_submitted_by is NOT NULL, as Lgu\MonthlyReportsController sets it).
    $objLgu = makeLguUser($objListing->municipalityRecord);

    MunicipalReport::query()->create([
        'mrp_municipality' => 'City of Mati',
        'mun_id' => $intMunicipalityId,
        'mrp_submitted_by' => $objLgu->usr_id,
        'mrp_period_start' => '2026-09-01',
        'mrp_period_end' => '2026-09-30',
        'mrp_total_arrivals' => 10,
        'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
    ]);

    expect(MonthlyReportReminder::forMunicipality($intMunicipalityId, CarbonImmutable::parse('2026-10-20')))->toBeNull();
});

test('the reminder command also notifies LGU users once per stage', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 08:00'));
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objLgu = makeLguUser($objListing->municipalityRecord);

    test()->artisan('reports:send-reminders')->assertSuccessful();
    test()->artisan('reports:send-reminders')->assertSuccessful();

    expect($objLgu->notifications()->count())->toBe(1);
});

test('the reminder modal shows once per session on an establishment page', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-13 09:00'));
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objUser = makeEstablishmentUser($objListing);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly'))
        ->assertOk()
        ->assertSee('monthly-report-reminder-modal', false)
        ->assertSee('September 2026 report is due in 2 days');

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly'))
        ->assertOk()
        ->assertDontSee('monthly-report-reminder-modal', false);
});
