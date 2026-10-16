<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the DOT Form DTA-1 (Tourism Attraction Visitor Record)
 * workbook of one establishment's month, from
 * App\Support\DtaOneReportBuilder, and streams it as an .xlsx download.
 * The form is drawn in code (App\Exports\Concerns\DrawsDtaForm) on the
 * official form's A4 portrait page; no template file is read.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exports;

use App\Exports\Concerns\DrawsDtaForm;
use App\Exports\Concerns\WritesDtaFormNotes;
use App\Models\MonthlyArrivalReport;
use App\Models\User;
use App\Support\DtaOneReportBuilder;
use App\Support\OperationLogger;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The official form's cell positions are kept (header values in G7–G10,
 * Day 1 on row 16, TOTAL on row 47, the form note on row 48). Every
 * figure is a value, never a formula: the Grand Total is the reported
 * total, never Male + Female; the TOTAL row includes Other Province; and
 * there is a row for Day 31. A report the LGU has not verified yet is
 * marked as a working copy.
 */
final class DtaOneReportExport
{
    use DrawsDtaForm;
    use WritesDtaFormNotes;

    /** The report's name in iTOUR (the form code stays off the main labels). */
    public const REPORT_NAME = 'Monthly Tourist Arrival Report';

    /** Row of Day 1; Day N is on FIRST_DAY_ROW + N - 1 (Day 31 = row 46). */
    public const FIRST_DAY_ROW = 16;

    /** TOTAL row. */
    public const TOTAL_ROW = 47;

    /** First row below the form note, for iTOUR's data notes. */
    public const FIRST_NOTE_ROW = 49;

    /** The official form's page: A4 portrait. */
    public const PAPER_SIZE = PageSetup::PAPERSIZE_A4;

    public const ORIENTATION = PageSetup::ORIENTATION_PORTRAIT;

    /** The last column of the form (Grand Total). */
    private const LAST_COLUMN = 'R';

    /** First row of the four-row column header (Day 1 follows on row 16). */
    private const HEADER_ROW = 12;

    /** Columns of each figure, in DtaOneReportBuilder::figureColumns() order, then the Grand Total. */
    public const FIGURE_CELLS = [
        'this_mun_male' => 'D', 'this_mun_female' => 'E', 'this_mun_total' => 'F',
        'other_mun_male' => 'G', 'other_mun_female' => 'H', 'other_mun_total' => 'I',
        'other_prov_male' => 'J', 'other_prov_female' => 'K', 'other_prov_total' => 'L',
        'foreign_male' => 'M', 'foreign_female' => 'N', 'foreign_total' => 'O',
        'male' => 'P', 'female' => 'Q', 'total' => 'R',
    ];

    /** Header fields: row, label, and the report key of the value (written from column G). */
    private const HEADER_FIELDS = [
        7 => ['Month/Year', 'period'],
        8 => ['City/Municipality', 'municipality'],
        9 => ['Attraction/Spot', 'attraction'],
        10 => ['Type of Tourism Attraction', 'attraction_type'],
    ];

    /** Column of the header field values. */
    private const HEADER_VALUE_COLUMN = 'G';

    /** Column widths: day number, weekday, spacer; then the 15 figure columns. */
    private const COLUMN_WIDTHS = ['A' => 6, 'B' => 7, 'C' => 2];

    private const FIGURE_COLUMN_WIDTH = 7.5;

