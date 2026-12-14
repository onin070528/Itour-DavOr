<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — DOT DTA-1 aligned arrival recording (required reported
 * total, optional breakdowns), QR Check-in verification (pending, edit on
 * behalf, approve, return, resubmit), duplicate-submission protection,
 * authorization, month locks, monthly report figures, the official report's
 * "Not Specified" columns, and the Arrival Records page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Exports\OfficialReportExport;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\OfficialReportBuilder;
use App\Support\OperationLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Own prefixed helpers, so this file runs on its own (Pest shares top-level
// functions across files only when the whole suite is loaded).

function verificationListing(string $strName = 'Verification Bay Resort', string $strMunicipality = 'City of Mati', string $strCode = 'MATI'): Listing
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

    return $objListing;
}

function verificationStaff(Listing $objListing, string $strOrganizationName = 'Front Desk Label'): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $strOrganizationName,
        'usr_organization_subtitle' => 'Brgy. Dahican',
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

function verificationStaffPayload(array $arrOverrides = []): array
{
    return array_merge([
        'date' => now()->toDateString(),
        'visitType' => 'Daytour',
        'totalVisitors' => 4,
        'submissionKey' => (string) Str::uuid(),
    ], $arrOverrides);
}

function verificationQrPayload(array $arrOverrides = []): array
{
    return array_merge([
        'visitorName' => 'Ana Reyes',
        'visitorContact' => '0917 555 0101',
        'visitType' => 'Overnight',
        'totalVisitors' => 3,
        'submissionKey' => (string) Str::uuid(),
    ], $arrOverrides);
}

/**
 * A JSON fragment as Js::from() writes it into the page (each quote as the
 * escape sequence backslash-u0022).
 */
function verificationJsConfig(string $strJson): string
{
    return str_replace('"', chr(92).'u0022', $strJson);
}

/**
 * A QR Check-in as the public form would save it (Pending).
 */
function verificationQrArrival(Listing $objListing, array $arrOverrides = []): Arrival
{
    test()->postJson(route('checkin.store', $objListing->lst_uuid), verificationQrPayload($arrOverrides))->assertOk();

    return Arrival::query()->where('lst_id', $objListing->lst_id)->where('arr_source', 'self_checkin')->latest('arr_id')->firstOrFail();
}

function verificationEditPayload(Arrival $objArrival, array $arrOverrides = []): array
{
    return array_merge([
        'date' => $objArrival->arr_date->toDateString(),
        'visitType' => $objArrival->arr_visit_type,
        'visitorName' => $objArrival->arr_visitor_name,
        'totalVisitors' => $objArrival->arr_party_size,
        'reason' => 'Confirmed the group at the front desk.',
    ], $arrOverrides);
}

function verificationSaveDraft(User $objUser): MonthlyArrivalReport
{
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => now()->format('Y-m')])->assertRedirect();

    return MonthlyArrivalReport::query()->where('lst_id', $objUser->lst_id)->sole();
}

// --- Migration ---

test('the arrivals migration is additive and rolls back cleanly', function () {
    $objMigration = require database_path('migrations/2026_10_10_144337_add_verification_and_residence_columns_to_arrivals_table.php');
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload())->assertOk();

    $objMigration->down();

    expect(Schema::hasColumn('tbl_arrivals', 'arr_res_this_mun_total'))->toBeFalse()
        ->and(Schema::hasColumn('tbl_arrivals', 'arr_verified_by'))->toBeFalse()
        ->and(Schema::hasColumn('tbl_arrivals', 'arr_submission_key'))->toBeFalse()
        ->and(Schema::hasColumn('tbl_arrivals', 'arr_party_size'))->toBeTrue()
        ->and(Arrival::query()->count())->toBe(1);

    $objMigration->up();

    expect(Schema::hasColumn('tbl_arrivals', 'arr_res_foreign_female'))->toBeTrue()
        ->and(Schema::hasColumn('tbl_arrivals', 'arr_review_remarks'))->toBeTrue()
        ->and(Arrival::query()->sole()->arr_party_size)->toBe(4);
});

// --- Manual Entry: required total, optional breakdown ---

test('a Manual Entry with only a total is recorded, counted, and leaves the breakdown not specified', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => 7]))
        ->assertOk()
        ->assertJson(['message' => 'Arrival recorded.', 'duplicate' => false]);

    $objArrival = Arrival::query()->sole();
    expect($objArrival->arr_status)->toBe(ArrivalStatus::Recorded)
        ->and($objArrival->arr_source)->toBe(ArrivalSource::Staff)
        ->and($objArrival->isCounted())->toBeTrue()
        ->and($objArrival->arr_party_size)->toBe(7)
        ->and($objArrival->arr_party_male)->toBeNull()
        ->and($objArrival->arr_party_local)->toBeNull()
        ->and($objArrival->breakdownSummary())->toMatchArray(['residenceUnspecified' => 7, 'sexUnspecified' => 7])
        ->and($objArrival->breakdownSummary())->not->toHaveKeys(['age', 'ageUnspecified']);

    expect(OperationLog::query()->where('opl_entity_type', 'arrival')->where('opl_action', 'create')->where('opl_entity_id', $objArrival->arr_id)->count())->toBe(1);
});

