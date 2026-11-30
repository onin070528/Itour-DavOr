<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — how monthly report pages present their data: the
 * Verification History shows readable actions and labelled figures (never
 * raw column names or internal identifiers), and the Report Preview is an
 * A4 portrait sheet.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\User;
use Illuminate\Support\Str;

function presentationMunicipality(): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
}

/**
 * An accommodation establishment that records arrivals: filed under the
 * QR-enabled Accommodation category (as in CategorySeeder), so
 * Listing::requiresArrivalRecords() lets it save and submit monthly reports.
 */
function presentationListing(Municipality $objMunicipality): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create([
        'lst_slug' => Str::slug('presentation-resort-'.Str::random(6)),
        'lst_name' => 'Presentation Resort',
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ]);
}

test('the Verification History shows readable actions and labelled changes, never raw column names or ids', function () {
    $objMati = presentationMunicipality();
    $objListing = presentationListing($objMati);
    $objOwner = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMati->mun_id, 'lst_id' => $objListing->lst_id]);
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMati->mun_id, 'usr_name' => 'Mati Reviewer']);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $objListing->arrivals()->forceCreate([
        'arr_source' => 'staff', 'arr_date' => '2026-09-12', 'arr_visit_type' => 'Daytour',
        'arr_party_male' => 2, 'arr_party_female' => 3, 'arr_party_size' => 5, 'arr_status' => 'Recorded',
    ]);
    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09']);
    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);
    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();

    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.review', $objReport))->assertRedirect();
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.verify', $objReport))->assertRedirect();
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), [
        'total_visitors' => 6,
        'res_this_mun_male' => 3, 'res_this_mun_female' => 3, 'res_this_mun_total' => 6,
        'reason' => 'One walk-in guest was missed.',
    ])->assertSessionHasNoErrors();
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::ForReview);

    // The audit rows themselves keep the raw values.
    expect(OperationLog::query()->where('opl_entity_id', $objReport->mar_id)->where('opl_entity_type', 'monthly_arrival_report')->where('opl_action', 'validate')->sole()->opl_new_values)
        ->toHaveKey('mar_verified_by');

    foreach ([[$objLgu, route('lgu.monthlyReports.show', $objReport)], [$objPto, route('pto.monthlyReports.show', $objReport)]] as [$objViewer, $strUrl]) {
        test()->actingAs($objViewer)->get($strUrl)
            ->assertOk()
            ->assertSee('Verification History')
            ->assertSee('Submitted')
            ->assertSee('Opened for review')
            ->assertSee('Verified')
            ->assertSee('Corrected')
            ->assertSee('One walk-in guest was missed.')
            ->assertSee('Mati Reviewer')
            ->assertSee('Status: Verified → For Review')
            ->assertSee('Total visitors: 5 → 6')
            ->assertDontSee('mar_status')
            ->assertDontSee('mar_total_visitors')
            ->assertDontSee('mar_verified_by')
            ->assertDontSee('mar_verified_at')
            ->assertDontSee('mar_submitted_by');
    }
});

test('the municipal Report Preview is an A4 portrait sheet, and its PDF still downloads', function () {
    $objMati = presentationMunicipality();
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMati->mun_id]);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.preview', '2026-09'))
        ->assertOk()
        ->assertSee('size: A4 portrait', false)
        ->assertSee('width: 210mm', false)
        ->assertSee('min-height: 297mm', false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.pdf', '2026-09'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
