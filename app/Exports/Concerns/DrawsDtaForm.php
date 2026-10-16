<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared by the DOT Form DTA workbook exports (DTA-1, DTA-2M,
 * DTA-2P): draws, in code, the parts of the form the three share — the
 * title, the header fields, the place-of-residence column header, the
 * grid, the TOTAL row, the form note — and marks a working copy, so no
 * template file is needed when a report is generated; also the shared
 * parts of the on-screen / PDF document of the same form.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Wording is limited to what is documented for the official forms: the
 * form code and title, "Note: Total number must be reported. Sex and
 * Residence entries are optional.", Place of Residence under
 * "Philippines" (This City/Municipality, Other City/Municipality, Other
 * Province) and Foreign Country Residence, each Male / Female / Total,
 * the Grand Total, and the TOTAL row. Header cells whose official wording
 * is not on record are left blank rather than invented.
 */
trait DrawsDtaForm
{
    /** The title shared by the DTA forms. */
    private static string $strFormTitle = 'Tourism Attraction Visitor Record';

    /** The official form note, under the TOTAL row. */
    private static string $strFormNote = 'Note: Total number must be reported. Sex and Residence entries are optional.';

    /**
     * The documented wording of the figure columns' header: Place of
     * Residence over Philippines (three groups) and Foreign Country
     * Residence, then the Grand Total; each Male / Female / Total.
     *
     * @var array{residence: string, philippines: string, foreign: string, grand_total: string, groups: array<int, string>, parts: array<int, string>}
     */
    private static array $arrFigureLabels = [
        'residence' => 'Place of Residence',
        'philippines' => 'Philippines',
        'foreign' => 'Foreign Country Residence',
        'grand_total' => 'Grand Total',
        'groups' => ['This City/Municipality', 'Other City/Municipality', 'Other Province'],
        'parts' => ['Male', 'Female', 'Total'],
    ];

    /** Row of the working-copy banner (free on every DTA form, between the title and the header fields). */
    private static int $intWorkingCopyRow = 5;

    /** Whole numbers; zero shows as a dash, as on the official forms; blank stays blank. */
    private static string $strFigureFormat = '#,##0;-#,##0;"-"';

    /**
     * A new one-sheet workbook for the form: sheet "Form <code>", iTOUR as
     * author, the form's base font, no screen gridlines.
     *
     * @return array{0: Spreadsheet, 1: Worksheet}
     */
    private static function _newFormWorkbook(string $strFormCode, string $strDocumentTitle): array
    {
        $objSpreadsheet = new Spreadsheet;
        $objSpreadsheet->getProperties()
            ->setCreator('iTOUR')
            ->setLastModifiedBy('iTOUR')
            ->setTitle($strDocumentTitle);
        $objSpreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $objSheet = $objSpreadsheet->getActiveSheet();
        $objSheet->setTitle("Form {$strFormCode}");
        $objSheet->setShowGridlines(false);

        return [$objSpreadsheet, $objSheet];
    } // end _newFormWorkbook

