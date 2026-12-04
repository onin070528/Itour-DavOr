<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests for the removal of the Age Group feature: the migration
 * that strips age figures from saved municipal report snapshots and
 * operation-log payloads (keeping every record and all other data) and
 * drops the age columns, its rollback, and the absence of age figures from
 * the official report data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\User;
use App\Support\OfficialReportBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The migration under test, as a fresh instance. */
function ageRemovalMigration(): object
{
    return require base_path('database/migrations/2026_12_04_000500_remove_age_group_feature.php');
}

/**
 * A saved snapshot as the official report froze it before the removal.
 *
 * @return array<string, mixed>
 */
function ageRemovalSnapshot(): array
{
    $arrRow = ['establishment' => 'Dahican Inn', 'category' => 'Resort', 'source' => 'Digital Submission', 'male' => 6, 'female' => 4, 'total' => 10, 'adults' => 7, 'children' => 2, 'seniors' => 1, 'local' => 9, 'foreign' => 1, 'this_mun_total' => 5];

    return [
        'title' => 'Municipal Tourism Arrivals Report',
        'reference_number' => 'MTR-2026-09-0001',
        'verification_code' => 'ABCD-1234',
        'signatures' => [['name' => 'Juan Dela Cruz', 'role' => 'Tourism Officer']],
        'groups' => ['Resort' => ['rows' => [$arrRow], 'subtotal' => ['male' => 6, 'female' => 4, 'total' => 10, 'adults' => 7, 'children' => 2, 'seniors' => 1, 'local' => 9, 'foreign' => 1]]],
        'grand_total' => ['male' => 6, 'female' => 4, 'total' => 10, 'adults' => 7, 'children' => 2, 'seniors' => 1, 'local' => 9, 'foreign' => 1],
        'remarks' => 'Children\'s day promo month.',
    ];
}

