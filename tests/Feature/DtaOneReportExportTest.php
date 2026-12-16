<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the DOT Form DTA-1 (Tourism Attraction Visitor Record)
 * Excel export of one establishment's monthly report: counted arrivals
 * only, one row per calendar day (Day 31 included), NULL versus zero,
 * the reported Grand Total kept even when the breakdown is incomplete,
 * the corrected Other Province totals, reconciliation with the source
 * records, the form drawn in code (no template file), working-copy
 * marking until LGU verification, authorization and municipality
 * scoping, export logging, and the download links on the report pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Own prefixed helpers, so this file runs on its own (Pest shares top-level
// functions across files only when the whole suite is loaded).

function dtaOneListing(string $strName = 'Dahican Cove Resort', string $strMunicipality = 'City of Mati', string $strCode = 'MATI'): Listing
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

function dtaOneStaff(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $objListing->lst_name,
        'usr_organization_subtitle' => 'Brgy. Dahican',
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

function dtaOneLgu(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_name' => "{$objListing->lst_municipality} Tourism Office",
        'usr_organization_subtitle' => $objListing->lst_municipality,
        'mun_id' => $objListing->mun_id,
    ]);
}

function dtaOnePto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_organization_name' => 'Provincial Tourism Office', 'usr_organization_subtitle' => 'Province of Davao Oriental']);
}

/**
 * An arrival as ArrivalRecorder stores it: the reported total plus any
 * breakdown columns (NULL = not provided).
 *
 * @param  array<string, mixed>  $arrColumns
 */
function dtaOneArrival(Listing $objListing, string $strDate, int $intTotal, array $arrColumns = [], ArrivalStatus $objStatus = ArrivalStatus::Recorded, ArrivalSource $objSource = ArrivalSource::Staff): Arrival
{
    return $objListing->arrivals()->forceCreate([
        'arr_source' => $objSource,
        'arr_status' => $objStatus,
        'arr_date' => $strDate,
        'arr_visit_type' => 'Daytour',
        'arr_party_size' => $intTotal,
        ...$arrColumns,
    ]);
}

function dtaOneSaveDraft(User $objUser, string $strMonth): MonthlyArrivalReport
{
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => $strMonth])->assertRedirect();

    return MonthlyArrivalReport::query()->where('lst_id', $objUser->lst_id)->sole();
}

function dtaOneSubmit(MonthlyArrivalReport $objReport): MonthlyArrivalReport
{
    $objReport->forceFill([
        'mar_status' => MonthlyReportStatus::Submitted,
        'mar_submitted_by' => User::query()->where('lst_id', $objReport->lst_id)->value('usr_id'),
        'mar_submitted_at' => now(),
    ])->save();

    return $objReport;
}

function dtaOneSheet(TestResponse $objResponse): Worksheet
{
    $objResponse->assertOk();
    $strPath = tempnam(sys_get_temp_dir(), 'dta1');
    file_put_contents($strPath, $objResponse->streamedContent());

    try {
        return IOFactory::load($strPath)->getSheet(0);
    } finally {
        @unlink($strPath);
    }
}

/**
 * August 2026 (31 days) with a mix of complete, partial, and missing
 * breakdowns, plus rows that must never be counted.
 */
function dtaOneAugustReport(): array
{
    $objListing = dtaOneListing();
    $objUser = dtaOneStaff($objListing);

    // Day 1: complete breakdown — 2 This City (1 M, 1 F) + 1 Foreign (M).
    dtaOneArrival($objListing, '2026-08-01', 3, [
        'arr_res_this_mun_male' => 1, 'arr_res_this_mun_female' => 1, 'arr_res_this_mun_total' => 2,
        'arr_res_foreign_male' => 1, 'arr_res_foreign_total' => 1,
        'arr_party_male' => 2, 'arr_party_female' => 1, 'arr_party_local' => 2, 'arr_party_foreign' => 1,
    ]);
    // Day 1 again: total only, no breakdown at all (approved QR Check-in).
    dtaOneArrival($objListing, '2026-08-01', 4, [], ArrivalStatus::Approved, ArrivalSource::SelfCheckin);
    // Day 15: Other Province with a group total but no sex.
    dtaOneArrival($objListing, '2026-08-15', 5, [
        'arr_res_other_prov_total' => 5, 'arr_party_local' => 5,
    ]);
    // Day 31: Other City/Municipality, a zero that was actually entered.
    dtaOneArrival($objListing, '2026-08-31', 6, [
        'arr_res_other_mun_male' => 6, 'arr_res_other_mun_female' => 0, 'arr_res_other_mun_total' => 6,
        'arr_party_male' => 6, 'arr_party_female' => 0, 'arr_party_local' => 6,
    ]);
    // Never counted: pending and returned QR Check-ins, legacy row, another month.
    dtaOneArrival($objListing, '2026-08-02', 50, [], ArrivalStatus::Pending, ArrivalSource::SelfCheckin);
    dtaOneArrival($objListing, '2026-08-03', 60, [], ArrivalStatus::Returned, ArrivalSource::SelfCheckin);
    dtaOneArrival($objListing, '2026-08-04', 70, [], ArrivalStatus::UnderReview);
    dtaOneArrival($objListing, '2026-09-01', 80);

    $objReport = dtaOneSaveDraft($objUser, '2026-08');

    return [$objListing, $objUser, $objReport];
}

