{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The DOT Form DTA document (Monthly / Municipal / Provincial
    Tourist Arrival Report) — used as both the on-screen preview and the
    server-rendered PDF (through App\Exports\DtaFormPdf). $document is the
    document() of App\Exports\DtaOneReportExport, DtaMunicipalReportExport
    or DtaProvincialReportExport, so the wording, figures and notes are the
    same as in the Excel workbook. The page is the form's own: A4 portrait
    (DTA-1, and DTA-2M until its official page is confirmed) or Folio
    landscape (DTA-2P). A working copy carries a banner, a watermark and a
    running header, so it can never pass for the official report. Styles
    are inline, as in pdf/official-report.blade.php, because DomPDF cannot
    load the Vite bundle.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $labels = $document['figure_labels'];
    $isFolio = $document['paper'] === 'folio';
    $sheetWidth = $isFolio ? '330mm' : '210mm';
    $leadCount = $document['lead_count'];
    $figureWidth = round((100 - array_sum($document['lead_widths'])) / 15, 3);
    // A dash is zero (as on the official forms); blank is "not recorded".
    $figure = fn ($value) => $value === null ? '' : ($value === 0 ? '-' : number_format($value));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document['is_official'] ? '' : 'WORKING COPY — ' }}{{ $document['document_title'] }}</title>
    <style>
        @page {
            size: {{ $isFolio ? '8.5in 13in landscape' : 'A4 portrait' }};
            margin: 14mm 10mm 12mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
            font-size: 7.5pt;
            color: #000;
            background: #fff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .corner-code {
            text-align: right;
            font-weight: bold;
            font-size: 8pt;
        }

        .form-heading {
            text-align: center;
            font-weight: bold;
            font-size: 10.5pt;
            margin: 0;
        }

        .working-copy {
            margin: 8px 0;
            padding: 6px 8px;
            border: 2px solid #c00000;
            color: #c00000;
            font-weight: bold;
            text-align: center;
            font-size: 8pt;
        }

        .running-header {
            position: fixed;
            top: -9mm;
            left: 0;
            right: 0;
            text-align: center;
            color: #c00000;
            font-weight: bold;
            font-size: 7.5pt;
        }

        .watermark {
            position: fixed;
            top: 40%;
            left: 5%;
            width: 90%;
            text-align: center;
            font-size: 54pt;
            font-weight: bold;
            color: #c00000;
            opacity: 0.08;
            transform: rotate(-30deg);
            z-index: -1;
        }

        .fields {
            width: 75%;
            margin: 10px 0 8px 25%;
            border-collapse: collapse;
            font-size: 8pt;
        }

        .fields th {
            width: 32%;
            text-align: right;
            padding: 1px 6px 1px 0;
            white-space: nowrap;
        }

        .fields td {
            border-bottom: 1px solid #000;
            padding: 1px 4px;
        }

        .form {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .form th,
        .form td {
            border: 1px solid #000;
            padding: 1px 2px;
            vertical-align: middle;
        }

        .form th {
            font-size: 6pt;
            text-align: center;
        }

        /* An empty form row keeps its height, as on the printed form. */
        .form tbody td {
            height: 11pt;
        }

        .form tr.sizer td {
            height: 0;
            padding: 0;
            border: none;
            font-size: 0;
            line-height: 0;
        }

        .form td.figure {
            text-align: center;
        }

        .form td.lead {
            word-wrap: break-word;
        }

        .form tr.first td {
            border-top: 2px solid #000;
        }

        .form tr.first td.lead:first-child {
            font-weight: bold;
        }

        .form tr.total td {
            border-top: 3px double #000;
            font-weight: bold;
        }

        .form-note {
            font-style: italic;
            font-size: 7pt;
            margin: 3px 0 6px;
        }

        .notes {
            font-size: 7pt;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .notes li {
            margin-bottom: 2px;
        }

        .notes li.incomplete {
            font-weight: bold;
        }

        /* On screen the document is shown on its page, at its real size. */
        @if ($preview ?? false)
            @media screen {
                body {
                    background: #e7e5e4;
                    padding: 16px;
                }

                .sheet {
                    width: {{ $sheetWidth }};
                    min-height: {{ $isFolio ? '215.9mm' : '297mm' }};
                    margin: 0 auto;
                    padding: 14mm 10mm 12mm;
                    background: #fff;
                    box-shadow: 0 0 8px rgba(0, 0, 0, 0.15);
                }

                .preview-toolbar {
                    display: flex;
                    justify-content: center;
                    flex-wrap: wrap;
                    gap: 10px;
                    margin: -16px -16px 16px;
                    padding: 12px;
                    background: #1f1f1f;
                }

                .preview-toolbar button,
                .preview-toolbar a {
                    border: 1px solid #555;
                    background: #2d2d2d;
                    color: #fff;
                    font-family: system-ui, sans-serif;
                    font-size: 13px;
                    padding: 8px 14px;
                    border-radius: 4px;
                    cursor: pointer;
                    text-decoration: none;
                }

                .preview-toolbar button:hover,
                .preview-toolbar a:hover {
                    background: #3d3d3d;
                }
            }

            /* On screen the banner marks a working copy; printed from the
               preview, every page also carries the running header and the
               watermark, as in the PDF. */
            @media screen {
                .running-header,
                .watermark {
                    display: none;
                }
            }

            @media print {
                .preview-toolbar {
                    display: none;
                }

                .running-header {
                    top: 0;
                }

                .sheet {
                    padding-top: 6mm;
                }
            }
        @endif
    </style>
</head>
<body>
    @if ($preview ?? false)
        <div class="preview-toolbar">
            <button type="button" onclick="window.print()">Print</button>
            @if ($pdfUrl ?? null)
                <a href="{{ $pdfUrl }}">Download PDF</a>
            @endif
            @if ($excelUrl ?? null)
                <a href="{{ $excelUrl }}">Download Excel</a>
            @endif
        </div>
    @endif

    @unless ($document['is_official'])
        <div class="running-header">WORKING COPY — NOT YET APPROVED</div>
        <div class="watermark">WORKING COPY</div>
    @endunless

    <div class="sheet">
        @if ($document['corner_code'])
            <div class="corner-code">{{ $document['corner_code'] }}</div>
        @endif

        <p class="form-heading">Form {{ $document['form_code'] }}</p>
        <p class="form-heading">{{ $document['title'] }}</p>

        @if ($document['working_copy_text'])
            <div class="working-copy">{{ $document['working_copy_text'] }}</div>
        @endif

        <table class="fields">
            @foreach ($document['header_fields'] as $label => $value)
                <tr>
                    <th scope="row">{{ $label }}:</th>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        </table>

        <table class="form">
            <thead>
                {{-- Column widths: DomPDF sizes a fixed table from its first row and ignores <col>. --}}
                <tr class="sizer" aria-hidden="true">
                    @foreach ($document['lead_widths'] as $width)
                        <td style="width: {{ $width }}%"></td>
                    @endforeach
                    @for ($column = 0; $column < 15; $column++)
                        <td style="width: {{ $figureWidth }}%"></td>
                    @endfor
                </tr>
                <tr>
                    @foreach ($document['lead_headers'] as $leadHeader)
                        <th rowspan="4" colspan="{{ $leadHeader['colspan'] }}">{{ $leadHeader['label'] }}</th>
                    @endforeach
                    <th colspan="12">{{ $labels['residence'] }}</th>
                    <th colspan="3" rowspan="3">{{ $labels['grand_total'] }}</th>
                </tr>
                <tr>
                    <th colspan="9">{{ $labels['philippines'] }}</th>
                    <th colspan="3" rowspan="2">{{ $labels['foreign'] }}</th>
                </tr>
                <tr>
                    @foreach ($labels['groups'] as $group)
                        <th colspan="3">{{ $group }}</th>
                    @endforeach
                </tr>
                <tr>
                    @for ($column = 0; $column < 15; $column++)
                        <th>{{ $labels['parts'][$column % 3] }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @foreach ($document['lines'] as $line)
                    <tr class="{{ $line['kind'] }}">
                        @foreach ($line['lead'] as $lead)
                            <td class="lead">{{ $lead }}</td>
                        @endforeach
                        @foreach ($line['figures'] as $value)
                            <td class="figure">{{ $figure($value) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="{{ $leadCount }}" style="text-align: center;">TOTAL</td>
                    @foreach ($document['totals'] as $value)
                        <td class="figure">{{ $figure($value) }}</td>
                    @endforeach
                </tr>
            </tbody>
        </table>

        <p class="form-note">{{ $document['form_note'] }}</p>

        <ul class="notes">
            @foreach ($document['notes'] as $note)
                <li @class(['incomplete' => str_starts_with($note, 'INCOMPLETE')])>{{ $note }}</li>
            @endforeach
        </ul>
    </div>
</body>
</html>
