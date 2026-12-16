<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the Group Breakdown of both arrival forms: origin rows
 * (province / country) summed into the existing DOT DTA-1 residence
 * columns, unknown genders and unassigned visitors kept as Not Specified,
 * arr_origin_details storage and validation, the older request shape still
 * accepted, unchanged DTA-1 / DTA-2M / official report figures for
 * equivalent input, the edit form pre-fill, and the origin display in the
 * Establishment, LGU and PTO portals.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\User;
use App\Support\ArrivalOrigins;
use App\Support\DtaMunicipalReportBuilder;
use App\Support\DtaOneReportBuilder;
use App\Support\OfficialReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Own prefixed helpers, so this file runs on its own.

function breakdownListing(string $strName = 'Breakdown Bay Resort', string $strMunicipality = 'City of Mati', string $strCode = 'MATI'): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strMunicipality]);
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
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    // A linked account: without one the QR form refuses registrations.
    breakdownStaff($objListing);

    return $objListing;
}

/** The establishment's account (created once per listing). */
function breakdownStaff(Listing $objListing): User
{
    $objExisting = User::query()->where('lst_id', $objListing->lst_id)->first();

    if ($objExisting !== null) {
        return $objExisting;
    }

    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $objListing->lst_name,
        'usr_organization_subtitle' => 'Brgy. Dahican',
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

function breakdownQrPayload(array $arrOverrides = []): array
{
    return array_merge([
        'visitorName' => 'Ana Reyes',
        'visitorContact' => '0917 555 0101',
        'visitType' => 'Overnight',
        'totalVisitors' => 5,
        'submissionKey' => (string) Str::uuid(),
    ], $arrOverrides);
}

function breakdownStaffPayload(array $arrOverrides = []): array
{
    return array_merge([
        'date' => now()->toDateString(),
        'visitType' => 'Daytour',
        'totalVisitors' => 5,
        'submissionKey' => (string) Str::uuid(),
    ], $arrOverrides);
}

/** One Group Breakdown row as the form sends it. */
function breakdownRow(string $strBucket, ?string $strName = null, ?int $intMale = null, ?int $intFemale = null, ?int $intTotal = null, bool $blnTotalOnly = false): array
{
    return ['bucket' => $strBucket, 'name' => $strName, 'male' => $intMale, 'female' => $intFemale, 'total' => $intTotal, 'totalOnly' => $blnTotalOnly];
}

function breakdownCheckin(Listing $objListing, array $arrOverrides = []): Arrival
{
    test()->postJson(route('checkin.store', $objListing->lst_uuid), breakdownQrPayload($arrOverrides))->assertOk();

    return Arrival::query()->where('lst_id', $objListing->lst_id)->latest('arr_id')->firstOrFail();
}

/** The DTA-1 residence and derived columns of a row. */
function breakdownColumns(Arrival $objArrival): array
{
    return collect($objArrival->getAttributes())
        ->filter(fn ($mixValue, string $strColumn) => str_starts_with($strColumn, 'arr_res_') || str_starts_with($strColumn, 'arr_party_'))
        ->map(fn ($mixValue) => $mixValue === null ? null : (int) $mixValue)
        ->all();
}

function breakdownLgu(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objListing->lst_municipality} Tourism Office",
        'usr_organization_subtitle' => $objListing->lst_municipality,
        'mun_id' => $objListing->mun_id,
    ]);
}

function breakdownSubmittedReport(User $objStaff): MonthlyArrivalReport
{
    test()->actingAs($objStaff)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => now()->format('Y-m')])->assertRedirect();
    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objStaff->lst_id)->sole();
    $objReport->forceFill(['mar_status' => MonthlyReportStatus::Submitted, 'mar_submitted_by' => $objStaff->usr_id, 'mar_submitted_at' => now()])->save();

    return $objReport;
}

// --- Migration ---