// --- Form layout ---

test('the DTA-1 form is drawn in code on the official A4 portrait page, without a template file', function () {
    [, $objUser, $objReport] = dtaOneAugustReport();

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));

    expect($objSheet->getTitle())->toBe('Form DTA-1')
        ->and($objSheet->getCell('A2')->getValue())->toBe('Form DTA-1')
        ->and($objSheet->getCell('A3')->getValue())->toBe('Tourism Attraction Visitor Record')
        ->and($objSheet->getCell('A7')->getValue())->toBe('Month/Year:')
        ->and($objSheet->getCell('A10')->getValue())->toBe('Type of Tourism Attraction:')
        // Place of Residence: Philippines (three groups) and Foreign Country Residence, then the Grand Total.
        ->and($objSheet->getCell('D12')->getValue())->toBe('Place of Residence')
        ->and($objSheet->getCell('P12')->getValue())->toBe('Grand Total')
        ->and($objSheet->getCell('D13')->getValue())->toBe('Philippines')
        ->and($objSheet->getCell('M13')->getValue())->toBe('Foreign Country Residence')
        ->and($objSheet->getCell('D14')->getValue())->toBe('This City/Municipality')
        ->and($objSheet->getCell('G14')->getValue())->toBe('Other City/Municipality')
        ->and($objSheet->getCell('J14')->getValue())->toBe('Other Province')
        ->and($objSheet->getCell('D15')->getValue())->toBe('Male')
        ->and($objSheet->getCell('R15')->getValue())->toBe('Total')
        ->and($objSheet->getMergeCells())->toHaveKeys(['D12:O12', 'P12:R14', 'D13:L13', 'M13:O14', 'J14:L14', 'A47:C47'])
        ->and($objSheet->getCell('A47')->getValue())->toBe('TOTAL')
        ->and($objSheet->getCell('A48')->getValue())->toBe('Note: Total number must be reported. Sex and Residence entries are optional.')
        // Zero shows as a dash; blank stays blank.
        ->and($objSheet->getStyle('R17')->getNumberFormat()->getFormatCode())->toBe('#,##0;-#,##0;"-"')
        ->and($objSheet->getPageSetup()->getPaperSize())->toBe(9)
        ->and($objSheet->getPageSetup()->getOrientation())->toBe('portrait')
        ->and(is_dir(resource_path('report_templates')))->toBeFalse();
});

// --- Working copy ---

test('a DTA-1 the LGU has not verified is marked as a working copy everywhere it could be mistaken for the official form', function () {
    [, $objUser, $objReport] = dtaOneAugustReport();

    $objResponse = test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport));
    $objResponse->assertDownload('MAR-'.str_pad((string) $objReport->mar_id, 6, '0', STR_PAD_LEFT).'_DTA-1_2026-08_WORKING-COPY.xlsx');
    $objSheet = dtaOneSheet($objResponse);

    expect($objSheet->getCell('A5')->getValue())->toBe('WORKING COPY — NOT YET APPROVED (status: Draft). This is not an official DOT report; its figures may still change.')
        ->and($objSheet->getHeaderFooter()->getOddHeader())->toContain('WORKING COPY — NOT YET APPROVED')
        ->and($objSheet->getParent()->getProperties()->getTitle())->toStartWith('WORKING COPY — Form DTA-1')
        // The figures are still the real ones.
        ->and($objSheet->getCell('R47')->getValue())->toBe(18);

    $objLog = OperationLog::query()->where('opl_action', 'export_report')->sole();
    expect($objLog->opl_new_values['working_copy'])->toBeTrue()
        ->and($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Draft);
});