test('a Manual Entry with a complete breakdown has nothing unspecified', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload([
        'totalVisitors' => 4,
        'residence' => [
            'this_mun' => ['male' => 1, 'female' => 1],
            'other_mun' => ['male' => 0, 'female' => 0],
            'other_prov' => ['male' => 1, 'female' => 0],
            'foreign' => ['male' => 0, 'female' => 1],
        ],
    ]))->assertOk();

    $objArrival = Arrival::query()->sole();
    expect($objArrival->breakdownSummary())->toBe(['total' => 4, 'residence' => 4, 'sex' => 4, 'residenceUnspecified' => 0, 'sexUnspecified' => 0])
        ->and($objArrival->arr_res_other_mun_total)->toBe(0)
        ->and($objArrival->arr_party_local)->toBe(3)
        ->and($objArrival->arr_party_foreign)->toBe(1);
});

test('a Manual Entry with a partial breakdown keeps the reported total and the unspecified remainder', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload([
        'totalVisitors' => 10,
        'residence' => ['other_prov' => ['total' => 6], 'foreign' => ['female' => 1]],
    ]))->assertOk();

    $objArrival = Arrival::query()->sole();
    expect($objArrival->arr_party_size)->toBe(10)
        ->and($objArrival->breakdownSummary())->toMatchArray(['residence' => 7, 'residenceUnspecified' => 3, 'sex' => 1, 'sexUnspecified' => 9]);
});

test('inconsistent or invalid counts are rejected and save nothing', function (array $arrOverrides, string $strErrorKey) {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload($arrOverrides))
        ->assertStatus(422)
        ->assertJsonValidationErrors($strErrorKey);

    expect(Arrival::query()->count())->toBe(0);
})->with([
    'residence above total' => [['totalVisitors' => 3, 'residence' => ['this_mun' => ['total' => 2], 'foreign' => ['male' => 2]]], 'residence'],
    'missing total' => [['totalVisitors' => null], 'totalVisitors'],
    'negative count' => [['residence' => ['this_mun' => ['male' => -1]]], 'residence.this_mun.male'],
    'fractional total' => [['totalVisitors' => 2.5], 'totalVisitors'],
    'unknown residence category' => [['residence' => ['mars' => ['male' => 1]]], 'residence'],
    'invalid visit type' => [['visitType' => 'Weekend'], 'visitType'],
    'missing submission key' => [['submissionKey' => null], 'submissionKey'],
    'future visit date' => [fn () => ['date' => now()->addDay()->toDateString()], 'date'],
]);

// --- Duplicate-submission protection ---

test('submitting the same Manual Entry form twice records the group once', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $arrPayload = verificationStaffPayload();

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), $arrPayload)->assertJson(['duplicate' => false]);
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), $arrPayload)->assertOk()->assertJson(['duplicate' => true]);

    expect(Arrival::query()->count())->toBe(1)
        ->and(OperationLog::query()->where('opl_entity_type', 'arrival')->where('opl_action', 'create')->count())->toBe(1);
});

test('submitting the same QR form twice saves one pending registration', function () {
    $objListing = verificationListing();
    verificationStaff($objListing);
    $arrPayload = verificationQrPayload();

    test()->postJson(route('checkin.store', $objListing->lst_uuid), $arrPayload)->assertOk()->assertJson(['duplicate' => false]);
    test()->postJson(route('checkin.store', $objListing->lst_uuid), $arrPayload)->assertOk()->assertJson(['duplicate' => true]);

    expect(Arrival::query()->count())->toBe(1);
});

test('a submission key already used by another establishment is refused', function () {
    $objListing = verificationListing();
    $objOther = verificationListing('Other Cove Inn');
    verificationStaff($objListing);
    verificationStaff($objOther);
    $arrPayload = verificationQrPayload();

    test()->postJson(route('checkin.store', $objListing->lst_uuid), $arrPayload)->assertOk();
    test()->postJson(route('checkin.store', $objOther->lst_uuid), $arrPayload)->assertStatus(422);

    expect(Arrival::query()->where('lst_id', $objOther->lst_id)->count())->toBe(0);
});

// --- QR Check-in verification ---

test('a QR Check-in is saved as Pending and stays out of the monthly totals until approved', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => 2]))->assertOk();
    $objQr = verificationQrArrival($objListing, ['totalVisitors' => 5]);

    expect($objQr->arr_status)->toBe(ArrivalStatus::Pending)
        ->and($objQr->isCounted())->toBeFalse()
        ->and($objQr->arr_verified_by)->toBeNull();

    $objReport = verificationSaveDraft($objUser);

    expect($objReport->mar_total_visitors)->toBe(2)
        ->and($objQr->fresh()->mar_id)->toBeNull();
});

test('staff can edit a pending QR Check-in on behalf of the tourist without approving it, and the original stays traceable', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing, ['totalVisitors' => 3, 'residence' => ['other_prov' => ['male' => 2]]]);

    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objQr), verificationEditPayload($objQr, ['reason' => null]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('reason');

    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objQr), verificationEditPayload($objQr, [
        'totalVisitors' => 4,
        'residence' => ['other_prov' => ['male' => 2, 'female' => 2]],
        'reason' => 'Tourist missed two companions; confirmed at the front desk.',
        // Protected fields — never read from the request.
        'visitorContact' => '0000',
        'arr_status' => 'Approved',
        'lst_id' => 999,
        'arr_source' => 'staff',
    ]))->assertOk()->assertJsonPath('redirect', route('establishment.arrivals.index'));

    $objFresh = $objQr->fresh();
    expect($objFresh->arr_id)->toBe($objQr->arr_id)
        ->and(Arrival::query()->count())->toBe(1)
        ->and($objFresh->arr_status)->toBe(ArrivalStatus::Pending)
        ->and($objFresh->arr_party_size)->toBe(4)
        ->and($objFresh->arr_res_other_prov_total)->toBe(4)
        ->and($objFresh->arr_visitor_contact)->toBe('0917 555 0101')
        ->and($objFresh->lst_id)->toBe($objListing->lst_id)
        ->and($objFresh->arr_source)->toBe(ArrivalSource::SelfCheckin);

    $objLog = OperationLog::query()->where('opl_entity_type', 'arrival')->where('opl_action', 'update')->sole();
    expect($objLog->usr_id)->toBe($objUser->usr_id)
        ->and($objLog->opl_reason)->toBe('Tourist missed two companions; confirmed at the front desk.')
        ->and($objLog->opl_old_values)->toMatchArray(['arr_party_size' => 3, 'arr_res_other_prov_total' => 2])
        ->and($objLog->opl_new_values)->toMatchArray(['arr_party_size' => 4, 'arr_res_other_prov_total' => 4]);

    test()->actingAs($objUser)->get(route('establishment.arrivals.index'))
        ->assertOk()
        ->assertSee('Tourist-submitted vs. current values')
        ->assertSee('Tourist missed two companions');
});

