<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the LGU Establishment Submissions list and review page:
 * default month, filters, read-only opening, next report to review, draft
 * privacy, and that browsing never changes a report.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Models\MonthlyArrivalReport;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-04-20'));
afterEach(fn () => CarbonImmutable::setTestNow());

function lguUxReport(User $objLgu, string $strName, MonthlyReportStatus $enmStatus, int $intTotal = 10, string $strMonth = '2026-03-01'): MonthlyArrivalReport
{
    $objListing = makeEstablishmentListing($objLgu->municipality->mun_name, $objLgu->municipality->mun_code, $strName);
    $objReport = makeVerifiedReportFor($objListing, $objLgu, $strMonth, $intTotal);
    $objReport->update(['mar_status' => $enmStatus]);

    return $objReport;
}

function lguUxUser(string $strName = 'Lupon', string $strCode = 'LUPX'): User
{
    return makeLguUser(makeMunicipality($strName, $strCode));
}

test('the list opens on last month, and an older month stays selectable and selected', function () {
    $objLgu = lguUxUser();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index'))
        ->assertOk()
        ->assertViewHas('month', fn ($dtMonth) => $dtMonth->format('Y-m') === '2026-03');

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2023-02']))
        ->assertOk()
        ->assertSee('<option value="2023-02" selected>February 2023</option>', false);
});

test('filters list reports to review first, and the chosen filter follows into the report and back', function () {
    $objLgu = lguUxUser();
    $objSubmitted = lguUxReport($objLgu, 'Bravo Inn', MonthlyReportStatus::Submitted);
    lguUxReport($objLgu, 'Alpha Inn', MonthlyReportStatus::Verified);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-03']))
        ->assertSeeInOrder(['Bravo Inn', 'Alpha Inn']);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-03', 'show' => 'review']))
        ->assertOk()
        ->assertSee('Bravo Inn')
        ->assertDontSee('Alpha Inn')
        ->assertSee(e(route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $objSubmitted, 'show' => 'review'])), false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $objSubmitted, 'show' => 'review']))
        ->assertSee(e(route('lgu.monthlyReports.index', ['period' => '2026-03', 'show' => 'review'])), false);

    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.review', ['monthlyArrivalReport' => $objSubmitted, 'show' => 'review']))
        ->assertRedirect(route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $objSubmitted, 'show' => 'review']));

    // An unknown filter is ignored.
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-03', 'show' => 'nonsense']))
        ->assertViewHas('show', null)->assertSee('Alpha Inn');
});

test('opening a Submitted report by name changes nothing; only Start Review does', function () {
    $objLgu = lguUxUser();
    $objReport = lguUxReport($objLgu, 'Read Only Inn', MonthlyReportStatus::Submitted);
    $arrStored = $objReport->fresh()->getAttributes();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-03']))->assertSee('Start Review');
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objReport))
        ->assertOk()
        ->assertSee('Start Review')
        ->assertDontSee(route('lgu.monthlyReports.verify', $objReport), false);

    expect($objReport->fresh()->getAttributes())->toBe($arrStored);
});

test('Next report to review puts an unopened Submitted report ahead of a For Review one, changing nothing', function () {
    $objLgu = lguUxUser();
    $objCurrent = lguUxReport($objLgu, 'Alpha Inn', MonthlyReportStatus::ForReview);
    // Bravo comes first by name, but Golf has not been opened yet.
    lguUxReport($objLgu, 'Bravo Inn', MonthlyReportStatus::ForReview);
    $objUnopened = lguUxReport($objLgu, 'Golf Inn', MonthlyReportStatus::Submitted);
    $arrStored = $objUnopened->fresh()->getAttributes();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objCurrent))
        ->assertOk()
        ->assertViewHas('nextReport', fn ($objNext) => $objNext->mar_id === $objUnopened->mar_id)
        ->assertSee('Next report to review: Golf Inn');

    // Following the link only reads the report; Start Review is still needed.
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objUnopened))->assertOk()->assertSee('Start Review');
    expect($objUnopened->fresh()->getAttributes())->toBe($arrStored);
});

test('Next report to review falls back to a For Review report of the same month and municipality only', function () {
    $objLgu = lguUxUser();
    $objCurrent = lguUxReport($objLgu, 'Alpha Inn', MonthlyReportStatus::ForReview);
    lguUxReport($objLgu, 'Bravo Inn', MonthlyReportStatus::Verified);
    lguUxReport($objLgu, 'Charlie Inn', MonthlyReportStatus::ForCorrection);
    lguUxReport($objLgu, 'Delta Inn', MonthlyReportStatus::Draft);
    makeEstablishmentListing('Lupon', 'LUPX', 'Echo Inn');
    lguUxReport($objLgu, 'Foxtrot Inn', MonthlyReportStatus::Submitted, 10, '2026-02-01');
    lguUxReport(lguUxUser('Baganga', 'BAGX'), 'Golf Inn', MonthlyReportStatus::ForReview);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objCurrent))
        ->assertOk()->assertViewHas('nextReport', null)->assertDontSee('Next report to review');

    $objOpened = lguUxReport($objLgu, 'Hotel Inn', MonthlyReportStatus::ForReview);
    $arrStored = $objOpened->fresh()->getAttributes();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objCurrent))
        ->assertViewHas('nextReport', fn ($objNext) => $objNext->mar_id === $objOpened->mar_id)
        ->assertSee('Next report to review: Hotel Inn');
    expect($objOpened->fresh()->getAttributes())->toBe($arrStored);
});

test('an online establishment\'s unsent draft never appears in cards, filters, links, or figures', function () {
    $objLgu = lguUxUser();
    $objDraft = lguUxReport($objLgu, 'Private Draft Inn', MonthlyReportStatus::Draft, 98765);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-03', 'show' => 'draft']))
        ->assertOk()->assertDontSee('Private Draft Inn')->assertDontSee('98,765');

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-03', 'show' => 'not_submitted']))
        ->assertSee('Private Draft Inn')
        ->assertSee('Draft in progress')
        ->assertDontSee('98,765')
        ->assertDontSee(route('lgu.monthlyReports.show', $objDraft), false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objDraft))->assertForbidden();
});