test('a submitted DTA-1 is still a working copy until the LGU verifies it', function () {
    [$objListing, , $objReport] = dtaOneAugustReport();
    dtaOneSubmit($objReport);

    $objSheet = dtaOneSheet(test()->actingAs(dtaOneLgu($objListing))->get(route('lgu.monthlyReports.dtaOne', $objReport)));

    expect($objSheet->getCell('A5')->getValue())->toStartWith('WORKING COPY — NOT YET APPROVED (status: Submitted)')
        ->and($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Submitted);
});

test('an LGU-verified DTA-1 is the official form, with no working-copy marking, and downloading it changes nothing', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();
    $objReport->forceFill(['mar_status' => MonthlyReportStatus::Verified, 'mar_verified_at' => now()])->save();
    $strUpdatedBefore = (string) $objReport->fresh()->mar_updated_at;

    $objResponse = test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport));
    $objResponse->assertDownload('MAR-'.str_pad((string) $objReport->mar_id, 6, '0', STR_PAD_LEFT).'_DTA-1_2026-08.xlsx');
    $objSheet = dtaOneSheet($objResponse);
    dtaOneSheet(test()->actingAs(dtaOnePto())->get(route('pto.monthlyReports.dtaOne', $objReport)));

    expect($objSheet->getCell('A5')->getValue())->toBeNull()
        ->and($objSheet->getHeaderFooter()->getOddHeader())->not->toContain('WORKING COPY')
        ->and($objSheet->getParent()->getProperties()->getTitle())->toStartWith('Form DTA-1')
        ->and($objSheet->getCell('R47')->getValue())->toBe(18)
        ->and($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Verified)
        ->and((string) $objReport->fresh()->mar_updated_at)->toBe($strUpdatedBefore)
        ->and(OperationLog::query()->where('opl_action', 'export_report')->get()->every(fn (OperationLog $objLog) => $objLog->opl_new_values['working_copy'] === false))->toBeTrue();
});

// --- Figures ---

test('the DTA-1 counts only counted arrivals, day by day, keeping NULL apart from zero', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));

    // Header.
    expect($objSheet->getCell('A2')->getValue())->toStartWith('Form DTA-1')
        ->and($objSheet->getCell('G7')->getValue())->toBe('August 2026')
        ->and($objSheet->getCell('G8')->getValue())->toBe('City of Mati')
        ->and($objSheet->getCell('G9')->getValue())->toBe($objListing->lst_name)
        ->and($objSheet->getCell('G10')->getValue())->toBe('Accommodation — Resort');

    // Day 1 (row 16): 3 + 4 visitors; only the first arrival gave a breakdown.
    expect($objSheet->getCell('A16')->getValue())->toBe(1)
        ->and($objSheet->getCell('B16')->getValue())->toBe('Sat')
        ->and($objSheet->getCell('C16')->getValue())->toBeNull()
        ->and($objSheet->getCell('D16')->getValue())->toBe(1)
        ->and($objSheet->getCell('E16')->getValue())->toBe(1)
        ->and($objSheet->getCell('F16')->getValue())->toBe(2)
        ->and($objSheet->getCell('G16')->getValue())->toBeNull()
        ->and($objSheet->getCell('J16')->getValue())->toBeNull()
        ->and($objSheet->getCell('M16')->getValue())->toBe(1)
        ->and($objSheet->getCell('N16')->getValue())->toBeNull()
        ->and($objSheet->getCell('O16')->getValue())->toBe(1)
        ->and($objSheet->getCell('P16')->getValue())->toBe(2)
        ->and($objSheet->getCell('Q16')->getValue())->toBe(1)
        ->and($objSheet->getCell('R16')->getValue())->toBe(7);

    // Days 2–4 hold only pending, returned, and legacy rows: nothing counted.
    foreach ([17, 18, 19] as $intRow) {
        expect($objSheet->getCell("R{$intRow}")->getValue())->toBe(0)
            ->and($objSheet->getCell("D{$intRow}")->getValue())->toBeNull()
            ->and($objSheet->getCell("P{$intRow}")->getValue())->toBeNull();
    }

    // Day 15 (row 30): Other Province total without sex.
    expect($objSheet->getCell('J30')->getValue())->toBeNull()
        ->and($objSheet->getCell('K30')->getValue())->toBeNull()
        ->and($objSheet->getCell('L30')->getValue())->toBe(5)
        ->and($objSheet->getCell('P30')->getValue())->toBeNull()
        ->and($objSheet->getCell('R30')->getValue())->toBe(5);

    // Day 31 (row 46) exists, and an entered zero stays zero.
    expect($objSheet->getCell('A46')->getValue())->toBe(31)
        ->and($objSheet->getCell('B46')->getValue())->toBe('Mon')
        ->and($objSheet->getCell('G46')->getValue())->toBe(6)
        ->and($objSheet->getCell('H46')->getValue())->toBe(0)
        ->and($objSheet->getCell('I46')->getValue())->toBe(6)
        ->and($objSheet->getCell('Q46')->getValue())->toBe(0)
        ->and($objSheet->getCell('R46')->getValue())->toBe(6);
});

