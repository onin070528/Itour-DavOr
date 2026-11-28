<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the DOT Form DTA-2M (Tourism Attraction Visitor Record,
 * city/municipality level) workbook of one municipality's month, from
 * App\Support\DtaMunicipalReportBuilder, and streams it as an .xlsx
 * download. The form is drawn in code (App\Exports\Concerns\DrawsDtaForm);
 * no template file is read.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exports;

use App\Exports\Concerns\DrawsDtaForm;
use App\Exports\Concerns\WritesDtaFormNotes;
use App\Models\User;
use App\Support\OperationLogger;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The official form's cell positions are kept (header values in F7–F8,
 * the first attraction on row 14, at least six attraction rows, the
 * TOTAL row under them, the form note under it). Every figure is a value,
 * never a formula: the Grand Total is the reported total, never Male +
 * Female, and the TOTAL row includes Other Province. The Attraction Code
 * column is left blank (not assigned in iTOUR). A municipal report that
 * is not PTO-approved (latest revision) is marked as a working copy.
 */
final class DtaMunicipalReportExport
{
    use DrawsDtaForm;
    use WritesDtaFormNotes;

    /** The report's name in iTOUR (the form code stays off the main labels). */
    public const REPORT_NAME = 'Municipal Tourist Arrival Report';

    /** First attraction row and the official form's number of attraction rows (14–19). */
    public const FIRST_ROW = 14;

    public const MINIMUM_ROW_COUNT = 6;

    /** TOTAL row when there are six attractions or fewer. */
    public const TOTAL_ROW = 20;

    /**
     * The official DTA-2M page is not on record; until it is confirmed,
     * the form uses DTA-1's documented A4 portrait page, fitted one page
     * wide.
     */
    public const PAPER_SIZE = PageSetup::PAPERSIZE_A4;

    public const ORIENTATION = PageSetup::ORIENTATION_PORTRAIT;

    /** Columns of each figure, in DtaMunicipalReportBuilder::figureKeys() order, then the Grand Total. */
    public const FIGURE_CELLS = [
        'this_mun_male' => 'C', 'this_mun_female' => 'D', 'this_mun_total' => 'E',
        'other_mun_male' => 'F', 'other_mun_female' => 'G', 'other_mun_total' => 'H',
        'other_prov_male' => 'I', 'other_prov_female' => 'J', 'other_prov_total' => 'K',
        'foreign_male' => 'L', 'foreign_female' => 'M', 'foreign_total' => 'N',
        'male' => 'O', 'female' => 'P', 'total' => 'Q',
    ];

    /** The last column of the form (Grand Total). */
    private const LAST_COLUMN = 'Q';

    /** Header fields: row, label, and the report key of the value (written from column F). */
    private const HEADER_FIELDS = [
        7 => ['Month/Year', 'period'],
        8 => ['City/Municipality', 'municipality'],
    ];

    private const HEADER_VALUE_COLUMN = 'F';

    /** The four column-header rows, repeated on every printed page. */
    private const HEADER_ROWS = [10, 13];

    /** Column widths: attraction name, Attraction Code; then the 15 figure columns. */
    private const COLUMN_WIDTHS = ['A' => 30, 'B' => 10];

    private const FIGURE_COLUMN_WIDTH = 7.5;

    /** Automatic row height: a long attraction name wraps instead of being cut off. */
    private const AUTO_ROW_HEIGHT = -1;

