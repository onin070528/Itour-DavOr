<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO review of consolidated municipal tourism reports submitted
 * by LGU Tourism Admins — list every municipality for a period (even those
 * that haven't submitted), detail, verify, and return-for-clarification.
 *
 * MunicipalReport rows are created by Lgu\MonthlyReportsController::consolidate(),
 * which sums an LGU's Verified MonthlyArrivalReport rows for a municipality
 * and period and submits the result here (status SUBMITTED) — this
 * controller only covers the PTO side of reviewing rows that already exist.
 *
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Exports\DtaMunicipalReportExport;
use App\Exports\OfficialReportExport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Services\ActionRequiredService;
use App\Support\DtaMunicipalReportBuilder;
use App\Support\LockedDecision;
use App\Support\Notifier;
use App\Support\OfficialReportBuilder;
use App\Support\OperationLogger;
use App\Support\TourismAnalytics;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MunicipalReportsController extends PtoController
{
    /**
     * The four statuses this page ever shows (A4/A6: Not Submitted is a
     * literal label, never a stored status) — the single place that maps
     * MunicipalReport's stored SUBMITTED/REVIEWED/APPROVED/RETURNED onto
     * Stage 3's vocabulary.
     */
    private const ATTENTION_STATUSES = ['For Review', 'For Clarification', 'Not Submitted'];

    /** The list's filters (?status=) => status label, in list order. */
    private const STATUS_FILTERS = [
        'for_review' => 'For Review',
        'for_clarification' => 'For Clarification',
        'not_submitted' => 'Not Submitted',
        'verified' => 'Verified',
    ];

    /**
     * LGU Submissions: one row per municipality (all 11, every time) for the
     * selected year/month — a municipality with no report row for that
     * period always reads "Not Submitted," never a missing row.
     */
    public function index(Request $objRequest, ActionRequiredService $objActionRequired): View
    {
        // Needs action (decision R4): every month, the same records as the sidebar badge.
        $blnIsNeedsAction = $objRequest->query('tab') === 'needs-action';
        // Opens on last month, the one due.
        $dtmDue = CarbonImmutable::now()->subMonthNoOverflow();
        $intYear = (int) ($objRequest->query('year') ?: $dtmDue->year);
        $intMonth = (int) ($objRequest->query('month') ?: $dtmDue->month);
        $intMonth = $intMonth >= 1 && $intMonth <= 12 ? $intMonth : $dtmDue->month;
        $dtmPeriod = CarbonImmutable::create($intYear, $intMonth, 1);
        $arrListQuery = $this->_listQuery($objRequest);
        $strStatusFilter = $arrListQuery['status'] ?? null;
        $strSearch = $arrListQuery['q'] ?? '';

        $objReportsByMunicipality = MunicipalReport::query()
            ->with('submitter')
            ->whereYear('mrp_period_start', $intYear)
            ->whereMonth('mrp_period_start', $intMonth)
            ->whereNotNull('mun_id')
            ->whereDoesntHave('supersededBy')
            ->get()
            ->keyBy('mun_id');

        $objRows = Municipality::query()->orderBy('mun_name')->get()->map(function (Municipality $objMunicipality) use ($objReportsByMunicipality) {
            $objReport = $objReportsByMunicipality->get($objMunicipality->mun_id);

            return [
                'municipality' => $objMunicipality,
                'report' => $objReport,
                'status' => self::statusLabel($objReport?->mrp_status),
            ];
        });

        $arrCounts = $objRows->countBy('status');
        $arrOrder = array_flip(array_values(self::STATUS_FILTERS));

        // "Reports Requiring Attention" on the Dashboard links here with
        // status=attention, which stands for the three non-Verified statuses.
        $arrWanted = match (true) {
            $strStatusFilter === 'attention' => self::ATTENTION_STATUSES,
            $strStatusFilter !== null => [self::STATUS_FILTERS[$strStatusFilter]],
            default => null,
        };
        $objListed = $objRows
            ->filter(fn (array $arrRow) => $arrWanted === null || in_array($arrRow['status'], $arrWanted, true))
            ->filter(fn (array $arrRow) => $strSearch === '' || str_contains(mb_strtolower($arrRow['municipality']->mun_name), mb_strtolower($strSearch)))
            // Waiting for review first; municipalities stay in name order within a status.
            ->sortBy(fn (array $arrRow) => $arrOrder[$arrRow['status']])
            ->values();

        return $this->renderPto($objRequest, 'pto.municipal-reports.index', 'municipalReports', 'LGU Submissions', [
            'blnIsNeedsAction' => $blnIsNeedsAction,
            'needsActionCount' => $objActionRequired->countFor($objRequest->user(), 'municipal_reports_pto_review'),
            'needsActionRows' => $blnIsNeedsAction ? $this->_needsActionRows($objActionRequired) : [],
            'rows' => $objListed,
            'municipalityCount' => $objRows->count(),
            'counts' => $arrCounts,
            'statusFilters' => self::STATUS_FILTERS,
            'year' => $intYear,
            'month' => $intMonth,
            'period' => $dtmPeriod,
            'yearOptions' => collect(TourismAnalytics::yearOptions())->push($intYear)->unique()->sortDesc()->values()->all(),
            'listQuery' => $arrListQuery,
        ]);
    }

    /**
     * The "Needs action" tab: municipal reports from every month waiting
     * for the PTO's decision, newest month first, then by municipality.
     *
     * @return array<int, array<string, string>>
     */
    private function _needsActionRows(ActionRequiredService $objActionRequired): array
    {
        return $objActionRequired->ptoMunicipalReportsQuery()
            ->orderByDesc('mrp_period_start')
            ->orderBy('mrp_municipality')
            ->get()
            ->map(fn (MunicipalReport $objReport) => [
                'period' => $objReport->mrp_period_start->format('F Y'),
                'title' => (string) $objReport->mrp_municipality,
                'subtitle' => 'Revision '.($objReport->mrp_revision_number ?? 1),
                'status' => self::statusLabel($objReport->mrp_status),
                'tone' => 'warning',
                'href' => route('pto.municipalReports.show', $objReport),
                'action' => 'Review',
            ])
            ->all();
    } // end _needsActionRows

    /**
     * Municipal Report detail: full report contents, the establishment
     * breakdown (QR-enabled records only — Listing::isQrEnabled() is the
     * single source of truth), a comparison with the previous period, and
     * the PTO's verify / return-for-clarification actions (hidden once
     * Verified).
     */
    public function show(Request $objRequest, MunicipalReport $municipalReport): View
    {
        abort_unless($objRequest->user()->can('view', $municipalReport), 403);

        [$objBreakdown, $objMissingEstablishments] = $this->loadBreakdown($municipalReport);

        // The document figures: the frozen copy once Verified (never rebuilt),
        // otherwise the same calculation the Official Report preview uses.
        $arrDocument = $municipalReport->isFrozen()
            ? ($municipalReport->mrp_frozen_snapshot ?: null)
            : $this->officialReportData($municipalReport);

        // The check approve() runs, shown before the button is pressed.
        $arrBalanceErrors = $municipalReport->isAwaitingPtoDecision()
            ? OfficialReportBuilder::validateColumnSums($this->breakdownToRows($objBreakdown))
            : [];

        $objPreviousReport = $municipalReport->mun_id
            ? MunicipalReport::query()
                ->where('mun_id', $municipalReport->mun_id)
                ->where('mrp_period_start', '<', $municipalReport->mrp_period_start)
                ->whereDoesntHave('supersededBy')
                ->orderByDesc('mrp_period_start')
                ->first()
            : null;

        $arrComparison = null;
        if ($objPreviousReport) {
            $intDifference = $municipalReport->mrp_total_arrivals - $objPreviousReport->mrp_total_arrivals;
            $arrComparison = [
                'report' => $objPreviousReport,
                'difference' => $intDifference,
                'percentageChange' => $objPreviousReport->mrp_total_arrivals > 0
                    ? round(($intDifference / $objPreviousReport->mrp_total_arrivals) * 100, 1)
                    : null,
            ];
        }

        $objHistory = OperationLog::query()
            ->where('opl_entity_type', 'municipal_report')
            ->where('opl_entity_id', $municipalReport->mrp_id)
            ->with('user')
            ->orderByDesc('opl_created_at')
            ->get();

        return $this->renderPto($objRequest, 'pto.municipal-reports.show', 'municipalReports', 'Municipal Report', [
            'report' => $municipalReport,
            'establishmentReports' => $municipalReport->monthlyArrivalReports->sortBy(fn ($objMonthlyReport) => mb_strtolower((string) $objMonthlyReport->listing?->lst_name))->values(),
            'documentIds' => $this->_documentReportIds($municipalReport, $objBreakdown, $arrDocument),
            'documentTotal' => $arrDocument === null ? null : (int) $arrDocument['grand_total']['total'],
            'hasDocumentRows' => $arrDocument !== null && collect($arrDocument['groups'])->isNotEmpty(),
            'balanceErrors' => $arrBalanceErrors,
            'newerRevision' => $municipalReport->supersededBy()->first(),
            'nextReport' => $this->_nextReportForReview($municipalReport),
            'listQuery' => $this->_listQuery($objRequest),
            'missingEstablishments' => $objMissingEstablishments,
            'comparison' => $arrComparison,
            'history' => $objHistory,
        ]);
    }

    /**
     * The list's filter and search, carried between it and a report.
     *
     * @return array{status?: string, q?: string}
     */
    private function _listQuery(Request $objRequest): array
    {
        $strStatus = $objRequest->query('status');
        $strSearch = $objRequest->query('q');
        $arrAllowed = [...array_keys(self::STATUS_FILTERS), 'attention'];

        return array_filter([
            'status' => in_array($strStatus, $arrAllowed, true) ? $strStatus : null,
            'q' => is_string($strSearch) ? mb_substr(trim($strSearch), 0, 100) : null,
        ], fn (?string $strValue) => $strValue !== null && $strValue !== '');
    } // end _listQuery

    /**
     * Which linked establishment reports the documents include. Unverified:
     * the existing breakdown. Verified: those named in the frozen copy (none
     * known when no copy was saved).
     *
     * @param  ?array<string, mixed>  $arrDocument
     * @return ?array<int, int>
     */
    private function _documentReportIds(MunicipalReport $objMunicipalReport, Collection $objBreakdown, ?array $arrDocument): ?array
    {
        if (! $objMunicipalReport->isFrozen()) {
            return $objBreakdown->pluck('mar_id')->all();
        }

        if ($arrDocument === null) {
            return null;
        }

        $arrCopyNames = collect($arrDocument['groups'])
            ->flatMap(fn (array $arrGroup) => $arrGroup['rows'])
            ->countBy('establishment')
            ->all();

        return $objMunicipalReport->monthlyArrivalReports
            ->filter(function ($objMonthlyReport) use (&$arrCopyNames) {
                $strName = (string) $objMonthlyReport->listing?->lst_name;

                if (($arrCopyNames[$strName] ?? 0) < 1) {
                    return false;
                }

                $arrCopyNames[$strName]--;

                return true;
            })
            ->pluck('mar_id')
            ->all();
    } // end _documentReportIds

    /**
     * Read-only: the next municipality's report of the same month still For
     * Review, by municipality name after the current one, wrapping round;
     * NULL when no other one is waiting.
     */
    private function _nextReportForReview(MunicipalReport $objCurrent): ?MunicipalReport
    {
        $objWaiting = MunicipalReport::query()
            ->whereIn('mrp_status', [MunicipalReport::STATUS_SUBMITTED, MunicipalReport::STATUS_REVIEWED])
            ->whereNotNull('mun_id')
            ->whereYear('mrp_period_start', $objCurrent->mrp_period_start->year)
            ->whereMonth('mrp_period_start', $objCurrent->mrp_period_start->month)
            ->whereDoesntHave('supersededBy')
            ->whereKeyNot($objCurrent->mrp_id)
            ->get()
            ->sortBy(fn (MunicipalReport $objReport) => mb_strtolower((string) $objReport->mrp_municipality))
            ->values();
        $strCurrentName = mb_strtolower((string) $objCurrent->mrp_municipality);

        return $objWaiting->first(fn (MunicipalReport $objReport) => mb_strtolower((string) $objReport->mrp_municipality) > $strCurrentName)
            ?? $objWaiting->first();
    } // end _nextReportForReview

    /**
     * Verify. Only a report currently pending review (SUBMITTED/REVIEWED)
     * can be verified — a Not Submitted "report" has no row to bind to this
     * route at all, and an already-Verified or Returned-but-unresolved
     * report must go through the LGU resubmission flow first.
     */
    public function approve(Request $objRequest, MunicipalReport $municipalReport): RedirectResponse
    {
        $objUser = $objRequest->user();
        abort_unless($objUser->can('view', $municipalReport), 403);

        if (! $objUser->can('approve', $municipalReport)) {
            return $this->_alreadyHandled($municipalReport);
        }

        [$objBreakdown] = $this->loadBreakdown($municipalReport);
        $arrErrors = OfficialReportBuilder::validateColumnSums($this->breakdownToRows($objBreakdown));

        if ($arrErrors !== []) {
            return back()
                ->with('toast', 'This report cannot be verified yet: for each establishment, Male + Female and Local + Foreign must not be more than the Total. Please return it to the LGU for correction. '.implode(' ', $arrErrors))
                ->with('toast_tone', 'danger');
        }

        try {
            // Summary comment: decided under a row lock, so two PTO officers
            // (or a verify racing a return) decide the report only once and
            // it gets exactly one verification code and one frozen snapshot.
            $objVerified = LockedDecision::run(
                $municipalReport,
                fn (MunicipalReport $objLocked) => $objUser->can('approve', $objLocked),
                function (MunicipalReport $objLocked) use ($objUser): void {
                    $arrBefore = $objLocked->getOriginal();

                    $objLocked->update([
                        'mrp_status' => MunicipalReport::STATUS_APPROVED,
                        'mrp_reviewed_by' => $objUser->usr_id,
                        'mrp_reviewed_at' => now(),
                        'mrp_verification_code' => OfficialReportBuilder::generateVerificationCode(),
                    ]);

                    // Frozen the moment it's Verified — the Official Report PDF for a
                    // Verified report always renders from this snapshot, never from
                    // live monthlyArrivalReports (which get reassigned to a brand-new
                    // revision row the moment the LGU resubmits — see
                    // Lgu\MonthlyReportsController::consolidate()).
                    $objLocked->update([
                        'mrp_frozen_snapshot' => $this->officialReportData($objLocked->fresh(['submitter', 'reviewer'])),
                    ]);

                    OperationLogger::approved($objUser, 'municipal_report', $objLocked->mrp_id, $this->municipalityId($objLocked), OperationLogger::diff($arrBefore, $objLocked));
                },
            );
        } catch (\Throwable $objException) {
            Log::error('Failed to verify the municipal report.', ['exception' => $objException, 'mrp_id' => $municipalReport->mrp_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        if ($objVerified === null) {
            return $this->_alreadyHandled($municipalReport);
        }

        $municipalReport = $objVerified;

        Notifier::toLgu(
            $this->municipalityId($municipalReport),
            'municipal-report-verified',
            "The PTO verified your {$municipalReport->mrp_period_start->format('F Y')} report.",
            route('lgu.monthlyReports.municipal.show', $municipalReport->mrp_period_start->format('Y-m')),
            'ti-circle-check',
        );

        return back()->with('toast', "{$municipalReport->mrp_municipality}'s report was verified.");
    }

    /**
     * Official Report preview — the paper-style view, separate from the
     * dashboard chrome. A Verified report renders its frozen_snapshot; any
     * other status renders live (and therefore still-changeable) data.
     */
    public function officialReport(Request $objRequest, MunicipalReport $municipalReport): View
    {
        abort_unless($objRequest->user()->can('export', $municipalReport), 403);

        $arrData = $municipalReport->isFrozen() && $municipalReport->mrp_frozen_snapshot
            ? $municipalReport->mrp_frozen_snapshot
            : $this->officialReportData($municipalReport);

        OperationLogger::exported($objRequest->user(), 'municipal_report', $this->municipalityId($municipalReport), ['action' => 'preview', 'report_id' => $municipalReport->mrp_id]);

        return view('pdf.official-report', [
            'report' => $arrData,
            'preview' => true,
            'pdfUrl' => route('pto.municipalReports.officialReport.pdf', $municipalReport),
            'excelUrl' => route('pto.municipalReports.officialReport.excel', $municipalReport),
        ]);
    }

    public function officialReportPdf(Request $objRequest, MunicipalReport $municipalReport): Response
    {
        abort_unless($objRequest->user()->can('export', $municipalReport), 403);

        $arrData = $municipalReport->isFrozen() && $municipalReport->mrp_frozen_snapshot
            ? $municipalReport->mrp_frozen_snapshot
            : $this->officialReportData($municipalReport);

        OperationLogger::exported($objRequest->user(), 'municipal_report', $this->municipalityId($municipalReport), ['action' => 'download_pdf', 'report_id' => $municipalReport->mrp_id]);

        $objPdf = Pdf::loadView('pdf.official-report', ['report' => $arrData, 'preview' => false])->setPaper('a4');

        return $objPdf->download("{$arrData['reference_number']}.pdf");
    }

    public function officialReportExcel(Request $objRequest, MunicipalReport $municipalReport)
    {
        abort_unless($objRequest->user()->can('export', $municipalReport), 403);

        $arrData = $municipalReport->isFrozen() && $municipalReport->mrp_frozen_snapshot
            ? $municipalReport->mrp_frozen_snapshot
            : $this->officialReportData($municipalReport);

        OperationLogger::exported($objRequest->user(), 'municipal_report', $this->municipalityId($municipalReport), ['action' => 'export_excel', 'report_id' => $municipalReport->mrp_id]);

        return Excel::download(new OfficialReportExport($arrData), "{$arrData['reference_number']}.xlsx");
    }

    /**
     * Download DOT Form DTA-2M (Excel) of the municipal report — the same
     * establishment reports as the Official Report (its frozen snapshot
     * once Verified), in the official template.
     */
    public function dta(Request $objRequest, MunicipalReport $municipalReport): StreamedResponse|RedirectResponse
    {
        abort_unless($objRequest->user()->can('export', $municipalReport), 403);

        $arrData = $municipalReport->isFrozen() && $municipalReport->mrp_frozen_snapshot
            ? $municipalReport->mrp_frozen_snapshot
            : $this->officialReportData($municipalReport);
        $blnIsOfficial = TourismAnalytics::isOfficialMunicipalReport($municipalReport);
        $arrReport = DtaMunicipalReportBuilder::build($arrData, (string) $municipalReport->mrp_municipality, CarbonImmutable::parse($municipalReport->mrp_period_start), $blnIsOfficial);

        // A verified report the LGU has since reopened is no longer the official one.
        if (! $blnIsOfficial && $municipalReport->isFrozen()) {
            $arrReport['status_label'] = 'Replaced by a newer revision';
        }

        if ($arrReport['rows'] === []) {
            return back()
                ->with('toast', 'This municipal report has no establishment reports to put on Form DTA-2M.')
                ->with('toast_tone', 'danger');
        }

        return DtaMunicipalReportExport::download($arrReport, $objRequest->user(), $this->municipalityId($municipalReport));
    } // end dta

    /**
     * @return array{0: Collection, 1: Collection}
     */
    private function loadBreakdown(MunicipalReport $objMunicipalReport): array
    {
        return OfficialReportBuilder::municipalBreakdown($objMunicipalReport);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function breakdownToRows(Collection $objBreakdown): Collection
    {
        return OfficialReportBuilder::breakdownRows($objBreakdown);
    }

    /**
     * Builds the generic shape resources/views/pdf/official-report.blade.php
     * renders — shared with the LGU's Municipal Reports views, see
     * App\Support\OfficialReportBuilder::fromMunicipalReport().
     *
     * @return array<string, mixed>
     */
    private function officialReportData(MunicipalReport $objMunicipalReport): array
    {
        return OfficialReportBuilder::fromMunicipalReport($objMunicipalReport);
    }

    public function return(Request $objRequest, MunicipalReport $municipalReport): RedirectResponse
    {
        $objUser = $objRequest->user();
        abort_unless($objUser->can('view', $municipalReport), 403);

        $arrData = $objRequest->validate([
            'remarks' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $objReturned = LockedDecision::run(
                $municipalReport,
                fn (MunicipalReport $objLocked) => $objUser->can('return', $objLocked),
                function (MunicipalReport $objLocked) use ($objUser, $arrData): void {
                    $arrBefore = $objLocked->getOriginal();

                    $objLocked->update([
                        'mrp_status' => MunicipalReport::STATUS_RETURNED,
                        'mrp_reviewed_by' => $objUser->usr_id,
                        'mrp_reviewed_at' => now(),
                        'mrp_remarks' => $arrData['remarks'],
                    ]);

                    OperationLogger::returned($objUser, 'municipal_report', $objLocked->mrp_id, $arrData['remarks'], $this->municipalityId($objLocked), OperationLogger::diff($arrBefore, $objLocked));
                },
            );
        } catch (\Throwable $objException) {
            Log::error('Failed to return the municipal report for clarification.', ['exception' => $objException, 'mrp_id' => $municipalReport->mrp_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        if ($objReturned === null) {
            return $this->_alreadyHandled($municipalReport);
        }

        $municipalReport = $objReturned;

        Notifier::toLgu(
            $this->municipalityId($municipalReport),
            'municipal-report-returned',
            "The PTO returned your {$municipalReport->mrp_period_start->format('F Y')} report for clarification: {$arrData['remarks']}",
            route('lgu.monthlyReports.municipal.show', $municipalReport->mrp_period_start->format('Y-m')),
            'ti-arrow-back-up',
        );

        return back()->with('toast', "{$municipalReport->mrp_municipality}'s report was returned for clarification.");
    }

    /**
     * The friendly answer when a municipal report was already verified or
     * returned before this decision could be applied: nothing was changed,
     * and the PTO sees the report's current status.
     */
    private function _alreadyHandled(MunicipalReport $objReport): RedirectResponse
    {
        $objCurrent = $objReport->fresh() ?? $objReport;
        $strStatus = self::statusLabel($objCurrent->mrp_status);

        return redirect()
            ->route('pto.municipalReports.show', $objCurrent)
            ->with('toast', "This report was already handled — it is now {$strStatus}. Nothing was changed.")
            ->with('toast_tone', 'warning');
    } // end _alreadyHandled

    /**
     * Stage 3's four-status vocabulary (Not Submitted / For Review / For
     * Clarification / Verified) — the single place that maps onto it, so
     * the index table, the Dashboard's reporting-status table, and the
     * "Reports Requiring Attention" link never drift apart.
     */
    public static function statusLabel(?string $strStatus): string
    {
        return match ($strStatus) {
            MunicipalReport::STATUS_SUBMITTED, MunicipalReport::STATUS_REVIEWED => 'For Review',
            MunicipalReport::STATUS_APPROVED => 'Verified',
            MunicipalReport::STATUS_RETURNED => 'For Clarification',
            default => 'Not Submitted',
        };
    }

    /**
     * Prefers the real mun_id FK (set directly by
     * Lgu\MonthlyReportsController::consolidate() going forward); falls
     * back to a name lookup for any report that predates that FK or was
     * otherwise created without it.
     */
    private function municipalityId(MunicipalReport $objMunicipalReport): ?int
    {
        return $objMunicipalReport->mun_id ?? Municipality::query()->where('mun_name', $objMunicipalReport->mrp_municipality)->value('mun_id');
    }
}