test('the DTA-1 TOTAL row includes Other Province, keeps the reported Grand Total, and reconciles with the records', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));
    $intCountedTotal = (int) $objListing->arrivals()->counted()->inMonth(now()->setDate(2026, 8, 1))->sum('arr_party_size');

    expect($objSheet->getCell('F47')->getValue())->toBe(2)
        ->and($objSheet->getCell('I47')->getValue())->toBe(6)
        ->and($objSheet->getCell('J47')->getValue())->toBeNull()
        ->and($objSheet->getCell('K47')->getValue())->toBeNull()
        ->and($objSheet->getCell('L47')->getValue())->toBe(5)
        ->and($objSheet->getCell('O47')->getValue())->toBe(1)
        ->and($objSheet->getCell('P47')->getValue())->toBe(8)
        ->and($objSheet->getCell('Q47')->getValue())->toBe(1)
        // The reported total (3 + 4 + 5 + 6), not Male + Female (9).
        ->and($objSheet->getCell('R47')->getValue())->toBe(18)
        ->and($intCountedTotal)->toBe(18)
        ->and($objReport->mar_total_visitors)->toBe(18);

    // The sum of the day rows equals the TOTAL row.
    $intDaySum = 0;
    foreach (range(16, 46) as $intRow) {
        $intDaySum += (int) $objSheet->getCell("R{$intRow}")->getValue();
    }
    expect($intDaySum)->toBe(18);

    // No template formula is left to recompute the figures.
    foreach (range(16, 50) as $intRow) {
        foreach (['D', 'F', 'I', 'L', 'O', 'P', 'Q', 'R', 'S'] as $strColumn) {
            expect((string) $objSheet->getCell("{$strColumn}{$intRow}")->getValue())->not->toStartWith('=');
        }
    }
});

test('an incomplete breakdown is stated clearly under the form', function () {
    [, $objUser, $objReport] = dtaOneAugustReport();

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));
    $strNotes = collect(range(49, 54))->map(fn (int $intRow) => (string) $objSheet->getCell("A{$intRow}")->getValue())->implode("\n");

    expect($strNotes)->toContain('4 counted arrival records')
        ->toContain('pending and returned QR Check-ins are not included')
        ->toContain('INCOMPLETE BREAKDOWN: sex not specified for 9 and place of residence not specified for 4 of 18 visitors (days: 1, 15)')
        ->toContain('Blank cells mean the figure was not recorded, not zero; a dash (-) is zero')
        ->toContain('Attraction Code: not assigned')
        ->not->toContain('corrected after the arrivals were recorded');
});

test('a complete breakdown carries no incomplete note', function () {
    $objListing = dtaOneListing();
    $objUser = dtaOneStaff($objListing);
    dtaOneArrival($objListing, '2026-08-10', 2, [
        'arr_res_this_mun_male' => 1, 'arr_res_this_mun_female' => 1, 'arr_res_this_mun_total' => 2,
        'arr_party_male' => 1, 'arr_party_female' => 1, 'arr_party_local' => 2,
    ]);
    $objReport = dtaOneSaveDraft($objUser, '2026-08');

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));
    $strNotes = collect(range(49, 54))->map(fn (int $intRow) => (string) $objSheet->getCell("A{$intRow}")->getValue())->implode("\n");

    expect($strNotes)->not->toContain('INCOMPLETE')
        ->and($objSheet->getCell('R47')->getValue())->toBe(2)
        ->and($objSheet->getPageSetup()->getFitToWidth())->toBe(1)
        ->and($objSheet->getPageSetup()->getFitToHeight())->toBe(1)
        ->and($objSheet->getPageSetup()->getPaperSize())->toBe(9)
        ->and($objSheet->getPageSetup()->getOrientation())->toBe('portrait');
});