test('the origin details migration is additive and rolls back cleanly', function () {
    $objMigration = require database_path('migrations/2026_12_13_230000_add_origin_details_to_arrivals_table.php');
    $objListing = breakdownListing();
    $objArrival = breakdownCheckin($objListing, ['totalVisitors' => 2]);

    expect(Schema::hasColumn('tbl_arrivals', 'arr_origin_details'))->toBeTrue()
        ->and($objArrival->arr_origin_details)->toBeNull();

    $objMigration->down();
    expect(Schema::hasColumn('tbl_arrivals', 'arr_origin_details'))->toBeFalse()
        ->and(Arrival::query()->find($objArrival->arr_id)?->arr_party_size)->toBe(2);

    $objMigration->up();
    expect(Schema::hasColumn('tbl_arrivals', 'arr_origin_details'))->toBeTrue();
});

// --- Option lists ---

test('the province list pins the Davao Region, offers Davao City, and never offers Davao Oriental', function () {
    $arrOptions = ArrivalOrigins::provinceOptions();

    expect($arrOptions['pinned'])->toBe(['Davao City', 'Davao del Sur', 'Davao del Norte', 'Davao de Oro', 'Davao Occidental'])
        ->and($arrOptions['all'])->toContain('Davao City', 'Cebu', 'Metro Manila', 'Maguindanao del Sur')
        ->and($arrOptions['all'])->not->toContain('Davao Oriental')
        ->and(array_diff($arrOptions['pinned'], $arrOptions['all']))->toBe([]);
});

test('the country list is the full ISO 3166-1 list without the Philippines, keeping earlier spellings', function () {
    $arrOptions = ArrivalOrigins::countryOptions();

    expect($arrOptions['all'])->toHaveCount(248)
        ->and($arrOptions['all'])->not->toContain('Philippines')
        ->and($arrOptions['all'])->toContain('Timor-Leste', 'Micronesia', 'Japan', 'South Korea', 'Czech Republic', 'Turkey', 'Hong Kong')
        ->and(array_diff($arrOptions['pinned'], $arrOptions['all']))->toBe([])
        ->and(count(array_unique($arrOptions['all'])))->toBe(248);
});

// --- Saving and aggregation ---

test('several provinces and countries are summed into the existing Other Province and Foreign columns', function () {
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 8,
        'origins' => [
            breakdownRow('other_prov', 'Davao City', 1, 1),
            breakdownRow('other_prov', 'Cebu', 2, 1),
            breakdownRow('foreign', 'Japan', null, null, 1, true),
            breakdownRow('foreign', 'South Korea', 1, 0),
        ],
    ]);

    expect(breakdownColumns($objArrival))->toMatchArray([
        'arr_res_other_prov_male' => 3, 'arr_res_other_prov_female' => 2, 'arr_res_other_prov_total' => 5,
        'arr_res_foreign_male' => 1, 'arr_res_foreign_female' => 0, 'arr_res_foreign_total' => 2,
        'arr_res_this_mun_male' => null, 'arr_res_this_mun_female' => null, 'arr_res_this_mun_total' => null,
        'arr_res_other_mun_total' => null,
        'arr_party_male' => 4, 'arr_party_female' => 2, 'arr_party_local' => 5, 'arr_party_foreign' => 2,
    ])
        // The single-name columns the Top Origins lines read get the largest origin.
        ->and($objArrival->arr_local_origin_place)->toBe('Cebu')
        ->and($objArrival->arr_foreign_country)->toBe('Japan')
        ->and($objArrival->arr_origin_details)->toBe([
            ['bucket' => 'other_prov', 'name' => 'Davao City', 'male' => 1, 'female' => 1, 'total' => 2, 'gender_unknown' => false],
            ['bucket' => 'other_prov', 'name' => 'Cebu', 'male' => 2, 'female' => 1, 'total' => 3, 'gender_unknown' => false],
            ['bucket' => 'foreign', 'name' => 'Japan', 'male' => null, 'female' => null, 'total' => 1, 'gender_unknown' => true],
            ['bucket' => 'foreign', 'name' => 'South Korea', 'male' => 1, 'female' => 0, 'total' => 1, 'gender_unknown' => false],
        ]);
});

