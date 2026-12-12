<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the DOT Form DTA-2P (province level) Excel export: built
 * only from PTO-verified, latest-revision municipal reports (frozen
 * snapshots), grouped by LGU with one row per attraction, all four
 * residence groups, unknown versus zero, the reported Grand Total, the
 * corrected Grand Total Male and Other Province totals, a growing data
 * area, snapshots saved before residence figures existed, reconciliation
 * with the verified municipal reports, authorization, and export logging.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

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
use App\Support\DtaProvincialReportBuilder;
use App\Support\TourismAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Own prefixed helpers, so this file runs on its own (Pest shares top-level
// functions across files only when the whole suite is loaded).

function dtaProvinceLgu(string $strName, string $strCode): User
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);

    return User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objMunicipality->mun_id)->first()
        ?? User::factory()->create([
            'usr_role' => UserRole::Lgu,
            'usr_organization_name' => "{$strName} Tourism Office",
            'usr_organization_subtitle' => $strName,
            'mun_id' => $objMunicipality->mun_id,
        ]);
}

function dtaProvincePto(): User
{
    return User::query()->where('usr_role', UserRole::PtoAdministrator)->first()
        ?? User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_organization_name' => 'Provincial Tourism Office', 'usr_organization_subtitle' => 'Province of Davao Oriental']);
}

/**
 * An LGU-verified establishment report in the LGU's municipality.
 *
 * @param  array<string, mixed>  $arrColumns  mar_* figures
 */
function dtaProvinceVerified(User $objLgu, string $strEstablishment, int $intTotal, array $arrColumns = [], string $strMonth = '2026-09-01'): MonthlyArrivalReport
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );
    $objMunicipality = Municipality::query()->findOrFail($objLgu->mun_id);
    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug($strEstablishment.'-'.Str::random(6)),
        'lst_name' => $strEstablishment,
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Resort',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ]);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::ManualPaper])->save();

    return MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objMunicipality->mun_id, 'mar_period_month' => $strMonth,
        'mar_submission_source' => ReportSubmissionSource::ManualPaper, 'mar_status' => MonthlyReportStatus::Verified,
        'mar_total_visitors' => $intTotal, 'mar_submitted_by' => $objLgu->usr_id, 'mar_submitted_at' => now(),
        'mar_verified_by' => $objLgu->usr_id, 'mar_verified_at' => now(),
        ...$arrColumns,
    ]);
}

/**
 * The LGU's Submit to PTO for the month, then (optionally) PTO's Verify.
 */
function dtaProvinceConsolidate(User $objLgu, bool $blnApprove = true, string $strPeriod = '2026-09'): MunicipalReport
{
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => $strPeriod])->assertRedirect();
    $objReport = MunicipalReport::query()->where('mun_id', $objLgu->mun_id)->whereDate('mrp_period_start', "{$strPeriod}-01")->whereDoesntHave('supersededBy')->sole();

    if ($blnApprove) {
        test()->actingAs(dtaProvincePto())->patch(route('pto.municipalReports.approve', $objReport))->assertRedirect();
        expect($objReport->fresh()->isFrozen())->toBeTrue();
    }

    return $objReport->fresh();
}

function dtaProvinceSheet(TestResponse $objResponse): Worksheet
{
    $objResponse->assertOk();
    $strPath = tempnam(sys_get_temp_dir(), 'dta2p');
    file_put_contents($strPath, $objResponse->streamedContent());

    try {
        return IOFactory::load($strPath)->getSheet(0);
    } finally {
        @unlink($strPath);
    }
}

function dtaProvinceNotes(Worksheet $objSheet, int $intFrom, int $intTo): string
{
    return collect(range($intFrom, $intTo))->map(fn (int $intRow) => (string) $objSheet->getCell("A{$intRow}")->getValue())->implode("\n");
}

/**
 * September 2026: City of Mati and Baganga verified by the PTO; Boston
 * pending PTO review, Tarragona returned, Manay verified then reopened by
 * its LGU, Cateel not reported, and a verified August report in Mati.
 *
 * @return array{0: MunicipalReport, 1: MunicipalReport}
 */