test('a short month leaves the rows after its last day empty', function () {
    $objListing = dtaOneListing();
    $objUser = dtaOneStaff($objListing);
    dtaOneArrival($objListing, '2026-02-28', 3);
    $objReport = dtaOneSaveDraft($objUser, '2026-02');

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));

    expect($objSheet->getCell('A43')->getValue())->toBe(28)
        ->and($objSheet->getCell('R43')->getValue())->toBe(3);

    foreach ([44, 45, 46] as $intRow) {
        expect($objSheet->getCell("A{$intRow}")->getValue())->toBeNull()
            ->and($objSheet->getCell("B{$intRow}")->getValue())->toBeNull()
            ->and($objSheet->getCell("R{$intRow}")->getValue())->toBeNull();
    }
});

test('a month with no arrivals exports zero visitors, never a breakdown', function () {
    $objListing = dtaOneListing();
    $objUser = dtaOneStaff($objListing);
    $objReport = dtaOneSaveDraft($objUser, '2026-08');

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));

    expect($objSheet->getCell('R47')->getValue())->toBe(0)
        ->and($objSheet->getCell('P47')->getValue())->toBeNull()
        ->and($objSheet->getCell('L47')->getValue())->toBeNull();
});

test('a report whose figures were corrected after recording says so next to the arrival totals', function () {
    [, , $objReport] = dtaOneAugustReport();
    dtaOneSubmit($objReport)->forceFill(['mar_total_visitors' => 20])->save();

    $objSheet = dtaOneSheet(test()->actingAs(dtaOneLgu($objReport->listing))->get(route('lgu.monthlyReports.dtaOne', $objReport)));
    $strNotes = collect(range(49, 54))->map(fn (int $intRow) => (string) $objSheet->getCell("A{$intRow}")->getValue())->implode("\n");

    expect($objSheet->getCell('R47')->getValue())->toBe(18)
        ->and($strNotes)->toContain('The monthly report total on record is 20');
});

test('an arrival sent back to Pending after the draft was saved is not counted, and the difference is stated', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();
    // Editing a QR Check-in on behalf puts it back to Pending; it stays linked to the report.
    $objEdited = $objListing->arrivals()->where('arr_source', ArrivalSource::SelfCheckin->value)->where('arr_status', ArrivalStatus::Approved->value)->sole();
    $objEdited->forceFill(['arr_status' => ArrivalStatus::Pending])->save();

    $objSheet = dtaOneSheet(test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport)));
    $strNotes = collect(range(49, 55))->map(fn (int $intRow) => (string) $objSheet->getCell("A{$intRow}")->getValue())->implode("\n");

    expect($objEdited->fresh()->mar_id)->toBe($objReport->mar_id)
        ->and($objSheet->getCell('R16')->getValue())->toBe(3)
        ->and($objSheet->getCell('R47')->getValue())->toBe(14)
        ->and($strNotes)->toContain('3 counted arrival records')
        ->toContain('The monthly report total on record is 18');
});

// --- Access ---

test('the establishment, its LGU, and the PTO can download a submitted report, and each export is logged', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();
    dtaOneSubmit($objReport);
    $objLgu = dtaOneLgu($objListing);
    $objPto = dtaOnePto();

    $objResponse = test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport));
    $objResponse->assertOk()->assertDownload('MAR-'.str_pad((string) $objReport->mar_id, 6, '0', STR_PAD_LEFT).'_DTA-1_2026-08_WORKING-COPY.xlsx');
    dtaOneSheet(test()->actingAs($objLgu)->get(route('lgu.monthlyReports.dtaOne', $objReport)));
    dtaOneSheet(test()->actingAs($objPto)->get(route('pto.monthlyReports.dtaOne', $objReport)));

    $objLogs = OperationLog::query()->where('opl_action', 'export_report')->get();

    expect($objLogs)->toHaveCount(3)
        ->and($objLogs->pluck('usr_id')->all())->toEqualCanonicalizing([$objUser->usr_id, $objLgu->usr_id, $objPto->usr_id])
        ->and($objLogs->every(fn (OperationLog $objLog) => (int) $objLog->mun_id === $objListing->mun_id))->toBeTrue();
});