test('the two Davao Oriental groups keep their own columns and take no place name', function () {
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 5,
        'origins' => [breakdownRow('this_mun', null, 2, 1), breakdownRow('other_mun', null, null, null, 2, true)],
    ]);

    expect(breakdownColumns($objArrival))->toMatchArray([
        'arr_res_this_mun_male' => 2, 'arr_res_this_mun_female' => 1, 'arr_res_this_mun_total' => 3,
        'arr_res_other_mun_male' => null, 'arr_res_other_mun_female' => null, 'arr_res_other_mun_total' => 2,
        'arr_party_local' => 5, 'arr_party_foreign' => null,
    ])->and($objArrival->arr_local_origin_place)->toBeNull();
});

test('an unknown male/female split keeps Male and Female NULL and never invents one', function () {
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 4,
        // A total-only row that still carries hidden male/female values from before the switch.
        'origins' => [breakdownRow('foreign', 'Japan', 3, 1, 4, true)],
    ]);

    expect(breakdownColumns($objArrival))->toMatchArray([
        'arr_res_foreign_male' => null, 'arr_res_foreign_female' => null, 'arr_res_foreign_total' => 4,
        'arr_party_male' => null, 'arr_party_female' => null,
    ])->and($objArrival->arr_origin_details[0])->toMatchArray(['male' => null, 'female' => null, 'total' => 4, 'gender_unknown' => true]);
});

test('one place for the whole group keeps its Total while Male / Female stay partly not specified', function () {
    // The form sends the only place chosen with Total = Total Visitors.
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 10,
        'origins' => [breakdownRow('other_prov', 'Davao City', null, 5, 10)],
    ]);

    expect(breakdownColumns($objArrival))->toMatchArray([
        'arr_res_other_prov_male' => null, 'arr_res_other_prov_female' => 5, 'arr_res_other_prov_total' => 10,
        'arr_party_male' => null, 'arr_party_female' => 5, 'arr_party_local' => 10,
    ])
        ->and($objArrival->arr_local_origin_place)->toBe('Davao City')
        ->and($objArrival->arr_origin_details[0])->toMatchArray(['male' => null, 'female' => 5, 'total' => 10, 'gender_unknown' => false])
        ->and($objArrival->breakdownSummary()['residenceUnspecified'])->toBe(0);
});

test('a split row Total smaller than its Male + Female is ignored for the Male + Female sum', function () {
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 5,
        'origins' => [breakdownRow('this_mun', null, 3, 2, 1)],
    ]);

    expect($objArrival->arr_res_this_mun_total)->toBe(5)
        ->and($objArrival->arr_origin_details[0])->toMatchArray(['male' => 3, 'female' => 2, 'total' => 5]);
});

test('a blank box stays not specified while an entered 0 stays zero', function () {
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 3,
        'origins' => [breakdownRow('other_prov', 'Cebu', 0, null), breakdownRow('foreign', 'Japan', 2, null)],
    ]);

    expect(breakdownColumns($objArrival))->toMatchArray([
        'arr_res_other_prov_male' => 0, 'arr_res_other_prov_female' => null, 'arr_res_other_prov_total' => 0,
        'arr_res_foreign_male' => 2, 'arr_res_foreign_female' => null, 'arr_res_foreign_total' => 2,
    ])->and($objArrival->arr_origin_details[0])->toMatchArray(['male' => 0, 'female' => null, 'total' => 0]);
});

