{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The one shared Official Report layout — used as both the
    on-screen preview (Pto\MunicipalReportsController::officialReport() /
    Pto\MonthlyReportsController::officialReport()) and the server-rendered
    PDF (same markup, through Barryvdh\DomPDF). A different letterhead is
    the only thing LGU/PTO/provincial callers vary — everything else
    (columns, subtotal/grand-total rows, signature block, watermark,
    pagination) lives here once. $report is the array shape built by
    App\Support\OfficialReportBuilder plus the controller's own letterhead/
    reference fields — see Pto\MunicipalReportsController::officialReportData().
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }} — {{ $report['period_label'] }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 14mm 20mm 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
            font-size: 10.5pt;
            color: #000;
            background: #fff;
            -webkit-print-color-adjust: exact;
        }

        .letterhead {
            width: 100%;
            border-bottom: 2px solid #000;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .letterhead table {
            width: 100%;
            border-collapse: collapse;
        }

        .letterhead .logo-slot {
            width: 60px;
            height: 60px;
            border: 1px dashed #999;
            text-align: center;
            vertical-align: middle;
            font-size: 7pt;
            color: #999;
        }

        .letterhead .office-name {
            font-size: 13pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .letterhead .office-subtitle {
            font-size: 9.5pt;
        }

        .report-title {
            text-align: center;
            margin: 10px 0 4px;
        }

        .report-title h1 {
            font-size: 13pt;
            margin: 0;
            text-transform: uppercase;
        }

        .report-title p {
            margin: 2px 0 0;
            font-size: 10pt;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
            font-size: 9.5pt;
        }

        .meta-table td {
            padding: 2px 4px;
            vertical-align: top;
        }

        .meta-table .meta-label {
            font-weight: bold;
            width: 140px;
        }

        .revision-note {
            margin: 6px 0;
            padding: 5px 8px;
            border: 1px solid #000;
            font-size: 9pt;
        }

        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
            margin-top: 6px;
        }

        table.report-table thead {
            display: table-header-group;
        }

        table.report-table tr {
            page-break-inside: avoid;
        }

        table.report-table th,
        table.report-table td {
            border: 1px solid #000;
            padding: 3px 4px;
            text-align: center;
        }

        table.report-table th {
            background: #e5e5e5;
            font-weight: bold;
        }

        table.report-table td.establishment-name {
            text-align: left;
        }

        /* With the three "Not Specified" columns (14 in all) the table must
           still fit the A4 width in DomPDF, so it gets a smaller type size
           and tighter cells. */
        table.report-table.report-table--wide {
            font-size: 7.5pt;
        }

        table.report-table.report-table--wide th,
        table.report-table.report-table--wide td {
            padding: 2px 2px;
        }

        tr.category-row td {
            background: #f0f0f0;
            font-weight: bold;
            text-align: left;
        }

        tr.subtotal-row td {
            font-weight: bold;
            background: #fafafa;
        }

        .unspecified-note {
            margin: 4px 0 0;
            font-size: 8.5px;
            color: #555;
        }

        tr.grand-total-row td {
            font-weight: bold;
            background: #d9d9d9;
            font-size: 9.5pt;
        }

        .not-counted-box {
            margin-top: 14px;
            font-size: 9pt;
        }

        .not-counted-box .not-counted-label {
            font-weight: bold;
            margin-bottom: 4px;
        }

        .not-counted-box table {
            width: 100%;
            border-collapse: collapse;
        }

        .not-counted-box th,
        .not-counted-box td {
            border: 1px solid #000;
            padding: 3px 6px;
            text-align: left;
        }

        .remarks-box {
            margin-top: 14px;
            border: 1px solid #000;
            padding: 6px 8px;
            min-height: 40px;
            font-size: 9.5pt;
        }

        .remarks-box .remarks-label {
            font-weight: bold;
            font-size: 8.5pt;
            text-transform: uppercase;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }

        .signature-table td {
            width: 33.33%;
            padding: 0 10px;
            vertical-align: top;
            text-align: center;
            font-size: 9.5pt;
        }

        .signature-table .signature-line {
            border-top: 1px solid #000;
            margin-top: 34px;
            padding-top: 3px;
            font-weight: bold;
        }

        .signature-table .signature-position {
            font-size: 8.5pt;
        }

        .footer-strip {
            position: fixed;
            bottom: -14mm;
            left: 0;
            right: 0;
            border-top: 1px solid #000;
            padding-top: 4px;
            font-size: 8pt;
            display: flex;
        }

        .verification-code {
            font-family: "DejaVu Sans Mono", monospace;
        }

        .page-number:after {
            content: "Page " counter(page) " of " counter(pages);
        }

        .watermark {
            position: fixed;
            top: 40%;
            left: 15%;
            width: 70%;
            text-align: center;
            font-size: 72pt;
            font-weight: bold;
            color: #000;
            opacity: 0.08;
            transform: rotate(-30deg);
            z-index: -1;
        }

        @media screen {
            body {
                max-width: 900px;
                margin: 20px auto;
                padding: 24px;
                border: 1px solid #ccc;
                box-shadow: 0 0 8px rgba(0, 0, 0, 0.08);
            }
        }

        /* The on-screen preview is shown on an A4 portrait sheet with the
           printed page margins, the same paper as the PDF (setPaper('a4'))
           and @page above. Preview only: DomPDF renders screen media, so
           the PDF keeps its own layout. */
        @if ($preview ?? false)
            @media screen {
                html {
                    background: #e7e5e4;
                }

                body {
                    width: 210mm;
                    max-width: 100%;
                    min-height: 297mm;
                    padding: 18mm 14mm 20mm;
                    border: 0;
                    background: #fff;
                }
            }

            /* The toolbar spans the sheet's full width above the margins. */
            @media screen and (min-width: 641px) {
                body .preview-toolbar {
                    margin: -18mm -14mm 20px;
                }
            }
        @endif

        .preview-toolbar {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin: -24px -24px 20px;
            padding: 12px;
            background: #1f1f1f;
        }

        .preview-toolbar button,
        .preview-toolbar a {
            display: inline-flex;
            align-items: center;
            gap: 6px;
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

        @media print {
            .preview-toolbar {
                display: none;
            }
        }

        /* Small screens: the sheet shrinks to the viewport width instead of
           clipping; the wide arrivals table scrolls inside its own box. */
        @media screen and (max-width: 640px) {
            body {
                margin: 0;
                padding: 12px;
                font-size: 8.5pt;
            }

            .preview-toolbar {
                margin: -12px -12px 12px;
                flex-wrap: wrap;
            }

            .report-table-wrap {
                overflow-x: auto;
            }
        }

        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 9.5pt;
        }

        .details-table td {
            border: 1px solid #000;
            padding: 4px 6px;
            vertical-align: top;
        }

        .details-table .meta-label {
            width: 32%;
            font-weight: bold;
        }
    </style>