function dtaProvinceMonth(): array
{
    $objMati = dtaProvinceLgu('City of Mati', 'MATI');
    dtaProvinceVerified($objMati, 'Blue Lagoon Resort', 10, [
        'mar_res_this_mun_male' => 4, 'mar_res_this_mun_female' => 2, 'mar_res_this_mun_total' => 6,
        'mar_res_foreign_male' => 1, 'mar_res_foreign_female' => 3, 'mar_res_foreign_total' => 4,
        'mar_party_male' => 5, 'mar_party_female' => 5, 'mar_party_local' => 6, 'mar_party_foreign' => 4,
    ]);
    dtaProvinceVerified($objMati, 'Amihan Inn', 20, ['mar_res_other_prov_total' => 7, 'mar_party_male' => 3, 'mar_party_female' => 0, 'mar_party_local' => 7]);
    $objMatiReport = dtaProvinceConsolidate($objMati);

    $objBaganga = dtaProvinceLgu('Baganga', 'BAG');
    // Complete breakdown with a real zero: 2 Other City/Municipality, both male.
    dtaProvinceVerified($objBaganga, 'Baganga Bay Resort', 2, [
        'mar_res_other_mun_male' => 2, 'mar_res_other_mun_female' => 0, 'mar_res_other_mun_total' => 2,
        'mar_party_male' => 2, 'mar_party_female' => 0, 'mar_party_local' => 2,
    ]);
    $objBagangaReport = dtaProvinceConsolidate($objBaganga);

    $objBoston = dtaProvinceLgu('Boston', 'BOS');
    dtaProvinceVerified($objBoston, 'Boston Pending Inn', 100, ['mar_party_local' => 100]);
    dtaProvinceConsolidate($objBoston, false);

    $objTarragona = dtaProvinceLgu('Tarragona', 'TAR');
    dtaProvinceVerified($objTarragona, 'Tarragona Returned Inn', 200, ['mar_party_local' => 200]);
    $objReturned = dtaProvinceConsolidate($objTarragona, false);
    test()->actingAs(dtaProvincePto())->patch(route('pto.municipalReports.return', $objReturned), ['remarks' => 'Please check the totals.'])->assertRedirect();

    $objManay = dtaProvinceLgu('Manay', 'MAN');
    dtaProvinceVerified($objManay, 'Manay Reopened Inn', 300, ['mar_party_local' => 300]);
    dtaProvinceConsolidate($objManay);
    test()->actingAs($objManay)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09'])->assertRedirect();

    dtaProvinceLgu('Cateel', 'CAT');
    dtaProvinceVerified($objMati, 'August Lodge', 400, ['mar_party_local' => 400], '2026-08-01');

    return [$objMatiReport, $objBagangaReport];
}

function dtaProvinceDownload(): Worksheet
{
    return dtaProvinceSheet(test()->actingAs(dtaProvincePto())->get(route('pto.monthlyReports.dtaProvincial', ['period' => '2026-09'])));
}

// --- Workbook ---

