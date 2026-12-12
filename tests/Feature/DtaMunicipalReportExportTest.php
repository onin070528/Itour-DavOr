<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — DOT DTA-1 place-of-residence groups on monthly reports
 * (the additive migration, online reports from counted arrivals, paper
 * reports and LGU corrections, unknown versus zero, reports saved before
 * the groups existed) and the DOT Form DTA-2M (municipal) Excel export:
 * eligible reports only, the corrected Other Province totals, extra
 * attraction rows, frozen snapshots, authorization, logging, and
 * protection against counting a report twice.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\User;
use App\Support\ManualReportForm;
use App\Support\OfficialReportBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Own prefixed helpers, so this file runs on its own (Pest shares top-level
// functions across files only when the whole suite is loaded).

function dtaTwoMunicipality(string $strName = 'City of Mati', string $strCode = 'MATI'): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function dtaTwoListing(Municipality $objMunicipality, string $strName, ReportingMethod $objMethod = ReportingMethod::ManualPaper, array $arrOverrides = []): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    $objListing = Listing::query()->create(array_merge([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Resort',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ], $arrOverrides));
    $objListing->forceFill(['lst_reporting_mode' => $objMethod])->save();

    return $objListing;
}

function dtaTwoLgu(Municipality $objMunicipality): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objMunicipality->mun_name} Tourism Office",
        'usr_organization_subtitle' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
    ]);
}

function dtaTwoPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_organization_name' => 'Provincial Tourism Office', 'usr_organization_subtitle' => 'Province of Davao Oriental']);
}

/**
 * A monthly report row as the workflow stores it.
 *
 * @param  array<string, mixed>  $arrColumns  mar_* figures
 */
function dtaTwoReport(Listing $objListing, User $objSubmitter, MonthlyReportStatus $objStatus, int $intTotal, array $arrColumns = [], string $strMonth = '2026-09-01'): MonthlyArrivalReport
{
    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id,
        'mun_id' => $objListing->mun_id,
        'mar_period_month' => $strMonth,
        'mar_submission_source' => ReportSubmissionSource::ManualPaper,
        'mar_status' => $objStatus,
        'mar_total_visitors' => $intTotal,
        'mar_submitted_by' => $objStatus === MonthlyReportStatus::Draft ? null : $objSubmitter->usr_id,
        'mar_submitted_at' => $objStatus === MonthlyReportStatus::Draft ? null : now(),
        'mar_verified_by' => $objStatus === MonthlyReportStatus::Verified ? $objSubmitter->usr_id : null,
        'mar_verified_at' => $objStatus === MonthlyReportStatus::Verified ? now() : null,
        ...$arrColumns,
    ]);
}

function dtaTwoSheet(TestResponse $objResponse): Worksheet
{
    $objResponse->assertOk();
    $strPath = tempnam(sys_get_temp_dir(), 'dta2m');
    file_put_contents($strPath, $objResponse->streamedContent());

    try {
        return IOFactory::load($strPath)->getSheet(0);
    } finally {
        @unlink($strPath);
    }
}

/**
 * The value attribute of the form input with the given id.
 */
function dtaTwoInputValue(TestResponse $objResponse, string $strId): ?string
{
    preg_match('/id="'.preg_quote($strId, '/').'"[^>]*?value="([^"]*)"/s', $objResponse->getContent(), $arrMatch);

    return $arrMatch[1] ?? null;
}

function dtaTwoNotes(Worksheet $objSheet, int $intFrom, int $intTo): string
{
    return collect(range($intFrom, $intTo))->map(fn (int $intRow) => (string) $objSheet->getCell("A{$intRow}")->getValue())->implode("\n");
}

/**
 * September 2026 in City of Mati: two verified reports (one complete, one
 * partial), plus reports and listings that must never be on DTA-2M. With
 * $blnWithPending, a report still in review and a paper draft are added
 * too — they also (rightly) block consolidating the month.
 *
 * @return array{0: Municipality, 1: User, 2: MonthlyArrivalReport, 3: MonthlyArrivalReport}
 */