test('approving a pending QR Check-in counts it exactly once, even when approval is repeated', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing, ['totalVisitors' => 5]);

    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr))->assertRedirect()->assertSessionHas('toast_tone', 'success');
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr))->assertRedirect()->assertSessionHas('toast_tone', 'danger');

    $objFresh = $objQr->fresh();
    expect($objFresh->arr_status)->toBe(ArrivalStatus::Approved)
        ->and($objFresh->arr_verified_by)->toBe($objUser->usr_id)
        ->and($objFresh->arr_verified_at)->not->toBeNull()
        ->and(OperationLog::query()->where('opl_entity_type', 'arrival')->where('opl_action', 'approve')->count())->toBe(1);

    $objReport = verificationSaveDraft($objUser);
    expect($objReport->mar_total_visitors)->toBe(5);

    verificationSaveDraft($objUser);
    expect($objReport->fresh()->mar_total_visitors)->toBe(5);
});

test('editing an approved QR Check-in sends it back to Pending for re-verification', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing);
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr));

    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objQr), verificationEditPayload($objQr->fresh(), ['totalVisitors' => 2]))->assertOk();

    $objFresh = $objQr->fresh();
    expect($objFresh->arr_status)->toBe(ArrivalStatus::Pending)
        ->and($objFresh->arr_verified_by)->toBeNull()
        ->and($objFresh->arr_verified_at)->toBeNull();
});

test('returning a QR Check-in needs a reason, excludes it from totals, and resubmitting makes it pending again', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing, ['totalVisitors' => 6]);

    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objQr), ['reason' => ''])->assertSessionHasErrors('reason');
    expect($objQr->fresh()->arr_status)->toBe(ArrivalStatus::Pending);

    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objQr), ['reason' => 'Same group as GR-1.'])->assertRedirect();

    $objFresh = $objQr->fresh();
    expect($objFresh->arr_status)->toBe(ArrivalStatus::Returned)
        ->and($objFresh->arr_review_remarks)->toBe('Same group as GR-1.')
        ->and(OperationLog::query()->where('opl_action', 'return')->where('opl_entity_type', 'arrival')->value('opl_reason'))->toBe('Same group as GR-1.');

    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr))->assertSessionHas('toast_tone', 'danger');
    expect(verificationSaveDraft($objUser)->mar_total_visitors)->toBe(0);

    test()->actingAs($objUser)->post(route('establishment.arrivals.resubmit', $objQr))->assertSessionHas('toast_tone', 'success');
    expect($objQr->fresh()->arr_status)->toBe(ArrivalStatus::Pending);
});

test('a legacy record whose breakdown exceeds its total cannot be approved until corrected', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objLegacy = $objListing->arrivals()->forceCreate([
        'arr_source' => ArrivalSource::SelfCheckin, 'arr_status' => ArrivalStatus::Pending, 'arr_date' => now()->toDateString(),
        'arr_visit_type' => 'Daytour', 'arr_party_size' => 1, 'arr_party_male' => 3,
    ]);

    expect($objUser->can('approve', $objLegacy))->toBeFalse();
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objLegacy))->assertSessionHas('toast_tone', 'danger');
    expect($objLegacy->fresh()->arr_status)->toBe(ArrivalStatus::Pending);
});

// --- Authorization ---

test('staff cannot view, edit, approve, or return another establishment\'s records, and attempts are security-logged', function () {
    $objListing = verificationListing();
    $objOther = verificationListing('Other Cove Inn', 'Baganga', 'BAGANGA');
    verificationStaff($objListing);
    $objIntruder = verificationStaff($objOther);
    $objQr = verificationQrArrival($objListing);

    test()->actingAs($objIntruder)->get(route('establishment.arrivals.edit', $objQr))->assertForbidden();
    test()->actingAs($objIntruder)->putJson(route('establishment.arrivals.update', $objQr), verificationEditPayload($objQr))->assertForbidden();
    test()->actingAs($objIntruder)->post(route('establishment.arrivals.approve', $objQr))->assertForbidden();
    test()->actingAs($objIntruder)->post(route('establishment.arrivals.return', $objQr), ['reason' => 'x'])->assertForbidden();
    test()->actingAs($objIntruder)->post(route('establishment.arrivals.resubmit', $objQr))->assertForbidden();

    expect($objQr->fresh()->arr_status)->toBe(ArrivalStatus::Pending)
        ->and(SecurityLog::query()->where('usr_id', $objIntruder->usr_id)->where('sec_event_type', 'access_denied')->count())->toBe(5);

    test()->actingAs($objIntruder)->get(route('establishment.arrivals.index'))->assertOk()->assertDontSee('Ana Reyes');
});

