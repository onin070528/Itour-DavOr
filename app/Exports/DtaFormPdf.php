<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Renders a DOT Form DTA document (the document() of
 * App\Exports\DtaOneReportExport, DtaMunicipalReportExport or
 * DtaProvincialReportExport) through resources/views/pdf/dta-form.blade.php
 * — as the on-screen preview, or as a PDF download on the form's own page
 * (through the existing DomPDF setup), recording the download in the
 * operation log like the Excel export.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exports;

use App\Models\User;
use App\Support\OperationLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

final class DtaFormPdf
{
    /** The Blade document shared by the preview and the PDF. */
    public const VIEW = 'pdf.dta-form';

    /** Folio (8.5 × 13 in) in PDF points, for DomPDF. */
    private const FOLIO_POINTS = [0, 0, 612, 936];

    /**
     * The on-screen preview, at the form's page size.
     *
     * @param  array<string, mixed>  $arrDocument  an export's document()
     */
    public static function preview(array $arrDocument, ?string $strPdfUrl, ?string $strExcelUrl): View
    {
        return view(self::VIEW, [
            'document' => $arrDocument,
            'preview' => true,
            'pdfUrl' => $strPdfUrl,
            'excelUrl' => $strExcelUrl,
        ]);
    } // end preview

    /**
     * The PDF download. $arrLogValues is the export's operation-log
     * context; the format and working-copy flag are added here. A working
     * copy says so in its file name.
     *
     * @param  array<string, mixed>  $arrDocument  an export's document()
     * @param  array<string, mixed>  $arrLogValues
     */
    public static function download(array $arrDocument, string $strBaseName, User $objUser, string $strEntity, ?int $intMunicipalityId, array $arrLogValues): Response
    {
        $strFileName = $arrDocument['is_official'] ? "{$strBaseName}.pdf" : "{$strBaseName}_WORKING-COPY.pdf";

        try {
            $objResponse = Pdf::loadView(self::VIEW, ['document' => $arrDocument, 'preview' => false])
                ->setPaper(self::_paper($arrDocument), $arrDocument['orientation'])
                ->download($strFileName);
        } catch (\Throwable $objException) {
            Log::error('Failed to generate the DTA form PDF.', ['exception' => $objException, 'form' => $arrDocument['form_code']]);

            abort(500, 'The PDF could not be generated. Please use Print instead.');
        }

        OperationLogger::exported($objUser, $strEntity, $intMunicipalityId, [
            ...$arrLogValues,
            'format' => 'pdf',
            'working_copy' => ! $arrDocument['is_official'],
        ]);

        return $objResponse;
    } // end download

    /**
     * The form's paper for DomPDF: A4, or Folio for DTA-2P.
     *
     * @param  array<string, mixed>  $arrDocument
     * @return string|array<int, int>
     */
    private static function _paper(array $arrDocument): string|array
    {
        return $arrDocument['paper'] === 'folio' ? self::FOLIO_POINTS : 'a4';
    } // end _paper
}
