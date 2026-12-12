<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the PTO LGU Submissions list and report page: default
 * month, cards and filters, totals comparison, column errors, earlier
 * remarks, next report, and that browsing never changes anything.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\MonthlyArrivalReport;
use App\Models\MunicipalReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-04-20'));
afterEach(fn () => CarbonImmutable::setTestNow());

function ptoUxPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

/**
 * A March 2026 municipal report submitted by that municipality's LGU, with
 * one verified establishment report per [name => total].
 *
 * @param  array<string, int>  $arrEstablishments
 */
function ptoUxSubmit(string $strMunicipality, string $strCode, array $arrEstablishments): MunicipalReport
{
    $objLgu = makeLguUser(makeMunicipality($strMunicipality, $strCode));

    foreach ($arrEstablishments as $strName => $intTotal) {
        $objListing = makeEstablishmentListing($strMunicipality, $strCode, $strName, ['lst_uuid' => (string) Str::uuid()]);
        makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', $intTotal);
    }

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);

    return MunicipalReport::query()->where('mun_id', $objLgu->mun_id)->sole();
}

/** @return array<int, array<string, mixed>> */
function ptoUxSnapshot(): array
{
    return [
        MonthlyArrivalReport::query()->orderBy('mar_id')->get()->map->getAttributes()->all(),
        MunicipalReport::query()->orderBy('mrp_id')->get()->map->getAttributes()->all(),
    ];
}

function ptoUxPage(MunicipalReport $objReport): mixed
{
    return test()->actingAs(ptoUxPto())->get(route('pto.municipalReports.show', $objReport))->assertOk();
}

test('the list opens on last month with reports for review first, and keeps the filter into a report', function () {
    $objVerified = ptoUxSubmit('Baganga', 'PTOA', ['One Inn' => 5]);
    test()->actingAs(ptoUxPto())->patch(route('pto.municipalReports.approve', $objVerified));
    $objWaiting = ptoUxSubmit('Tarragona', 'PTOB', ['Two Inn' => 7]);

    test()->actingAs(ptoUxPto())->get(route('pto.municipalReports.index'))
        ->assertOk()
        ->assertViewHas('period', fn ($dtPeriod) => $dtPeriod->format('Y-m') === '2026-03')
        ->assertViewHas('rows', fn ($objRows) => $objRows->first()['municipality']->mun_name === 'Tarragona')
        ->assertViewHas('counts', fn ($objCounts) => $objCounts['For Review'] === 1 && $objCounts['Verified'] === 1);

    test()->actingAs(ptoUxPto())->get(route('pto.municipalReports.index', ['year' => 2026, 'month' => 3, 'status' => 'for_review', 'q' => 'tarra']))
        ->assertViewHas('rows', fn ($objRows) => $objRows->count() === 1)
        ->assertSee(e(route('pto.municipalReports.show', ['municipalReport' => $objWaiting, 'status' => 'for_review', 'q' => 'tarra'])), false);

    test()->actingAs(ptoUxPto())->get(route('pto.municipalReports.show', ['municipalReport' => $objWaiting, 'status' => 'for_review', 'q' => 'tarra']))
        ->assertSee(e(route('pto.municipalReports.index', ['year' => 2026, 'month' => 3, 'status' => 'for_review', 'q' => 'tarra'])), false);
});

test('an establishment left out of the documents is shown with both totals, changing nothing', function () {
    $objReport = ptoUxSubmit('Lupon', 'PTOC', ['Alpha Inn' => 120, 'Suspended Inn' => 30]);
    MonthlyArrivalReport::query()->where('mar_total_visitors', 30)->sole()->listing->forceFill(['lst_status' => 'Suspended'])->save();
    $arrBefore = ptoUxSnapshot();

    ptoUxPage($objReport)
        ->assertViewHas('documentTotal', 120)
        ->assertSee('150')
        ->assertSee('These totals are not the same.')
        ->assertSee('No — Not eligible under the current QR check-in eligibility rule')
        ->assertSee(route('pto.monthlyReports.show', MonthlyArrivalReport::query()->where('mar_total_visitors', 30)->sole()), false)
        ->assertSee('data-submit-once', false);

    expect(ptoUxSnapshot())->toBe($arrBefore);
});