test('LGU and PTO accounts cannot use the establishment arrival actions', function () {
    $objListing = verificationListing();
    verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing);
    $objLgu = User::factory()->create([
        'usr_role' => UserRole::Lgu, 'usr_organization_name' => 'City of Mati Tourism Office',
        'usr_organization_subtitle' => 'City of Mati', 'mun_id' => $objListing->mun_id,
    ]);

    test()->actingAs($objLgu)->post(route('establishment.arrivals.approve', $objQr))->assertForbidden();
    test()->actingAs($objLgu)->get(route('establishment.arrivals.index'))->assertForbidden();
    expect($objQr->fresh()->arr_status)->toBe(ArrivalStatus::Pending);
});

// --- Month locks and monthly report safeguards (D5) ---

test('a month whose report was submitted is locked against new, edited, or approved arrivals', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objManual = $objListing->arrivals()->forceCreate([
        'arr_source' => ArrivalSource::Staff, 'arr_status' => ArrivalStatus::Recorded, 'arr_date' => now()->toDateString(),
        'arr_visit_type' => 'Daytour', 'arr_party_size' => 2,
    ]);
    $objQr = verificationQrArrival($objListing);
    MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id, 'mar_period_month' => now()->startOfMonth()->toDateString(),
        'mar_submission_source' => ReportSubmissionSource::Digital, 'mar_status' => MonthlyReportStatus::Submitted, 'mar_total_visitors' => 2,
    ]);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload())->assertStatus(422)->assertJsonValidationErrors('date');
    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objManual), verificationEditPayload($objManual))->assertForbidden();
    test()->actingAs($objUser)->get(route('establishment.arrivals.edit', $objManual))->assertRedirect(route('establishment.arrivals.index'));
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr))->assertSessionHas('toast_tone', 'danger');

    expect($objQr->fresh()->arr_status)->toBe(ArrivalStatus::Pending)
        ->and($objManual->fresh()->arr_party_size)->toBe(2)
        ->and(Arrival::query()->count())->toBe(2);
});

test('a month cannot be submitted while QR Check-ins are pending, and can once they are resolved', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing, ['totalVisitors' => 3]);
    $objReport = verificationSaveDraft($objUser);

    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => now()->format('Y-m')])
        ->assertRedirect(route('establishment.arrivals.monthly.show', $objReport))
        ->assertSessionHas('toast_tone', 'danger');
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);

    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr));

    // Approving changed the month's figures, so the stale draft is refused too.
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => now()->format('Y-m')])->assertSessionHas('toast_tone', 'danger');
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);

    verificationSaveDraft($objUser);
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => now()->format('Y-m')])->assertSessionHas('toast');

    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Submitted)
        ->and($objReport->fresh()->mar_total_visitors)->toBe(3);
});

test('a draft is refused when a counted arrival was edited after it was saved', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => 2]))->assertOk();
    $objReport = verificationSaveDraft($objUser);
    $objArrival = Arrival::query()->sole();

    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objArrival), verificationEditPayload($objArrival, ['totalVisitors' => 5, 'reason' => null]))->assertOk();
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => now()->format('Y-m')])->assertSessionHas('toast_tone', 'danger');

    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);
});

// --- Monthly figures and the official report (D4) ---

test('monthly figures sum reported totals, and breakdowns only from known values', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload([
        'totalVisitors' => 5, 'residence' => ['this_mun' => ['male' => 2, 'female' => 1]],
    ]))->assertOk();
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => 4]))->assertOk();
    $objQr = verificationQrArrival($objListing, ['totalVisitors' => 2, 'residence' => ['foreign' => ['female' => 2]]]);
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objQr));

    $objReport = verificationSaveDraft($objUser);

    expect($objReport->only(['mar_total_visitors', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign']))
        ->toBe(['mar_total_visitors' => 11, 'mar_party_male' => 2, 'mar_party_female' => 3, 'mar_party_local' => 3, 'mar_party_foreign' => 2])
        ->and($objReport->arrivals()->count())->toBe(3);

    $arrRow = OfficialReportBuilder::breakdownRows(collect([$objReport]))->first();
    expect(OfficialReportBuilder::validateColumnSums(collect([$arrRow])))->toBe([])
        ->and(OfficialReportBuilder::unspecifiedCounts($arrRow))->toBe(['sex' => 6, 'residence' => 6]);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.preview', $objReport))
        ->assertOk()
        ->assertSee('Not Specified')
        ->assertSee('Per DOT Form DTA-1, the total number must be reported');
});

test('the official report still rejects a breakdown larger than the total, and shows no Not Specified columns when complete', function () {
    $arrRow = ['establishment' => 'Inn', 'male' => 3, 'female' => 1, 'total' => 3, 'local' => 3, 'foreign' => 0];

    expect(OfficialReportBuilder::validateColumnSums(collect([$arrRow])))->toContain('Inn: Male + Female (4) is more than the Total (3).');

    $arrComplete = [...$arrRow, 'female' => 0];
    expect(OfficialReportBuilder::validateColumnSums(collect([$arrComplete])))->toBe([])
        ->and(OfficialReportBuilder::hasUnspecified(['grand_total' => $arrComplete]))->toBeFalse();
});

test('an LGU correction keeps the reported total independent of the breakdown and rejects a larger breakdown', function () {
    $objListing = verificationListing();
    $objMunicipality = $objListing->municipalityRecord;
    $objLgu = User::factory()->create([
        'usr_role' => UserRole::Lgu, 'usr_organization_name' => 'City of Mati Tourism Office',
        'usr_organization_subtitle' => 'City of Mati', 'mun_id' => $objMunicipality->mun_id,
    ]);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objMunicipality->mun_id, 'mar_period_month' => '2026-09-01',
        'mar_submission_source' => ReportSubmissionSource::Digital, 'mar_status' => MonthlyReportStatus::ForReview, 'mar_total_visitors' => 10,
    ]);
    $arrPayload = ['total_visitors' => 10, 'party_male' => 4, 'party_female' => 3, 'party_local' => 6, 'party_foreign' => 0, 'reason' => 'Matched the guest log.'];

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.edit', $objReport))->assertOk()->assertSee('value="10"', false);
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), [...$arrPayload, 'party_male' => 8])->assertSessionHasErrors('party_male');
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), $arrPayload)->assertRedirect();

    expect($objReport->fresh()->mar_total_visitors)->toBe(10)
        ->and($objReport->fresh()->mar_party_male)->toBe(4);
});