function dtaTwoMonth(bool $blnWithPending = true): array
{
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);

    // Complete: 6 This City (4 M, 2 F) + 4 Foreign (1 M, 3 F) = 10.
    $objComplete = dtaTwoReport(dtaTwoListing($objMati, 'Blue Lagoon Resort'), $objLgu, MonthlyReportStatus::Verified, 10, [
        'mar_res_this_mun_male' => 4, 'mar_res_this_mun_female' => 2, 'mar_res_this_mun_total' => 6,
        'mar_res_foreign_male' => 1, 'mar_res_foreign_female' => 3, 'mar_res_foreign_total' => 4,
        'mar_party_male' => 5, 'mar_party_female' => 5, 'mar_party_local' => 6, 'mar_party_foreign' => 4,
    ]);
    // Partial: total 20, only 7 Other Province without sex; Female entered as 0 alongside Male 3.
    $objPartial = dtaTwoReport(dtaTwoListing($objMati, 'Amihan Inn'), $objLgu, MonthlyReportStatus::Verified, 20, [
        'mar_res_other_prov_total' => 7,
        'mar_party_male' => 3, 'mar_party_female' => 0, 'mar_party_local' => 7,
    ]);

    // Never on DTA-2M: still in review, a draft, another month, another municipality, a destination.
    if ($blnWithPending) {
        dtaTwoReport(dtaTwoListing($objMati, 'Pending Lodge'), $objLgu, MonthlyReportStatus::ForReview, 300);
        dtaTwoReport(dtaTwoListing($objMati, 'Draft Lodge'), $objLgu, MonthlyReportStatus::Draft, 400);
    }
    dtaTwoReport(dtaTwoListing($objMati, 'August Lodge'), $objLgu, MonthlyReportStatus::Verified, 500, [], '2026-08-01');
    $objBaganga = dtaTwoMunicipality('Baganga', 'BAG');
    dtaTwoReport(dtaTwoListing($objBaganga, 'Baganga Bay Resort'), dtaTwoLgu($objBaganga), MonthlyReportStatus::Verified, 600);
    dtaTwoListing($objMati, 'Mati Falls', ReportingMethod::ManualPaper, ['lst_category' => 'destinations', 'lst_status' => 'Active', 'cat_id' => null]);

    return [$objMati, $objLgu, $objComplete, $objPartial];
}

// --- Migration ---

test('the monthly report residence migration is additive and rolls back cleanly', function () {
    $objMigration = require database_path('migrations/2026_10_10_191837_add_residence_columns_to_monthly_arrival_reports_table.php');
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);
    dtaTwoReport(dtaTwoListing($objMati, 'Rollback Inn'), $objLgu, MonthlyReportStatus::Verified, 12, ['mar_party_local' => 12]);

    $objMigration->down();

    expect(Schema::hasColumn('tbl_monthly_arrival_reports', 'mar_res_this_mun_total'))->toBeFalse()
        ->and(Schema::hasColumn('tbl_monthly_arrival_reports', 'mar_res_foreign_male'))->toBeFalse()
        ->and(Schema::hasColumn('tbl_monthly_arrival_reports', 'mar_party_local'))->toBeTrue()
        ->and(MonthlyArrivalReport::query()->count())->toBe(1);

    $objMigration->up();

    expect(Schema::hasColumn('tbl_monthly_arrival_reports', 'mar_res_this_mun_total'))->toBeTrue()
        ->and(MonthlyArrivalReport::query()->value('mar_res_this_mun_total'))->toBeNull()
        ->and((int) MonthlyArrivalReport::query()->value('mar_party_local'))->toBe(12);
});

// --- Online reports ---