test('nothing assigned, a selected origin with blank boxes, or a partial breakdown all save with the rest Not Specified', function (array $arrOrigins, ?int $intForeignTotal) {
    $objArrival = breakdownCheckin(breakdownListing(), ['totalVisitors' => 6, 'origins' => $arrOrigins]);

    expect($objArrival->arr_party_size)->toBe(6)
        ->and($objArrival->arr_res_foreign_total)->toBe($intForeignTotal)
        ->and($objArrival->arr_res_this_mun_total)->toBeNull()
        ->and($objArrival->breakdownSummary()['residenceUnspecified'])->toBe(6 - (int) $intForeignTotal);
})->with([
    'nothing assigned' => [[], null],
    'origin chosen, boxes blank' => [[['bucket' => 'foreign', 'name' => 'Japan', 'male' => null, 'female' => null, 'total' => null, 'totalOnly' => false]], null],
    'partially assigned' => [[['bucket' => 'foreign', 'name' => 'Japan', 'male' => 1, 'female' => 1, 'total' => null, 'totalOnly' => false]], 2],
]);

test('the QR form saves a breakdown larger than the total as entered, never capped', function () {
    $objListing = breakdownListing();

    test()->postJson(route('checkin.store', $objListing->lst_uuid), breakdownQrPayload([
        'totalVisitors' => 2,
        'origins' => [breakdownRow('other_prov', 'Cebu', 2, 2), breakdownRow('foreign', 'Japan', null, null, 1, true)],
    ]))->assertOk()->assertJsonMissingValidationErrors();

    $objArrival = Arrival::query()->sole();

    // Reported total kept; every entered count stored in the existing DTA-1 columns.
    expect($objArrival->arr_party_size)->toBe(2)
        ->and(breakdownColumns($objArrival))->toMatchArray([
            'arr_res_other_prov_male' => 2, 'arr_res_other_prov_female' => 2, 'arr_res_other_prov_total' => 4,
            'arr_res_foreign_male' => null, 'arr_res_foreign_female' => null, 'arr_res_foreign_total' => 1,
            'arr_party_male' => 2, 'arr_party_female' => 2, 'arr_party_local' => 4, 'arr_party_foreign' => 1,
        ])
        ->and(collect($objArrival->arr_origin_details)->pluck('total')->all())->toBe([4, 1])
        // Flagged as before, so staff see it needs a look before approving.
        ->and($objArrival->hasCountDiscrepancy())->toBeTrue();
});

test('Record Arrival saves a breakdown larger than the total as entered, never capped', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);

    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload([
        'totalVisitors' => 3,
        'origins' => [breakdownRow('this_mun', null, 3, 1), breakdownRow('other_mun', null, null, null, 2, true)],
    ]))->assertOk()->assertJsonMissingValidationErrors();

    $objArrival = Arrival::query()->sole();

    expect($objArrival->arr_party_size)->toBe(3)
        ->and(breakdownColumns($objArrival))->toMatchArray([
            'arr_res_this_mun_male' => 3, 'arr_res_this_mun_female' => 1, 'arr_res_this_mun_total' => 4,
            'arr_res_other_mun_male' => null, 'arr_res_other_mun_female' => null, 'arr_res_other_mun_total' => 2,
            'arr_party_local' => 6,
        ]);
});

test('an over-assigned correction is saved too, on Edit of a QR check-in', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    $objArrival = breakdownCheckin($objListing, ['totalVisitors' => 2]);

    test()->actingAs($objStaff)->putJson(route('establishment.arrivals.update', $objArrival), [
        'date' => $objArrival->arr_date->toDateString(),
        'visitType' => 'Overnight',
        'totalVisitors' => 2,
        'reason' => 'Confirmed origins at the front desk.',
        'origins' => [breakdownRow('foreign', 'Japan', 2, 1)],
    ])->assertOk();

    expect($objArrival->fresh()->arr_res_foreign_total)->toBe(3);
});

test('the older residence grid keeps its existing over-total rule', function () {
    $objListing = breakdownListing();

    test()->postJson(route('checkin.store', $objListing->lst_uuid), breakdownQrPayload([
        'totalVisitors' => 2,
        'residence' => ['other_prov' => ['male' => 2, 'female' => 2]],
    ]))->assertStatus(422)->assertJsonValidationErrors(['residence' => 'more than the reported total of 2']);

    expect(Arrival::query()->count())->toBe(0);
});

