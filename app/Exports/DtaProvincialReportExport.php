<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the DOT Form DTA-2P (Tourism Attraction Visitor Record,
 * province level) workbook of one month, from
 * App\Support\DtaProvincialReportBuilder, and streams it as an .xlsx
 * download. The form is drawn in code (App\Exports\Concerns\DrawsDtaForm)
 * on the official form's Folio (8.5 × 13 in) landscape page, fitted one
 * page wide; no template file is read.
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
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laid out like the official form: the form code "VAR-2P" in R1, header
 * values in G7–G8, the column header on rows 10–13, then one block per
 * LGU from row 14 (its name in the block's first row, one attraction per
 * row, a blank row between LGUs), the TOTAL row, and the form note. Every
 * figure is a value, never a formula: the Grand Total is the reported
 * total, never Male + Female, and the TOTAL row includes Other Province.
 * Only PTO-approved reports reach this form, so it is always official.
 */
final class DtaProvincialReportExport
{
    use DrawsDtaForm;
    use WritesDtaFormNotes;

    /** The report's name in iTOUR (the form code stays off the main labels). */
    public const REPORT_NAME = 'Provincial Tourist Arrival Report';

    /** First data row. */
    public const FIRST_ROW = 14;

    /** The official form's page: Folio (8.5 × 13 in) landscape. */
    public const PAPER_SIZE = PageSetup::PAPERSIZE_FOLIO;

    public const ORIENTATION = PageSetup::ORIENTATION_LANDSCAPE;

    /** Columns of each figure, in DtaMunicipalReportBuilder::figureKeys() order, then the Grand Total. */
    public const FIGURE_CELLS = [
        'this_mun_male' => 'D', 'this_mun_female' => 'E', 'this_mun_total' => 'F',
        'other_mun_male' => 'G', 'other_mun_female' => 'H', 'other_mun_total' => 'I',
        'other_prov_male' => 'J', 'other_prov_female' => 'K', 'other_prov_total' => 'L',
        'foreign_male' => 'M', 'foreign_female' => 'N', 'foreign_total' => 'O',
        'male' => 'P', 'female' => 'Q', 'total' => 'R',
    ];

    /** The form code printed in the top-right corner. */
    private const FORM_CODE_CELL = ['R1', 'VAR-2P'];

    /** The last column of the form (Grand Total). */
    private const LAST_COLUMN = 'R';

    /** Header fields: row, label, and the report key of the value (written from column G). */
    private const HEADER_FIELDS = [
        7 => ['Month/Year', 'period'],
        8 => ['Name of Province', 'province'],
    ];

    private const HEADER_VALUE_COLUMN = 'G';

    /** The four column-header rows, repeated on every printed page. */
    private const HEADER_ROWS = [10, 13];

    /** Column widths: LGU, attraction name, Attraction Code; then the 15 figure columns. */
    private const COLUMN_WIDTHS = ['A' => 18, 'B' => 30, 'C' => 10];

    private const FIGURE_COLUMN_WIDTH = 7.5;

    /** Automatic row height: the name columns wrap, so a long name gets a taller row instead of being cut off. */
    private const AUTO_ROW_HEIGHT = -1;

