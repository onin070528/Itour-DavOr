<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared by the DOT Form DTA workbook exports (DTA-1, DTA-2M,
 * DTA-2P): writes iTOUR's data notes under the official form.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait WritesDtaFormNotes
{
    /** Approximate characters that fit on one merged note line across the form. */
    private static int $intNoteLineLength = 170;

    /** How to read blank and zero cells (the forms show zero as a dash). */
    private static function _blankAndZeroNote(): string
    {
        return 'Blank cells mean the figure was not recorded, not zero; a dash (-) is zero. The Grand Total is the reported number of visitors.';
    } // end _blankAndZeroNote

    /**
     * One note per row from $intFirstRow, each merged across the form
     * (A to $strLastColumn), small type; a note starting with
     * "INCOMPLETE" is bold.
     *
     * @param  array<int, string>  $arrNotes
     */
    private static function _writeNoteRows(Worksheet $objSheet, int $intFirstRow, string $strLastColumn, array $arrNotes): void
    {
        $intRow = $intFirstRow;

        foreach ($arrNotes as $strNote) {
            $objSheet->mergeCells("A{$intRow}:{$strLastColumn}{$intRow}");
            $objSheet->setCellValue("A{$intRow}", $strNote);
            $objSheet->getStyle("A{$intRow}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $objSheet->getStyle("A{$intRow}")->getFont()->setSize(9)->setBold(str_starts_with($strNote, 'INCOMPLETE'));
            $objSheet->getRowDimension($intRow)->setRowHeight(13 * (int) ceil(mb_strlen($strNote) / self::$intNoteLineLength));
            $intRow++;
        } // end foreach note
    } // end _writeNoteRows
}