test('origin rows are validated against the lists and cannot repeat', function (array $arrOrigins, string $strField, string $strMessage) {
    $objListing = breakdownListing();

    test()->postJson(route('checkin.store', $objListing->lst_uuid), breakdownQrPayload(['totalVisitors' => 9, 'origins' => $arrOrigins]))
        ->assertStatus(422)
        ->assertJsonValidationErrors([$strField => $strMessage]);

    expect(Arrival::query()->count())->toBe(0);
})->with([
    'Davao Oriental is not an Other Province' => [[['bucket' => 'other_prov', 'name' => 'Davao Oriental', 'male' => 1]], 'origins.0.name', 'Davao Oriental is not an Other Province'],
    'a province not on the list' => [[['bucket' => 'other_prov', 'name' => 'Atlantis', 'male' => 1]], 'origins.0.name', 'not on the province list'],
    'a country not on the list' => [[['bucket' => 'foreign', 'name' => 'Philippines', 'total' => 1, 'totalOnly' => true]], 'origins.0.name', 'not on the country list'],
    'the same province twice' => [[['bucket' => 'other_prov', 'name' => 'Cebu', 'male' => 1], ['bucket' => 'other_prov', 'name' => 'Cebu', 'female' => 1]], 'origins.1.name', 'Cebu is listed twice'],
    'This City/Municipality twice' => [[['bucket' => 'this_mun', 'male' => 1], ['bucket' => 'this_mun', 'female' => 1]], 'origins.1.name', 'listed twice'],
    'a place name on a Davao Oriental group' => [[['bucket' => 'other_mun', 'name' => 'Cebu', 'male' => 1]], 'origins.0.name', 'does not take a place name'],
    'an unknown residence group' => [[['bucket' => 'mars', 'male' => 1]], 'origins.0.bucket', 'invalid'],
    'a negative count' => [[['bucket' => 'foreign', 'name' => 'Japan', 'male' => -1]], 'origins.0.male', 'at least 0'],
]);

test('the rows and the old grid are never sent together', function () {
    $objListing = breakdownListing();

    test()->postJson(route('checkin.store', $objListing->lst_uuid), breakdownQrPayload([
        'origins' => [breakdownRow('foreign', 'Japan', 1, 0)],
        'residence' => ['foreign' => ['male' => 1]],
    ]))->assertStatus(422)->assertJsonValidationErrors('residence');
});

test('the older request shape (an offline-queued check-in) is still saved exactly as before', function () {
    $objArrival = breakdownCheckin(breakdownListing(), [
        'totalVisitors' => 3,
        'residence' => ['other_prov' => ['male' => 1, 'female' => 1]],
        'originProvince' => 'Davao del Sur',
    ]);

    expect(breakdownColumns($objArrival))->toMatchArray(['arr_res_other_prov_male' => 1, 'arr_res_other_prov_female' => 1, 'arr_res_other_prov_total' => 2])
        ->and($objArrival->arr_local_origin_place)->toBe('Davao del Sur')
        ->and($objArrival->arr_origin_details)->toBeNull();
});

test('Record Arrival saves the same rows the same way as the QR form', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    $arrOrigins = [breakdownRow('this_mun', null, 1, 1), breakdownRow('foreign', 'Japan', null, null, 2, true)];

    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload(['origins' => $arrOrigins]))->assertOk();
    $objStaffRow = Arrival::query()->latest('arr_id')->firstOrFail();
    auth()->logout();
    $objQrRow = breakdownCheckin($objListing, ['origins' => $arrOrigins]);

    expect(breakdownColumns($objStaffRow))->toBe(breakdownColumns($objQrRow))
        ->and($objStaffRow->arr_origin_details)->toBe($objQrRow->arr_origin_details);
});

// --- Reports unchanged for equivalent input ---