// --- Pages ---

test('Record Arrival shows the registered listing identity and warns about pending QR check-ins from today', function () {
    $objListing = verificationListing('Dahican Sands Resort');
    $objUser = verificationStaff($objListing, 'Org Label That Is Not The Listing');
    verificationQrArrival($objListing);

    test()->actingAs($objUser)->get(route('establishment.arrivals.record'))
        ->assertOk()
        ->assertSee('Dahican Sands Resort')
        ->assertSee('City of Mati')
        ->assertSee('<dd class="truncate font-semibold text-sand-900" title="Dahican Sands Resort">Dahican Sands Resort</dd>', false)
        ->assertSee('Resort')
        ->assertSee('This City/Municipality (City of Mati)')
        ->assertSee('1 QR check-in from today is waiting for verification');
});

test('Record Arrival puts Total Visitors first and opens the Group Breakdown', function () {
    $objUser = verificationStaff(verificationListing());

    $objResponse = test()->actingAs($objUser)->get(route('establishment.arrivals.record'))
        ->assertOk()
        ->assertSeeInOrder(['Total Visitors', 'This is the only number you must enter.', 'Visit Details', 'Group Breakdown (Helps Local Tourism)'])
        ->assertDontSee('a blank box is recorded as', false)
        ->assertDontSee('Optional details')
        ->assertSee('aria-controls="residence-panel"', false)
        // Age groups are no longer asked for.
        ->assertDontSee('aria-controls="age-panel"', false)
        ->assertDontSee('Age groups')
        ->assertDontSee('Adults (18 to 59)');

    // The total gets the focus, and the Group Breakdown starts open (it stays collapsible).
    expect($objResponse->getContent())->toMatch('/id="total-visitors"[^>]*autofocus/')
        ->toContain(verificationJsConfig('"openSections":{"residence":true}'));
});

test('editing an arrival opens only the optional sections that already hold figures', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload([
        'residence' => ['this_mun' => ['male' => 2, 'female' => null, 'total' => null]],
    ]))->assertOk();
    $objArrival = $objListing->arrivals()->sole();

    $objResponse = test()->actingAs($objUser)->get(route('establishment.arrivals.edit', $objArrival))->assertOk();

    expect($objResponse->getContent())->toContain(verificationJsConfig('"openSections":{"residence":true}'))
        ->not->toMatch('/id="total-visitors"[^>]*autofocus/')
        // Stored as before: the unknown Female stays NULL, the group's Total comes from Male + Female.
        ->and($objArrival->arr_res_this_mun_female)->toBeNull()
        ->and($objArrival->arr_res_this_mun_total)->toBe(2)
        ->and($objArrival->arr_party_size)->toBe(4);
});

test('Total Visitors errors say what to fix', function (mixed $mixTotal, string $strMessage) {
    $objUser = verificationStaff(verificationListing());

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => $mixTotal]))
        ->assertJsonValidationErrors(['totalVisitors' => $strMessage]);
})->with([
    'too many' => [1000, 'Total Visitors can\'t be more than 999 in one record.'],
    'not whole' => [2.5, 'Total Visitors must be a whole number.'],
    'missing' => [null, 'Enter the total number of visitors in the group.'],
]);

test('Arrival Records shows record-count cards, status-appropriate actions, and server-side filters', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['visitorName' => 'Manual Lead', 'totalVisitors' => 4]))->assertOk();
    $objPending = verificationQrArrival($objListing, ['visitorName' => 'Pending Lead', 'totalVisitors' => 4]);
    $objApproved = verificationQrArrival($objListing, ['visitorName' => 'Approved Lead']);
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objApproved));

    $objPage = test()->actingAs($objUser)->get(route('establishment.arrivals.index'));
    $objPage->assertOk()
        ->assertSee('Review, manage, and verify tourist arrivals recorded for your establishment.')
        ->assertSeeInOrder(['Total Records', '3', 'Pending Verification', '1', 'Approved QR Records', '1', 'Manual Entries', '1'])
        ->assertSee('Verified visitors (Manual Entries + approved QR check-ins):')
        ->assertSee('Edit on Behalf')
        ->assertSee(route('establishment.arrivals.approve', $objPending), false)
        ->assertDontSee(route('establishment.arrivals.approve', $objApproved), false)
        ->assertSee('Possible overlap');

    test()->actingAs($objUser)->get(route('establishment.arrivals.index', ['method' => 'staff']))
        ->assertSee('Manual Lead')->assertDontSee('Pending Lead');
    test()->actingAs($objUser)->get(route('establishment.arrivals.index', ['status' => 'Pending']))
        ->assertSee('Pending Lead')->assertDontSee('Approved Lead')->assertDontSee('Manual Lead');
    test()->actingAs($objUser)->get(route('establishment.arrivals.index', ['search' => $objApproved->displayId()]))
        ->assertSee('Approved Lead')->assertDontSee('Pending Lead');
    test()->actingAs($objUser)->get(route('establishment.arrivals.index', ['search' => 'manual']))
        ->assertSee('Manual Lead')->assertDontSee('Approved Lead');
    test()->actingAs($objUser)->get(route('establishment.arrivals.index', ['from' => now()->addDay()->toDateString(), 'status' => 'bogus']))
        ->assertOk()->assertSee('No records match these filters');
});

