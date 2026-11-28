<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Excel export for the Official Report — the same columns and
 * category grouping/subtotals/grand total as resources/views/pdf/
 * official-report.blade.php, built from the same
 * App\Support\OfficialReportBuilder data shape.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Exports;

use App\Support\OfficialReportBuilder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * WithStrictNullComparison: a 0 figure is written as 0, not left blank —
 * in an official report a blank cell would read as "not reported".
 */
class OfficialReportExport implements FromCollection, WithHeadings, WithStrictNullComparison, WithTitle
{
    /**
     * @param  array<string, mixed>  $report  See OfficialReportBuilder's data shape.
     */
    public function __construct(private readonly array $report) {}

    public function headings(): array
    {
        if (! OfficialReportBuilder::hasUnspecified($this->report)) {
            return ['Establishment', 'Category', 'Source', 'Male', 'Female', 'Total', 'Adults', 'Children', 'Seniors', 'Local', 'Foreign'];
        }

        // Same "Not Specified" columns as the PDF, only when the report has any.
        return ['Establishment', 'Category', 'Source', 'Male', 'Female', 'Sex Not Specified', 'Total', 'Adults', 'Children', 'Seniors', 'Age Not Specified', 'Local', 'Foreign', 'Residence Not Specified'];
    }

    /**
     * @return Collection<int, array<int, mixed>>
     */
    public function collection(): Collection
    {
        $objRows = collect();

        foreach ($this->report['groups'] as $category => $arrGroup) {
            foreach ($arrGroup['rows'] as $arrRow) {
                $objRows->push([$arrRow['establishment'], $category, $arrRow['source'] ?? '', ...$this->_figures($arrRow)]);
            }

            $objRows->push(["Subtotal — {$category}", '', '', ...$this->_figures($arrGroup['subtotal'])]);
        }

        $objRows->push(['GRAND TOTAL', '', '', ...$this->_figures($this->report['grand_total'])]);

        return $objRows;
    }

    /**
     * One row's figure cells, in headings() order.
     *
     * @param  array<string, mixed>  $arrRow
     * @return array<int, mixed>
     */
    private function _figures(array $arrRow): array
    {
        if (! OfficialReportBuilder::hasUnspecified($this->report)) {
            return [$arrRow['male'], $arrRow['female'], $arrRow['total'], $arrRow['adults'], $arrRow['children'], $arrRow['seniors'], $arrRow['local'], $arrRow['foreign']];
        }

        $arrUnspecified = OfficialReportBuilder::unspecifiedCounts($arrRow);

        return [
            $arrRow['male'], $arrRow['female'], $arrUnspecified['sex'], $arrRow['total'],
            $arrRow['adults'], $arrRow['children'], $arrRow['seniors'], $arrUnspecified['age'],
            $arrRow['local'], $arrRow['foreign'], $arrUnspecified['residence'],
        ];
    } // end _figures

    public function title(): string
    {
        return substr($this->report['reference_number'] ?? 'Report', 0, 31);
    }
}