    /**
     * Builds the workbook, records the export in the operation log, and
     * streams it. The caller has already authorized $objUser for the
     * municipality and checked that the report has rows.
     *
     * @param  array<string, mixed>  $arrReport  DtaMunicipalReportBuilder::build()
     */
    public static function download(array $arrReport, User $objUser, ?int $intMunicipalityId): StreamedResponse
    {
        try {
            $objSpreadsheet = self::spreadsheet($arrReport);
        } catch (\Throwable $objException) {
            Log::error('Failed to generate the DTA-2M workbook.', ['exception' => $objException, 'mun_id' => $intMunicipalityId]);

            abort(500, 'The DTA-2M workbook could not be generated. Please try again.');
        }

        OperationLogger::exported($objUser, 'municipal_report', $intMunicipalityId, [
            'action' => 'export_dta2m',
            'reference' => $arrReport['reference'],
            'period' => $arrReport['period']->toDateString(),
            'working_copy' => ! $arrReport['is_official'],
        ]);

        $objWriter = IOFactory::createWriter($objSpreadsheet, 'Xlsx');
        $strMunicipality = preg_replace('/[^A-Za-z0-9]+/', '-', $arrReport['municipality']);
        $strFileName = self::_fileName("DTA-2M_{$strMunicipality}_{$arrReport['period']->format('Y-m')}", $arrReport['is_official']);

        return response()->streamDownload(
            fn () => $objWriter->save('php://output'),
            $strFileName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    } // end download

    /**
     * The same form as an on-screen / PDF document
     * (resources/views/pdf/dta-form.blade.php): one line per attraction,
     * at least as many lines as the official form has.
     *
     * @param  array<string, mixed>  $arrReport  DtaMunicipalReportBuilder::build()
     * @return array<string, mixed>
     */
    public static function document(array $arrReport): array
    {
        $arrLines = array_map(
            fn (array $arrRow) => ['kind' => 'row', 'lead' => [$arrRow['attraction'], null], 'figures' => self::_figureLine($arrRow['figures'], $arrRow['total'])],
            $arrReport['rows']
        );

        while (count($arrLines) < self::MINIMUM_ROW_COUNT) {
            $arrLines[] = self::_emptyLine(2);
        } // end while short of the form's rows

        return [
            ...self::_documentBase('DTA-2M', self::REPORT_NAME, $arrReport['is_official'], $arrReport['status_label'], self::PAPER_SIZE, self::ORIENTATION),
            'document_title' => self::REPORT_NAME." — {$arrReport['municipality']} — {$arrReport['period']->format('F Y')}",
            'header_fields' => self::_headerFieldValues($arrReport),
            'lead_headers' => [['label' => 'Attraction/Spot', 'colspan' => 1], ['label' => 'Attraction Code', 'colspan' => 1]],
            'lead_count' => 2,
            'lead_widths' => [19, 6],
            'lines' => $arrLines,
            'totals' => self::_figureLine($arrReport['totals'], $arrReport['grand_total']),
            'notes' => self::notes($arrReport),
        ];
    } // end document

    /**
     * Draws the form and writes the report into it.
     *
     * @param  array<string, mixed>  $arrReport  DtaMunicipalReportBuilder::build()
     */
    public static function spreadsheet(array $arrReport): Spreadsheet
    {
        [$objSpreadsheet, $objSheet] = self::_newFormWorkbook('DTA-2M', "Form DTA-2M — {$arrReport['municipality']} — {$arrReport['period']->format('F Y')}");

        $intRowCount = max(self::MINIMUM_ROW_COUNT, count($arrReport['rows']));
        $intTotalRow = self::FIRST_ROW + $intRowCount;

        self::_drawForm($objSheet, $intTotalRow);

        $arrFieldValues = self::_headerFieldValues($arrReport);

        foreach (self::HEADER_FIELDS as $intRow => [$strLabel]) {
            self::_writeHeaderField($objSheet, $intRow, $strLabel, self::HEADER_VALUE_COLUMN, self::LAST_COLUMN, $arrFieldValues[$strLabel]);
        } // end foreach header field

        self::_writeRows($objSheet, $arrReport['rows']);
        self::_writeTotals($objSheet, $arrReport, $intTotalRow);
        self::_writeNotes($objSheet, $arrReport, $intTotalRow + 2);

        if (! $arrReport['is_official']) {
            self::_markWorkingCopy($objSpreadsheet, $objSheet, self::LAST_COLUMN, $arrReport['status_label']);
        }

        self::_setPage($objSheet, self::PAPER_SIZE, self::ORIENTATION, 0);
        $objSheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(self::HEADER_ROWS[0], self::HEADER_ROWS[1]);

        return $objSpreadsheet;
    } // end spreadsheet

    /**
     * The empty form: title, column widths, the column header (rows
     * 10–13), the attraction rows, the TOTAL row, and the form note.
     */
    private static function _drawForm(Worksheet $objSheet, int $intTotalRow): void
    {
        $strFirstFigureColumn = self::FIGURE_CELLS['this_mun_male'];
        $intTopRow = self::HEADER_ROWS[0];

        self::_writeFormTitle($objSheet, 'DTA-2M', self::LAST_COLUMN);

        foreach (self::COLUMN_WIDTHS as $strColumn => $fltWidth) {
            $objSheet->getColumnDimension($strColumn)->setWidth($fltWidth);
        } // end foreach fixed column

        foreach (self::FIGURE_CELLS as $strColumn) {
            $objSheet->getColumnDimension($strColumn)->setWidth(self::FIGURE_COLUMN_WIDTH);
        } // end foreach figure column

        // The name columns' top header: its official wording is not on record, so it stays blank.
        self::_writeHeaderCell($objSheet, "A{$intTopRow}:B{$intTopRow}", null);
        self::_writeHeaderCell($objSheet, 'A'.($intTopRow + 1).':A'.($intTopRow + 3), 'Attraction/Spot');
        self::_writeHeaderCell($objSheet, 'B'.($intTopRow + 1), null);
        self::_writeHeaderCell($objSheet, 'B'.($intTopRow + 2).':B'.($intTopRow + 3), 'Attraction Code');
        self::_writeFigureHeader($objSheet, $intTopRow, $strFirstFigureColumn);

        self::_styleDataRows($objSheet, self::FIRST_ROW, $intTotalRow - 1, $strFirstFigureColumn, self::LAST_COLUMN);
        $objSheet->getStyle('A'.self::FIRST_ROW.':A'.($intTotalRow - 1))->getAlignment()->setWrapText(true);

        $intRow = self::FIRST_ROW;

        while ($intRow < $intTotalRow) {
            $objSheet->getRowDimension($intRow)->setRowHeight(self::AUTO_ROW_HEIGHT);
            $intRow++;
        } // end while attraction row

        self::_styleTotalRow($objSheet, $intTotalRow, 'B', $strFirstFigureColumn, self::LAST_COLUMN);
        $objSheet->getStyle("A{$intTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        self::_writeFormNote($objSheet, $intTotalRow + 1, self::LAST_COLUMN);
    } // end _drawForm

    /**
     * One row per attraction (establishment), from row 14; rows the
     * municipality doesn't fill stay empty.
     *
     * @param  array<int, array{attraction: string, figures: array<string, ?int>, total: int}>  $arrRows
     */
    private static function _writeRows(Worksheet $objSheet, array $arrRows): void
    {
        foreach ($arrRows as $intIndex => $arrRow) {
            $intRow = self::FIRST_ROW + $intIndex;

            $objSheet->setCellValue("A{$intRow}", $arrRow['attraction']);

            foreach (self::FIGURE_CELLS as $strKey => $strColumn) {
                $mixValue = $strKey === 'total' ? $arrRow['total'] : $arrRow['figures'][$strKey];
                $objSheet->setCellValue("{$strColumn}{$intRow}", $mixValue);
            } // end foreach figure
        } // end foreach attraction
    } // end _writeRows

    /**
     * The TOTAL row, every column included (Other Province too). A
     * breakdown no report recorded stays blank.
     *
     * @param  array<string, mixed>  $arrReport
     */
    private static function _writeTotals(Worksheet $objSheet, array $arrReport, int $intTotalRow): void
    {
        foreach (self::FIGURE_CELLS as $strKey => $strColumn) {
            $mixValue = $strKey === 'total' ? $arrReport['grand_total'] : $arrReport['totals'][$strKey];
            $objSheet->setCellValue($strColumn.$intTotalRow, $mixValue);
        } // end foreach figure
    } // end _writeTotals

    /**
     * iTOUR's notes under the form.
     *
     * @param  array<string, mixed>  $arrReport
     * @return array<int, string>
     */
    public static function notes(array $arrReport): array
    {
        $arrNotes = [
            'Generated by iTOUR from LGU-verified monthly reports of QR-enabled establishments only: '.$arrReport['submission_summary'].'. Establishments without a verified report are not listed and are not counted as zero.',
            self::_blankAndZeroNote(),
            "Municipal report {$arrReport['reference']} — status: {$arrReport['status_label']}. Attraction Code: not assigned in iTOUR.",
        ];

        if (! $arrReport['has_residence_data']) {
            $arrNotes[] = 'This verified report was saved before place-of-residence figures were recorded in iTOUR, so its residence columns are not available.';
        }

        if ($arrReport['incomplete_attractions'] !== []) {
            $arrNotes[] = 'INCOMPLETE BREAKDOWN: sex not specified for '.number_format($arrReport['sex_unspecified']).' and place of residence not specified for '.number_format($arrReport['residence_unspecified'])
                .' of '.number_format($arrReport['grand_total']).' visitors ('.implode(', ', $arrReport['incomplete_attractions']).').';
        }

        return $arrNotes;
    } // end notes

    /**
     * Writes notes() under the form.
     *
     * @param  array<string, mixed>  $arrReport
     */
    private static function _writeNotes(Worksheet $objSheet, array $arrReport, int $intFirstRow): void
    {
        self::_writeNoteRows($objSheet, $intFirstRow, self::LAST_COLUMN, self::notes($arrReport));
    } // end _writeNotes
}