test('equivalent figures give the same DTA-1, DTA-2M and official report values through the old grid and the new rows', function () {
    $fnRecord = function (array $arrBreakdown) {
        $objListing = breakdownListing('Equivalence Inn');
        $objStaff = breakdownStaff($objListing);
        test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload(['totalVisitors' => 9, ...$arrBreakdown]))->assertOk();
        test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload(['totalVisitors' => 4]))->assertOk();
        test()->actingAs($objStaff)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => now()->format('Y-m')])->assertRedirect();

        return MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
    };

    $objOld = $fnRecord([
        'residence' => [
            'this_mun' => ['male' => 2, 'female' => 1],
            'other_mun' => ['total' => 2],
            'other_prov' => ['male' => 1, 'female' => 0],
            'foreign' => ['total' => 1],
        ],
        'originProvince' => 'Cebu',
        'foreignCountry' => 'Japan',
    ]);
    $objNew = $fnRecord(['origins' => [
        breakdownRow('this_mun', null, 2, 1),
        breakdownRow('other_mun', null, null, null, 2, true),
        breakdownRow('other_prov', 'Cebu', 1, 0),
        breakdownRow('foreign', 'Japan', null, null, 1, true),
    ]]);

    // Monthly report figures (what DTA-2M / DTA-2P consolidate).
    $arrFigureColumns = [
        'mar_total_visitors', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign',
        ...array_values(MonthlyArrivalReport::residenceColumns()),
    ];
    expect($objNew->only($arrFigureColumns))->toBe($objOld->only($arrFigureColumns))
        ->and($objNew->mar_res_this_mun_total)->toBe(3)
        ->and($objNew->mar_total_visitors)->toBe(13);

    // DTA-1 day rows and totals.
    $arrDtaOld = DtaOneReportBuilder::build($objOld);
    $arrDtaNew = DtaOneReportBuilder::build($objNew);
    foreach (['days', 'totals', 'grand_total', 'sex_unspecified', 'residence_unspecified', 'incomplete_days', 'report_total'] as $strKey) {
        expect($arrDtaNew[$strKey])->toBe($arrDtaOld[$strKey]);
    }
    expect($arrDtaNew['residence_unspecified'])->toBe(6);

    // Official report rows and the DTA-2M built from them.
    $arrOfficialOld = OfficialReportBuilder::fromMonthlyArrivalReport($objOld);
    $arrOfficialNew = OfficialReportBuilder::fromMonthlyArrivalReport($objNew);
    expect($arrOfficialNew['grand_total'] ?? null)->toBe($arrOfficialOld['grand_total'] ?? null)
        ->and(OfficialReportBuilder::breakdownRows(collect([$objNew]))->first())->toBe(OfficialReportBuilder::breakdownRows(collect([$objOld]))->first())
        ->and($objNew->originBreakdown())->toEqual($objOld->originBreakdown());

    $dtMonth = CarbonImmutable::now()->startOfMonth();
    $arrMunicipalOld = DtaMunicipalReportBuilder::build($arrOfficialOld, 'City of Mati', $dtMonth);
    $arrMunicipalNew = DtaMunicipalReportBuilder::build($arrOfficialNew, 'City of Mati', $dtMonth);
    foreach (['rows', 'totals', 'grand_total', 'sex_unspecified', 'residence_unspecified', 'incomplete_attractions'] as $strKey) {
        expect($arrMunicipalNew[$strKey])->toBe($arrMunicipalOld[$strKey]);
    }
});

// --- Edit form ---