test('an online draft sums each residence group from its counted arrivals, leaving unrecorded groups NULL', function () {
    $objMati = dtaTwoMunicipality();
    $objListing = dtaTwoListing($objMati, 'Online Cove', ReportingMethod::OnlineItour);
    $objUser = User::factory()->create(['usr_role' => UserRole::Establishment, 'usr_organization_name' => 'Online Cove', 'mun_id' => $objMati->mun_id, 'lst_id' => $objListing->lst_id]);
    $fnArrival = fn (int $intTotal, array $arrColumns, ArrivalStatus $objStatus = ArrivalStatus::Recorded) => $objListing->arrivals()->forceCreate([
        'arr_source' => ArrivalSource::Staff, 'arr_status' => $objStatus, 'arr_date' => '2026-09-05', 'arr_visit_type' => 'Daytour', 'arr_party_size' => $intTotal, ...$arrColumns,
    ]);

    $fnArrival(5, ['arr_res_this_mun_male' => 2, 'arr_res_this_mun_female' => 1, 'arr_res_this_mun_total' => 3, 'arr_res_foreign_female' => 0, 'arr_res_foreign_total' => 0, 'arr_party_male' => 2, 'arr_party_female' => 1, 'arr_party_local' => 3, 'arr_party_foreign' => 0]);
    $fnArrival(4, ['arr_res_this_mun_total' => 4, 'arr_party_local' => 4]);
    $fnArrival(9, []);
    $fnArrival(50, ['arr_res_other_prov_total' => 50], ArrivalStatus::Pending);

    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09'])->assertRedirect();
    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();

    expect($objReport->mar_total_visitors)->toBe(18)
        ->and($objReport->mar_res_this_mun_male)->toBe(2)
        ->and($objReport->mar_res_this_mun_female)->toBe(1)
        ->and($objReport->mar_res_this_mun_total)->toBe(7)
        ->and($objReport->mar_res_foreign_female)->toBe(0)
        ->and($objReport->mar_res_foreign_total)->toBe(0)
        ->and($objReport->mar_res_foreign_male)->toBeNull()
        ->and($objReport->mar_res_other_prov_total)->toBeNull()
        ->and($objReport->mar_res_other_mun_total)->toBeNull()
        ->and($objReport->hasResidenceBreakdown())->toBeTrue();

    // Once the pending check-in is resolved (returned: not counted), the
    // unchanged draft submits — NULL figures compare as unchanged.
    $objListing->arrivals()->where('arr_status', ArrivalStatus::Pending->value)->update(['arr_status' => ArrivalStatus::Returned->value]);
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09'])->assertRedirect();
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Submitted);
});

// --- Paper reports and corrections ---

test('Manual Entry stores the residence groups, keeping blanks as not recorded', function () {
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);
    $objListing = dtaTwoListing($objMati, 'Paper Pension');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), [
        'period_month' => '2026-09', 'intent' => 'draft', 'total_visitors' => 30,
        'res_this_mun_male' => 5, 'res_this_mun_female' => 7,
        'res_other_prov_total' => 6,
        'res_foreign_male' => 0, 'res_foreign_female' => 2, 'res_foreign_total' => 2,
    ])->assertSessionHasNoErrors();

    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();

    expect($objReport->only(array_values(MonthlyArrivalReport::residenceColumns())))->toBe([
        'mar_res_this_mun_male' => 5, 'mar_res_this_mun_female' => 7, 'mar_res_this_mun_total' => 12,
        'mar_res_other_mun_male' => null, 'mar_res_other_mun_female' => null, 'mar_res_other_mun_total' => null,
        'mar_res_other_prov_male' => null, 'mar_res_other_prov_female' => null, 'mar_res_other_prov_total' => 6,
        'mar_res_foreign_male' => 0, 'mar_res_foreign_female' => 2, 'mar_res_foreign_total' => 2,
    ])->and($objReport->only(['mar_total_visitors', 'mar_party_male', 'mar_party_female', 'mar_party_local', 'mar_party_foreign']))
        ->toBe(['mar_total_visitors' => 30, 'mar_party_male' => 5, 'mar_party_female' => 9, 'mar_party_local' => 18, 'mar_party_foreign' => 2]);

    // The form reopens with the same figures, blanks still blank.
    $objPage = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-09']))->assertOk();

    expect(dtaTwoInputValue($objPage, 'res_this_mun_total'))->toBe('12')
        ->and(dtaTwoInputValue($objPage, 'res_other_prov_total'))->toBe('6')
        ->and(dtaTwoInputValue($objPage, 'res_other_mun_total'))->toBe('')
        ->and(dtaTwoInputValue($objPage, 'res_foreign_male'))->toBe('0');
});

