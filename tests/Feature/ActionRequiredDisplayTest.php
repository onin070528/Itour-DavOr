<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the screens that show the action-required counts: the
 * sidebar badges (hidden at zero, capped at 99+), the dashboard "Needs
 * your attention" card (same numbers as the badges, links to the right
 * filtered page) and role isolation. The counting rules themselves are
 * tested in ActionRequiredServiceTest.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\User;
use App\Services\ActionRequiredService;
use Illuminate\Support\Str;

function ardListing(string $strName, array $arrOverrides = []): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Resort',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
    ]);
    $objListing->forceFill($arrOverrides)->save();

    return $objListing;
}

function ardEstablishmentUser(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $objListing->lst_name,
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

function ardLgu(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_subtitle' => $objListing->lst_municipality,
        'mun_id' => $objListing->mun_id,
    ]);
}

function ardPendingArrivals(Listing $objListing, int $intCount): void
{
    for ($intIndex = 0; $intIndex < $intCount; $intIndex++) {
        $objListing->arrivals()->forceCreate([
            'arr_source' => ArrivalSource::SelfCheckin,
            'arr_status' => ArrivalStatus::Pending,
            'arr_date' => now()->toDateString(),
            'arr_visit_type' => 'Daytour',
            'arr_party_size' => 2,
        ]);
    }
}

test('the establishment dashboard card and the sidebar badge show the same count and link to the filtered list', function () {
    $objListing = ardListing('Badge Resort');
    $objUser = ardEstablishmentUser($objListing);
    ardPendingArrivals($objListing, 3);

    test()->actingAs($objUser)->get(route('establishment.dashboard'))
        ->assertOk()
        ->assertSee('Needs your attention')
        ->assertSee('data-attention-item="arrivals_pending"', false)
        ->assertSee(route('establishment.arrivals.index', ['status' => 'Pending']), false)
        ->assertSee('data-count-badge="3" data-nav-badge="arrivals">3<', false)
        ->assertSee('data-count-badge="3">3<', false);
});

test('a badge over 99 shows 99+, and a screen reader hears what it means', function () {
    $objListing = ardListing('Busy Resort');
    $objUser = ardEstablishmentUser($objListing);
    ardPendingArrivals($objListing, 120);

    test()->actingAs($objUser)->get(route('establishment.dashboard'))
        ->assertOk()
        ->assertSee('data-count-badge="120" data-nav-badge="arrivals">99+<', false)
        ->assertSee('items need your action');
});

test('no badge and an empty attention card when nothing is waiting', function () {
    $objListing = ardListing('Quiet Resort');
    $objUser = ardEstablishmentUser($objListing);

    test()->actingAs($objUser)->get(route('establishment.dashboard'))
        ->assertOk()
        ->assertDontSee('data-nav-badge', false)
        ->assertSee('Nothing is waiting for your action right now.');
});

test('the LGU dashboard card matches its badges and shows only its own municipality\'s work', function () {
    $objListing = ardListing('Waiting Inn', ['lst_status' => 'FOR_LGU_REVIEW']);
    $objLgu = ardLgu($objListing);
    $objBaganga = Municipality::query()->firstOrCreate(['mun_code' => 'BAGANGA'], ['mun_name' => 'Baganga']);
    ardListing('Baganga Inn', ['lst_status' => 'FOR_LGU_REVIEW', 'mun_id' => $objBaganga->mun_id, 'lst_municipality' => 'Baganga']);

    $objResponse = test()->actingAs($objLgu)->get(route('lgu.dashboard'))->assertOk();

    $objResponse->assertSee('data-attention-item="listings_lgu_review"', false)
        ->assertSee('data-count-badge="1" data-nav-badge="directory">1<', false)
        ->assertViewHas('attentionItems', fn (array $arrItems) => collect($arrItems)->sum('count') === 1);
});

test('the PTO card links municipal reports to the LGU Submissions workflow, and has no report-output badges', function () {
    $objListing = ardListing('Report Inn');
    $objSubmitter = ardLgu($objListing);
    MunicipalReport::query()->create([
        'mrp_municipality' => 'City of Mati', 'mun_id' => $objListing->mun_id, 'mrp_submitted_by' => $objSubmitter->usr_id,
        'mrp_period_start' => '2026-10-01', 'mrp_period_end' => '2026-10-31', 'mrp_total_arrivals' => 10,
        'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
    ]);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($objPto)->get(route('pto.dashboard'))
        ->assertOk()
        ->assertSee(route('pto.municipalReports.index', ['tab' => 'needs-action']), false)
        ->assertSee('data-count-badge="1" data-nav-badge="municipalReports">1<', false)
        ->assertDontSee('data-nav-badge="monthlyReports"', false)
        ->assertDontSee('data-nav-badge="officialReports"', false);
});

test('an establishment never sees LGU or PTO queues, even with LGU work in its municipality', function () {
    $objListing = ardListing('Own Resort');
    $objUser = ardEstablishmentUser($objListing);
    ardListing('Neighbour Inn', ['lst_status' => 'FOR_LGU_REVIEW']);

    $arrKeys = collect(app(ActionRequiredService::class)->itemsFor($objUser))->pluck('key')->all();

    expect($arrKeys)->toBe([]);
    test()->actingAs($objUser)->get(route('establishment.dashboard'))->assertOk()->assertDontSee('listings_lgu_review');
});
