<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — breadcrumbs and contextual links on the reporting pages,
 * the Provincial Reports month link, and report notification links.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\MunicipalReport;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-06-20'));
afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A verified March 2026 establishment report, with its LGU, establishment
 * and PTO accounts.
 *
 * @return array<string, mixed>
 */
function breadcrumbFixture(): array
{
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Crumb Resort');
    $objLgu = makeLguUser($objListing->municipalityRecord);

    return [
        'listing' => $objListing,
        'lgu' => $objLgu,
        'establishment' => makeEstablishmentUser($objListing),
        'pto' => User::factory()->create(['usr_role' => UserRole::PtoAdministrator]),
        'report' => makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', 25),
    ];
}

test('every reporting page of each role shows a breadcrumb', function () {
    $arrFixture = breadcrumbFixture();
    test()->actingAs($arrFixture['lgu'])->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);
    $objMunicipalReport = MunicipalReport::query()->sole();

    $arrPages = [
        'establishment' => [
            route('establishment.arrivals.monthly'),
            route('establishment.arrivals.monthly.show', $arrFixture['report']),
            route('establishment.arrivals.officialReports'),
        ],
        'lgu' => [
            route('lgu.monthlyReports.index', ['period' => '2026-03']),
            route('lgu.monthlyReports.show', $arrFixture['report']),
            route('lgu.monthlyReports.manualEntry.index'),
            route('lgu.monthlyReports.municipal'),
            route('lgu.monthlyReports.municipal.show', '2026-03'),
            route('lgu.monthlyReports.officialReports', ['period' => '2026-03']),
        ],
        'pto' => [
            route('pto.municipalReports.index', ['year' => 2026, 'month' => 3]),
            route('pto.municipalReports.show', $objMunicipalReport),
            route('pto.monthlyReports.index', ['period' => '2026-03']),
            route('pto.monthlyReports.show', $arrFixture['report']),
            route('pto.monthlyReports.officialReports', ['period' => '2026-03']),
        ],
    ];

    foreach ($arrPages as $strRole => $arrUrls) {
        foreach ($arrUrls as $strUrl) {
            test()->actingAs($arrFixture[$strRole])->get($strUrl)
                ->assertOk()
                ->assertSee('aria-label="Breadcrumb"', false)
                ->assertSee('aria-current="page"', false);
        }
    }
});

test('Provincial Reports opens the requested month and municipality, and ignores a bad period', function () {
    $arrFixture = breadcrumbFixture();
    test()->actingAs($arrFixture['lgu'])->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);

    test()->actingAs($arrFixture['pto'])
        ->get(route('pto.monthlyReports.index', ['period' => '2026-03', 'municipality_id' => $arrFixture['listing']->mun_id]))
        ->assertOk()
        ->assertViewHas('year', 2026)
        ->assertViewHas('activeTab', 'records')
        ->assertViewHas('selectedMunicipalityId', $arrFixture['listing']->mun_id)
        ->assertSee('id="province-month-3" data-modal  class="fixed inset-0 z-50"', false)
        ->assertSee('aria-current="true"', false);

    foreach (['2026-13', '2026-12', 'abc'] as $strPeriod) {
        test()->actingAs($arrFixture['pto'])->get(route('pto.monthlyReports.index', ['period' => $strPeriod]))
            ->assertOk()
            ->assertViewHas('selectedMonth', null)
            ->assertViewHas('activeTab', 'overview');
    }
});

test('returning a municipal report notifies the LGU with a link to that month\'s municipal report', function () {
    $arrFixture = breadcrumbFixture();
    test()->actingAs($arrFixture['lgu'])->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);

    test()->actingAs($arrFixture['pto'])
        ->patch(route('pto.municipalReports.return', MunicipalReport::query()->sole()), ['remarks' => 'Please check March.']);

    $arrNotice = $arrFixture['lgu']->notifications()->get()
        ->first(fn ($objNotice) => str_contains($objNotice->data['message'], 'Please check March.'));

    expect($arrNotice->data['url'])->toBe(route('lgu.monthlyReports.municipal.show', '2026-03'));
});

test('the LGU moves between Establishment Submissions and the same month\'s Municipal Report', function () {
    $arrFixture = breadcrumbFixture();

    test()->actingAs($arrFixture['lgu'])->get(route('lgu.monthlyReports.index', ['period' => '2026-03']))
        ->assertSee(route('lgu.monthlyReports.municipal.show', '2026-03'), false);
    test()->actingAs($arrFixture['lgu'])->get(route('lgu.monthlyReports.municipal.show', '2026-03'))
        ->assertSee(route('lgu.monthlyReports.index', ['period' => '2026-03']), false);
});
