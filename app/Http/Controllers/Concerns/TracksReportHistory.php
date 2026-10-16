<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared "Verification History" query — every create/encode/verify/
 * correction OperationLog row for one MonthlyArrivalReport, oldest action
 * last. Used by both the LGU (who can act on it) and PTO (read-only trace)
 * report detail pages so they show the exact same audit trail.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Concerns;

use App\Enums\MonthlyReportStatus;
use App\Models\MonthlyArrivalReport;
use App\Models\OperationLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

trait TracksReportHistory
{
    /**
     * The history as readable rows: what happened, who did it, when, the
     * remarks, and the changed figures by their labels. The audit rows
     * themselves are untouched; only their presentation is built here, so
     * raw column names, internal identifiers, and who/when stamps are
     * never displayed.
     *
     * @return Collection<int, array{when: Carbon, action: string, tone: string, actor: ?string, reason: ?string, changes: array<int, string>}>
     */
    private function reportHistory(MonthlyArrivalReport $objReport): Collection
    {
        return OperationLog::query()
            ->where('opl_entity_type', 'monthly_arrival_report')
            ->where('opl_entity_id', $objReport->mar_id)
            ->with('user')
            ->orderByDesc('opl_created_at')
            ->get()
            ->map(fn (OperationLog $objEntry) => [
                'when' => $objEntry->opl_created_at,
                'action' => $this->_historyActionLabel($objEntry),
                'tone' => OperationLog::badgeTone($objEntry->opl_action),
                'actor' => $objEntry->user?->usr_name,
                'reason' => $objEntry->opl_reason,
                'changes' => $objEntry->opl_action === 'update' ? $this->_historyChanges($objEntry) : [],
            ]);
    }

    /**
     * Plain wording for a logged action on a monthly report.
     */
    private function _historyActionLabel(OperationLog $objEntry): string
    {
        $arrNewValues = (array) ($objEntry->opl_new_values ?? []);
        $blnOnlyOpenedForReview = array_keys($arrNewValues) === ['mar_status']
            && $arrNewValues['mar_status'] === MonthlyReportStatus::ForReview->value;

        return match ($objEntry->opl_action) {
            'create' => 'Report created',
            'submit' => 'Submitted',
            'validate' => 'Verified',
            'return' => 'Returned for correction',
            'update' => match (true) {
                $blnOnlyOpenedForReview => 'Opened for review',
                $objEntry->opl_reason !== null => 'Corrected',
                default => 'Draft updated',
            },
            default => ucfirst(str_replace('_', ' ', $objEntry->opl_action)),
        };
    }

    /**
     * "Label: old → new" for each changed column the history may show.
     *
     * @return array<int, string>
     */
    private function _historyChanges(OperationLog $objEntry): array
    {
        $arrOldValues = (array) ($objEntry->opl_old_values ?? []);
        $arrChanges = [];

        foreach ((array) ($objEntry->opl_new_values ?? []) as $strColumn => $mixNewValue) {
            $strLabel = MonthlyArrivalReport::historyFieldLabel((string) $strColumn);

            if ($strLabel === null) {
                continue;
            }

            $strOld = MonthlyArrivalReport::historyValue($strColumn, $arrOldValues[$strColumn] ?? null);
            $strNew = MonthlyArrivalReport::historyValue($strColumn, $mixNewValue);
            $arrChanges[] = "{$strLabel}: {$strOld} → {$strNew}";
        } // end foreach changed column

        return $arrChanges;
    }
}