test('the DTA-2P groups each PTO-verified LGU\'s attractions and keeps the official layout', function () {
    dtaProvinceMonth();

    $objSheet = dtaProvinceDownload();

    // Header and page layout: the official Folio (8.5 × 13 in, paper size 14) landscape page, fitted one page wide.
    expect($objSheet->getTitle())->toBe('Form DTA-2P')
        ->and($objSheet->getCell('A2')->getValue())->toStartWith('Form DTA-2P')
        ->and($objSheet->getCell('A3')->getValue())->toBe('Tourism Attraction Visitor Record')
        ->and($objSheet->getCell('D10')->getValue())->toBe('Place of Residence')
        ->and($objSheet->getCell('P10')->getValue())->toBe('Grand Total')
        ->and($objSheet->getCell('D11')->getValue())->toBe('Philippines')
        ->and($objSheet->getCell('M11')->getValue())->toBe('Foreign Country Residence')
        ->and($objSheet->getCell('J12')->getValue())->toBe('Other Province')
        ->and($objSheet->getCell('Q13')->getValue())->toBe('Female')
        // Only PTO-approved reports reach DTA-2P: never a working copy.
        ->and($objSheet->getCell('A5')->getValue())->toBeNull()
        ->and($objSheet->getHeaderFooter()->getOddHeader())->not->toContain('WORKING COPY')
        ->and($objSheet->getCell('R1')->getValue())->toBe('VAR-2P')
        ->and($objSheet->getCell('G7')->getValue())->toBe('September 2026')
        ->and($objSheet->getCell('G8')->getValue())->toBe('Davao Oriental')
        ->and($objSheet->getCell('C12')->getValue())->toBe('Attraction Code')
        ->and($objSheet->getPageSetup()->getPaperSize())->toBe(14)
        ->and($objSheet->getPageSetup()->getOrientation())->toBe('landscape')
        ->and($objSheet->getPageSetup()->getFitToWidth())->toBe(1)
        ->and($objSheet->getPageSetup()->getFitToHeight())->toBe(0)
        // Automatic height, so a wrapped long name is never cut off.
        ->and($objSheet->getRowDimension(16)->getRowHeight())->toEqual(-1)
        ->and($objSheet->getPageSetup()->getRowsToRepeatAtTop())->toBe([10, 13])
        ->and($objSheet->getMergeCells())->toHaveKeys(['A10:C10', 'D10:O10', 'P10:R12', 'A11:B13', 'J12:L12']);

    // Blocks sorted by LGU, a blank row between them; only verified LGUs.
    expect($objSheet->getCell('A14')->getValue())->toBe('Baganga')
        ->and($objSheet->getCell('B14')->getValue())->toBe('Baganga Bay Resort')
        ->and($objSheet->getCell('A15')->getValue())->toBeNull()
        ->and($objSheet->getCell('B15')->getValue())->toBeNull()
        ->and($objSheet->getCell('R15')->getValue())->toBeNull()
        ->and($objSheet->getCell('A16')->getValue())->toBe('City of Mati')
        ->and($objSheet->getCell('B16')->getValue())->toBe('Amihan Inn')
        ->and($objSheet->getCell('A17')->getValue())->toBeNull()
        ->and($objSheet->getCell('B17')->getValue())->toBe('Blue Lagoon Resort')
        ->and($objSheet->getCell('A18')->getValue())->toBe('TOTAL')
        ->and($objSheet->getMergeCells())->toHaveKey('A18:C18');

    // Each LGU block starts under a heavier line with its name in bold; attraction rows are ruled.
    expect($objSheet->getStyle('A16')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_MEDIUM)
        ->and($objSheet->getStyle('A16')->getFont()->getBold())->toBeTrue()
        ->and($objSheet->getStyle('D17')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_THIN)
        ->and($objSheet->getCell('A19')->getValue())->toBe('Note: Total number must be reported. Sex and Residence entries are optional.');

    // No template formula is left anywhere in the data, TOTAL, or helper cells.
    foreach (range(14, 25) as $intRow) {
        foreach (range('A', 'S') as $strColumn) {
            expect((string) $objSheet->getCell("{$strColumn}{$intRow}")->getValue())->not->toStartWith('=');
        }
    }
});

test('the DTA-2P figures cover all four residence groups, keep unknown apart from zero, and keep the reported totals', function () {
    [$objMatiReport, $objBagangaReport] = dtaProvinceMonth();

    $objSheet = dtaProvinceDownload();

    // Baganga Bay Resort: Other City/Municipality 2 male, a real zero female (complete breakdown).
    expect($objSheet->getCell('D14')->getValue())->toBeNull()
        ->and($objSheet->getCell('G14')->getValue())->toBe(2)
        ->and($objSheet->getCell('H14')->getValue())->toBe(0)
        ->and($objSheet->getCell('I14')->getValue())->toBe(2)
        ->and($objSheet->getCell('P14')->getValue())->toBe(2)
        ->and($objSheet->getCell('Q14')->getValue())->toBe(0)
        ->and($objSheet->getCell('R14')->getValue())->toBe(2)
        ->and($objSheet->getCell('C14')->getValue())->toBeNull();

    // Amihan Inn: Other Province total only; its 0 female can't be told from "not recorded".
    expect($objSheet->getCell('J16')->getValue())->toBeNull()
        ->and($objSheet->getCell('K16')->getValue())->toBeNull()
        ->and($objSheet->getCell('L16')->getValue())->toBe(7)
        ->and($objSheet->getCell('P16')->getValue())->toBe(3)
        ->and($objSheet->getCell('Q16')->getValue())->toBeNull()
        ->and($objSheet->getCell('R16')->getValue())->toBe(20);

    // Blue Lagoon Resort: This City/Municipality and Foreign Country.
    expect($objSheet->getCell('D17')->getValue())->toBe(4)
        ->and($objSheet->getCell('E17')->getValue())->toBe(2)
        ->and($objSheet->getCell('F17')->getValue())->toBe(6)
        ->and($objSheet->getCell('M17')->getValue())->toBe(1)
        ->and($objSheet->getCell('N17')->getValue())->toBe(3)
        ->and($objSheet->getCell('O17')->getValue())->toBe(4)
        // Grand Total Male is the Male figure, not the template's =N+O.
        ->and($objSheet->getCell('P17')->getValue())->toBe(5)
        ->and($objSheet->getCell('R17')->getValue())->toBe(10);

    // Province TOTAL, Other Province included; the reported total, not Male + Female (15).
    expect($objSheet->getCell('F18')->getValue())->toBe(6)
        ->and($objSheet->getCell('G18')->getValue())->toBe(2)
        ->and($objSheet->getCell('H18')->getValue())->toBe(0)
        ->and($objSheet->getCell('I18')->getValue())->toBe(2)
        ->and($objSheet->getCell('J18')->getValue())->toBeNull()
        ->and($objSheet->getCell('L18')->getValue())->toBe(7)
        ->and($objSheet->getCell('O18')->getValue())->toBe(4)
        ->and($objSheet->getCell('P18')->getValue())->toBe(10)
        ->and($objSheet->getCell('Q18')->getValue())->toBe(5)
        ->and($objSheet->getCell('R18')->getValue())->toBe(32)
        ->and($objSheet->getCell('R18')->getValue())->toBe($objMatiReport->mrp_total_arrivals + $objBagangaReport->mrp_total_arrivals);
});