    /**
     * The form code (row 2) and title (row 3), centred across the form.
     */
    private static function _writeFormTitle(Worksheet $objSheet, string $strFormCode, string $strLastColumn): void
    {
        $arrLines = [2 => "Form {$strFormCode}", 3 => self::$strFormTitle];

        foreach ($arrLines as $intRow => $strText) {
            $objSheet->mergeCells("A{$intRow}:{$strLastColumn}{$intRow}");
            $objSheet->setCellValue("A{$intRow}", $strText);
            $objSheet->getStyle("A{$intRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $objSheet->getStyle("A{$intRow}")->getFont()->setBold(true)->setSize(12);
        } // end foreach title line
    } // end _writeFormTitle

    /**
     * One header field: its label right-aligned up to the column before
     * $strValueColumn, its value from $strValueColumn to $strLastColumn on
     * an underline.
     */
    private static function _writeHeaderField(Worksheet $objSheet, int $intRow, string $strLabel, string $strValueColumn, string $strLastColumn, string $strValue): void
    {
        $strLabelEnd = Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($strValueColumn) - 1);

        $objSheet->mergeCells("A{$intRow}:{$strLabelEnd}{$intRow}");
        $objSheet->setCellValue("A{$intRow}", "{$strLabel}:");
        $objSheet->getStyle("A{$intRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $objSheet->getStyle("A{$intRow}")->getFont()->setBold(true);

        $objSheet->mergeCells("{$strValueColumn}{$intRow}:{$strLastColumn}{$intRow}");
        $objSheet->setCellValueExplicit("{$strValueColumn}{$intRow}", $strValue, DataType::TYPE_STRING);
        $objSheet->getStyle("{$strValueColumn}{$intRow}:{$strLastColumn}{$intRow}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
    } // end _writeHeaderField

    /**
     * The header of the 15 figure columns, four rows from $intTopRow,
     * starting at $strFirstColumn: Place of Residence over Philippines
     * (This City/Municipality, Other City/Municipality, Other Province)
     * and Foreign Country Residence, then the Grand Total; each group
     * Male / Female / Total.
     */
    private static function _writeFigureHeader(Worksheet $objSheet, int $intTopRow, string $strFirstColumn): void
    {
        $intFirstIndex = Coordinate::columnIndexFromString($strFirstColumn);
        $fnColumn = fn (int $intOffset) => Coordinate::stringFromColumnIndex($intFirstIndex + $intOffset);
        $intGroupRow = $intTopRow + 2;
        $intPartRow = $intTopRow + 3;

        $arrLabels = self::$arrFigureLabels;

        self::_writeHeaderCell($objSheet, $fnColumn(0).$intTopRow.':'.$fnColumn(11).$intTopRow, $arrLabels['residence']);
        self::_writeHeaderCell($objSheet, $fnColumn(12).$intTopRow.':'.$fnColumn(14).$intGroupRow, $arrLabels['grand_total']);
        self::_writeHeaderCell($objSheet, $fnColumn(0).($intTopRow + 1).':'.$fnColumn(8).($intTopRow + 1), $arrLabels['philippines']);
        self::_writeHeaderCell($objSheet, $fnColumn(9).($intTopRow + 1).':'.$fnColumn(11).$intGroupRow, $arrLabels['foreign']);

        foreach ($arrLabels['groups'] as $intIndex => $strGroup) {
            self::_writeHeaderCell($objSheet, $fnColumn($intIndex * 3).$intGroupRow.':'.$fnColumn($intIndex * 3 + 2).$intGroupRow, $strGroup);
        } // end foreach residence group

        $intOffset = 0;

        while ($intOffset < 15) {
            self::_writeHeaderCell($objSheet, $fnColumn($intOffset).$intPartRow, $arrLabels['parts'][$intOffset % 3]);
            $intOffset++;
        } // end while figure column
    } // end _writeFigureHeader

    /**
     * A bordered, bold, centred header cell (merged when $strRange spans
     * several cells). A null label leaves the cell blank.
     */
    private static function _writeHeaderCell(Worksheet $objSheet, string $strRange, ?string $strLabel): void
    {
        if (str_contains($strRange, ':')) {
            $objSheet->mergeCells($strRange);
        }

        $strFirstCell = explode(':', $strRange)[0];
        $objSheet->setCellValue($strFirstCell, $strLabel);

        $objStyle = $objSheet->getStyle($strRange);
        $objStyle->getFont()->setBold(true)->setSize(9);
        $objStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $objStyle->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    } // end _writeHeaderCell

    /**
     * Data rows $intFirstRow–$intLastRow from column A to $strLastColumn:
     * thin borders, name columns wrapped, figure columns (from
     * $strFirstFigureColumn) centred with zero shown as a dash.
     */
    private static function _styleDataRows(Worksheet $objSheet, int $intFirstRow, int $intLastRow, string $strFirstFigureColumn, string $strLastColumn): void
    {
        if ($intLastRow < $intFirstRow) {
            return;
        }

        $objSheet->getStyle("A{$intFirstRow}:{$strLastColumn}{$intLastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $objSheet->getStyle("A{$intFirstRow}:{$strLastColumn}{$intLastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $objFigures = $objSheet->getStyle("{$strFirstFigureColumn}{$intFirstRow}:{$strLastColumn}{$intLastRow}");
        $objFigures->getNumberFormat()->setFormatCode(self::$strFigureFormat);
        $objFigures->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    } // end _styleDataRows

    /**
     * The TOTAL row: "TOTAL" merged from column A to $strLabelEndColumn,
     * bold, set off by a double line above. The figures are written by
     * the export.
     */
    private static function _styleTotalRow(Worksheet $objSheet, int $intRow, string $strLabelEndColumn, string $strFirstFigureColumn, string $strLastColumn): void
    {
        $objSheet->mergeCells("A{$intRow}:{$strLabelEndColumn}{$intRow}");
        $objSheet->setCellValue("A{$intRow}", 'TOTAL');
        $objSheet->getStyle("A{$intRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        self::_styleDataRows($objSheet, $intRow, $intRow, $strFirstFigureColumn, $strLastColumn);

        $objStyle = $objSheet->getStyle("A{$intRow}:{$strLastColumn}{$intRow}");
        $objStyle->getFont()->setBold(true);
        $objStyle->getBorders()->getTop()->setBorderStyle(Border::BORDER_DOUBLE);
    } // end _styleTotalRow

    /**
     * The official form note, in the row under the TOTAL row.
     */
    private static function _writeFormNote(Worksheet $objSheet, int $intRow, string $strLastColumn): void
    {
        $objSheet->mergeCells("A{$intRow}:{$strLastColumn}{$intRow}");
        $objSheet->setCellValue("A{$intRow}", self::$strFormNote);
        $objSheet->getStyle("A{$intRow}")->getFont()->setItalic(true)->setSize(9);
    } // end _writeFormNote

    /**
     * Marks a report that is not yet approved, so a working copy can never
     * pass for the official form: a red banner across the form, the same
     * words in the printed header of every page and in the document
     * title. An official report is left unmarked.
     */
    private static function _markWorkingCopy(Spreadsheet $objSpreadsheet, Worksheet $objSheet, string $strLastColumn, string $strStatusLabel): void
    {
        $intRow = self::$intWorkingCopyRow;
        $strRange = "A{$intRow}:{$strLastColumn}{$intRow}";

        $objSheet->mergeCells($strRange);
        $objSheet->setCellValue("A{$intRow}", self::_workingCopyText($strStatusLabel));
        $objSheet->getRowDimension($intRow)->setRowHeight(30);

        $objStyle = $objSheet->getStyle($strRange);
        $objStyle->getFont()->setBold(true)->getColor()->setRGB('C00000');
        $objStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $objStyle->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB('C00000');

        $objSheet->getHeaderFooter()->setOddHeader('&C&B&KC00000WORKING COPY — NOT YET APPROVED');

        $objProperties = $objSpreadsheet->getProperties();
        $objProperties->setTitle('WORKING COPY — '.$objProperties->getTitle());
    } // end _markWorkingCopy

    /**
     * The parts of the on-screen / PDF document (resources/views/pdf/
     * dta-form.blade.php) that every DTA form shares. $intPaperSize and
     * $strOrientation are the form's Excel page set-up.
     *
     * @return array<string, mixed>
     */
    private static function _documentBase(string $strFormCode, string $strReportName, bool $blnIsOfficial, string $strStatusLabel, int $intPaperSize, string $strOrientation): array
    {
        return [
            'form_code' => $strFormCode,
            'report_name' => $strReportName,
            'title' => self::$strFormTitle,
            'form_note' => self::$strFormNote,
            'figure_labels' => self::$arrFigureLabels,
            'corner_code' => null,
            'is_official' => $blnIsOfficial,
            'status_label' => $strStatusLabel,
            'working_copy_text' => $blnIsOfficial ? null : self::_workingCopyText($strStatusLabel),
            'paper' => $intPaperSize === PageSetup::PAPERSIZE_FOLIO ? 'folio' : 'a4',
            'orientation' => $strOrientation,
        ];
    } // end _documentBase

    /**
     * The header fields as label => value, in form order (the using class
     * defines HEADER_FIELDS as row => [label, report key]).
     *
     * @param  array<string, mixed>  $arrReport
     * @return array<string, string>
     */
    private static function _headerFieldValues(array $arrReport): array
    {
        $arrValues = [...$arrReport, 'period' => $arrReport['period']->format('F Y')];
        $arrFields = [];

        foreach (self::HEADER_FIELDS as [$strLabel, $strKey]) {
            $arrFields[$strLabel] = (string) $arrValues[$strKey];
        } // end foreach header field

        return $arrFields;
    } // end _headerFieldValues

    /**
     * One line's 15 figures in form column order — the 14 breakdown
     * figures, then the Grand Total (the using class defines FIGURE_CELLS
     * in that order). A figure not recorded stays NULL.
     *
     * @param  array<string, ?int>  $arrFigures
     * @return array<int, ?int>
     */
    private static function _figureLine(array $arrFigures, ?int $intTotal): array
    {
        $arrLine = [];

        foreach (array_keys(self::FIGURE_CELLS) as $strKey) {
            $arrLine[] = $strKey === 'total' ? $intTotal : $arrFigures[$strKey];
        } // end foreach figure

        return $arrLine;
    } // end _figureLine

    /**
     * An empty data line of $intLeadCount name cells.
     *
     * @return array{kind: string, lead: array<int, null>, figures: array<int, null>}
     */
    private static function _emptyLine(int $intLeadCount): array
    {
        return ['kind' => 'empty', 'lead' => array_fill(0, $intLeadCount, null), 'figures' => array_fill(0, 15, null)];
    } // end _emptyLine

    /**
     * The working-copy wording.
     */
    private static function _workingCopyText(string $strStatusLabel): string
    {
        return "WORKING COPY — NOT YET APPROVED (status: {$strStatusLabel}). This is not an official DOT report; its figures may still change.";
    } // end workingCopyText

    /**
     * The download file name; a working copy says so in its name.
     */
    private static function _fileName(string $strBaseName, bool $blnIsOfficial): string
    {
        return $blnIsOfficial ? "{$strBaseName}.xlsx" : "{$strBaseName}_WORKING-COPY.xlsx";
    } // end _fileName

    /**
     * Page set-up: paper and orientation, the form fitted one page wide
     * ($intPagesTall 0 = as many pages tall as needed), narrow margins.
     */
    private static function _setPage(Worksheet $objSheet, int $intPaperSize, string $strOrientation, int $intPagesTall): void
    {
        $objSheet->getPageSetup()
            ->setPaperSize($intPaperSize)
            ->setOrientation($strOrientation)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight($intPagesTall);

        $objSheet->getPageMargins()->setTop(0.5)->setBottom(0.5)->setLeft(0.4)->setRight(0.4);
    } // end _setPage
}