test('a verified report compares with its frozen copy only, even after eligibility changes', function () {
    $objReport = ptoUxSubmit('Lupon', 'PTOD', ['Alpha Inn' => 120]);
    test()->actingAs(ptoUxPto())->patch(route('pto.municipalReports.approve', $objReport));
    MonthlyArrivalReport::query()->sole()->listing->forceFill(['lst_status' => 'Suspended'])->save();
    $arrFrozen = $objReport->fresh()->mrp_frozen_snapshot;

    ptoUxPage($objReport->fresh())
        ->assertViewHas('documentTotal', 120)
        ->assertDontSee('These totals are not the same.')
        ->assertSee($objReport->fresh()->mrp_verification_code)
        ->assertSee('No. 1');

    expect($objReport->fresh()->mrp_frozen_snapshot)->toBe($arrFrozen);

    // A verified report with no saved copy shows no document total, never a live one.
    $objReport->fresh()->forceFill(['mrp_frozen_snapshot' => null])->save();

    ptoUxPage($objReport->fresh())->assertViewHas('documentTotal', null)->assertSee('No frozen copy saved');
});

test('column errors show before Verify, and the server still refuses', function () {
    $objReport = ptoUxSubmit('Lupon', 'PTOE', ['Broken Inn' => 10]);
    MonthlyArrivalReport::query()->sole()->forceFill(['mar_party_male' => 50])->save();

    ptoUxPage($objReport)
        ->assertViewHas('balanceErrors', fn (array $arrErrors) => $arrErrors !== [])
        ->assertSee('This report cannot be verified yet');

    test()->actingAs(ptoUxPto())->patch(route('pto.municipalReports.approve', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    expect($objReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_SUBMITTED);
});

test('old return remarks are labelled once resubmitted, and stored remarks stay', function () {
    $objReport = ptoUxSubmit('Lupon', 'PTOF', ['Alpha Inn' => 12]);
    test()->actingAs(ptoUxPto())->patch(route('pto.municipalReports.return', $objReport), ['remarks' => 'Recheck March.']);

    ptoUxPage($objReport->fresh())->assertSee('PTO Remarks')->assertDontSee('From an earlier return');

    $objLgu = User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objReport->mun_id)->sole();
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);

    ptoUxPage($objReport->fresh())->assertSee('From an earlier return')->assertSee('Recheck March.');
    expect($objReport->fresh()->mrp_remarks)->toBe('Recheck March.');
});

test('return remarks are required, and a rejected entry reopens the popup with the text kept', function () {
    $objReport = ptoUxSubmit('Lupon', 'PTOG', ['Alpha Inn' => 12]);
    $strLong = str_repeat('a', 2001);
    $strUrl = route('pto.municipalReports.show', $objReport);

    test()->actingAs(ptoUxPto())->from($strUrl)->followingRedirects()
        ->patch(route('pto.municipalReports.return', $objReport), ['remarks' => $strLong])
        ->assertOk()
        ->assertSee('id="return-report-modal" data-modal  class="fixed inset-0 z-50"', false)
        ->assertSee($strLong);

    expect($objReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_SUBMITTED);
});

test('Next report to review offers only another For Review report of the same month', function () {
    $objCurrent = ptoUxSubmit('Baganga', 'PTOH', ['One Inn' => 5]);
    $objVerified = ptoUxSubmit('Cateel', 'PTOI', ['Two Inn' => 5]);
    $objReturned = ptoUxSubmit('Lupon', 'PTOJ', ['Three Inn' => 5]);
    test()->actingAs(ptoUxPto())->patch(route('pto.municipalReports.approve', $objVerified));
    test()->actingAs(ptoUxPto())->patch(route('pto.municipalReports.return', $objReturned), ['remarks' => 'x']);
    $objOtherMonth = ptoUxSubmit('Manay', 'PTOK', ['Four Inn' => 5]);
    $objOtherMonth->forceFill(['mrp_period_start' => '2026-02-01', 'mrp_period_end' => '2026-02-28'])->save();

    ptoUxPage($objCurrent)->assertViewHas('nextReport', null)->assertDontSee('Next report to review');

    $objWaiting = ptoUxSubmit('Tarragona', 'PTOL', ['Five Inn' => 5]);
    $arrBefore = ptoUxSnapshot();

    ptoUxPage($objCurrent)
        ->assertViewHas('nextReport', fn ($objNext) => $objNext->mrp_id === $objWaiting->mrp_id)
        ->assertSee('Next report to review: Tarragona');

    expect(ptoUxSnapshot())->toBe($arrBefore);
});

test('only the PTO can open these pages', function () {
    $objReport = ptoUxSubmit('Lupon', 'PTOM', ['Alpha Inn' => 12]);
    $objLgu = User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objReport->mun_id)->sole();

    test()->actingAs($objLgu)->get(route('pto.municipalReports.index'))->assertForbidden();
    test()->actingAs($objLgu)->get(route('pto.municipalReports.show', $objReport))->assertForbidden();
});
