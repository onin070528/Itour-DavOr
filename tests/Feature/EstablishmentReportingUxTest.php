<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the establishment reporting screens: what needs attention,
 * the report page's warnings, Record Arrival for a reporting month, and the
 * Official DOT Reports default month. Viewing never changes a report.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-04-20'));
afterEach(fn () => CarbonImmutable::setTestNow());

function establishmentUxArrival(Listing $objListing, string $strDate, string $strStatus = 'Recorded'): void
{
    $objListing->arrivals()->forceCreate([
        'arr_source' => $strStatus === 'Pending' ? 'self-checkin' : 'staff', 'arr_date' => $strDate, 'arr_visit_type' => 'Daytour',
        'arr_party_male' => 1, 'arr_party_female' => 1, 'arr_party_size' => 2, 'arr_status' => $strStatus,
    ]);
}

test('the landing page lists a returned report from an earlier year and last month\'s overdue report', function () {
    $objListing = makeEstablishmentListing('Lupon', 'LUPA', 'Attention Inn');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $objReturned = makeVerifiedReportFor($objListing, $objLgu, '2025-11-01', 5);
    $objReturned->update(['mar_status' => MonthlyReportStatus::ForCorrection, 'mar_remarks' => 'Fix November.']);

    test()->actingAs(makeEstablishmentUser($objListing))->get(route('establishment.arrivals.monthly'))
        ->assertOk()
        ->assertSeeInOrder(['Needs Your Attention', 'November 2025', 'Returned by the LGU: Fix November.', 'March 2026', 'Overdue: was due April 15', 'Prepare Report']);
});

test('the report page warns and blocks Submit when the totals are out of date, without changing the report', function () {
    $objListing = makeEstablishmentListing('Lupon', 'LUPB', 'Stale Inn');
    $objUser = makeEstablishmentUser($objListing);
    establishmentUxArrival($objListing, '2026-03-05');
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-03']);
    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()->assertSee('Ready to send?')->assertDontSee('The totals are out of date.');

    establishmentUxArrival($objListing, '2026-03-09');
    $arrStored = $objReport->fresh()->getAttributes();

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()
        ->assertSee('The totals are out of date.')
        ->assertSee('Before you can submit')
        ->assertSee(route('establishment.arrivals.record', ['period' => '2026-03']), false);

    // The server rule is unchanged: a stale draft is still refused.
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-03']);
    expect($objReport->fresh()->getAttributes())->toBe($arrStored);
});

test('Record Arrival starts in the selected past month only while that month is still open', function () {
    $objListing = makeEstablishmentListing('Lupon', 'LUPC', 'Backdate Inn');
    $objUser = makeEstablishmentUser($objListing);
    $objLgu = makeLguUser($objListing->municipalityRecord);

    test()->actingAs($objUser)->get(route('establishment.arrivals.record', ['period' => '2026-03']))
        ->assertOk()->assertSee('Recording for March 2026.')->assertViewHas('period', fn ($dtPeriod) => $dtPeriod->toDateString() === '2026-03-01');

    makeVerifiedReportFor($objListing, $objLgu, '2026-02-01', 5);

    // Locked (already verified), current, future and malformed months fall back to today.
    foreach (['2026-02', '2026-04', '2026-09', '2026-13', 'abc'] as $strPeriod) {
        test()->actingAs($objUser)->get(route('establishment.arrivals.record', ['period' => $strPeriod]))
            ->assertOk()->assertViewHas('period', null)->assertDontSee('Recording for');
    }
});

test('Official DOT Reports opens last month\'s report by default, not the newest one', function () {
    $objListing = makeEstablishmentListing('Lupon', 'LUPD', 'Default Inn');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', 5);
    makeVerifiedReportFor($objListing, $objLgu, '2026-04-01', 7);

    test()->actingAs(makeEstablishmentUser($objListing))->get(route('establishment.arrivals.officialReports'))
        ->assertOk()->assertViewHas('period', '2026-03')->assertSee('Open this monthly report');
});

test('every attention action works: a popup exists for each report, and nothing is offered for a report already sent', function () {
    $objListing = makeEstablishmentListing('Lupon', 'LUPE', 'Popup Inn');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $objOld = makeVerifiedReportFor($objListing, $objLgu, '2025-11-01', 5);
    $objOld->update(['mar_status' => MonthlyReportStatus::ForCorrection, 'mar_remarks' => 'Fix November.']);
    $objSent = makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', 9);
    $objSent->update(['mar_status' => MonthlyReportStatus::Submitted]);

    $strContent = test()->actingAs(makeEstablishmentUser($objListing))->get(route('establishment.arrivals.monthly'))
        ->assertOk()
        ->assertViewHas('attention', fn ($objRows) => $objRows->pluck('report.mar_id')->all() === [$objOld->mar_id])
        ->getContent();

    // The returned 2025 report is not in the 2026 records, yet its popup is on the page, once.
    expect(substr_count($strContent, 'id="report-modal-'.$objOld->mar_id.'"'))->toBe(1)
        ->and(substr_count($strContent, 'id="report-modal-'.$objSent->mar_id.'"'))->toBe(1);
});