test('the DTA-2P notes name the verified reports, the LGUs left out, and the incomplete breakdowns', function () {
    [$objMatiReport, $objBagangaReport] = dtaProvinceMonth();

    $strNotes = dtaProvinceNotes(dtaProvinceDownload(), 19, 28);

    expect($strNotes)->toContain('Note: Total number must be reported.')
        ->toContain('PTO-verified municipal reports of 2 LGUs')
        ->toContain(sprintf('MRP-%06d (Baganga)', $objBagangaReport->mrp_id))
        ->toContain(sprintf('MRP-%06d (City of Mati)', $objMatiReport->mrp_id))
        ->toContain('No PTO-verified report for this month (not listed, not counted as zero): Boston, Cateel, Manay, Tarragona.')
        ->toContain('a dash (-) is zero')
        ->toContain('Attraction Code: not assigned in iTOUR.')
        ->toContain('INCOMPLETE BREAKDOWN: sex not specified for 17 and place of residence not specified for 13 of 32 visitors (Amihan Inn (City of Mati)).')
        ->not->toContain('Boston Pending Inn')
        ->not->toContain('August Lodge')
        ->not->toContain('totals on record add up to');
});

test('the DTA-2P comes from the frozen snapshots, never later changes to the live reports', function () {
    [$objMatiReport] = dtaProvinceMonth();
    MonthlyArrivalReport::query()->where('mrp_id', $objMatiReport->mrp_id)->update(['mar_total_visitors' => 999, 'mar_res_this_mun_total' => 999]);

    $objSheet = dtaProvinceDownload();

    expect($objSheet->getCell('F17')->getValue())->toBe(6)
        ->and($objSheet->getCell('R18')->getValue())->toBe(32);
});

test('the data area grows for many LGUs and attractions', function () {
    foreach ([['Baganga', 'BAG'], ['Caraga', 'CAR'], ['City of Mati', 'MATI']] as [$strName, $strCode]) {
        $objLgu = dtaProvinceLgu($strName, $strCode);
        foreach (range(1, 9) as $intIndex) {
            dtaProvinceVerified($objLgu, "{$strName} Resort {$intIndex}", $intIndex, ['mar_res_this_mun_total' => $intIndex, 'mar_party_local' => $intIndex]);
        }
        dtaProvinceConsolidate($objLgu);
    }

    $objSheet = dtaProvinceDownload();

    // 27 attractions + 2 blank rows = 29 lines (the template has 22).
    expect($objSheet->getCell('A14')->getValue())->toBe('Baganga')
        ->and($objSheet->getCell('A24')->getValue())->toBe('Caraga')
        ->and($objSheet->getCell('A34')->getValue())->toBe('City of Mati')
        ->and($objSheet->getCell('B42')->getValue())->toBe('City of Mati Resort 9')
        ->and($objSheet->getCell('A43')->getValue())->toBe('TOTAL')
        ->and($objSheet->getCell('F43')->getValue())->toBe(135)
        ->and($objSheet->getCell('R43')->getValue())->toBe(135)
        ->and($objSheet->getCell('A44')->getValue())->toStartWith('Note: Total number must be reported.');
});