test('the operation log masks a tourist contact number', function () {
    $objArrival = new Arrival(['arr_visitor_contact' => '0917 555 0101']);
    $objArrival->syncOriginal();
    $objArrival->arr_visitor_contact = '0917 555 0199';
    $objArrival->syncChanges();

    $arrDiff = OperationLogger::diff(['arr_visitor_contact' => '0917 555 0101'], $objArrival);

    expect($arrDiff['old']['arr_visitor_contact'])->toBe('***0101')
        ->and($arrDiff['new']['arr_visitor_contact'])->toBe('***0199');
});

test('a month with no counted arrivals still saves as a zero-arrival draft, never mistaking pending registrations for visitors', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    verificationQrArrival($objListing, ['totalVisitors' => 9]);

    $objReport = verificationSaveDraft($objUser);

    expect($objReport->mar_total_visitors)->toBe(0)
        ->and($objReport->arrivals()->count())->toBe(0)
        ->and(CarbonImmutable::parse($objReport->mar_period_month)->format('Y-m'))->toBe(now()->format('Y-m'));
});

// --- Regressions found in browser verification ---

test('the Record Arrival Alpine component starts only after its module constants exist', function () {
    // Alpine renders synchronously on start(); started before the constants,
    // every summary getter threw and the live summary never updated.
    $strSource = file_get_contents(resource_path('js/establishment.js'));
    preg_match_all('/^const \w+/m', $strSource, $arrConstants, PREG_OFFSET_CAPTURE);
    $intLastConstant = end($arrConstants[0])[1];

    expect($arrConstants[0])->not->toBeEmpty()
        ->and(strpos($strSource, 'Alpine.start();'))->toBeGreaterThan($intLastConstant)
        ->and(strpos($strSource, "Alpine.data('arrivalForm', arrivalForm);"))->toBeGreaterThan($intLastConstant);
});

test('the QR form follows Record Arrival: Total Visitors first, the shared residence section, no age groups, no date field', function () {
    $objListing = verificationListing();
    verificationStaff($objListing);

    $objResponse = test()->get(route('lgu.establishmentQr', ['establishment' => $objListing->lst_uuid]))
        ->assertOk()
        ->assertSeeInOrder(['Total Visitors', 'This is the only number you must enter.', 'Visit Type', 'Your Details', 'Group Breakdown (Helps Local Tourism)', 'Where is your group visiting from?'])
        ->assertDontSee('Optional details')
        ->assertSee('id="total-visitors"', false)
        ->assertSee('id="residence-panel"', false)
        ->assertSee('x-model="row.female"', false)
        ->assertSee('automatically recorded as Not Specified')
        // QR-only parts kept: required name and contact, honeypot, success step.
        ->assertSee('name="visitorName"', false)
        ->assertSee('name="visitorContact"', false)
        ->assertSee('name="website"', false)
        ->assertSee('Register Another Group')
        // No age groups, no counters, and no date field (the server records today).
        ->assertDontSee('Age groups')
        ->assertDontSee('data-counter', false)
        ->assertDontSee('id="arrival-date"', false);

    // The same Alpine component as Record Arrival, in public mode, with the Group Breakdown open.
    expect($objResponse->getContent())->toContain(verificationJsConfig('"isPublic":true'))
        ->toContain(verificationJsConfig('"openSections":{"residence":true}'));
});

test('a QR check-in with only a total is Pending, has no breakdown, and counts only once approved', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->postJson(route('checkin.store', $objListing->lst_uuid), verificationQrPayload(['totalVisitors' => 4]))->assertOk();
    $objArrival = $objListing->arrivals()->sole();

    expect($objArrival->arr_status)->toBe(ArrivalStatus::Pending)
        ->and($objArrival->arr_party_size)->toBe(4)
        ->and($objArrival->arr_res_this_mun_total)->toBeNull()
        ->and($objArrival->arr_party_male)->toBeNull()
        ->and($objListing->arrivals()->counted()->count())->toBe(0);

    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objArrival))->assertRedirect();

    expect($objArrival->fresh()->arr_status)->toBe(ArrivalStatus::Approved)
        ->and($objListing->arrivals()->counted()->sum('arr_party_size'))->toBe(4);
});

test('obsolete age keys in an old arrival request are ignored: no error, nothing stored, and an edit does not bring ages back', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    expect(Schema::hasColumns('tbl_arrivals', ['arr_party_adults', 'arr_party_children', 'arr_party_seniors']))->toBeFalse()
        ->and(Schema::hasColumn('tbl_arrivals', 'arr_party_children'))->toBeFalse();

    // An old client still sends age groups, even ones larger than the total.
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => 3, 'adults' => 9, 'children' => 'x', 'seniors' => -1]))
        ->assertOk()
        ->assertJsonMissingValidationErrors(['adults', 'children', 'seniors']);
    $objArrival = $objListing->arrivals()->sole();

    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objArrival), verificationEditPayload($objArrival, [
        'totalVisitors' => 5,
        'residence' => ['this_mun' => ['male' => 2, 'female' => 0, 'total' => null]],
        'adults' => 5,
    ]))->assertOk();

    $objArrival->refresh();
    $arrLoggedKeys = OperationLog::query()->where('opl_entity_type', 'arrival')->get()
        ->flatMap(fn (OperationLog $objLog) => [...array_keys((array) $objLog->opl_old_values), ...array_keys((array) $objLog->opl_new_values)]);

    expect($objArrival->arr_party_size)->toBe(5)
        ->and($objArrival->arr_res_this_mun_total)->toBe(2)
        ->and(array_intersect(['arr_party_adults', 'arr_party_children', 'arr_party_seniors'], array_keys($objArrival->getAttributes())))->toBe([])
        ->and($arrLoggedKeys->filter(fn (string $strKey) => str_contains($strKey, 'adults') || str_contains($strKey, 'children') || str_contains($strKey, 'seniors')))->toBeEmpty();
});