test('a Grand Total by sex can be given without residence, and the breakdown rules are enforced', function () {
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);
    $objListing = dtaTwoListing($objMati, 'Sex Only Inn');
    $fnStore = fn (array $arrFields) => test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), ['period_month' => '2026-09', 'total_visitors' => 10, ...$arrFields]);

    $fnStore(['res_this_mun_male' => 4, 'res_this_mun_female' => 3, 'res_this_mun_total' => 5])->assertSessionHasErrors('res_this_mun_total');
    $fnStore(['res_this_mun_total' => 6, 'res_foreign_total' => 5])->assertSessionHasErrors('residence');
    $fnStore(['res_this_mun_male' => 4, 'party_male' => 3])->assertSessionHasErrors('party_male');
    $fnStore(['party_male' => 6, 'party_female' => 5])->assertSessionHasErrors('party_male');
    $fnStore(['res_this_mun_male' => -1])->assertSessionHasErrors('res_this_mun_male');
    expect(MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->exists())->toBeFalse();

    $fnStore(['party_male' => 6, 'party_female' => 4])->assertSessionHasNoErrors();
    $objReport = MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();

    expect($objReport->mar_party_male)->toBe(6)
        ->and($objReport->mar_party_female)->toBe(4)
        ->and($objReport->mar_party_local)->toBe(0)
        ->and($objReport->hasResidenceBreakdown())->toBeFalse();
});

test('a report saved before the residence groups keeps its Local/Foreign totals until residence is entered', function () {
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);
    $objReport = dtaTwoReport(dtaTwoListing($objMati, 'Legacy Lodge'), $objLgu, MonthlyReportStatus::ForReview, 15, [
        'mar_party_male' => 8, 'mar_party_female' => 7, 'mar_party_local' => 12, 'mar_party_foreign' => 3,
    ]);

    $objPage = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.edit', $objReport))
        ->assertOk()
        ->assertSee('saved before the place-of-residence groups: Local 12, Foreign 3');

    expect(dtaTwoInputValue($objPage, 'party_male'))->toBe('8')
        ->and(dtaTwoInputValue($objPage, 'res_this_mun_total'))->toBe('');

    // A correction without residence figures keeps the recorded Local/Foreign.
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), [
        'total_visitors' => 16, 'party_male' => 9, 'party_female' => 7, 'reason' => 'One more guest on the paper log.',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $objReport->refresh();
    expect($objReport->only(['mar_total_visitors', 'mar_party_male', 'mar_party_local', 'mar_party_foreign']))
        ->toBe(['mar_total_visitors' => 16, 'mar_party_male' => 9, 'mar_party_local' => 12, 'mar_party_foreign' => 3])
        ->and($objReport->hasResidenceBreakdown())->toBeFalse();

    // Kept totals still may not exceed a lowered Total.
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), [
        'total_visitors' => 14, 'reason' => 'Lowered.',
    ])->assertSessionHasErrors('total_visitors');

    // Entering residence figures replaces them, and the change is logged with its reason.
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), [
        'total_visitors' => 16, 'res_this_mun_total' => 10, 'res_foreign_total' => 2, 'reason' => 'Residence taken from the DTA-1 sheet.',
    ])->assertSessionHasNoErrors();

    $objReport->refresh();
    $objLog = OperationLog::query()->where('opl_entity_id', $objReport->mar_id)->where('opl_action', 'update')->latest('opl_id')->first();

    expect($objReport->only(['mar_res_this_mun_total', 'mar_res_foreign_total', 'mar_party_local', 'mar_party_foreign']))
        ->toBe(['mar_res_this_mun_total' => 10, 'mar_res_foreign_total' => 2, 'mar_party_local' => 10, 'mar_party_foreign' => 2])
        ->and($objLog->opl_reason)->toBe('Residence taken from the DTA-1 sheet.')
        ->and($objLog->opl_new_values['mar_res_this_mun_total'])->toBe(10);
});