    /**
     * Builds the workbook, records the export in the operation log, and
     * streams it. The caller (PTO only) has checked that the month has
     * verified municipal reports.
     *
     * @param  array<string, mixed>  $arrReport  DtaProvincialReportBuilder::build()
     */
    public static function download(array $arrReport, User $objUser): StreamedResponse
    {
        try {
            $objSpreadsheet = self::spreadsheet($arrReport);
        } catch (\Throwable $objException) {
            Log::error('Failed to generate the DTA-2P workbook.', ['exception' => $objException, 'period' => $arrReport['period']->toDateString()]);

            abort(500, 'The DTA-2P workbook could not be generated. Please try again.');
        }

        OperationLogger::exported($objUser, 'provincial_report', null, [
            'action' => 'export_dta2p',
            'period' => $arrReport['period']->toDateString(),
            'municipal_report_ids' => $arrReport['municipal_report_ids'],
        ]);

        $objWriter = IOFactory::createWriter($objSpreadsheet, 'Xlsx');
        $strFileName = self::_fileName("DTA-2P_Davao-Oriental_{$arrReport['period']->format('Y-m')}", true);

        return response()->streamDownload(
            fn () => $objWriter->save('php://output'),
            $strFileName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    } // end download

    /**
     * The same form as an on-screen / PDF document
     * (resources/views/pdf/dta-form.blade.php): the LGU blocks, a blank
     * line between them. Only PTO-approved reports reach this form, so it
     * is always official.
     *
     * @param  array<string, mixed>  $arrReport  DtaProvincialReportBuilder::build()
     * @return array<string, mixed>
     */
    public static function document(array $arrReport): array
    {
        $arrLines = array_map(
            fn (array $arrLine) => $arrLine['row'] === null
                ? [...self::_emptyLine(3), 'kind' => 'spacer']
                : ['kind' => $arrLine['kind'], 'lead' => [$arrLine['lgu'], $arrLine['row']['attraction'], null], 'figures' => self::_figureLine($arrLine['row']['figures'], $arrLine['row']['total'])],
            self::_lines($arrReport['lgus'])
        );

        return [
            ...self::_documentBase('DTA-2P', self::REPORT_NAME, true, 'Verified by PTO', self::PAPER_SIZE, self::ORIENTATION),
            'corner_code' => self::FORM_CODE_CELL[1],
            'document_title' => self::REPORT_NAME." — {$arrReport['province']} — {$arrReport['period']->format('F Y')}",
            'header_fields' => self::_headerFieldValues($arrReport),
            'lead_headers' => [['label' => 'City/Municipality and Attraction/Spot', 'colspan' => 2], ['label' => 'Attraction Code', 'colspan' => 1]],
            'lead_count' => 3,
            'lead_widths' => [11, 19, 6],
            'lines' => $arrLines === [] ? [self::_emptyLine(3)] : $arrLines,
            'totals' => self::_figureLine($arrReport['totals'], $arrReport['grand_total']),
            'notes' => self::notes($arrReport),
        ];
    } // end document

    /**
     * Draws the form and writes the report into it.
     *
     * @param  array<string, mixed>  $arrReport  DtaProvincialReportBuilder::build()
     */
    public static function spreadsheet(array $arrReport): Spreadsheet
    {
        [$objSpreadsheet, $objSheet] = self::_newFormWorkbook('DTA-2P', "Form DTA-2P — {$arrReport['province']} — {$arrReport['period']->format('F Y')}");

        $arrLines = self::_lines($arrReport['lgus']);
        // At least one (empty) data row, so the TOTAL row never sits on the header.
        $intTotalRow = self::FIRST_ROW + max(1, count($arrLines));

        self::_drawForm($objSheet, $intTotalRow);

        $arrFieldValues = self::_headerFieldValues($arrReport);

        foreach (self::HEADER_FIELDS as $intRow => [$strLabel]) {
            self::_writeHeaderField($objSheet, $intRow, $strLabel, self::HEADER_VALUE_COLUMN, self::LAST_COLUMN, $arrFieldValues[$strLabel]);
        } // end foreach header field

        self::_writeLines($objSheet, $arrLines);
        self::_writeTotals($objSheet, $arrReport, $intTotalRow);
        self::_writeNotes($objSheet, $arrReport, $intTotalRow + 2);

        self::_setPage($objSheet, self::PAPER_SIZE, self::ORIENTATION, 0);
        $objSheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(self::HEADER_ROWS[0], self::HEADER_ROWS[1]);

        return $objSpreadsheet;
    } // end spreadsheet

    /**
     * The empty form: form code, title, column widths, the column header
     * (rows 10–13), the data rows, the TOTAL row, and the form note.
     */
    private static function _drawForm(Worksheet $objSheet, int $intTotalRow): void
    {
        $strFirstFigureColumn = self::FIGURE_CELLS['this_mun_male'];
        $intTopRow = self::HEADER_ROWS[0];

        [$strCodeCell, $strCode] = self::FORM_CODE_CELL;
        $objSheet->setCellValue($strCodeCell, $strCode);
        $objSheet->getStyle($strCodeCell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $objSheet->getStyle($strCodeCell)->getFont()->setBold(true);

        self::_writeFormTitle($objSheet, 'DTA-2P', self::LAST_COLUMN);

        foreach (self::COLUMN_WIDTHS as $strColumn => $fltWidth) {
            $objSheet->getColumnDimension($strColumn)->setWidth($fltWidth);
        } // end foreach fixed column

        foreach (self::FIGURE_CELLS as $strColumn) {
            $objSheet->getColumnDimension($strColumn)->setWidth(self::FIGURE_COLUMN_WIDTH);
        } // end foreach figure column

        // The name columns' top header: its official wording is not on record, so it stays blank.
        self::_writeHeaderCell($objSheet, "A{$intTopRow}:C{$intTopRow}", null);
        self::_writeHeaderCell($objSheet, 'A'.($intTopRow + 1).':B'.($intTopRow + 3), 'City/Municipality and Attraction/Spot');
        self::_writeHeaderCell($objSheet, 'C'.($intTopRow + 1), null);
        self::_writeHeaderCell($objSheet, 'C'.($intTopRow + 2).':C'.($intTopRow + 3), 'Attraction Code');
        self::_writeFigureHeader($objSheet, $intTopRow, $strFirstFigureColumn);

        self::_styleDataRows($objSheet, self::FIRST_ROW, $intTotalRow - 1, $strFirstFigureColumn, self::LAST_COLUMN);
        $objSheet->getStyle('A'.self::FIRST_ROW.':B'.($intTotalRow - 1))->getAlignment()->setWrapText(true);

        $intRow = self::FIRST_ROW;

        while ($intRow < $intTotalRow) {
            $objSheet->getRowDimension($intRow)->setRowHeight(self::AUTO_ROW_HEIGHT);
            $intRow++;
        } // end while data row

        self::_styleTotalRow($objSheet, $intTotalRow, 'C', $strFirstFigureColumn, self::LAST_COLUMN);
        self::_writeFormNote($objSheet, $intTotalRow + 1, self::LAST_COLUMN);
    } // end _drawForm

    /**
     * The data area, line by line: each LGU's attractions, the LGU name on
     * its first line, and a blank line between LGUs.
     *
     * @param  array<int, array{municipality: string, rows: array<int, array<string, mixed>>}>  $arrLgus
     * @return array<int, array{kind: string, lgu: ?string, row: ?array<string, mixed>}>
     */
    private static function _lines(array $arrLgus): array
    {
        $arrLines = [];

        foreach ($arrLgus as $intIndex => $arrLgu) {
            if ($intIndex > 0) {
                $arrLines[] = ['kind' => 'spacer', 'lgu' => null, 'row' => null];
            }

            foreach ($arrLgu['rows'] as $intRow => $arrRow) {
                $blnIsFirst = $intRow === 0;
                $arrLines[] = ['kind' => $blnIsFirst ? 'first' : 'attraction', 'lgu' => $blnIsFirst ? $arrLgu['municipality'] : null, 'row' => $arrRow];
            } // end foreach attraction
        } // end foreach lgu

        return $arrLines;
    } // end _lines

    /**
     * Writes the lines; an LGU's first line shows its name in bold under a
     * heavier line, so each block stands apart.
     *
     * @param  array<int, array{kind: string, lgu: ?string, row: ?array<string, mixed>}>  $arrLines
     */
    private static function _writeLines(Worksheet $objSheet, array $arrLines): void
    {
        foreach ($arrLines as $intIndex => $arrLine) {
            $intRow = self::FIRST_ROW + $intIndex;
            $arrRow = $arrLine['row'];

            if ($arrLine['kind'] === 'first') {
                $objSheet->getStyle("A{$intRow}")->getFont()->setBold(true);
                $objSheet->getStyle("A{$intRow}:".self::LAST_COLUMN.$intRow)->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
            }

            $objSheet->setCellValue("A{$intRow}", $arrLine['lgu']);
            $objSheet->setCellValue("B{$intRow}", $arrRow['attraction'] ?? null);

            if ($arrRow === null) {
                continue;
            }

            foreach (self::FIGURE_CELLS as $strKey => $strColumn) {
                $mixValue = $strKey === 'total' ? $arrRow['total'] : $arrRow['figures'][$strKey];
                $objSheet->setCellValue("{$strColumn}{$intRow}", $mixValue);
            } // end foreach figure
        } // end foreach line
    } // end _writeLines

    /**
     * The province-wide TOTAL row, every column included.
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
        $intLguCount = count($arrReport['lgus']);
        $strReferences = collect($arrReport['lgus'])->map(fn (array $arrLgu) => "{$arrLgu['reference']} ({$arrLgu['municipality']})")->implode(', ');
        $arrNotes = [
            "Generated by iTOUR from the PTO-verified municipal reports of {$intLguCount} ".($intLguCount === 1 ? 'LGU' : 'LGUs').' (latest revision, as verified): '.$strReferences.'. Each attraction is an LGU-verified monthly report of a QR-enabled establishment.',
        ];

        if ($arrReport['unreported_lgus'] !== []) {
            $arrNotes[] = 'No PTO-verified report for this month (not listed, not counted as zero): '.implode(', ', $arrReport['unreported_lgus']).'.';
        }

        $arrNotes[] = self::_blankAndZeroNote();
        $arrNotes[] = 'Attraction Code: not assigned in iTOUR.';

        $arrNoResidence = collect($arrReport['lgus'])->reject(fn (array $arrLgu) => $arrLgu['has_residence_data'])->pluck('municipality')->all();

        if ($arrNoResidence !== []) {
            $arrNotes[] = 'Verified before place-of-residence figures were recorded in iTOUR, so their residence columns are not available: '.implode(', ', $arrNoResidence).'.';
        }

        if ($arrReport['incomplete_attractions'] !== []) {
            $arrNotes[] = 'INCOMPLETE BREAKDOWN: sex not specified for '.number_format($arrReport['sex_unspecified']).' and place of residence not specified for '.number_format($arrReport['residence_unspecified'])
                .' of '.number_format($arrReport['grand_total']).' visitors ('.implode(', ', $arrReport['incomplete_attractions']).').';
        }

        if ($arrReport['approved_total'] !== $arrReport['grand_total']) {
            $arrNotes[] = 'The verified municipal report totals on record add up to '.number_format($arrReport['approved_total'])
                .'; the rows above list the '.number_format($arrReport['grand_total']).' visitors of QR-enabled establishments.';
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