test('the age columns are gone from tbl_arrivals and tbl_monthly_arrival_reports', function () {
    foreach (['arr_party_adults', 'arr_party_children', 'arr_party_seniors'] as $strColumn) {
        expect(Schema::hasColumn('tbl_arrivals', $strColumn))->toBeFalse();
    }

    foreach (['mar_party_adults', 'mar_party_children', 'mar_party_seniors'] as $strColumn) {
        expect(Schema::hasColumn('tbl_monthly_arrival_reports', $strColumn))->toBeFalse();
    }

    // The other headcount columns stay.
    expect(Schema::hasColumns('tbl_arrivals', ['arr_party_size', 'arr_party_male', 'arr_party_female', 'arr_party_local', 'arr_party_foreign']))->toBeTrue()
        ->and(Schema::hasColumns('tbl_monthly_arrival_reports', ['mar_total_visitors', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign']))->toBeTrue();
});

test('stripping a snapshot removes only the age figures, from the rows, the subtotals and the grand total', function () {
    $arrStripped = ageRemovalMigration()->stripSnapshot(ageRemovalSnapshot());
    $arrExpected = ageRemovalSnapshot();

    unset($arrExpected['groups']['Resort']['rows'][0]['adults'], $arrExpected['groups']['Resort']['rows'][0]['children'], $arrExpected['groups']['Resort']['rows'][0]['seniors']);
    unset($arrExpected['groups']['Resort']['subtotal']['adults'], $arrExpected['groups']['Resort']['subtotal']['children'], $arrExpected['groups']['Resort']['subtotal']['seniors']);
    unset($arrExpected['grand_total']['adults'], $arrExpected['grand_total']['children'], $arrExpected['grand_total']['seniors']);

    expect($arrStripped)->toBe($arrExpected)
        ->and($arrStripped['verification_code'])->toBe('ABCD-1234')
        ->and($arrStripped['remarks'])->toBe('Children\'s day promo month.')
        ->and($arrStripped['groups']['Resort']['rows'][0]['this_mun_total'])->toBe(5);

    // Nothing to change: NULL, so the record is not rewritten.
    expect(ageRemovalMigration()->stripSnapshot($arrStripped))->toBeNull()
        ->and(ageRemovalMigration()->stripSnapshot(['groups' => [], 'grand_total' => ['male' => 0, 'total' => 0]]))->toBeNull();
});

test('stripping a log payload removes age keys at any depth and keeps everything else', function () {
    $objMigration = ageRemovalMigration();

    expect($objMigration->stripLogPayload(['arr_party_size' => 4, 'arr_party_adults' => 2, 'arr_party_children' => null], 'arrival'))
        ->toBe(['arr_party_size' => 4])
        ->and($objMigration->stripLogPayload(['figures' => ['mar_party_seniors' => 1, 'mar_total_visitors' => 9]], 'monthly_arrival_report'))
        ->toBe(['figures' => ['mar_total_visitors' => 9]])
        // Request-style names only mean age groups in arrival and report logs.
        ->and($objMigration->stripLogPayload(['adults' => 3, 'party_children' => 1, 'reason' => 'Fixed'], 'monthly_arrival_report'))
        ->toBe(['reason' => 'Fixed'])
        ->and($objMigration->stripLogPayload(['children' => ['Menu A'], 'lst_name' => 'Inn'], 'establishment'))->toBeNull()
        ->and($objMigration->stripLogPayload(['arr_party_size' => 4], 'arrival'))->toBeNull();
});

test('the migration cleans saved snapshots and log payloads without removing any record, leaves a malformed payload unchanged, and its rollback adds empty columns back', function () {
    $objMigration = ageRemovalMigration();
    $objSubmitter = User::factory()->create(['usr_role' => UserRole::Lgu]);

    // Back to the old structure, so up() runs as it did on the real database.
    $objMigration->down();
    $arrColumns = collect(Schema::getColumns('tbl_monthly_arrival_reports'))->keyBy('name');
    $arrArrivalColumns = collect(Schema::getColumns('tbl_arrivals'))->keyBy('name');
    expect($arrArrivalColumns['arr_party_adults']['nullable'])->toBeTrue()
        ->and($arrArrivalColumns['arr_party_adults']['default'])->toBeNull()
        ->and($arrColumns['mar_party_adults']['nullable'])->toBeFalse()
        ->and(trim((string) $arrColumns['mar_party_adults']['default'], "'\""))->toBe('0');

    $objReport = MunicipalReport::query()->create([
        'mrp_municipality' => 'City of Mati', 'mrp_submitted_by' => $objSubmitter->usr_id,
        'mrp_period_start' => '2026-09-01', 'mrp_period_end' => '2026-09-30', 'mrp_total_arrivals' => 10,
        'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
    ]);
    DB::table('tbl_municipal_reports')->where('mrp_id', $objReport->mrp_id)->update(['mrp_frozen_snapshot' => json_encode(ageRemovalSnapshot())]);

    $fnLog = fn (string $strEntityType, ?string $strOld, ?string $strNew) => DB::table('tbl_operation_logs')->insertGetId([
        'usr_id' => $objSubmitter->usr_id, 'opl_user_role' => 'lgu', 'opl_action' => 'update', 'opl_entity_type' => $strEntityType,
        'opl_entity_id' => 1, 'opl_old_values' => $strOld, 'opl_new_values' => $strNew, 'opl_reason' => 'Corrected.', 'opl_created_at' => now(),
    ], 'opl_id');
    $intArrivalLog = $fnLog('arrival', json_encode(['arr_party_size' => 3, 'arr_party_adults' => 3]), json_encode(['arr_party_size' => 4, 'arr_party_adults' => 4]));
    $intReportLog = $fnLog('monthly_arrival_report', json_encode(['mar_party_male' => 1, 'mar_party_children' => 2]), null);
    // A payload the cleanup can't treat as an object: invalid JSON where the column is text (SQLite);
    // PostgreSQL's json type refuses invalid JSON, so there it is a JSON string instead.
    $strMalformed = DB::connection()->getDriverName() === 'pgsql' ? '"arr_party_adults: 2"' : '{"arr_party_adults": 2,';
    $intMalformedLog = $fnLog('arrival', $strMalformed, null);
    $intUnrelatedLog = $fnLog('establishment', json_encode(['lst_name' => 'Old Inn']), json_encode(['lst_name' => 'New Inn']));
    $intLogCount = DB::table('tbl_operation_logs')->count();

    $objMigration->up();

    $arrSnapshot = json_decode(DB::table('tbl_municipal_reports')->where('mrp_id', $objReport->mrp_id)->value('mrp_frozen_snapshot'), true);
    $fnRead = fn (int $intId) => DB::table('tbl_operation_logs')->where('opl_id', $intId)->first();

    expect(Schema::hasColumn('tbl_arrivals', 'arr_party_adults'))->toBeFalse()
        ->and(Schema::hasColumn('tbl_monthly_arrival_reports', 'mar_party_seniors'))->toBeFalse()
        ->and($arrSnapshot)->toBe(ageRemovalMigration()->stripSnapshot(ageRemovalSnapshot()))
        ->and(DB::table('tbl_operation_logs')->count())->toBe($intLogCount)
        ->and(json_decode($fnRead($intArrivalLog)->opl_old_values, true))->toBe(['arr_party_size' => 3])
        ->and(json_decode($fnRead($intArrivalLog)->opl_new_values, true))->toBe(['arr_party_size' => 4])
        ->and($fnRead($intArrivalLog)->opl_reason)->toBe('Corrected.')
        ->and(json_decode($fnRead($intReportLog)->opl_old_values, true))->toBe(['mar_party_male' => 1])
        ->and($fnRead($intReportLog)->opl_new_values)->toBeNull()
        // A payload that is not valid JSON is kept exactly as it was, and reported.
        ->and($fnRead($intMalformedLog)->opl_old_values)->toBe($strMalformed)
        ->and($objMigration->arrSkipped)->toHaveCount(1)
        ->and($objMigration->arrSkipped[0])->toContain("tbl_operation_logs#{$intMalformedLog} opl_old_values")
        ->and(json_decode($fnRead($intUnrelatedLog)->opl_new_values, true))->toBe(['lst_name' => 'New Inn'])
        // The model still reads the cleaned payloads.
        ->and(OperationLog::query()->find($intArrivalLog)->opl_new_values)->toBe(['arr_party_size' => 4]);
});

test('the official report data carries no age figures and its sums still check sex and residence', function () {
    $arrRow = ['establishment' => 'Inn', 'category' => 'Resort', 'male' => 2, 'female' => 1, 'total' => 3, 'local' => 3, 'foreign' => 0];

    expect(OfficialReportBuilder::sumRows(collect([$arrRow])))->toBe(['male' => 2, 'female' => 1, 'total' => 3, 'local' => 3, 'foreign' => 0])
        ->and(OfficialReportBuilder::unspecifiedCounts($arrRow))->toBe(['sex' => 0, 'residence' => 0])
        // An old frozen row that still had age figures larger than its total is no longer an error.
        ->and(OfficialReportBuilder::validateColumnSums(collect([[...$arrRow, 'adults' => 9]])))->toBe([])
        ->and(OfficialReportBuilder::validateColumnSums(collect([[...$arrRow, 'male' => 5]])))->toContain('Inn: Male + Female (6) is more than the Total (3).');
});