test('editing pre-fills the saved origins, and a correction re-sums the columns', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload([
        'origins' => [breakdownRow('other_prov', 'Cebu', 1, 1)],
    ]))->assertOk();
    $objArrival = Arrival::query()->sole();

    $strPage = test()->actingAs($objStaff)->get(route('establishment.arrivals.edit', $objArrival))->assertOk()->getContent();
    expect($strPage)->toContain(str_replace('"', chr(92).'u0022', '"bucket":"other_prov","name":"Cebu","male":1,"female":1,"total":2,"totalOnly":false'));

    test()->actingAs($objStaff)->putJson(route('establishment.arrivals.update', $objArrival), [
        'date' => $objArrival->arr_date->toDateString(),
        'visitType' => 'Daytour',
        'totalVisitors' => 5,
        'origins' => [breakdownRow('other_prov', 'Cebu', 1, 1), breakdownRow('other_prov', 'Bohol', null, null, 3, true)],
    ])->assertOk();

    $objArrival->refresh();
    expect(breakdownColumns($objArrival))->toMatchArray(['arr_res_other_prov_male' => 1, 'arr_res_other_prov_female' => 1, 'arr_res_other_prov_total' => 5])
        ->and($objArrival->arr_local_origin_place)->toBe('Bohol')
        ->and(collect($objArrival->arr_origin_details)->pluck('name')->all())->toBe(['Cebu', 'Bohol']);
});

test('an older record opens as rows, flagging a name not on the list and sex figures a row cannot keep', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    $objArrival = $objListing->arrivals()->forceCreate([
        'arr_source' => 'staff', 'arr_status' => 'Recorded', 'arr_date' => now()->toDateString(), 'arr_visit_type' => 'Daytour', 'arr_party_size' => 6,
        'arr_res_other_prov_total' => 2, 'arr_local_origin_scope' => 'outside_province', 'arr_local_origin_place' => 'Cebu City',
        'arr_res_foreign_male' => 1, 'arr_res_foreign_female' => 1, 'arr_res_foreign_total' => 4, 'arr_foreign_country' => 'Japan',
    ]);

    $arrRows = ArrivalOrigins::formRows($objArrival->fresh());

    expect($arrRows)->toHaveCount(2)
        ->and($arrRows[0])->toMatchArray(['bucket' => 'other_prov', 'name' => null, 'total' => 2, 'totalOnly' => true, 'legacyName' => 'Cebu City'])
        ->and($arrRows[1])->toMatchArray(['bucket' => 'foreign', 'name' => 'Japan', 'male' => 1, 'female' => 1, 'total' => 4, 'totalOnly' => true])
        ->and($arrRows[1]['legacyNote'])->toContain('1 male and 1 female');

    test()->actingAs($objStaff)->get(route('establishment.arrivals.edit', $objArrival))->assertOk();
});

// --- Display in the three portals ---

test('the establishment, LGU and PTO see the specific origins; an older record shows none and stays readable', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload([
        'origins' => [breakdownRow('other_prov', 'Cebu', 1, 1), breakdownRow('foreign', 'Japan', null, null, 1, true)],
    ]))->assertOk();
    // An older record, saved before origin details existed.
    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload([
        'totalVisitors' => 2, 'residence' => ['this_mun' => ['male' => 1, 'female' => 1]],
    ]))->assertOk();

    test()->actingAs($objStaff)->get(route('establishment.arrivals.index'))
        ->assertOk()
        ->assertSee('Specific origins')
        ->assertSee('Cebu')
        ->assertSee('Gender not specified')
        ->assertSeeInOrder(['Japan', 'Foreign Country Residence']);

    $objReport = breakdownSubmittedReport($objStaff);
    auth()->logout();

    test()->actingAs(breakdownLgu($objListing))->get(route('lgu.monthlyReports.show', $objReport))
        ->assertOk()
        ->assertSee('Origins')
        ->assertSee('Cebu')
        ->assertSee('(1 M / 1 F)')
        ->assertSee('(gender not specified)');

    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_organization_name' => 'Provincial Tourism Office', 'usr_organization_subtitle' => 'Province of Davao Oriental']);
    test()->actingAs($objPto)->get(route('pto.monthlyReports.show', $objReport))
        ->assertOk()
        ->assertSee('Cebu')
        ->assertSee('Japan');

    // Another municipality's LGU still cannot open it (existing scoping).
    $objOtherLgu = breakdownLgu(breakdownListing('Baganga Inn', 'Baganga', 'BAGA'));
    test()->actingAs($objOtherLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertForbidden();
});