test('the LGU and PTO report pages show the residence groups, with "—" for not recorded', function () {
    [$objMati, $objLgu, $objComplete, $objPartial] = dtaTwoMonth();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objPartial))
        ->assertOk()
        ->assertSee('Place of Residence (DOT Form DTA-1)')
        ->assertSee('Other Province (Philippines)')
        ->assertSee('—');
    test()->actingAs(dtaTwoPto())->get(route('pto.monthlyReports.show', $objComplete))
        ->assertOk()
        ->assertSee('Place of Residence (DOT Form DTA-1)');
});

// --- DTA-2M ---

test('the LGU DTA-2M lists only the month\'s verified QR-enabled establishment reports of its municipality', function () {
    [$objMati, $objLgu] = dtaTwoMonth();

    $objSheet = dtaTwoSheet(test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta', '2026-09')));

    expect($objSheet->getTitle())->toBe('Form DTA-2M')
        ->and($objSheet->getCell('A2')->getValue())->toBe('Form DTA-2M')
        ->and($objSheet->getCell('A3')->getValue())->toBe('Tourism Attraction Visitor Record')
        ->and($objSheet->getCell('F7')->getValue())->toBe('September 2026')
        ->and($objSheet->getCell('F8')->getValue())->toBe('City of Mati')
        ->and($objSheet->getCell('B12')->getValue())->toBe('Attraction Code')
        ->and($objSheet->getCell('C10')->getValue())->toBe('Place of Residence')
        ->and($objSheet->getCell('O10')->getValue())->toBe('Grand Total')
        ->and($objSheet->getCell('I12')->getValue())->toBe('Other Province')
        ->and($objSheet->getMergeCells())->toHaveKeys(['C10:N10', 'O10:Q12', 'C11:K11', 'L11:N12', 'I12:K12', 'A20:B20'])
        ->and($objSheet->getPageSetup()->getRowsToRepeatAtTop())->toBe([10, 13]);

    // Not yet sent to and approved by the PTO: a working copy, marked as such.
    expect($objSheet->getCell('A5')->getValue())->toStartWith('WORKING COPY — NOT YET APPROVED (status: Not yet submitted to PTO)')
        ->and($objSheet->getHeaderFooter()->getOddHeader())->toContain('WORKING COPY — NOT YET APPROVED');

    // Sorted by name; the template's "Attraction N" labels are gone.
    expect($objSheet->getCell('A14')->getValue())->toBe('Amihan Inn')
        ->and($objSheet->getCell('A15')->getValue())->toBe('Blue Lagoon Resort')
        ->and($objSheet->getCell('A16')->getValue())->toBeNull()
        ->and($objSheet->getCell('A17')->getValue())->toBeNull()
        ->and($objSheet->getCell('B14')->getValue())->toBeNull();

    // Amihan Inn: Other Province total only; Male 3 known, Female 0 can't be told from "not recorded".
    expect($objSheet->getCell('I14')->getValue())->toBeNull()
        ->and($objSheet->getCell('K14')->getValue())->toBe(7)
        ->and($objSheet->getCell('C14')->getValue())->toBeNull()
        ->and($objSheet->getCell('O14')->getValue())->toBe(3)
        ->and($objSheet->getCell('P14')->getValue())->toBeNull()
        ->and($objSheet->getCell('Q14')->getValue())->toBe(20);

    // Blue Lagoon Resort: complete.
    expect($objSheet->getCell('C15')->getValue())->toBe(4)
        ->and($objSheet->getCell('E15')->getValue())->toBe(6)
        ->and($objSheet->getCell('N15')->getValue())->toBe(4)
        ->and($objSheet->getCell('O15')->getValue())->toBe(5)
        ->and($objSheet->getCell('P15')->getValue())->toBe(5)
        ->and($objSheet->getCell('Q15')->getValue())->toBe(10);

    // TOTAL row, Other Province included; reported total, not Male + Female.
    expect($objSheet->getCell('E20')->getValue())->toBe(6)
        ->and($objSheet->getCell('H20')->getValue())->toBeNull()
        ->and($objSheet->getCell('K20')->getValue())->toBe(7)
        ->and($objSheet->getCell('N20')->getValue())->toBe(4)
        ->and($objSheet->getCell('O20')->getValue())->toBe(8)
        ->and($objSheet->getCell('P20')->getValue())->toBe(5)
        ->and($objSheet->getCell('Q20')->getValue())->toBe(30);

    foreach (range(14, 34) as $intRow) {
        foreach (['E', 'H', 'K', 'N', 'O', 'P', 'Q', 'R'] as $strColumn) {
            expect((string) $objSheet->getCell("{$strColumn}{$intRow}")->getValue())->not->toStartWith('=');
        }
    }

    expect(dtaTwoNotes($objSheet, 21, 28))
        ->toContain('Note: Total number must be reported.')
        ->toContain('LGU-verified monthly reports of QR-enabled establishments only: 2 of')
        ->toContain('a dash (-) is zero')
        ->toContain('INCOMPLETE BREAKDOWN: sex not specified for 17 and place of residence not specified for 13 of 30 visitors (Amihan Inn).')
        ->not->toContain('Pending Lodge');

    $objLog = OperationLog::query()->where('opl_action', 'export_report')->sole();
    expect($objLog->usr_id)->toBe($objLgu->usr_id)
        ->and((int) $objLog->mun_id)->toBe($objMati->mun_id)
        ->and($objLog->opl_new_values['action'])->toBe('export_dta2m')
        ->and($objLog->opl_new_values['working_copy'])->toBeTrue();
});

test('DTA-2M adds rows when a municipality has more attractions than the template', function () {
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);

    foreach (range(1, 8) as $intIndex) {
        dtaTwoReport(dtaTwoListing($objMati, "Resort {$intIndex}"), $objLgu, MonthlyReportStatus::Verified, $intIndex, ['mar_res_this_mun_total' => $intIndex, 'mar_party_local' => $intIndex]);
    }

    $objSheet = dtaTwoSheet(test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta', '2026-09')));

    expect($objSheet->getCell('A21')->getValue())->toBe('Resort 8')
        ->and($objSheet->getCell('Q21')->getValue())->toBe(8)
        ->and($objSheet->getCell('A22')->getValue())->toBe('TOTAL')
        ->and($objSheet->getCell('E22')->getValue())->toBe(36)
        ->and($objSheet->getCell('Q22')->getValue())->toBe(36)
        ->and($objSheet->getCell('A23')->getValue())->toStartWith('Note: Total number must be reported.')
        ->and($objSheet->getStyle('C21')->getBorders()->getBottom()->getBorderStyle())->toBe($objSheet->getStyle('C14')->getBorders()->getBottom()->getBorderStyle())
        ->and($objSheet->getPageSetup()->getFitToWidth())->toBe(1);
});

test('the PTO DTA-2M of a verified municipal report comes from its frozen snapshot', function () {
    [$objMati, $objLgu, $objComplete] = dtaTwoMonth(false);
    $objPto = dtaTwoPto();

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09'])->assertRedirect();
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    test()->actingAs($objPto)->patch(route('pto.municipalReports.approve', $objMunicipalReport))->assertRedirect();
    expect($objMunicipalReport->fresh()->isFrozen())->toBeTrue();

    // Later changes to the live row never reach the verified document.
    $objComplete->forceFill(['mar_res_this_mun_total' => 999, 'mar_total_visitors' => 999])->save();

    $objSheet = dtaTwoSheet(test()->actingAs($objPto)->get(route('pto.municipalReports.dta', $objMunicipalReport)));

    expect($objSheet->getCell('F8')->getValue())->toBe('City of Mati')
        ->and($objSheet->getCell('E15')->getValue())->toBe(6)
        ->and($objSheet->getCell('Q20')->getValue())->toBe(30)
        ->and($objSheet->getCell('Q20')->getValue())->toBe($objMunicipalReport->fresh()->mrp_total_arrivals)
        ->and(dtaTwoNotes($objSheet, 21, 28))->toContain('status: Verified');

    // PTO-approved, latest revision: the official form, unmarked, for the PTO and the LGU alike.
    $objLguSheet = dtaTwoSheet(test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta', '2026-09')));

    expect($objSheet->getCell('A5')->getValue())->toBeNull()
        ->and($objSheet->getHeaderFooter()->getOddHeader())->not->toContain('WORKING COPY')
        ->and($objLguSheet->getCell('A5')->getValue())->toBeNull()
        ->and($objLguSheet->getCell('Q20')->getValue())->toBe(30)
        ->and(OperationLog::query()->where('opl_action', 'export_report')->get()->every(fn (OperationLog $objLog) => $objLog->opl_new_values['working_copy'] === false))->toBeTrue()
        ->and($objMunicipalReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_APPROVED);
});

test('a verified DTA-2M replaced by a newer revision is no longer the official form', function () {
    [$objMati, $objLgu] = dtaTwoMonth(false);
    $objPto = dtaTwoPto();

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09']);
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    test()->actingAs($objPto)->patch(route('pto.municipalReports.approve', $objMunicipalReport))->assertRedirect();

    // A newer revision of the same month supersedes the verified one.
    $objRevision = $objMunicipalReport->fresh()->replicate(['mrp_verification_code', 'mrp_frozen_snapshot']);
    $objRevision->forceFill([
        'mrp_status' => MunicipalReport::STATUS_DRAFT,
        'mrp_revision_number' => (int) $objMunicipalReport->mrp_revision_number + 1,
        'mrp_supersedes_id' => $objMunicipalReport->mrp_id,
    ])->save();

    $objSheet = dtaTwoSheet(test()->actingAs($objPto)->get(route('pto.municipalReports.dta', $objMunicipalReport)));

    expect($objSheet->getCell('A5')->getValue())->toStartWith('WORKING COPY — NOT YET APPROVED (status: Replaced by a newer revision)')
        ->and($objMunicipalReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_APPROVED);
});

test('the LGU municipal month page, preview, and PDF open for a PTO-approved month with a frozen snapshot', function () {
    [$objMati, $objLgu] = dtaTwoMonth(false);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09'])->assertRedirect();
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    test()->actingAs(dtaTwoPto())->patch(route('pto.municipalReports.approve', $objMunicipalReport))->assertRedirect();
    expect($objMunicipalReport->fresh()->isFrozen())->toBeTrue()
        ->and($objMunicipalReport->fresh()->mrp_frozen_snapshot)->toBeArray();

    // The frozen snapshot comes back as a plain array, not a Collection.
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.show', '2026-09'))
        ->assertOk()
        ->assertSee('Verified by PTO');
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.preview', '2026-09'))->assertOk();
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.pdf', '2026-09'))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($objMunicipalReport->fresh()->mrp_status)->toBe(MunicipalReport::STATUS_APPROVED);
});

test('a snapshot verified before residence figures existed says its residence columns are not available', function () {
    [$objMati, $objLgu] = dtaTwoMonth(false);
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09']);
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    test()->actingAs(dtaTwoPto())->patch(route('pto.municipalReports.approve', $objMunicipalReport));

    // Strip the residence keys, as in a snapshot frozen before this phase.
    $arrSnapshot = $objMunicipalReport->fresh()->mrp_frozen_snapshot;
    foreach ($arrSnapshot['groups'] as $strCategory => $arrGroup) {
        $arrSnapshot['groups'][$strCategory]['rows'] = array_map(
            fn (array $arrRow) => array_diff_key($arrRow, MonthlyArrivalReport::residenceColumns()),
            $arrGroup['rows']
        );
    }
    $objMunicipalReport->forceFill(['mrp_frozen_snapshot' => $arrSnapshot])->save();

    $objSheet = dtaTwoSheet(test()->actingAs(dtaTwoPto())->get(route('pto.municipalReports.dta', $objMunicipalReport)));

    expect($objSheet->getCell('E15')->getValue())->toBeNull()
        ->and($objSheet->getCell('Q20')->getValue())->toBe(30)
        ->and(dtaTwoNotes($objSheet, 21, 28))->toContain('saved before place-of-residence figures were recorded');
});

test('a month with no verified reports has no DTA-2M', function () {
    $objMati = dtaTwoMunicipality();
    $objLgu = dtaTwoLgu($objMati);
    dtaTwoReport(dtaTwoListing($objMati, 'Pending Lodge'), $objLgu, MonthlyReportStatus::ForReview, 30);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta', '2026-09'))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    expect(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);
});

test('only the LGU and the PTO reach the DTA-2M downloads', function () {
    [$objMati, $objLgu] = dtaTwoMonth(false);
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09']);
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    $objEstablishment = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMati->mun_id, 'lst_id' => $objMunicipalReport->monthlyArrivalReports()->value('lst_id')]);

    test()->actingAs($objEstablishment)->get(route('lgu.monthlyReports.municipal.dta', '2026-09'))->assertForbidden();
    test()->actingAs($objEstablishment)->get(route('pto.municipalReports.dta', $objMunicipalReport))->assertForbidden();
    test()->actingAs($objLgu)->get(route('pto.municipalReports.dta', $objMunicipalReport))->assertForbidden();

    // Another municipality's LGU only ever gets its own municipality.
    $objBagangaLgu = User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', dtaTwoMunicipality('Baganga', 'BAG')->mun_id)->sole();
    $objSheet = dtaTwoSheet(test()->actingAs($objBagangaLgu)->get(route('lgu.monthlyReports.municipal.dta', '2026-09')));
    expect($objSheet->getCell('F8')->getValue())->toBe('Baganga')
        ->and($objSheet->getCell('A14')->getValue())->toBe('Baganga Bay Resort')
        ->and($objSheet->getCell('A15')->getValue())->toBeNull();
});

