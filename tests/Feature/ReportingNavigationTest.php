<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the reporting sidebar of each role (items and highlighted
 * page) and the stored values shown on the report detail pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\User;
use App\Support\DashboardNavigation;

/**
 * Labels of the sidebar entries marked active for a page key.
 *
 * @return array<int, string>
 */
function reportingNavActiveLabels(User $objUser, string $strActive): array
{
    return collect(DashboardNavigation::sections($objUser, $strActive))
        ->flatten(1)
        ->flatMap(fn (array $arrItem) => [$arrItem, ...($arrItem['children'] ?? [])])
        ->filter(fn (array $arrItem) => $arrItem['active'])
        ->pluck('label')
        ->values()
        ->all();
}

test('each reporting page key highlights exactly its own sidebar item', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Highlight Inn');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $objEstablishment = makeEstablishmentUser($objListing);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    expect(reportingNavActiveLabels($objLgu, 'reports.monthly'))->toBe(['Establishment Submissions'])
        ->and(reportingNavActiveLabels($objLgu, 'reports.manualEntry'))->toBe(['Manual Entry'])
        ->and(reportingNavActiveLabels($objLgu, 'reports.municipal'))->toBe(['Municipal Reports'])
        ->and(reportingNavActiveLabels($objLgu, 'reports.officialReports'))->toBe(['Official DOT Reports'])
        ->and(reportingNavActiveLabels($objEstablishment, 'reports.monthly'))->toBe(['Monthly Reports'])
        ->and(reportingNavActiveLabels($objEstablishment, 'reports.officialReports'))->toBe(['Official DOT Reports'])
        ->and(reportingNavActiveLabels($objPto, 'monthlyReports'))->toBe(['Provincial Reports'])
        ->and(reportingNavActiveLabels($objPto, 'officialReports'))->toBe(['Official DOT Reports']);
});

test('the LGU municipal month page shows stored establishment names, verifier, and breakdown totals', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Visible Name Resort');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $objReport = makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', 4321);
    $arrStored = $objReport->fresh()->getAttributes();

    $strContent = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.show', '2026-03'))
        ->assertOk()
        ->assertSee('Visible Name Resort')
        ->assertSee($objLgu->usr_name)
        ->getContent();

    // Footer: Male, Female, Local, Foreign, Total of the verified reports.
    preg_match('/<tfoot>(.*?)<\/tfoot>/s', $strContent, $arrFooter);
    preg_match_all('/<td class="px-4 py-3 text-right">([\d,]+)<\/td>/', $arrFooter[1], $arrTotals);

    expect($arrTotals[1])->toBe(['4,321', '0', '4,321', '0', '4,321'])
        ->and($objReport->fresh()->getAttributes())->toBe($arrStored);
});

test('the establishment report page shows its name, address, submitter, and verifier', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Named Report Inn');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $objReport = makeVerifiedReportFor($objListing, $objLgu, '2026-03-01', 10);

    test()->actingAs(makeEstablishmentUser($objListing))
        ->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()
        ->assertSee('Named Report Inn')
        ->assertSee('Poblacion, City of Mati')
        ->assertSee("Verified by {$objLgu->usr_name}");
});