test('a snapshot verified before residence figures existed shows its residence columns as not available', function () {
    [, $objBagangaReport] = dtaProvinceMonth();
    $arrSnapshot = $objBagangaReport->mrp_frozen_snapshot;
    foreach ($arrSnapshot['groups'] as $strCategory => $arrGroup) {
        $arrSnapshot['groups'][$strCategory]['rows'] = array_map(
            fn (array $arrRow) => array_diff_key($arrRow, MonthlyArrivalReport::residenceColumns()),
            $arrGroup['rows']
        );
    }
    $objBagangaReport->forceFill(['mrp_frozen_snapshot' => $arrSnapshot])->save();

    $objSheet = dtaProvinceDownload();

    expect($objSheet->getCell('G14')->getValue())->toBeNull()
        ->and($objSheet->getCell('I14')->getValue())->toBeNull()
        ->and($objSheet->getCell('R14')->getValue())->toBe(2)
        ->and($objSheet->getCell('I18')->getValue())->toBeNull()
        ->and($objSheet->getCell('R18')->getValue())->toBe(32)
        ->and(dtaProvinceNotes($objSheet, 19, 28))->toContain('their residence columns are not available: Baganga.');
});

test('a month without a PTO-verified municipal report has no DTA-2P', function () {
    $objBoston = dtaProvinceLgu('Boston', 'BOS');
    dtaProvinceVerified($objBoston, 'Boston Pending Inn', 100, ['mar_party_local' => 100]);
    dtaProvinceConsolidate($objBoston, false);

    test()->actingAs(dtaProvincePto())->get(route('pto.monthlyReports.dtaProvincial', ['period' => '2026-09']))->assertRedirect()->assertSessionHas('toast_tone', 'danger');
    test()->actingAs(dtaProvincePto())->get(route('pto.monthlyReports.dtaProvincial', ['period' => '2026-07']))->assertRedirect()->assertSessionHas('toast_tone', 'danger');

    expect(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);
});

test('each LGU and establishment report is counted once', function () {
    [$objMatiReport, $objBagangaReport] = dtaProvinceMonth();
    $objApproved = TourismAnalytics::approvedMunicipalReportsFor(CarbonImmutable::create(2026, 9, 1));

    expect($objApproved->pluck('mrp_id')->sort()->values()->all())->toBe(collect([$objMatiReport->mrp_id, $objBagangaReport->mrp_id])->sort()->values()->all());

    // Even if the same report were passed twice, it counts once.
    $arrReport = DtaProvincialReportBuilder::build($objApproved->concat($objApproved), CarbonImmutable::create(2026, 9, 1));

    expect($arrReport['grand_total'])->toBe(32)
        ->and($arrReport['approved_total'])->toBe(32)
        ->and(collect($arrReport['lgus'])->sum(fn (array $arrLgu) => count($arrLgu['rows'])))->toBe(3);
});

test('only the PTO can download the DTA-2P, and each download is logged', function () {
    [$objMatiReport, $objBagangaReport] = dtaProvinceMonth();
    $objPto = dtaProvincePto();
    $objLgu = dtaProvinceLgu('City of Mati', 'MATI');
    $objEstablishment = User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objLgu->mun_id, 'lst_id' => Listing::query()->value('lst_id')]);
    $strUrl = route('pto.monthlyReports.dtaProvincial', ['period' => '2026-09']);

    test()->actingAs($objLgu)->get($strUrl)->assertForbidden();
    test()->actingAs($objEstablishment)->get($strUrl)->assertForbidden();
    Auth::logout();
    test()->get($strUrl)->assertRedirect(route('login'));
    expect(OperationLog::query()->where('opl_action', 'export_report')->count())->toBe(0);

    test()->actingAs($objPto)->get($strUrl)->assertOk()->assertDownload('DTA-2P_Davao-Oriental_2026-09.xlsx');

    $objLog = OperationLog::query()->where('opl_action', 'export_report')->sole();
    expect($objLog->usr_id)->toBe($objPto->usr_id)
        ->and($objLog->opl_entity_type)->toBe('provincial_report')
        ->and($objLog->opl_new_values['action'])->toBe('export_dta2p')
        ->and($objLog->opl_new_values['municipal_report_ids'])->toEqualCanonicalizing([$objMatiReport->mrp_id, $objBagangaReport->mrp_id]);
});

test('the Provincial Reports month view offers the DTA-2P download for a month with a verified LGU report', function () {
    dtaProvinceMonth();

    test()->actingAs(dtaProvincePto())->get(route('pto.monthlyReports.index', ['year' => 2026, 'tab' => 'records']))
        ->assertOk()
        ->assertSee('Download Provincial Tourist Arrival Report (Excel)')
        ->assertSee(route('pto.monthlyReports.dtaProvincial', ['period' => '2026-09']), false)
        ->assertDontSee(route('pto.monthlyReports.dtaProvincial', ['period' => '2026-07']), false);
});