test('the official Excel export writes zero figures as 0, not as blank cells', function () {
    $arrRow = ['establishment' => 'Zero Inn', 'category' => 'Accommodation', 'source' => 'Digital Submission', 'male' => 3, 'female' => 0, 'total' => 5, 'local' => 5, 'foreign' => 0];
    $objRows = collect([$arrRow]);
    $arrReport = ['reference_number' => 'MAR-000001', 'groups' => OfficialReportBuilder::groupByCategory($objRows), 'grand_total' => OfficialReportBuilder::sumRows($objRows)];

    $strFile = tempnam(sys_get_temp_dir(), 'itour').'.xlsx';
    file_put_contents($strFile, Excel::raw(new OfficialReportExport($arrReport), ExcelWriter::XLSX));
    $objSheet = IOFactory::load($strFile)->getActiveSheet();
    unlink($strFile);

    expect($objSheet->getCell('E1')->getValue())->toBe('Female')
        ->and($objSheet->getCell('F1')->getValue())->toBe('Sex Not Specified')
        ->and($objSheet->getCell('E2')->getValue())->toBe(0)
        ->and($objSheet->getCell('F2')->getValue())->toBe(2)
        ->and($objSheet->getCell('I2')->getValue())->toBe(0)
        ->and($objSheet->getCell('J2')->getValue())->toBe(0)
        // No Age Group columns: Total, then Local / Foreign / Residence Not Specified.
        ->and([$objSheet->getCell('G1')->getValue(), $objSheet->getCell('H1')->getValue(), $objSheet->getCell('I1')->getValue(), $objSheet->getCell('J1')->getValue()])->toBe(['Total', 'Local', 'Foreign', 'Residence Not Specified'])
        ->and($objSheet->getHighestColumn())->toBe('J');
});

test('only a report with a Not Specified part uses the compact wide official table', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload([
        'totalVisitors' => 2,
        'residence' => ['this_mun' => ['male' => 1, 'female' => 1]],
    ]))->assertOk();
    $objReport = verificationSaveDraft($objUser);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.preview', $objReport))
        ->assertOk()
        ->assertSee('<table class="report-table">', false)
        ->assertDontSee('<th>Not Specified</th>', false);

    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), verificationStaffPayload(['totalVisitors' => 3]))->assertOk();
    verificationSaveDraft($objUser);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.preview', $objReport))
        ->assertOk()
        ->assertSee('<table class="report-table report-table--wide">', false)
        ->assertSee('<th>Not Specified</th>', false);
});

test('the monthly report page warns about pending QR check-ins before Submit, and the warning clears once resolved', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing);
    $objReport = verificationSaveDraft($objUser);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()
        ->assertSee('id="pending-qr-notice"', false)
        ->assertSee('1 QR check-in for '.now()->format('F Y').' is waiting for verification')
        ->assertSee(route('establishment.arrivals.index', ['status' => 'Pending']), false);

    // A returned registration is excluded and no longer blocks submission.
    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objQr), ['reason' => 'Group left before the count was confirmed.']);

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()
        ->assertDontSee('id="pending-qr-notice"', false);
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => now()->format('Y-m')])->assertSessionHasNoErrors();

    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Submitted)
        ->and($objReport->fresh()->mar_total_visitors)->toBe(0);
});

test('a resubmitted QR check-in shows its earlier return reason, not a current one', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing);
    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objQr), ['reason' => 'Headcount to be confirmed.']);

    test()->actingAs($objUser)->get(route('establishment.arrivals.index'))
        ->assertSee('>Return reason</p>', false)
        ->assertDontSee('Earlier return reason');

    test()->actingAs($objUser)->post(route('establishment.arrivals.resubmit', $objQr));

    test()->actingAs($objUser)->get(route('establishment.arrivals.index'))
        ->assertSee('Earlier return reason (since resubmitted)')
        ->assertSee('Headcount to be confirmed.')
        ->assertDontSee('>Return reason</p>', false);
});

test('PTO accounts cannot use establishment arrival pages or actions', function () {
    $objListing = verificationListing();
    verificationStaff($objListing);
    $objQr = verificationQrArrival($objListing);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_organization_name' => 'Provincial Tourism Office', 'usr_organization_subtitle' => 'Province of Davao Oriental']);

    test()->actingAs($objPto)->get(route('establishment.arrivals.index'))->assertForbidden();
    test()->actingAs($objPto)->get(route('establishment.arrivals.record'))->assertForbidden();
    test()->actingAs($objPto)->post(route('establishment.arrivals.approve', $objQr))->assertForbidden();
    test()->actingAs($objPto)->post(route('establishment.arrivals.return', $objQr), ['reason' => 'x'])->assertForbidden();
    test()->actingAs($objPto)->putJson(route('establishment.arrivals.update', $objQr), verificationEditPayload($objQr))->assertForbidden();

    expect($objQr->fresh()->arr_status)->toBe(ArrivalStatus::Pending);
});