</head>
<body>
    @if ($preview ?? false)
        <div class="preview-toolbar">
            <button type="button" onclick="window.print()">Print</button>
            @isset($backUrl)
                <a href="{{ $backUrl }}">Back</a>
            @endisset
            @isset($pdfUrl)
                <a href="{{ $pdfUrl }}">Download PDF</a>
            @endisset
            @isset($excelUrl)
                <a href="{{ $excelUrl }}">Download Excel</a>
            @endisset
        </div>
    @endif

    @if ($report['is_draft'])
        <div class="watermark">DRAFT</div>
    @endif

    <div class="letterhead">
        <table>
            <tr>
                <td class="logo-slot">Logo</td>
                <td style="padding-left: 10px;">
                    <div class="office-name">{{ $report['letterhead']['office_name'] }}</div>
                    <div class="office-subtitle">{{ $report['letterhead']['office_subtitle'] }}</div>
                    <div class="office-subtitle">{{ $report['letterhead']['address'] }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="report-title">
        <h1>{{ $report['title'] }}</h1>
        <p>{{ $report['period_label'] }}</p>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Reference No.</td>
            <td>{{ $report['reference_number'] }}</td>
            <td class="meta-label">Status</td>
            <td>{{ $report['status_label'] }}@if ($report['verified_label']) — {{ $report['verified_label'] }}@endif</td>
        </tr>
        <tr>
            <td class="meta-label">Submissions</td>
            <td>{{ $report['submission_summary'] }}</td>
            <td class="meta-label">Revision</td>
            <td>
                No. {{ $report['revision_number'] }}
                @if ($report['supersedes_reference'])
                    (supersedes {{ $report['supersedes_reference'] }})
                @endif
            </td>
        </tr>
    </table>

    @if (! empty($report['details']))
        <table class="details-table">
            @foreach ($report['details'] as $label => $value)
                <tr>
                    <td class="meta-label">{{ $label }}</td>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($report['supersedes_reference'])
        <div class="revision-note">
            This is revision {{ $report['revision_number'] }} of this report. It supersedes {{ $report['supersedes_reference'] }}, whose own record remains unchanged.
        </div>
    @endif

    @php
        // "Not specified" columns only when the report has an unspecified
        // part (DOT DTA-1: the total must be reported; sex and residence are
        // optional) — older reports and frozen snapshots render unchanged.
        $showUnspecified = \App\Support\OfficialReportBuilder::hasUnspecified($report);
    @endphp
    <div class="report-table-wrap">
    <table @class(['report-table', 'report-table--wide' => $showUnspecified])>
        <thead>
            <tr>
                <th rowspan="2" style="width: {{ $showUnspecified ? '18%' : '22%' }};">Establishment</th>
                <th colspan="{{ $showUnspecified ? 4 : 3 }}">Visitors</th>
                <th colspan="{{ $showUnspecified ? 3 : 2 }}">Classification</th>
            </tr>
            <tr>
                <th>Male</th>
                <th>Female</th>
                @if ($showUnspecified)
                    <th>Not Specified</th>
                @endif
                <th>Total</th>
                <th>Local</th>
                <th>Foreign</th>
                @if ($showUnspecified)
                    <th>Not Specified</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($report['groups'] as $category => $group)
                <tr class="category-row">
                    <td colspan="{{ $showUnspecified ? 8 : 6 }}">{{ $category }}</td>
                </tr>
                @foreach ($group['rows'] as $row)
                    <tr>
                        <td class="establishment-name">{{ $row['establishment'] }}</td>
                        @include('pdf.partials.report-cells', ['row' => $row, 'showUnspecified' => $showUnspecified])
                    </tr>
                @endforeach
                <tr class="subtotal-row">
                    <td class="establishment-name">Subtotal — {{ $category }}</td>
                    @include('pdf.partials.report-cells', ['row' => $group['subtotal'], 'showUnspecified' => $showUnspecified])
                </tr>
            @endforeach
            <tr class="grand-total-row">
                <td class="establishment-name">GRAND TOTAL</td>
                @include('pdf.partials.report-cells', ['row' => $report['grand_total'], 'showUnspecified' => $showUnspecified])
            </tr>
        </tbody>
    </table>
    @if ($showUnspecified)
        <p class="unspecified-note">Not Specified: visitors included in the reported Total whose sex or residence was not recorded. Per DOT Form DTA-1, the total number must be reported; sex and residence entries are optional.</p>
    @endif

    </div>

    {{-- Only the PTO working draft sets not_counted (decision R1); frozen and LGU/establishment reports never show this section. --}}
    @if (! empty($report['not_counted']))
        <div class="not-counted-box" data-not-counted>
            <div class="not-counted-label">Not yet verified — not counted in the totals above</div>
            <table>
                <thead>
                    <tr>
                        <th>Establishment</th>
                        <th>Municipality</th>
                        <th>Status</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['not_counted'] as $arrNotCounted)
                        <tr>
                            <td>{{ $arrNotCounted['establishment'] }}</td>
                            <td>{{ $arrNotCounted['municipality'] }}</td>
                            <td>{{ $arrNotCounted['status'] }}</td>
                            <td>{{ $arrNotCounted['note'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="remarks-box">
        <div class="remarks-label">Remarks</div>
        <div>{{ $report['remarks'] ?: '—' }}</div>
    </div>

    <table class="signature-table">
        <tr>
            @foreach (['prepared_by' => 'Prepared by', 'reviewed_by' => 'Reviewed by', 'approved_by' => 'Approved by'] as $key => $label)
                <td>
                    <div class="signature-line">{{ $report['signatures'][$key]['name'] ?? '—' }}</div>
                    <div class="signature-position">{{ $report['signatures'][$key]['position'] ?? $label }}</div>
                    <div class="signature-position">{{ $report['signatures'][$key]['date'] ?? '' }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    <div class="footer-strip">
        <span style="flex: 1;">Verification code: <span class="verification-code">{{ $report['verification_code'] ?? 'N/A' }}</span></span>
        <span style="flex: 1; text-align: center;">Generated {{ $report['generated_at'] }}</span>
        <span class="page-number" style="flex: 1; text-align: right;"></span>
    </div>
</body>
</html>