    /**
     * Builds the workbook for $objReport, records the export in the
     * operation log, and streams it. The caller has already authorized
     * $objUser to view the report and checked
     * DtaOneReportBuilder::isAvailableFor().
     */
    public static function download(MonthlyArrivalReport $objReport, User $objUser): StreamedResponse
    {
        try {
            $arrReport = DtaOneReportBuilder::build($objReport);
            $objSpreadsheet = self::spreadsheet($arrReport);
        } catch (\Throwable $objException) {
            Log::error('Failed to generate the DTA-1 workbook.', ['exception' => $objException, 'report_id' => $objReport->mar_id]);

            abort(500, 'The DTA-1 workbook could not be generated. Please try again.');
        }

        OperationLogger::exported($objUser, 'monthly_arrival_report', $objReport->mun_id, [
            'action' => 'export_dta1',
            'report_id' => $objReport->mar_id,
            'listing_id' => $objReport->lst_id,
            'period' => $arrReport['period']->toDateString(),
            'working_copy' => ! $arrReport['is_official'],
        ]);

        $objWriter = IOFactory::createWriter($objSpreadsheet, 'Xlsx');
        $strFileName = self::_fileName("{$arrReport['reference']}_DTA-1_{$arrReport['period']->format('Y-m')}", $arrReport['is_official']);

        return response()->streamDownload(
            fn () => $objWriter->save('php://output'),
            $strFileName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    } // end download

    /**
     * The same form as an on-screen / PDF document
     * (resources/views/pdf/dta-form.blade.php): one line per day (Day 31
     * included; days past the month's end are empty).
     *
     * @param  array<string, mixed>  $arrReport  DtaOneReportBuilder::build()
     * @return array<string, mixed>
     */
    public static function document(array $arrReport): array
    {
        $arrLines = [];
        $intDay = 1;

        while ($intDay <= 31) {
            $arrDay = $arrReport['days'][$intDay] ?? null;
            $arrLines[] = $arrDay === null
                ? self::_emptyLine(2)
                : ['kind' => 'row', 'lead' => [$intDay, $arrDay['weekday']], 'figures' => self::_figureLine($arrDay['figures'], $arrDay['total'])];
            $intDay++;
        } // end while day

        return [
            ...self::_documentBase('DTA-1', self::REPORT_NAME, $arrReport['is_official'], $arrReport['status_label'], self::PAPER_SIZE, self::ORIENTATION),
            'document_title' => self::REPORT_NAME." — {$arrReport['attraction']} — {$arrReport['period']->format('F Y')}",
            'header_fields' => self::_headerFieldValues($arrReport),
            // The day columns' header: its official wording is not on record, so it stays blank.
            'lead_headers' => [['label' => null, 'colspan' => 2]],
            'lead_count' => 2,
            'lead_widths' => [5, 6],
            'lines' => $arrLines,
            'totals' => self::_figureLine($arrReport['totals'], $arrReport['grand_total']),
            'notes' => self::notes($arrReport),
        ];
    } // end document

    /**
     * Draws the form and writes the report into it.
     *
     * @param  array<string, mixed>  $arrReport  DtaOneReportBuilder::build()
     */
    public static function spreadsheet(array $arrReport): Spreadsheet
    {
        [$objSpreadsheet, $objSheet] = self::_newFormWorkbook('DTA-1', "Form DTA-1 — {$arrReport['attraction']} — {$arrReport['period']->format('F Y')}");

        self::_drawForm($objSheet);

        $arrFieldValues = self::_headerFieldValues($arrReport);

        foreach (self::HEADER_FIELDS as $intRow => [$strLabel]) {
            self::_writeHeaderField($objSheet, $intRow, $strLabel, self::HEADER_VALUE_COLUMN, self::LAST_COLUMN, $arrFieldValues[$strLabel]);
        } // end foreach header field

        self::_writeDays($objSheet, $arrReport['days']);
        self::_writeTotals($objSheet, $arrReport);
        self::_writeNotes($objSheet, $arrReport);

        if (! $arrReport['is_official']) {
            self::_markWorkingCopy($objSpreadsheet, $objSheet, self::LAST_COLUMN, $arrReport['status_label']);
        }

        self::_setPage($objSheet, self::PAPER_SIZE, self::ORIENTATION, 1);

        return $objSpreadsheet;
    } // end spreadsheet

    /**
     * The empty form: title, column widths, the column header (rows
     * 12–15), the 31 day rows, the TOTAL row, and the form note.
     */
    private static function _drawForm(Worksheet $objSheet): void
    {
        $strFirstFigureColumn = self::FIGURE_CELLS['this_mun_male'];

        self::_writeFormTitle($objSheet, 'DTA-1', self::LAST_COLUMN);

        foreach (self::COLUMN_WIDTHS as $strColumn => $fltWidth) {
            $objSheet->getColumnDimension($strColumn)->setWidth($fltWidth);
        } // end foreach fixed column

        foreach (self::FIGURE_CELLS as $strColumn) {
            $objSheet->getColumnDimension($strColumn)->setWidth(self::FIGURE_COLUMN_WIDTH);
        } // end foreach figure column

        // The day columns' header: its official wording is not on record, so it stays blank.
        self::_writeHeaderCell($objSheet, 'A'.self::HEADER_ROW.':C'.(self::HEADER_ROW + 3), null);
        self::_writeFigureHeader($objSheet, self::HEADER_ROW, $strFirstFigureColumn);

        self::_styleDataRows($objSheet, self::FIRST_DAY_ROW, self::TOTAL_ROW - 1, $strFirstFigureColumn, self::LAST_COLUMN);
        $objSheet->getStyle('A'.self::FIRST_DAY_ROW.':B'.(self::TOTAL_ROW - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        self::_styleTotalRow($objSheet, self::TOTAL_ROW, 'C', $strFirstFigureColumn, self::LAST_COLUMN);
        self::_writeFormNote($objSheet, self::TOTAL_ROW + 1, self::LAST_COLUMN);
    } // end _drawForm

    /**
     * One row per day of the month (Day 31 included); rows past the
     * month's last day are left empty.
     *
     * @param  array<int, array{weekday: string, figures: array<string, ?int>, total: int}>  $arrDays
     */
    private static function _writeDays(Worksheet $objSheet, array $arrDays): void
    {
        $intDay = 1;

        while ($intDay <= 31) {
            $intRow = self::FIRST_DAY_ROW + $intDay - 1;
            $arrDay = $arrDays[$intDay] ?? null;

            $objSheet->setCellValue("A{$intRow}", $arrDay === null ? null : $intDay);
            $objSheet->setCellValue("B{$intRow}", $arrDay['weekday'] ?? null);

            foreach (self::FIGURE_CELLS as $strKey => $strColumn) {
                $mixValue = null;

                if ($arrDay !== null) {
                    $mixValue = $strKey === 'total' ? $arrDay['total'] : $arrDay['figures'][$strKey];
                }

                $objSheet->setCellValue("{$strColumn}{$intRow}", $mixValue);
            } // end foreach figure

            $intDay++;
        } // end while day
    } // end _writeDays

    /**
     * The TOTAL row, every column included (Other Province too). A
     * breakdown no arrival provided stays blank.
     *
     * @param  array<string, mixed>  $arrReport
     */
    private static function _writeTotals(Worksheet $objSheet, array $arrReport): void
    {
        foreach (self::FIGURE_CELLS as $strKey => $strColumn) {
            $mixValue = $strKey === 'total' ? $arrReport['grand_total'] : $arrReport['totals'][$strKey];
            $objSheet->setCellValue($strColumn.self::TOTAL_ROW, $mixValue);
        } // end foreach figure
    } // end _writeTotals

    /**
     * iTOUR's notes under the form: where the figures came from, how to
     * read blank and zero cells (zero shows as a dash), the
     * report status, and — when the breakdown is incomplete or the report
     * figures were corrected — a clear statement of what is missing.
     *
     * @param  array<string, mixed>  $arrReport
     * @return array<int, string>
     */
    public static function notes(array $arrReport): array
    {
        $arrNotes = [
            "Generated by iTOUR from {$arrReport['record_count']} counted arrival records (Manual Entries and approved QR Check-ins); pending and returned QR Check-ins are not included.",
            self::_blankAndZeroNote(),
            "Monthly report {$arrReport['reference']} — status: {$arrReport['status_label']}. Attraction Code: not assigned in iTOUR.",
        ];

        $blnIsIncomplete = $arrReport['sex_unspecified'] > 0 || $arrReport['residence_unspecified'] > 0;

        if ($blnIsIncomplete) {
            $arrNotes[] = 'INCOMPLETE BREAKDOWN: sex not specified for '.number_format($arrReport['sex_unspecified']).' and place of residence not specified for '.number_format($arrReport['residence_unspecified'])
                .' of '.number_format($arrReport['grand_total']).' visitors (days: '.implode(', ', $arrReport['incomplete_days']).').';
        }

        if ($arrReport['report_total'] !== $arrReport['grand_total']) {
            $arrNotes[] = 'The monthly report total on record is '.number_format($arrReport['report_total'])
                .' (its figures were corrected after the arrivals were recorded); the rows above show the '.number_format($arrReport['grand_total']).' visitors in the arrival records.';
        }

        return $arrNotes;
    } // end notes

    /**
     * Writes notes() under the form.
     *
     * @param  array<string, mixed>  $arrReport
     */
    private static function _writeNotes(Worksheet $objSheet, array $arrReport): void
    {
        self::_writeNoteRows($objSheet, self::FIRST_NOTE_ROW, self::LAST_COLUMN, self::notes($arrReport));
    } // end _writeNotes
}