// --- Late QR Check-ins: arrived after the month's report was submitted ---

test('a late QR check-in in a submitted or verified month can only be returned, with a reason, and the report stays unchanged', function (MonthlyReportStatus $objReportStatus) {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id, 'mar_period_month' => now()->startOfMonth()->toDateString(),
        'mar_submission_source' => ReportSubmissionSource::Digital, 'mar_status' => $objReportStatus,
        'mar_total_visitors' => 12, 'mar_party_male' => 5, 'mar_party_female' => 4, 'mar_party_local' => 9,
    ]);
    $arrReportBefore = $objReport->fresh()->only(['mar_status', 'mar_total_visitors', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign']);
    $objLate = verificationQrArrival($objListing, ['visitorName' => 'Late Visitor', 'totalVisitors' => 4]);

    expect($objLate->arr_status)->toBe(ArrivalStatus::Pending)
        ->and($objUser->can('returnForCorrection', $objLate))->toBeTrue()
        ->and($objUser->can('approve', $objLate))->toBeFalse()
        ->and($objUser->can('update', $objLate))->toBeFalse();

    test()->actingAs($objUser)->get(route('establishment.arrivals.index'))
        ->assertSee('ask your LGU to correct the '.now()->format('F Y').' report')
        ->assertSee(route('establishment.arrivals.return', $objLate), false)
        ->assertDontSee(route('establishment.arrivals.approve', $objLate), false);

    // No silent change: approval and edits stay refused, and a reason is required to return.
    test()->actingAs($objUser)->post(route('establishment.arrivals.approve', $objLate))->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objUser)->putJson(route('establishment.arrivals.update', $objLate), verificationEditPayload($objLate))->assertForbidden();
    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objLate), ['reason' => ''])->assertSessionHasErrors('reason');
    expect($objLate->fresh()->arr_status)->toBe(ArrivalStatus::Pending);

    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objLate), ['reason' => 'Arrived after the report was submitted.'])
        ->assertSessionHas('toast_tone', 'success')
        ->assertSessionHas('toast', fn (string $strToast) => str_contains($strToast, 'report is unchanged'));

    $objFresh = $objLate->fresh();
    expect($objFresh->arr_status)->toBe(ArrivalStatus::Returned)
        ->and($objFresh->arr_review_remarks)->toBe('Arrived after the report was submitted.')
        ->and($objFresh->mar_id)->toBeNull()
        ->and($objFresh->isCounted())->toBeFalse()
        ->and($objReport->fresh()->only(array_keys($arrReportBefore)))->toBe($arrReportBefore);

    $objLog = OperationLog::query()->where('opl_entity_type', 'arrival')->where('opl_entity_id', $objLate->arr_id)->where('opl_action', 'return')->sole();
    expect($objLog->usr_id)->toBe($objUser->usr_id)
        ->and($objLog->opl_reason)->toBe('Arrived after the report was submitted.')
        ->and($objLog->opl_new_values)->toMatchArray(['arr_status' => 'Returned', 'report_already_submitted' => true]);

    // Once returned it stays out: resubmitting into the locked month is refused.
    test()->actingAs($objUser)->post(route('establishment.arrivals.resubmit', $objLate))->assertSessionHas('toast_tone', 'danger');
    expect($objLate->fresh()->arr_status)->toBe(ArrivalStatus::Returned);
})->with([
    'submitted report' => [MonthlyReportStatus::Submitted],
    'report under LGU review' => [MonthlyReportStatus::ForReview],
    'verified report' => [MonthlyReportStatus::Verified],
]);

test('including a late group goes through the LGU report correction with a reason, never through the establishment', function () {
    $objListing = verificationListing();
    $objUser = verificationStaff($objListing);
    $objLgu = User::factory()->create([
        'usr_role' => UserRole::Lgu, 'usr_organization_name' => 'City of Mati Tourism Office',
        'usr_organization_subtitle' => 'City of Mati', 'mun_id' => $objListing->mun_id,
    ]);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id, 'mar_period_month' => now()->startOfMonth()->toDateString(),
        'mar_submission_source' => ReportSubmissionSource::Digital, 'mar_status' => MonthlyReportStatus::Verified, 'mar_total_visitors' => 12,
        'mar_verified_by' => $objLgu->usr_id, 'mar_verified_at' => now(),
    ]);
    $objLate = verificationQrArrival($objListing, ['totalVisitors' => 4]);
    test()->actingAs($objUser)->post(route('establishment.arrivals.return', $objLate), ['reason' => 'Arrived after the report was verified.']);

    // The establishment cannot change the report; the LGU corrects it with a reason, and it needs re-verification.
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => now()->format('Y-m')])->assertSessionHas('toast_tone', 'danger');
    expect($objReport->fresh()->mar_total_visitors)->toBe(12);

    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), [
        'total_visitors' => 16, 'party_male' => 0, 'party_female' => 0, 'party_local' => 0, 'party_foreign' => 0,
        'reason' => 'Adding a late QR group of 4 confirmed by the establishment.',
    ])->assertRedirect();

    $objFresh = $objReport->fresh();
    expect($objFresh->mar_total_visitors)->toBe(16)
        ->and($objFresh->mar_status)->toBe(MonthlyReportStatus::ForReview)
        ->and($objFresh->mar_verified_by)->toBeNull()
        ->and(OperationLog::query()->where('opl_entity_type', 'monthly_arrival_report')->where('opl_entity_id', $objReport->mar_id)->where('opl_action', 'update')->value('opl_reason'))
        ->toBe('Adding a late QR group of 4 confirmed by the establishment.');
});
