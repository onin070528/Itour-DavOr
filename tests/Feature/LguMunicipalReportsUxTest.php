<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the LGU Municipal Reports screens: the three totals and
 * the establishments behind their differences, the notice and action of each
 * state, month-preserving links, and that viewing never changes anything.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\UserRole;
use App\Models\MonthlyArrivalReport;
use App\Models\MunicipalReport;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-04-20'));
afterEach(fn () => CarbonImmutable::setTestNow());

function lguMunicipalUser(): User
{
    return makeLguUser(makeMunicipality('Lupon', 'LUPM'));
}

function lguMunicipalReport(User $objLgu, string $strName, int $intTotal, MonthlyReportStatus $enmStatus = MonthlyReportStatus::Verified): MonthlyArrivalReport
{
    $objListing = makeEstablishmentListing('Lupon', 'LUPM', $strName, ['lst_uuid' => (string) Str::uuid()]);
    $objReport = makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', $intTotal);
    $objReport->update(['mar_status' => $enmStatus]);

    return $objReport;
}

function lguMunicipalPage(User $objLgu): mixed
{
    return test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.show', '2026-03'))->assertOk();
}

/** @return array<int, array<string, mixed>> */
function lguMunicipalSnapshot(): array
{
    return [
        MonthlyArrivalReport::query()->orderBy('mar_id')->get()->map->getAttributes()->all(),
        MunicipalReport::query()->orderBy('mrp_id')->get()->map->getAttributes()->all(),
    ];
}

test('a ready month shows matching totals, one Submit action, and no warning', function () {
    $objLgu = lguMunicipalUser();
    lguMunicipalReport($objLgu, 'Alpha Inn', 120);
    $arrBefore = lguMunicipalSnapshot();

    lguMunicipalPage($objLgu)
        ->assertViewHas('documentTotal', 120)
        ->assertSeeInOrder(['Live municipal total', 'Stored submission total', 'Official document total'])
        ->assertSee('Submit to PTO')
        ->assertSee('data-submit-once', false)
        ->assertDontSee('These totals are not the same.')
        ->assertSee(route('lgu.monthlyReports.officialReports', ['period' => '2026-03']), false);

    expect(lguMunicipalSnapshot())->toBe($arrBefore);
});

test('an ineligible establishment is named with a neutral explanation, and the totals match the documents', function () {
    $objLgu = lguMunicipalUser();
    lguMunicipalReport($objLgu, 'Alpha Inn', 120);
    $objSuspended = lguMunicipalReport($objLgu, 'Suspended Inn', 30);
    $objSuspended->listing->forceFill(['lst_status' => 'Suspended'])->save();

    lguMunicipalPage($objLgu)
        ->assertViewHas('summary', fn (array $arrSummary) => $arrSummary['verifiedTotal'] === 150)
        ->assertViewHas('documentTotal', 120)
        ->assertViewHas('excluded', fn ($objRows) => $objRows->pluck('listing.lst_name')->all() === ['Suspended Inn'])
        ->assertSee('These totals are not the same.')
        ->assertSee('Verified, but left out of the documents')
        ->assertSee('Not eligible under the current QR check-in eligibility rule')
        ->assertDontSee('Its listing is Suspended');

    // The submission rule is unchanged: the stored total still takes every Verified report.
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);
    expect(MunicipalReport::query()->sole()->mrp_total_arrivals)->toBe(150);
});

test('a report verified after submission is marked as not sent', function () {
    $objLgu = lguMunicipalUser();
    lguMunicipalReport($objLgu, 'Alpha Inn', 120);
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);
    lguMunicipalReport($objLgu, 'Late Inn', 45);
    $arrBefore = lguMunicipalSnapshot();

    lguMunicipalPage($objLgu)
        ->assertViewHas('late', fn ($objRows) => $objRows->pluck('listing.lst_name')->all() === ['Late Inn'])
        ->assertViewHas('excluded', fn ($objRows) => $objRows->isEmpty())
        ->assertViewHas('documentTotal', 120)
        ->assertSee('Verified after submission — not included in the submitted copy')
        ->assertSee('No — verified after submission')
        ->assertDontSee('data-confirm-label="Submit to PTO"', false);

    expect(lguMunicipalSnapshot())->toBe($arrBefore);
});

test('a PTO-verified month compares against the frozen copy, even if eligibility changes later', function () {
    $objLgu = lguMunicipalUser();
    $objReport = lguMunicipalReport($objLgu, 'Alpha Inn', 120);
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);
    test()->actingAs(User::factory()->create(['usr_role' => UserRole::PtoAdministrator]))
        ->patch(route('pto.municipalReports.approve', MunicipalReport::query()->sole()));
    $objReport->listing->forceFill(['lst_status' => 'Suspended'])->save();

    lguMunicipalPage($objLgu)
        ->assertViewHas('documentTotal', 120)
        ->assertViewHas('excluded', fn ($objRows) => $objRows->isEmpty())
        ->assertSee('The frozen PTO copy')
        ->assertDontSee('These totals are not the same.');
});

test('a PTO return stays prominent while other establishments still need attention', function () {
    $objLgu = lguMunicipalUser();
    lguMunicipalReport($objLgu, 'Alpha Inn', 120);
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);
    MunicipalReport::query()->sole()->update(['mrp_status' => MunicipalReport::STATUS_RETURNED, 'mrp_remarks' => 'Recheck March figures.']);
    lguMunicipalReport($objLgu, 'Waiting Inn', 10, MonthlyReportStatus::Submitted);

    lguMunicipalPage($objLgu)
        ->assertSee('Returned by PTO for clarification')
        ->assertSee('Recheck March figures.')
        ->assertSee(e(route('lgu.monthlyReports.index', ['period' => '2026-03', 'show' => 'review'])), false)
        ->assertDontSee('data-confirm-label="Resubmit to PTO"', false);

    // On the list too, even when another year is selected.
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal', ['year' => 2025]))
        ->assertOk()
        ->assertViewHas('section', 'records')
        ->assertSee('PTO returned the March 2026 municipal report.')
        ->assertSee('Recheck March figures.');
});

test('another municipality sees none of this month\'s establishments or totals', function () {
    $objLgu = lguMunicipalUser();
    lguMunicipalReport($objLgu, 'Alpha Inn', 120);

    lguMunicipalPage(makeLguUser(makeMunicipality('Baganga', 'BAGM')))
        ->assertDontSee('Alpha Inn')
        ->assertViewHas('documentTotal', 0);
});

test('whatever makes it ineligible, the explanation is the same and states no cause', function () {
    $objLgu = lguMunicipalUser();
    lguMunicipalReport($objLgu, 'Alpha Inn', 120);
    lguMunicipalReport($objLgu, 'Archived Inn', 30)->listing->forceFill(['lst_status' => 'Archived'])->save();
    lguMunicipalReport($objLgu, 'No Code Inn', 15)->listing->forceFill(['lst_uuid' => null])->save();

    lguMunicipalPage($objLgu)
        ->assertViewHas('excluded', fn ($objRows) => $objRows->pluck('listing.lst_name')->sort()->values()->all() === ['Archived Inn', 'No Code Inn']
            && $objRows->pluck('reason')->unique()->values()->all() === ['Not eligible under the current QR check-in eligibility rule']
            && $objRows->every(fn (array $arrRow) => ! $arrRow['listing']->isQrEnabled()))
        ->assertViewHas('documentTotal', 120);
});