test('a report can be counted only once: one report per establishment and month, totals match the municipal report', function () {
    [$objMati, $objLgu, $objComplete] = dtaTwoMonth(false);

    // In a savepoint, so PostgreSQL can carry on after the expected failure.
    expect(fn () => DB::transaction(fn () => dtaTwoReport($objComplete->listing, $objLgu, MonthlyReportStatus::Verified, 10)))->toThrow(QueryException::class);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09']);
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();
    $objSheet = dtaTwoSheet(test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.dta', '2026-09')));

    expect($objSheet->getCell('Q20')->getValue())->toBe($objMunicipalReport->mrp_total_arrivals)
        ->and($objMunicipalReport->mrp_total_arrivals)->toBe(30);
});

test('the municipal report pages offer the DTA-2M download', function () {
    [$objMati, $objLgu] = dtaTwoMonth(false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.municipal.show', '2026-09'))
        ->assertOk()->assertSee('Download Municipal Tourist Arrival Report (Excel)')->assertSee(route('lgu.monthlyReports.municipal.dta', '2026-09'), false);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09']);
    $objMunicipalReport = MunicipalReport::query()->where('mun_id', $objMati->mun_id)->sole();

    test()->actingAs(dtaTwoPto())->get(route('pto.municipalReports.show', $objMunicipalReport))
        ->assertOk()->assertSee('Download Municipal Tourist Arrival Report (Excel)')->assertSee(route('pto.municipalReports.dta', $objMunicipalReport), false);
});

test('a stored zero is shown only when its group covers the total', function () {
    expect(OfficialReportBuilder::knownPart(0, 10, 10))->toBe(0)
        ->and(OfficialReportBuilder::knownPart(0, 3, 10))->toBeNull()
        ->and(OfficialReportBuilder::knownPart(3, 3, 10))->toBe(3)
        ->and(ManualReportForm::IS_PROVISIONAL)->toBeFalse();
});