test('an older record without origin details shows no origin section', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload([
        'totalVisitors' => 2, 'residence' => ['this_mun' => ['male' => 1, 'female' => 1]],
    ]))->assertOk();

    test()->actingAs($objStaff)->get(route('establishment.arrivals.index'))
        ->assertOk()
        ->assertSee('Visitors (DOT DTA-1)')
        ->assertDontSee('Specific origins');
});

// --- Contact number (both forms) ---

test('the QR form takes a Philippine number of up to 11 digits, stored formatted', function () {
    $objArrival = breakdownCheckin(breakdownListing(), ['visitorContact' => '09171234567']);

    expect($objArrival->arr_visitor_contact)->toBe('0917 123 4567');
});

test('the QR form takes a foreign number with + and up to 15 digits', function () {
    $objArrival = breakdownCheckin(breakdownListing(), ['visitorContact' => '+81 90 1234 5678']);

    expect($objArrival->arr_visitor_contact)->toBe('+819012345678');
});

test('both forms refuse a contact number that is too long or not a number, and save nothing', function (string $strContact, string $strMessage) {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);

    test()->postJson(route('checkin.store', $objListing->lst_uuid), breakdownQrPayload(['visitorContact' => $strContact]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['visitorContact' => $strMessage]);
    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload(['visitorContact' => $strContact]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['visitorContact' => $strMessage]);

    expect(Arrival::query()->count())->toBe(0);
})->with([
    'the 20-digit number from the screenshot' => ['05615602205156156113', 'at most 11 digits'],
    '12 digits without +' => ['091712345678', 'at most 11 digits'],
    'more than 15 digits after +' => ['+8190123456781234', 'at most 15 digits'],
    'letters' => ['call me', 'numbers only'],
]);

test('Record Arrival keeps the contact number optional and stores it formatted', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);

    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload())->assertOk();
    test()->actingAs($objStaff)->postJson(route('establishment.arrivals.store'), breakdownStaffPayload(['visitorContact' => '(087) 388-3611']))->assertOk();

    expect(Arrival::query()->orderBy('arr_id')->pluck('arr_visitor_contact')->all())->toBe([null, '(087) 388 3611']);
});

test('correcting an older record is never blocked by its stored contact number', function () {
    $objListing = breakdownListing();
    $objStaff = breakdownStaff($objListing);
    $objArrival = $objListing->arrivals()->forceCreate([
        'arr_source' => 'staff', 'arr_status' => 'Recorded', 'arr_date' => now()->toDateString(), 'arr_visit_type' => 'Daytour',
        'arr_party_size' => 2, 'arr_visitor_contact' => 'Ana, 0917 555 0101 / front desk',
    ]);

    test()->actingAs($objStaff)->putJson(route('establishment.arrivals.update', $objArrival), [
        'date' => $objArrival->arr_date->toDateString(),
        'visitType' => 'Daytour',
        'totalVisitors' => 3,
        'visitorContact' => $objArrival->arr_visitor_contact,
    ])->assertOk();

    expect($objArrival->fresh())->arr_party_size->toBe(3)->arr_visitor_contact->toBe('Ana, 0917 555 0101 / front desk');
});

test('neither form shows a Remarks field any more', function () {
    $objListing = breakdownListing();

    test()->get(route('lgu.establishmentQr', ['establishment' => $objListing->lst_uuid]))
        ->assertOk()
        ->assertDontSee('id="qr-remarks"', false)
        ->assertDontSee('x-model="remarks"', false);
    test()->actingAs(breakdownStaff($objListing))->get(route('establishment.arrivals.record'))
        ->assertOk()
        ->assertDontSee('id="arrival-remarks"', false)
        ->assertDontSee('x-model="remarks"', false);
});
