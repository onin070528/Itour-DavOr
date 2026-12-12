<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests that tbl_security_logs records genuine refusals only — a
 * request that actually ends in 403, once per request and once per short
 * window — and never the ordinary permission checks a page makes while
 * rendering (E1). Explicit denial logging (archive) is unchanged, and a
 * logging failure never turns a 403 into a 500.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The access_denied rows written for one user.
 */
function boundaryDenials(User $objUser): array
{
    return SecurityLog::query()
        ->where('usr_id', $objUser->usr_id)
        ->where('sec_event_type', 'access_denied')
        ->orderBy('sec_id')
        ->pluck('sec_details')
        ->all();
}

test('an LGU viewing its own report pages creates no denial rows, although the pages check permissions that say no', function () {
    [$objListing, , $objReport] = dtaOneAugustReport();
    $objReport = dtaOneSubmit($objReport);
    $objLgu = dtaOneLgu($objListing);

    // A just-Submitted report: Verify/Return/Correct all say "no" while
    // the page renders — ordinary checks, not denied access.
    expect($objLgu->can('verify', $objReport))->toBeFalse();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertOk();
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-08']))->assertOk();
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal'))->assertOk();
    test()->actingAs($objLgu)->get(route('lgu.dashboard'))->assertOk();

    expect(boundaryDenials($objLgu))->toBe([]);
});

test('a genuine cross-municipality refusal creates exactly one row with the refused ability and target', function () {
    [, , $objReport] = dtaOneAugustReport();
    $objReport = dtaOneSubmit($objReport);
    $objOtherLgu = dtaOneLgu(dtaOneListing('Baganga Inn', 'Baganga', 'BAGA'));

    test()->actingAs($objOtherLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertForbidden();

    expect(boundaryDenials($objOtherLgu))->toBe([[
        'ability' => 'view',
        'resource' => MonthlyArrivalReport::class,
        'target_municipality_id' => $objReport->mun_id,
    ]]);
});

test('the same refusal repeated within the window is recorded once, and again after the window', function () {
    [, , $objReport] = dtaOneAugustReport();
    $objOtherLgu = dtaOneLgu(dtaOneListing('Baganga Inn', 'Baganga', 'BAGA'));
    $objReport = dtaOneSubmit($objReport);

    test()->actingAs($objOtherLgu)->patch(route('lgu.monthlyReports.review', $objReport))->assertForbidden();
    test()->actingAs($objOtherLgu)->patch(route('lgu.monthlyReports.review', $objReport))->assertForbidden();
    expect(boundaryDenials($objOtherLgu))->toHaveCount(1);

    test()->travel(31)->seconds();
    test()->actingAs($objOtherLgu)->patch(route('lgu.monthlyReports.review', $objReport))->assertForbidden();
    expect(boundaryDenials($objOtherLgu))->toHaveCount(2);
    expect($objReport->fresh()->mar_status->value)->toBe('Submitted');
});

test('an LGU archive attempt is still refused and logged once under the archive ability', function () {
    $objMati = hardeningMunicipality('City of Mati', 'MATI');
    $objLgu = hardeningLgu($objMati);
    $objAttraction = hardeningListing($objMati, ['lst_name' => 'Mati Falls']);

    test()->actingAs($objLgu)->patch(route('lgu.directory.destinations.archive', $objAttraction))->assertForbidden();

    expect(boundaryDenials($objLgu))->toBe([[
        'ability' => 'archive',
        'resource' => Listing::class,
        'target_municipality_id' => $objMati->mun_id,
    ]]);
    expect($objAttraction->fresh()->lst_status)->not->toBe('Archived');
});

test('a refusal the code already logged is not logged a second time at the 403', function () {
    $objMati = hardeningMunicipality('City of Mati', 'MATI');
    $objBaganga = hardeningMunicipality('Baganga', 'BAG');
    $objMatiLgu = hardeningLgu($objMati);
    $objBagangaListing = hardeningListing($objBaganga, ['lst_name' => 'Baganga Falls']);

    test()->actingAs($objMatiLgu)->patch(route('lgu.directory.destinations.archive', $objBagangaListing))->assertForbidden();

    // AuthorizesOwnMunicipality logs municipality_scope itself; the 403
    // boundary sees the request-level marker and adds nothing.
    expect(boundaryDenials($objMatiLgu))->toBe([[
        'ability' => 'municipality_scope',
        'resource' => Listing::class,
        'target_municipality_id' => $objBaganga->mun_id,
    ]]);
});

test('a security log that cannot be written never turns the 403 into a 500', function () {
    [, , $objReport] = dtaOneAugustReport();
    $objOtherLgu = dtaOneLgu(dtaOneListing('Baganga Inn', 'Baganga', 'BAGA'));
    SecurityLog::creating(function (): void {
        throw new RuntimeException('security log table unavailable');
    });

    test()->actingAs($objOtherLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertForbidden();
});

test('the 403 boundary keeps the pre-E1 scope: another role refused by a policy is not added to the security log', function () {
    [, , $objReport] = dtaOneAugustReport();
    $objOtherStaff = dtaOneStaff(dtaOneListing('Other Inn', 'Baganga', 'BAGA'));

    test()->actingAs($objOtherStaff)->get(route('establishment.arrivals.monthly.show', $objReport))->assertForbidden();

    expect(boundaryDenials($objOtherStaff))->toBe([]);
});