test('another establishment cannot download the report and the attempt is security-logged', function () {
    [, , $objReport] = dtaOneAugustReport();
    $objIntruder = dtaOneStaff(dtaOneListing('Other Bay Inn'));

    test()->actingAs($objIntruder)->get(route('establishment.arrivals.monthly.dtaOne', $objReport))->assertForbidden();

    expect(SecurityLog::query()->where('usr_id', $objIntruder->usr_id)->where('sec_event_type', 'access_denied')->count())->toBe(1)
        ->and(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);
});

test('an LGU of another municipality cannot download the report and the attempt is security-logged', function () {
    [, , $objReport] = dtaOneAugustReport();
    dtaOneSubmit($objReport);
    $objOtherLgu = dtaOneLgu(dtaOneListing('Baganga Lodge', 'Baganga', 'BAG'));

    test()->actingAs($objOtherLgu)->get(route('lgu.monthlyReports.dtaOne', $objReport))->assertForbidden();

    expect(SecurityLog::query()->where('usr_id', $objOtherLgu->usr_id)->where('sec_event_type', 'access_denied')->count())->toBeGreaterThanOrEqual(1)
        ->and(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);
});

test('a draft stays with its establishment: the LGU and PTO cannot download it', function () {
    [$objListing, , $objReport] = dtaOneAugustReport();

    test()->actingAs(dtaOneLgu($objListing))->get(route('lgu.monthlyReports.dtaOne', $objReport))->assertForbidden();
    test()->actingAs(dtaOnePto())->get(route('pto.monthlyReports.dtaOne', $objReport))->assertForbidden();
});

test('guests and other roles cannot reach the DTA-1 downloads', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();
    dtaOneSubmit($objReport);

    Auth::logout();

    test()->get(route('establishment.arrivals.monthly.dtaOne', $objReport))->assertRedirect(route('login'));
    test()->get(route('pto.monthlyReports.dtaOne', $objReport))->assertRedirect(route('login'));
    test()->actingAs($objUser)->get(route('pto.monthlyReports.dtaOne', $objReport))->assertForbidden();
    test()->actingAs(dtaOneLgu($objListing))->get(route('establishment.arrivals.monthly.dtaOne', $objReport))->assertForbidden();
});

test('a Manual/Paper report has no daily records, so no DTA-1 is offered or generated', function () {
    $objListing = dtaOneListing();
    $objLgu = dtaOneLgu($objListing);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id, 'mar_period_month' => '2026-08-01',
        'mar_submission_source' => ReportSubmissionSource::ManualPaper, 'mar_status' => MonthlyReportStatus::ForReview,
        'mar_total_visitors' => 40, 'mar_submitted_by' => $objLgu->usr_id, 'mar_submitted_at' => now(),
    ]);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.dtaOne', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertOk()->assertDontSee('Download Monthly Tourist Arrival Report');

    expect(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);
});

test('a suspended establishment is not QR-enabled, so its report offers no DTA-1 in this phase', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();
    $objListing->forceFill(['lst_status' => 'Suspended'])->save();

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.dtaOne', $objReport))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
});

// --- Report pages ---

test('the monthly report pages offer the DTA-1 download', function () {
    [$objListing, $objUser, $objReport] = dtaOneAugustReport();

    test()->actingAs($objUser)->get(route('establishment.arrivals.monthly.show', $objReport))
        ->assertOk()->assertSee('Download Monthly Tourist Arrival Report')->assertSee(route('establishment.arrivals.monthly.dtaOne', $objReport), false)
        ->assertSee(route('establishment.arrivals.monthly.dtaOne.preview', $objReport), false)
        ->assertSee(route('establishment.arrivals.monthly.dtaOne.pdf', $objReport), false);

    dtaOneSubmit($objReport);

    test()->actingAs(dtaOneLgu($objListing))->get(route('lgu.monthlyReports.show', $objReport))
        ->assertOk()->assertSee('Download Monthly Tourist Arrival Report (Excel)')->assertSee(route('lgu.monthlyReports.dtaOne', $objReport), false);
    test()->actingAs(dtaOnePto())->get(route('pto.monthlyReports.show', $objReport))
        ->assertOk()->assertSee('Download Monthly Tourist Arrival Report (Excel)')->assertSee(route('pto.monthlyReports.dtaOne', $objReport), false);
});
