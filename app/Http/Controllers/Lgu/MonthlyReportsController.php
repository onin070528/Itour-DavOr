<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The LGU's Tourism Reports area. Monthly Reports: the
 * per-establishment status table, Review (with A4 preview), Return for
 * Correction, and Verify — digital and paper reports follow the same path.
 * Manual Entry: paper reports of Manual/Paper establishments (Save Draft ->
 * Preview -> Submit, then the same review path). Municipal Reports: the
 * LGU's own consolidated report per month, generated from Verified
 * establishment reports only (View, Preview A4, Submit to PTO).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Lgu;

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Exports\DtaFormPdf;
use App\Exports\DtaMunicipalReportExport;
use App\Exports\DtaOneReportExport;
use App\Http\Controllers\Concerns\AuthorizesOwnMunicipality;
use App\Http\Controllers\Concerns\TracksReportHistory;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\User;
use App\Services\ActionRequiredService;
use App\Support\DtaMunicipalReportBuilder;
use App\Support\DtaOneReportBuilder;
use App\Support\LockedDecision;
use App\Support\ManualReportForm;
use App\Support\Notifier;
use App\Support\OfficialReportBuilder;
use App\Support\OperationLogger;
use App\Support\ReportRefusal;
use App\Support\ReportWorkflowSteps;
use App\Support\TourismAnalytics;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthlyReportsController extends LguController
{
    use AuthorizesOwnMunicipality, TracksReportHistory;

    /**
     * The Establishment Submissions list filters (?show=), kept while moving
     * between the list and a report. Display only.
     */
    private const SHOW_FILTERS = ['review', 'returned', 'not_submitted', 'draft', 'verified'];

    /** Why a report cannot be corrected by the LGU right now. */
    private const NOT_CORRECTABLE_MESSAGE = 'This report cannot be corrected here right now: it is a draft or with the establishment for correction, or it is part of a municipal report the PTO is reviewing or has verified. Nothing was changed.';

    /** The Manual Entry list filters (?list=), kept like SHOW_FILTERS. */
    private const MANUAL_LIST_FILTERS = ['not_encoded', 'draft', 'review', 'verified'];

    /**
     * The establishment × month status table for the account's municipality.
     * Establishments with no MonthlyArrivalReport row for the selected
     * period are shown as "Not Submitted" — a display-only state computed
     * here, never written to the database.
     */
    public function index(Request $objRequest, ActionRequiredService $objActionRequired): View
    {
        $objUser = $objRequest->user();
        $dtmMonth = $this->_listPeriod($objRequest);
        // Needs action (decision R4): every month, the same records as the sidebar badge.
        $blnIsNeedsAction = $objRequest->query('tab') === 'needs-action';

        $objRows = $this->_establishmentRows($objUser, $dtmMonth);
        $arrSummary = $this->_municipalSummary($objUser, $dtmMonth, $objRows);

        return $this->renderLgu($objRequest, 'lgu.monthly-reports.index', 'reports.monthly', 'Establishment Submissions', [
            'blnIsNeedsAction' => $blnIsNeedsAction,
            'needsActionCount' => $objActionRequired->countFor($objUser, 'establishment_reports'),
            'needsActionRows' => $blnIsNeedsAction ? $this->_needsActionRows($objActionRequired, $objUser) : [],
            'rows' => $objRows,
            'month' => $dtmMonth,
            'monthOptions' => $this->_monthOptionsWith($dtmMonth),
            'show' => $this->_showFilter($objRequest),
            'summary' => $arrSummary,
            'missingCount' => $arrSummary['notSubmittedCount'],
            'forReviewCount' => $arrSummary['awaitingReviewCount'],
            'verifiedCount' => $arrSummary['verifiedCount'],
            'submittedCount' => $arrSummary['submittedCount'],
            'alreadyConsolidated' => $arrSummary['isSentToPto'],
            // For Correction reports are still in the review loop, so they
            // keep "Review & verify" as the current step alongside For Review.
            'steps' => ReportWorkflowSteps::compute(
                $arrSummary['submittedCount'],
                $arrSummary['awaitingReviewCount'] + $arrSummary['forCorrectionCount'],
                $arrSummary['verifiedCount'],
                $arrSummary['isSentToPto'],
            ),
        ]);
    }

    /**
     * Municipal Reports (own sidebar item): the municipality's official
     * consolidated reporting record and tourism monitoring area for one
     * year, in three sections — Overview (yearly totals, trend, year
     * comparison), Monthly Records (one consolidated report per month with
     * View / Preview A4, plus the quarterly summary) and Statistics (by
     * visitor classification, category, establishment). Every figure comes
     * from Verified establishment reports only; nothing is re-entered.
     */
    public function municipalIndex(Request $request, ActionRequiredService $objActionRequired): View
    {
        $objUser = $request->user();
        // Needs action (decision R4): returned reports of every year, the same records as the sidebar badge.
        $blnIsNeedsAction = $request->query('tab') === 'needs-action';
        $objReturnedReports = $objActionRequired->lguMunicipalReportsQuery($objUser)->orderByDesc('mrp_period_start')->get();
        $arrYearOptions = TourismAnalytics::scopedYearOptions($objUser->mun_id);
        $intYear = in_array((int) $request->query('year'), $arrYearOptions, true) ? (int) $request->query('year') : CarbonImmutable::now()->year;
        $strSection = in_array($request->query('section'), ['overview', 'statistics'], true) ? $request->query('section') : 'records';

        $arrFilters = ['year' => $intYear, 'month' => null, 'municipalityId' => $objUser->mun_id, 'listingId' => null, 'classification' => null];
        $objRecords = TourismAnalytics::monthlyRecords($arrFilters);
        $objPreviousRecords = TourismAnalytics::monthlyRecords([...$arrFilters, 'year' => $intYear - 1]);
        $blnHasPrevious = $objPreviousRecords->contains('hasData', true);

        // Monthly Records: the consolidated report status for each month of
        // the year that has started (future months have nothing to show).
        $objEstablishments = $this->_establishments($objUser);
        $dtNow = CarbonImmutable::now()->startOfMonth();
        $objMonths = collect(range(12, 1))
            ->map(fn (int $intMonth) => CarbonImmutable::create($intYear, $intMonth, 1))
            ->reject(fn (CarbonImmutable $dtMonth) => $dtMonth->greaterThan($dtNow))
            ->map(fn (CarbonImmutable $dtMonth) => [
                'month' => $dtMonth,
                'record' => $objRecords->firstWhere('month', $dtMonth->month),
                ...$this->_municipalSummary($objUser, $dtMonth, $this->_establishmentRows($objUser, $dtMonth, $objEstablishments)),
            ])
            ->values();

        $objEstablishmentBreakdown = TourismAnalytics::establishmentBreakdown($arrFilters);

        return $this->renderLgu($request, 'lgu.monthly-reports.municipal-index', 'reports.municipal', 'Municipal Reports', [
            'year' => $intYear,
            'yearOptions' => $arrYearOptions,
            'section' => $strSection,
            'records' => $objRecords,
            'summary' => TourismAnalytics::yearSummary($objRecords),
            'quarters' => TourismAnalytics::quarterlySummary($objRecords),
            'hasPrevious' => $blnHasPrevious,
            'compare' => $request->boolean('compare') && $blnHasPrevious,
            'previousRecords' => $objPreviousRecords,
            'yearComparison' => TourismAnalytics::yearComparison($objRecords, $objPreviousRecords, $intYear),
            'months' => $objMonths,
            // Every month PTO has returned and not yet received back, whatever
            // year is selected.
            'returnedReports' => $objReturnedReports,
            'blnIsNeedsAction' => $blnIsNeedsAction,
            'needsActionCount' => $objActionRequired->countFor($objUser, 'municipal_reports_returned'),
            'needsActionRows' => $objReturnedReports->map(fn (MunicipalReport $objReport) => [
                'period' => $objReport->mrp_period_start->format('F Y'),
                'title' => 'Municipal report — '.$objReport->mrp_municipality,
                'subtitle' => 'PTO remarks: '.($objReport->mrp_remarks ?: '—'),
                'status' => 'Returned by PTO',
                'tone' => 'danger',
                'href' => route('lgu.monthlyReports.municipal.show', $objReport->mrp_period_start->format('Y-m')),
                'action' => 'Correct & resubmit',
            ])->all(),
            'establishmentCount' => $objEstablishments->count(),
            'reportingEstablishmentCount' => $objEstablishmentBreakdown->count(),
            'verifiedReportCount' => (int) $objRecords->sum('reportCount'),
            'establishmentBreakdown' => $objEstablishmentBreakdown,
            'categoryBreakdown' => TourismAnalytics::categoryBreakdown($arrFilters),
            'visitorBreakdown' => TourismAnalytics::visitorBreakdown($arrFilters),
        ]);
    } // end municipalIndex

    /**
     * View Municipal Report: the consolidated report for one month — every
     * establishment's status, which Verified reports make up the municipal
     * total, any column-sum problems PTO would reject, PTO's remarks if it
     * returned the report, and the Preview A4 / Submit to PTO actions.
     */
    public function municipalShow(Request $request, string $period): View
    {
        $objUser = $request->user();
        $dtMonth = CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth();

        $objRows = $this->_establishmentRows($objUser, $dtMonth);
        $arrSummary = $this->_municipalSummary($objUser, $dtMonth, $objRows);
        $arrReportData = $this->_municipalReportData($objUser, $dtMonth, $arrSummary);

        // collect(): a PTO-verified month's frozen snapshot holds its groups as a plain array.
        $arrBalanceErrors = OfficialReportBuilder::validateColumnSums(
            collect($arrReportData['groups'])->flatMap(fn (array $arrGroup) => $arrGroup['rows'])
        );

        $objHistory = $arrSummary['municipalReport']
            ? OperationLog::query()
                ->where('opl_entity_type', 'municipal_report')
                ->where('opl_entity_id', $arrSummary['municipalReport']->mrp_id)
                ->with('user')
                ->orderByDesc('opl_created_at')
                ->get()
            : collect();

        return $this->renderLgu($request, 'lgu.monthly-reports.municipal-show', 'reports.municipal', 'Municipal Report', [
            'month' => $dtMonth,
            'rows' => $objRows,
            'summary' => $arrSummary,
            // The total the preview, PDF, DTA-2M and (once PTO verifies) the
            // frozen copy show; the document builder's own figure.
            'documentTotal' => (int) $arrReportData['grand_total']['total'],
            'hasDocumentRows' => collect($arrReportData['groups'])->isNotEmpty(),
            ...$this->_totalDifferences($objRows, $arrSummary, $arrReportData),
            'balanceErrors' => $arrBalanceErrors,
            'history' => $objHistory,
            'visitorBreakdown' => TourismAnalytics::visitorBreakdown([
                'year' => $dtMonth->year, 'month' => $dtMonth->month,
                'municipalityId' => $objUser->mun_id, 'listingId' => null, 'classification' => null,
            ]),
        ]);
    } // end municipalShow

    /**
     * Read-only: which Verified reports make the month's totals differ.
     * "late" were verified after the report was sent and are not in the
     * submitted copy; "excluded" are Verified reports the documents leave
     * out. Eligibility is decided only by Listing::isQrEnabled() (the
     * documents' own rule); once PTO has verified the report, the frozen
     * copy's own establishment list is compared instead.
     *
     * @param  Collection<int, array<string, mixed>>  $objRows  From _establishmentRows().
     * @param  array<string, mixed>  $arrSummary  From _municipalSummary().
     * @param  array<string, mixed>  $arrReportData  From _municipalReportData().
     * @return array{late: Collection, excluded: Collection}
     */
    private function _totalDifferences(Collection $objRows, array $arrSummary, array $arrReportData): array
    {
        $objMunicipalReport = $arrSummary['municipalReport'];
        $objVerified = $objRows->filter(fn (array $arrRow) => $arrRow['report']?->mar_status === MonthlyReportStatus::Verified)->values();
        $objLate = collect();

        if ($arrSummary['isSentToPto']) {
            [$objVerified, $objLate] = $objVerified
                ->partition(fn (array $arrRow) => $arrRow['report']->mrp_id === $objMunicipalReport->mrp_id);
        }

        $blnIsFrozen = $arrSummary['isSentToPto'] && $objMunicipalReport->isFrozen() && $objMunicipalReport->mrp_frozen_snapshot;

        if ($blnIsFrozen) {
            $arrCopyNames = collect($arrReportData['groups'])
                ->flatMap(fn (array $arrGroup) => $arrGroup['rows'])
                ->countBy('establishment')
                ->all();
            $objExcluded = $objVerified->filter(function (array $arrRow) use (&$arrCopyNames) {
                $strName = $arrRow['listing']->lst_name;

                if (($arrCopyNames[$strName] ?? 0) > 0) {
                    $arrCopyNames[$strName]--;

                    return false;
                }

                return true;
            });
        } else {
            $objExcluded = $objVerified->reject(fn (array $arrRow) => $arrRow['listing']->isQrEnabled());
        }

        // Neutral on purpose: the eligibility check answers only yes or no,
        // so no particular cause is stated.
        $strExplanation = $blnIsFrozen
            ? 'Not listed in the copy frozen when PTO verified the report'
            : 'Not eligible under the current QR check-in eligibility rule';

        return [
            'late' => $objLate->values(),
            'excluded' => $objExcluded->map(fn (array $arrRow) => [...$arrRow, 'reason' => $strExplanation])->values(),
        ];
    } // end _totalDifferences

    /**
     * Preview A4: the municipal report in the official A4 layout — live
     * from Verified establishment reports before it is sent, or the saved
     * (and, once PTO verifies it, frozen) copy afterwards.
     */
    public function municipalPreview(Request $request, string $period): View
    {
        $objUser = $request->user();
        $dtMonth = CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth();

        $arrSummary = $this->_municipalSummary($objUser, $dtMonth, $this->_establishmentRows($objUser, $dtMonth));

        OperationLogger::exported($objUser, 'municipal_report', $objUser->mun_id, ['action' => 'preview', 'period' => $dtMonth->toDateString()]);

        return view('pdf.official-report', [
            'report' => $this->_municipalReportData($objUser, $dtMonth, $arrSummary),
            'preview' => true,
            'backUrl' => route('lgu.monthlyReports.municipal.show', $dtMonth->format('Y-m')),
            'pdfUrl' => route('lgu.monthlyReports.municipal.pdf', $dtMonth->format('Y-m')),
        ]);
    } // end municipalPreview

    /**
     * Download PDF of the municipal report — the same A4 document as the
     * preview, through the existing DomPDF setup.
     */
    public function municipalPdf(Request $request, string $period): Response
    {
        $objUser = $request->user();
        $dtMonth = CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth();

        $arrSummary = $this->_municipalSummary($objUser, $dtMonth, $this->_establishmentRows($objUser, $dtMonth));
        $arrReport = $this->_municipalReportData($objUser, $dtMonth, $arrSummary);

        OperationLogger::exported($objUser, 'municipal_report', $objUser->mun_id, ['action' => 'download_pdf', 'period' => $dtMonth->toDateString()]);

        try {
            $strFileName = $arrSummary['isSentToPto'] ? $arrReport['reference_number'] : 'Municipal-Report-'.$dtMonth->format('Y-m');

            return Pdf::loadView('pdf.official-report', ['report' => $arrReport, 'preview' => false])
                ->setPaper('a4')
                ->download("{$strFileName}.pdf");
        } catch (\Throwable $e) {
            Log::error('Failed to generate municipal report PDF.', ['exception' => $e, 'period' => $period]);

            ReportRefusal::backWith('The PDF could not be generated. Please use Print instead.', route('lgu.monthlyReports.municipal'));
        }
    } // end municipalPdf

    /**
     * Download DOT Form DTA-2M (Excel) for the month — the same
     * establishment reports as the municipal report (live from Verified
     * reports before it is sent, the saved or frozen copy afterwards).
     * Always the LGU's own municipality.
     */
    public function municipalDta(Request $request, string $period): StreamedResponse
    {
        $objUser = $request->user();
        $arrReport = $this->_availableMunicipalDtaReport($objUser, CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth());

        return DtaMunicipalReportExport::download($arrReport, $objUser, $objUser->mun_id);
    } // end municipalDta

    /**
     * Official DOT Reports: the municipality's Municipal Tourist Arrival
     * Report (DOT Form DTA-2M) for a month — the preview on the form's
     * page, PDF and Excel — with what the month's figures rest on.
     * Official only once the PTO verified the municipal report (latest
     * revision); a working copy before that. Viewing changes nothing.
     */
    public function officialReports(Request $request): View
    {
        $objUser = $request->user();
        $dtMonth = $this->resolvePeriod($request);
        $strPeriod = $dtMonth->format('Y-m');

        $arrSummary = $this->_municipalSummary($objUser, $dtMonth, $this->_establishmentRows($objUser, $dtMonth));
        $arrReport = $this->_municipalDtaReport($objUser, $dtMonth, $arrSummary);
        $blnIsAvailable = $arrReport['rows'] !== [];

        $arrGaps = [];

        if ($arrSummary['pendingCount'] > 0) {
            $arrGaps[] = "{$arrSummary['pendingCount']} establishment report(s) are not verified yet, so they are not included.";
        }

        if ($arrSummary['notSubmittedCount'] > 0) {
            $arrGaps[] = "{$arrSummary['notSubmittedCount']} establishment(s) have no report for this month. They are not listed and are not counted as zero.";
        }

        return $this->renderLgu($request, 'lgu.monthly-reports.official-reports', 'reports.officialReports', 'Official DOT Reports', [
            'periodOptions' => $this->recentMonthOptions()->mapWithKeys(fn (CarbonImmutable $dtOption) => [$dtOption->format('Y-m') => $dtOption->format('F Y')])->all(),
            'period' => $strPeriod,
            'reportStatus' => [
                'available' => $blnIsAvailable,
                'isOfficial' => $arrReport['is_official'],
                'statusLabel' => $arrSummary['status'],
                'statusTone' => $arrSummary['statusTone'],
                'message' => match (true) {
                    ! $blnIsAvailable => "There are no verified establishment reports for {$dtMonth->format('F Y')} yet.",
                    $arrReport['is_official'] => 'Official report: the PTO verified this municipal report.',
                    default => 'Working copy — not yet approved. It becomes the official report once the PTO verifies the municipal report.',
                },
                'facts' => [
                    'Municipal report status' => $arrSummary['status'],
                    'Establishment reports included' => "{$arrSummary['verifiedCount']} verified of {$arrSummary['establishmentCount']} establishments",
                    'Total visitors' => number_format($arrReport['grand_total']),
                ],
                'gaps' => $arrGaps,
                'previewUrl' => $blnIsAvailable ? route('lgu.monthlyReports.municipal.dta.preview', $strPeriod) : null,
                'pdfUrl' => $blnIsAvailable ? route('lgu.monthlyReports.municipal.dta.pdf', $strPeriod) : null,
                'excelUrl' => $blnIsAvailable ? route('lgu.monthlyReports.municipal.dta', $strPeriod) : null,
            ],
        ]);
    } // end officialReports

    /**
     * Preview of the Municipal Tourist Arrival Report on the form's page.
     */
    public function municipalDtaPreview(Request $request, string $period): View
    {
        $arrReport = $this->_availableMunicipalDtaReport($request->user(), CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth());

        return DtaFormPdf::preview(
            DtaMunicipalReportExport::document($arrReport),
            route('lgu.monthlyReports.municipal.dta.pdf', $period),
            route('lgu.monthlyReports.municipal.dta', $period),
        );
    } // end municipalDtaPreview

    /**
     * PDF of the Municipal Tourist Arrival Report — the same document as
     * the preview, logged like the Excel download.
     */
    public function municipalDtaPdf(Request $request, string $period): Response
    {
        $objUser = $request->user();
        $arrReport = $this->_availableMunicipalDtaReport($objUser, CarbonImmutable::createFromFormat('Y-m', $period)->startOfMonth());
        $strMunicipality = preg_replace('/[^A-Za-z0-9]+/', '-', $arrReport['municipality']);

        return DtaFormPdf::download(
            DtaMunicipalReportExport::document($arrReport),
            "Municipal-Tourist-Arrival-Report_{$strMunicipality}_{$period}",
            $objUser,
            'municipal_report',
            $objUser->mun_id,
            ['action' => 'export_dta2m', 'reference' => $arrReport['reference'], 'period' => $arrReport['period']->toDateString()],
        );
    } // end municipalDtaPdf

    /**
     * The month's DTA-2M data for the LGU's own municipality, official
     * only when the municipal report is PTO-verified and its latest
     * revision.
     *
     * @param  array<string, mixed>  $arrSummary  From _municipalSummary().
     * @return array<string, mixed>
     */
    private function _municipalDtaReport(User $objUser, CarbonImmutable $dtMonth, array $arrSummary): array
    {
        return DtaMunicipalReportBuilder::build(
            $this->_municipalReportData($objUser, $dtMonth, $arrSummary),
            Municipality::query()->findOrFail($objUser->mun_id)->mun_name,
            $dtMonth,
            TourismAnalytics::isOfficialMunicipalReport($arrSummary['municipalReport']),
        );
    } // end _municipalDtaReport

    /**
     * As _municipalDtaReport(), for a download or preview: a friendly
     * message back on the page when the month has no verified
     * establishment reports to show.
     *
     * @return array<string, mixed>
     */
    private function _availableMunicipalDtaReport(User $objUser, CarbonImmutable $dtMonth): array
    {
        $arrSummary = $this->_municipalSummary($objUser, $dtMonth, $this->_establishmentRows($objUser, $dtMonth));
        $arrReport = $this->_municipalDtaReport($objUser, $dtMonth, $arrSummary);

        if ($arrReport['rows'] === []) {
            ReportRefusal::backWith("There are no verified establishment reports for {$dtMonth->format('F Y')} yet.", route('lgu.monthlyReports.officialReports'));
        }

        return $arrReport;
    } // end _availableMunicipalDtaReport

    /**
     * Manual Entry (Tourism Reports -> Manual Entry): the month's Manual/Paper
     * establishments and where each one's paper report stands — Not
     * encoded, Draft, or already in the review workflow. Online iTOUR
     * establishments are not listed: they submit their own reports, and a
     * second (paper) source for the same month is never allowed.
     */
    public function manualEntryIndex(Request $request): View
    {
        $objUser = $request->user();
        $dtMonth = $this->_listPeriod($request);
        $objRows = $this->_establishmentRows($objUser, $dtMonth);

        [$objPaperRows, $objOnlineRows] = $objRows
            ->partition(fn (array $arrRow) => ! $arrRow['listing']->reportingMethod()->isOnline());

        return $this->renderLgu($request, 'lgu.monthly-reports.manual-entry-index', 'reports.manualEntry', 'Manual Entry', [
            'rows' => $objPaperRows->values(),
            'onlineCount' => $objOnlineRows->count(),
            // This office's paper drafts of establishments that have since
            // switched to Online iTOUR: they can't be submitted as they are.
            'strandedDrafts' => $objOnlineRows
                ->filter(fn (array $arrRow) => $arrRow['report']?->mar_status === MonthlyReportStatus::Draft
                    && $arrRow['report']->mar_submission_source === ReportSubmissionSource::ManualPaper)
                ->values(),
            'month' => $dtMonth,
            'monthOptions' => $this->_monthOptionsWith($dtMonth),
            'isFutureMonth' => $this->_isFutureMonth($dtMonth),
            'summary' => $this->_municipalSummary($objUser, $dtMonth, $objRows),
            'listQuery' => $this->_manualListQuery($request),
        ]);
    } // end manualEntryIndex

    /**
     * The paper-report encoding form for one Manual/Paper establishment +
     * month (Source is always Manual/Paper). A month that already has a
     * report in the workflow (digital or paper), or an establishment's own
     * digital draft, is not re-encoded here; this office's paper Draft is
     * reopened for editing instead.
     */
    public function showManualEntry(Request $objRequest, Listing $listing): View|RedirectResponse
    {
        $this->_authorizeManualEntryListing($objRequest, $listing);

        $dtmMonth = $this->resolvePeriod($objRequest);

        if ($this->_isFutureMonth($dtmMonth)) {
            return redirect()->route('lgu.monthlyReports.manualEntry.index')
                ->with('toast', "{$dtmMonth->format('F Y')} has not started yet. A paper report can't be encoded for a future month.")
                ->with('toast_tone', 'danger');
        }

        if ($listing->reportingMethod()->isOnline()) {
            return $this->_onlineEstablishmentRedirect($listing, $dtmMonth);
        }

        $objExisting = $listing->monthlyArrivalReports()->forPeriod($dtmMonth)->first();

        if ($objExisting && ! $objRequest->user()->can('editDraft', $objExisting)) {
            return redirect()->route('lgu.monthlyReports.manualEntry.index')
                ->with('toast', 'This establishment already has a report (or a draft in progress) for that month.')
                ->with('toast_tone', 'danger');
        }

        return $this->renderLgu($objRequest, 'lgu.monthly-reports.manual-entry', 'reports.manualEntry', 'Manual Entry', [
            'listing' => $listing,
            'month' => $dtmMonth,
            'report' => $objExisting,
            'fieldGroups' => ManualReportForm::groups(),
            'blnIsProvisional' => ManualReportForm::IS_PROVISIONAL,
            'summary' => $this->_municipalSummary($objRequest->user(), $dtmMonth, $this->_establishmentRows($objRequest->user(), $dtmMonth)),
            'listQuery' => $this->_manualListQuery($objRequest),
            'nextListing' => $this->_nextPaperListing($objRequest->user(), $dtmMonth, $listing),
        ]);
    }

    /**
     * Save Draft: stores the encoded paper report as a Draft (Source =
     * Manual/Paper) — creating the month's report or updating this office's
     * existing Draft. Nothing reaches the review workflow until it is
     * previewed and submitted (submit(), below), which stamps the LGU
     * encoder and submission time. One report per establishment per month
     * is kept by the unique (lst_id, mar_period_month) index.
     */
    public function storeManualEntry(Request $objRequest, Listing $listing): RedirectResponse
    {
        $this->_authorizeManualEntryListing($objRequest, $listing);

        $arrData = $objRequest->validate([
            'period_month' => ['required', 'date_format:Y-m', function (string $strAttribute, mixed $mixValue, \Closure $fnFail) {
                // "Y-m" strings compare in calendar order.
                if (is_string($mixValue) && $mixValue > CarbonImmutable::now()->format('Y-m')) {
                    $fnFail('A paper report cannot be created or saved for a future month.');
                }
            }],
            'intent' => ['nullable', 'in:draft,preview'],
            ManualReportForm::TOTAL_FIELD => ManualReportForm::totalRules(),
            ...ManualReportForm::rules(),
        ], [], ManualReportForm::attributeNames());

        $dtmMonth = CarbonImmutable::createFromFormat('Y-m', $arrData['period_month'])->startOfMonth();

        if ($listing->reportingMethod()->isOnline()) {
            return $this->_onlineEstablishmentRedirect($listing, $dtmMonth);
        }

        $objExisting = $listing->monthlyArrivalReports()->forPeriod($dtmMonth)->first();

        if ($objExisting && ! $objRequest->user()->can('editDraft', $objExisting)) {
            return back()->with('toast', "{$listing->lst_name} already has a report for {$dtmMonth->format('F Y')}.")->with('toast_tone', 'danger');
        }

        $arrBreakdownErrors = ManualReportForm::breakdownErrors($arrData, $objExisting);

        if ($arrBreakdownErrors !== []) {
            return back()->withInput()->withErrors($arrBreakdownErrors);
        }

        $arrFigures = ManualReportForm::figures($arrData, $objExisting);

        try {
            if ($objExisting) {
                $arrBefore = $objExisting->getOriginal();
                $objExisting->update($arrFigures);
                $objReport = $objExisting;

                OperationLogger::updated(
                    $objRequest->user(),
                    'monthly_arrival_report',
                    $objReport->mar_id,
                    $listing->mun_id,
                    $listing->lst_id,
                    OperationLogger::diff($arrBefore, $objReport),
                );
            } else {
                $objReport = MonthlyArrivalReport::query()->create([
                    'lst_id' => $listing->lst_id,
                    'mun_id' => $listing->mun_id,
                    'mar_period_month' => $dtmMonth->toDateString(),
                    'mar_submission_source' => ReportSubmissionSource::ManualPaper,
                    'mar_status' => MonthlyReportStatus::Draft,
                    ...$arrFigures,
                ]);

                OperationLogger::created(
                    $objRequest->user(),
                    'monthly_arrival_report',
                    $objReport->mar_id,
                    $listing->mun_id,
                    $listing->lst_id,
                    [
                        'period_month' => $dtmMonth->toDateString(),
                        'submission_source' => ReportSubmissionSource::ManualPaper->value,
                        'status' => MonthlyReportStatus::Draft->value,
                        'total_visitors' => $objReport->mar_total_visitors,
                    ],
                );
            }
        } catch (UniqueConstraintViolationException) {
            // Another report for this establishment and month was saved in the meantime.
            return back()->withInput()->with('toast', "{$listing->lst_name} already has a report for {$dtmMonth->format('F Y')}.")->with('toast_tone', 'danger');
        }

        if (($arrData['intent'] ?? 'draft') === 'preview') {
            return redirect()->route('lgu.monthlyReports.show', ['monthlyArrivalReport' => $objReport, 'view' => 'a4', ...$this->_manualListQuery($objRequest)])
                ->with('toast', 'Draft saved. Check the preview against the paper report, then submit.');
        }

        return redirect()->route('lgu.monthlyReports.manualEntry', ['listing' => $listing, 'period' => $dtmMonth->format('Y-m'), ...$this->_manualListQuery($objRequest)])
            ->with('toast', "Draft saved for {$listing->lst_name}, {$dtmMonth->format('F Y')}.");
    }

    /**
     * Submit: sends this office's paper Draft into the same review queue as
     * a digital submission (status Submitted), stamping the LGU encoder and
     * the submission time. From there it follows the identical Review ->
     * Verify -> Municipal consolidation path.
     */
    public function submit(Request $request, MonthlyArrivalReport $monthlyArrivalReport): RedirectResponse
    {
        $objUser = $request->user();
        $this->_authorizeReportScope($request, $monthlyArrivalReport);

        if ($monthlyArrivalReport->listing->reportingMethod()->isOnline()) {
            return back()
                ->with('toast', "{$monthlyArrivalReport->listing->lst_name} now reports through Online iTOUR, so this paper draft can't be submitted. Its own report for that month comes through iTOUR.")
                ->with('toast_tone', 'danger');
        }

        // Summary comment: re-checked under a row lock, so a double click or
        // a second officer submits (and logs) the draft only once.
        $objSubmitted = LockedDecision::run(
            $monthlyArrivalReport,
            fn (MonthlyArrivalReport $objLocked) => $objUser->can('submit', $objLocked),
            function (MonthlyArrivalReport $objLocked) use ($objUser): void {
                $arrBefore = $objLocked->getOriginal();

                $objLocked->update([
                    'mar_status' => MonthlyReportStatus::Submitted,
                    'mar_submitted_by' => $objUser->usr_id,
                    'mar_submitted_at' => now(),
                ]);

                OperationLogger::submitted(
                    $objUser,
                    'monthly_arrival_report',
                    $objLocked->mar_id,
                    $objLocked->mun_id,
                    OperationLogger::diff($arrBefore, $objLocked),
                    $objLocked->lst_id,
                );
            },
        );

        if ($objSubmitted === null) {
            return $this->_alreadyHandled($request, $monthlyArrivalReport);
        }

        return redirect()->route('lgu.monthlyReports.show', $this->_reportParameters($request, $monthlyArrivalReport))
            ->with('toast', 'Report submitted. Review and verify it once you have checked it against the paper report.');
    } // end submit

    /**
     * Review: the LGU opens a newly Submitted report, which moves it to For
     * Review (logged) so the establishment and PTO can see it is being
     * checked. Verify / Return for Correction are available from there.
     */
    public function startReview(Request $request, MonthlyArrivalReport $monthlyArrivalReport): RedirectResponse
    {
        $objUser = $request->user();
        $this->_authorizeReportScope($request, $monthlyArrivalReport);

        $objOpened = LockedDecision::run(
            $monthlyArrivalReport,
            fn (MonthlyArrivalReport $objLocked) => $objUser->can('startReview', $objLocked),
            function (MonthlyArrivalReport $objLocked) use ($objUser): void {
                $arrBefore = $objLocked->getOriginal();

                $objLocked->update(['mar_status' => MonthlyReportStatus::ForReview]);

                OperationLogger::updated(
                    $objUser,
                    'monthly_arrival_report',
                    $objLocked->mar_id,
                    $objLocked->mun_id,
                    $objLocked->lst_id,
                    OperationLogger::diff($arrBefore, $objLocked),
                );
            },
        );

        if ($objOpened === null) {
            return $this->_alreadyHandled($request, $monthlyArrivalReport);
        }

        return redirect()->route('lgu.monthlyReports.show', $this->_reportParameters($request, $monthlyArrivalReport));
    } // end startReview

    /**
     * Establishment report in the A4 official layout (shown in the review
     * page's "A4 Preview" tab, and printable on its own).
     */
    public function preview(Request $request, MonthlyArrivalReport $monthlyArrivalReport): View
    {
        abort_unless($request->user()->can('view', $monthlyArrivalReport), 403);

        return view('pdf.official-report', [
            'report' => OfficialReportBuilder::fromMonthlyArrivalReport($monthlyArrivalReport),
            'preview' => true,
            'pdfUrl' => route('lgu.monthlyReports.pdf', $monthlyArrivalReport),
        ]);
    } // end preview

    /**
     * Download PDF of an establishment report — the same A4 document as
     * the Report Preview, through the existing DomPDF setup.
     */
    public function pdf(Request $request, MonthlyArrivalReport $monthlyArrivalReport): Response
    {
        abort_unless($request->user()->can('view', $monthlyArrivalReport), 403);

        $arrReport = OfficialReportBuilder::fromMonthlyArrivalReport($monthlyArrivalReport);

        try {
            return Pdf::loadView('pdf.official-report', ['report' => $arrReport, 'preview' => false])
                ->setPaper('a4')
                ->download("{$arrReport['reference_number']}.pdf");
        } catch (\Throwable $e) {
            Log::error('Failed to generate establishment report PDF.', ['exception' => $e, 'report_id' => $monthlyArrivalReport->mar_id]);

            ReportRefusal::backWith('The PDF could not be generated. Please use Print instead.', route('lgu.monthlyReports.index'));
        }
    } // end pdf

    /**
     * Download DOT Form DTA-1 (Excel) of an establishment report in the
     * LGU's own municipality (a cross-municipality attempt is refused and
     * security-logged by the policy gate).
     */
    public function dtaOne(Request $request, MonthlyArrivalReport $monthlyArrivalReport): StreamedResponse
    {
        abort_unless($request->user()->can('view', $monthlyArrivalReport), 403);
        if (! DtaOneReportBuilder::isAvailableFor($monthlyArrivalReport)) {
            ReportRefusal::backWith(DtaOneReportBuilder::UNAVAILABLE_MESSAGE, route('lgu.monthlyReports.show', $monthlyArrivalReport));
        }

        return DtaOneReportExport::download($monthlyArrivalReport, $request->user());
    } // end dtaOne

    /**
     * Returns an establishment's submitted report For Correction. Remarks
     * are required and are shown to the establishment; the return (who,
     * when, why, old/new status) is recorded in operation_logs. The
     * establishment fixes its arrivals, saves the draft again, and
     * resubmits, which puts the report back to For Review.
     */
    public function returnForCorrection(Request $request, MonthlyArrivalReport $monthlyArrivalReport): RedirectResponse
    {
        $objUser = $request->user();
        $this->_authorizeReportScope($request, $monthlyArrivalReport);

        $arrData = $request->validate([
            'remarks' => ['required', 'string', 'max:2000'],
        ]);

        // A paper report is never returned (the LGU corrects it itself); a
        // report someone already decided is not returned again.
        $objReturned = LockedDecision::run(
            $monthlyArrivalReport,
            fn (MonthlyArrivalReport $objLocked) => $objUser->can('returnForCorrection', $objLocked),
            function (MonthlyArrivalReport $objLocked) use ($objUser, $arrData): void {
                $arrBefore = $objLocked->getOriginal();

                $objLocked->update([
                    'mar_status' => MonthlyReportStatus::ForCorrection,
                    'mar_remarks' => $arrData['remarks'],
                ]);

                OperationLogger::returned(
                    $objUser,
                    'monthly_arrival_report',
                    $objLocked->mar_id,
                    $arrData['remarks'],
                    $objLocked->mun_id,
                    OperationLogger::diff($arrBefore, $objLocked),
                    $objLocked->lst_id,
                );
            },
        );

        if ($objReturned === null) {
            return $this->_alreadyHandled($request, $monthlyArrivalReport, 'Only a digitally submitted report that is being reviewed can be returned for correction.');
        }

        $monthlyArrivalReport = $objReturned;
        $monthlyArrivalReport->loadMissing('listing');
        if ($monthlyArrivalReport->listing) {
            Notifier::toEstablishment(
                $monthlyArrivalReport->listing,
                'monthly-report-returned',
                "Your {$monthlyArrivalReport->mar_period_month->format('F Y')} monthly report was returned by your LGU for correction: {$arrData['remarks']}",
                route('establishment.arrivals.monthly.show', $monthlyArrivalReport),
                'ti-arrow-back-up',
            );
        }

        return redirect()->route('lgu.monthlyReports.show', $this->_reportParameters($request, $monthlyArrivalReport))
            ->with('toast', 'Report returned to the establishment for correction.');
    } // end returnForCorrection

    /**
     * Review screen: totals, source/status, and — for Digital reports —
     * the underlying Arrival rows it was aggregated from, so the LGU can
     * spot-check before verifying. Also shows this report's full audit
     * trail (every create/verify/correction) and whether it's locked from
     * further correction (its MunicipalReport has already been Approved by
     * PTO — a provincial figure PTO has accepted shouldn't change
     * retroactively outside a fresh submission).
     */
    public function show(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): View
    {
        abort_unless($objRequest->user()->can('view', $monthlyArrivalReport), 403);

        $monthlyArrivalReport->loadMissing(['listing.categoryRecord', 'submitter', 'verifier', 'arrivals', 'municipalReport']);

        // Same column-sum rule PTO enforces before it can verify the
        // municipal report — surfaced here so the LGU catches it while
        // reviewing instead of PTO bouncing the whole month later.
        $arrBalanceErrors = array_values(array_filter(
            OfficialReportBuilder::validateColumnSums(OfficialReportBuilder::breakdownRows(collect([$monthlyArrivalReport]))),
            fn (string $strError) => ! str_starts_with($strError, 'Grand Total')
        ));

        return $this->renderLgu($objRequest, 'lgu.monthly-reports.show', 'reports.monthly', 'Monthly Report', [
            'report' => $monthlyArrivalReport,
            'show' => $this->_showFilter($objRequest),
            'nextReport' => $this->_nextReportToReview($objRequest->user(), $monthlyArrivalReport),
            'listQuery' => $this->_manualListQuery($objRequest),
            'nextListing' => $monthlyArrivalReport->mar_submission_source === ReportSubmissionSource::ManualPaper
                ? $this->_nextPaperListing($objRequest->user(), CarbonImmutable::parse($monthlyArrivalReport->mar_period_month), $monthlyArrivalReport->listing)
                : null,
            'locked' => ! $objRequest->user()->can('update', $monthlyArrivalReport),
            'history' => $this->reportHistory($monthlyArrivalReport),
            'originBreakdown' => $monthlyArrivalReport->originBreakdown(),
            'activeView' => $objRequest->query('view') === 'a4' ? 'a4' : 'details',
            'balanceErrors' => $arrBalanceErrors,
            'dtaOneUrl' => DtaOneReportBuilder::isAvailableFor($monthlyArrivalReport) ? route('lgu.monthlyReports.dtaOne', $monthlyArrivalReport) : null,
        ]);
    }

    /**
     * Correction form — pre-filled with the report's current breakdown.
     * Available for both Digital and Manual/Paper reports: an establishment
     * that already submitted has no way to resubmit a month, so if its
     * figures were wrong, the LGU is the only one who can fix them (e.g.
     * after PTO returns the consolidated report for clarification).
     */
    public function edit(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): View|RedirectResponse
    {
        $this->_authorizeReportScope($objRequest, $monthlyArrivalReport);

        if (! $objRequest->user()->can('update', $monthlyArrivalReport)) {
            return $this->_alreadyHandled($objRequest, $monthlyArrivalReport, self::NOT_CORRECTABLE_MESSAGE);
        }

        $monthlyArrivalReport->loadMissing('listing');

        return $this->renderLgu($objRequest, 'lgu.monthly-reports.edit', 'reports.monthly', 'Correct Report', [
            'report' => $monthlyArrivalReport,
            'show' => $this->_showFilter($objRequest),
            'fieldGroups' => ManualReportForm::groups(),
        ]);
    }

    /**
     * Applies the correction and logs it (old values, new values, who,
     * when, and why — the reason is required). A report that was already
     * Verified reverts to ForReview, since a corrected report needs a
     * fresh verification rather than keeping a sign-off that predates the
     * correction.
     */
    public function update(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): RedirectResponse
    {
        $objUser = $objRequest->user();
        $this->_authorizeReportScope($objRequest, $monthlyArrivalReport);

        if (! $objUser->can('update', $monthlyArrivalReport)) {
            return $this->_alreadyHandled($objRequest, $monthlyArrivalReport, self::NOT_CORRECTABLE_MESSAGE);
        }

        $arrData = $objRequest->validate([
            ManualReportForm::TOTAL_FIELD => ManualReportForm::totalRules(),
            ...ManualReportForm::rules(),
            'reason' => ['required', 'string', 'max:2000'],
        ], [], ManualReportForm::attributeNames());

        // A breakdown may be partial (the rest is Not Specified) but never
        // larger than the reported total — the same rule as Manual Entry.
        $arrBreakdownErrors = ManualReportForm::breakdownErrors($arrData, $monthlyArrivalReport);

        if ($arrBreakdownErrors !== []) {
            return back()->withInput()->withErrors($arrBreakdownErrors);
        }

        $blnWasVerified = false;

        try {
            // Re-checked under a row lock: a report consolidated or returned
            // meanwhile is not silently changed.
            $objCorrected = LockedDecision::run(
                $monthlyArrivalReport,
                fn (MonthlyArrivalReport $objLocked) => $objUser->can('update', $objLocked),
                function (MonthlyArrivalReport $objLocked) use ($objUser, $arrData, &$blnWasVerified): void {
                    $blnWasVerified = $objLocked->mar_status === MonthlyReportStatus::Verified;
                    $arrBefore = $objLocked->getOriginal();

                    $objLocked->update([
                        ...ManualReportForm::figures($arrData, $objLocked),
                        ...($blnWasVerified ? ['mar_status' => MonthlyReportStatus::ForReview, 'mar_verified_by' => null, 'mar_verified_at' => null] : []),
                    ]);

                    OperationLogger::updated(
                        $objUser,
                        'monthly_arrival_report',
                        $objLocked->mar_id,
                        $objLocked->mun_id,
                        $objLocked->lst_id,
                        OperationLogger::diff($arrBefore, $objLocked),
                        $arrData['reason'],
                    );
                },
            );
        } catch (\Throwable $objException) {
            Log::error('Failed to correct the monthly arrival report.', ['exception' => $objException, 'mar_id' => $monthlyArrivalReport->mar_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        if ($objCorrected === null) {
            return $this->_alreadyHandled($objRequest, $monthlyArrivalReport, self::NOT_CORRECTABLE_MESSAGE);
        }

        $monthlyArrivalReport = $objCorrected;

        return redirect()->route('lgu.monthlyReports.show', $this->_reportParameters($objRequest, $monthlyArrivalReport))
            ->with('toast', $blnWasVerified ? 'Report corrected — re-verify before consolidating again.' : 'Report corrected.');
    }

    public function verify(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): RedirectResponse
    {
        $objUser = $objRequest->user();
        $this->_authorizeReportScope($objRequest, $monthlyArrivalReport);

        try {
            // Summary comment: only a report still For Review under the row
            // lock is verified, so two officers verifying (or one verifying
            // while another returns it) decide it once.
            $objVerified = LockedDecision::run(
                $monthlyArrivalReport,
                fn (MonthlyArrivalReport $objLocked) => $objUser->can('verify', $objLocked),
                function (MonthlyArrivalReport $objLocked) use ($objUser): void {
                    $arrBefore = $objLocked->getOriginal();

                    $objLocked->update([
                        'mar_status' => MonthlyReportStatus::Verified,
                        'mar_verified_by' => $objUser->usr_id,
                        'mar_verified_at' => now(),
                    ]);

                    OperationLogger::validated(
                        $objUser,
                        'monthly_arrival_report',
                        $objLocked->mar_id,
                        $objLocked->mun_id,
                        $objLocked->lst_id,
                        OperationLogger::diff($arrBefore, $objLocked),
                    );
                },
            );
        } catch (\Throwable $objException) {
            Log::error('Failed to verify the monthly arrival report.', ['exception' => $objException, 'mar_id' => $monthlyArrivalReport->mar_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        if ($objVerified === null) {
            return $this->_alreadyHandled($objRequest, $monthlyArrivalReport);
        }

        $monthlyArrivalReport = $objVerified;
        $monthlyArrivalReport->loadMissing('listing');
        if ($monthlyArrivalReport->listing) {
            Notifier::toEstablishment(
                $monthlyArrivalReport->listing,
                'monthly-report-verified',
                "Your {$monthlyArrivalReport->mar_period_month->format('F Y')} monthly report was verified by your LGU. It will be part of the municipal report your LGU sends to the PTO.",
                route('establishment.arrivals.monthly.show', $monthlyArrivalReport),
                'ti-circle-check',
            );
        }

        return back()->with('toast', 'Report verified.');
    }

    /**
     * Sums every Verified report for the municipality+period into a
     * MunicipalReport and submits it to PTO (status SUBMITTED) — this one
     * action covers both "consolidate" and "submit to PTO", since there is
     * no separate handoff step. Only Verified reports ever count toward the
     * total; a month with none yet cannot be consolidated.
     */
    public function consolidate(Request $objRequest): RedirectResponse
    {
        $objUser = $objRequest->user();
        $arrData = $objRequest->validate([
            'period_month' => ['required', 'date_format:Y-m'],
        ]);
        $dtmMonth = CarbonImmutable::createFromFormat('Y-m', $arrData['period_month'])->startOfMonth();

        $objVerifiedReports = MonthlyArrivalReport::query()
            ->visibleTo($objUser)
            ->forPeriod($dtmMonth)
            ->where('mar_status', MonthlyReportStatus::Verified)
            ->get();

        if ($objVerifiedReports->isEmpty()) {
            return back()->with('toast', "No verified reports for {$dtmMonth->format('F Y')} yet — nothing to consolidate.")->with('toast_tone', 'danger');
        }

        // Ready rule: every report the LGU has received must be decided
        // first. Establishments that never reported stay Not Submitted on
        // the municipal report (never counted as zero) and do not block it.
        $arrSummary = $this->_municipalSummary($objUser, $dtmMonth, $this->_establishmentRows($objUser, $dtmMonth));

        if ($arrSummary['pendingCount'] > 0) {
            return back()->with('toast', "{$arrSummary['pendingCount']} establishment report(s) for {$dtmMonth->format('F Y')} still need review or correction before submitting to PTO.")->with('toast_tone', 'danger');
        }

        $objExisting = MunicipalReport::query()
            ->where('mun_id', $objUser->mun_id)
            ->whereDate('mrp_period_start', $dtmMonth->toDateString())
            ->whereDoesntHave('supersededBy')
            ->first();

        // Pending PTO review can't be resubmitted out from under it, but a
        // Verified (APPROVED) report CAN be reopened by a fresh LGU
        // resubmission — it just goes back to For Review and is logged as a
        // reopen, not an ordinary consolidation.
        abort_if(
            $objExisting && in_array($objExisting->mrp_status, [MunicipalReport::STATUS_SUBMITTED, MunicipalReport::STATUS_REVIEWED], true),
            403,
            'This municipality already has a report pending PTO review for that month.'
        );
        $blnWasVerified = $objExisting?->isFrozen() ?? false;

        $intTotal = (int) $objVerifiedReports->sum('mar_total_visitors');

        try {
            $objMunicipalReport = DB::transaction(function () use ($objExisting, $blnWasVerified, $objUser, $dtmMonth, $intTotal, $objVerifiedReports) {
                // A Verified report's own row is frozen forever (its
                // mrp_frozen_snapshot, PDF, and verification code must never
                // change) — reopening it creates a brand-new revision row
                // instead of overwriting it. Returning a RETURNED report (or
                // consolidating for the first time) still updates/creates in
                // place as before, since neither of those is frozen.
                $objMunicipalReport = match (true) {
                    $blnWasVerified => MunicipalReport::query()->create([
                        'mrp_municipality' => $objExisting->mrp_municipality,
                        'mun_id' => $objExisting->mun_id,
                        'mrp_submitted_by' => $objUser->usr_id,
                        'mrp_period_start' => $dtmMonth->toDateString(),
                        'mrp_period_end' => $dtmMonth->endOfMonth()->toDateString(),
                        'mrp_total_arrivals' => $intTotal,
                        'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
                        'mrp_revision_number' => $objExisting->mrp_revision_number + 1,
                        'mrp_supersedes_id' => $objExisting->mrp_id,
                    ]),
                    $objExisting !== null => tap($objExisting)->update([
                        'mrp_total_arrivals' => $intTotal,
                        'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
                        'mrp_submitted_by' => $objUser->usr_id,
                        'mrp_reviewed_by' => null,
                        'mrp_reviewed_at' => null,
                    ]),
                    default => MunicipalReport::query()->create([
                        'mrp_municipality' => $objUser->usr_organization_subtitle,
                        'mun_id' => $objUser->mun_id,
                        'mrp_submitted_by' => $objUser->usr_id,
                        'mrp_period_start' => $dtmMonth->toDateString(),
                        'mrp_period_end' => $dtmMonth->endOfMonth()->toDateString(),
                        'mrp_total_arrivals' => $intTotal,
                        'mrp_status' => MunicipalReport::STATUS_SUBMITTED,
                    ]),
                };

                $objVerifiedReports->each->update(['mrp_id' => $objMunicipalReport->mrp_id]);

                return $objMunicipalReport;
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to consolidate the municipal report.', ['exception' => $objException, 'mun_id' => $objUser->mun_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        $arrNewValues = [
            'period_month' => $dtmMonth->toDateString(),
            'total_arrivals' => $intTotal,
            'source_report_count' => $objVerifiedReports->count(),
        ];

        if ($blnWasVerified) {
            OperationLogger::reopened($objUser, 'municipal_report', $objMunicipalReport->mrp_id, $objUser->mun_id, $arrNewValues);
        } else {
            OperationLogger::consolidated($objUser, 'municipal_report', $objMunicipalReport->mrp_id, $objUser->mun_id, $arrNewValues);
        }

        Notifier::toPto(
            'municipal-report-submitted',
            "{$objMunicipalReport->mrp_municipality} submitted its {$dtmMonth->format('F Y')} tourism report for review.",
            route('pto.municipalReports.show', $objMunicipalReport),
            'ti-report-analytics',
        );

        return redirect()->route('lgu.monthlyReports.municipal.show', $dtmMonth->format('Y-m'))
            ->with('toast', "{$dtmMonth->format('F Y')} municipal report submitted to PTO.");
    }

    /**
     * The "Needs action" tab: establishment reports from every month
     * waiting for this LGU's review or verification, newest month first.
     *
     * @return array<int, array<string, string>>
     */
    private function _needsActionRows(ActionRequiredService $objActionRequired, User $objUser): array
    {
        return $objActionRequired->lguEstablishmentReportsQuery($objUser)
            ->with('listing')
            ->orderByDesc('mar_period_month')
            ->orderBy('mar_id')
            ->get()
            ->map(fn (MonthlyArrivalReport $objReport) => [
                'period' => $objReport->mar_period_month->format('F Y'),
                'title' => (string) $objReport->listing?->lst_name,
                'subtitle' => $objReport->mar_submission_source?->label(),
                'status' => $objReport->mar_status->label(),
                'tone' => $objReport->mar_status->badgeTone(),
                'href' => route('lgu.monthlyReports.show', $objReport),
                'action' => $objReport->mar_status === MonthlyReportStatus::Submitted ? 'Open for review' : 'Review & verify',
            ])
            ->all();
    } // end _needsActionRows

    /**
     * WHO may act: a report of this LGU's own municipality that it may see.
     * Anything else is a genuine 403 (recorded as a denied access). Whether
     * the report's status still allows the action is checked separately,
     * under a row lock, and answered with _alreadyHandled().
     */
    private function _authorizeReportScope(Request $objRequest, MonthlyArrivalReport $objReport): void
    {
        abort_unless($objRequest->user()->can('view', $objReport), 403);
    } // end _authorizeReportScope

    /**
     * The friendly answer when a report changed before this decision could
     * be applied (someone else decided first, or the page was out of date):
     * nothing was changed, and the officer sees its current status.
     */
    private function _alreadyHandled(Request $objRequest, MonthlyArrivalReport $objReport, ?string $strMessage = null): RedirectResponse
    {
        $objCurrent = $objReport->fresh() ?? $objReport;
        $strStatus = $objCurrent->mar_status->label();
        $blnCanStillOpen = $objRequest->user()->can('view', $objCurrent);

        $objRedirect = $blnCanStillOpen
            ? redirect()->route('lgu.monthlyReports.show', $this->_reportParameters($objRequest, $objCurrent))
            : redirect()->route('lgu.monthlyReports.index');

        return $objRedirect
            ->with('toast', $strMessage ?? "This report was already handled — it is now {$strStatus}. Nothing was changed.")
            ->with('toast_tone', 'warning');
    } // end _alreadyHandled

    private function _showFilter(Request $objRequest): ?string
    {
        $strShow = $objRequest->query('show');

        return in_array($strShow, self::SHOW_FILTERS, true) ? $strShow : null;
    } // end _showFilter

    /**
     * @return array<string, mixed> Route parameters for one report, with the list filter.
     */
    private function _reportParameters(Request $objRequest, MonthlyArrivalReport $objReport): array
    {
        return ['monthlyArrivalReport' => $objReport, 'show' => $this->_showFilter($objRequest), ...$this->_manualListQuery($objRequest)];
    } // end _reportParameters

    /**
     * Read-only: the next report of the same month in this LGU's
     * municipality still awaiting its decision — unopened (Submitted) ones
     * first, then those already For Review. Within each, by establishment
     * name, wrapping round to the first; NULL when none is waiting.
     */
    private function _nextReportToReview(User $objUser, MonthlyArrivalReport $objCurrent): ?MonthlyArrivalReport
    {
        $objWaiting = MonthlyArrivalReport::query()
            ->visibleTo($objUser)
            ->forPeriod(CarbonImmutable::parse($objCurrent->mar_period_month))
            ->whereIn('mar_status', MonthlyReportStatus::awaitingReview())
            ->whereKeyNot($objCurrent->mar_id)
            ->with('listing')
            ->get()
            ->sortBy(fn (MonthlyArrivalReport $objReport) => mb_strtolower((string) $objReport->listing?->lst_name))
            ->values();

        [$objUnopened, $objOpened] = $objWaiting->partition(fn (MonthlyArrivalReport $objReport) => $objReport->mar_status === MonthlyReportStatus::Submitted);
        $objCandidates = $objUnopened->isNotEmpty() ? $objUnopened : $objOpened;
        $strCurrentName = mb_strtolower((string) $objCurrent->listing?->lst_name);

        return $objCandidates->first(fn (MonthlyArrivalReport $objReport) => mb_strtolower((string) $objReport->listing?->lst_name) > $strCurrentName)
            ?? $objCandidates->first();
    } // end _nextReportToReview

    /**
     * The list pages' reporting month: ?period=Y-m, else last month (the one
     * due).
     */
    private function _listPeriod(Request $objRequest): CarbonImmutable
    {
        $strPeriod = $objRequest->query('period');

        return is_string($strPeriod) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $strPeriod) === 1
            ? $this->resolvePeriod($objRequest)
            : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
    } // end _listPeriod

    /**
     * The recent months, plus the viewed one however old.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function _monthOptionsWith(CarbonImmutable $dtMonth): Collection
    {
        return $this->recentMonthOptions()
            ->push($dtMonth)
            ->unique(fn (CarbonImmutable $dtOption) => $dtOption->format('Y-m'))
            ->sortByDesc(fn (CarbonImmutable $dtOption) => $dtOption->format('Y-m'))
            ->values();
    } // end _monthOptionsWith

    private function _isFutureMonth(CarbonImmutable $dtMonth): bool
    {
        return $dtMonth->greaterThan(CarbonImmutable::now()->startOfMonth());
    } // end _isFutureMonth

    /**
     * The Manual Entry list's filter and search, to carry between its pages.
     *
     * @return array{list?: string, q?: string}
     */
    private function _manualListQuery(Request $objRequest): array
    {
        $strList = $objRequest->query('list');
        $strSearch = $objRequest->query('q');

        return array_filter([
            'list' => in_array($strList, self::MANUAL_LIST_FILTERS, true) ? $strList : null,
            'q' => is_string($strSearch) ? mb_substr(trim($strSearch), 0, 100) : null,
        ], fn (?string $strValue) => $strValue !== null && $strValue !== '');
    } // end _manualListQuery

    /**
     * Read-only: the next Manual/Paper establishment of this LGU with no
     * report at all for the month, by name after the current one, wrapping
     * round; NULL when none is left or the month hasn't started.
     */
    private function _nextPaperListing(User $objUser, CarbonImmutable $dtMonth, Listing $objCurrent): ?Listing
    {
        if ($this->_isFutureMonth($dtMonth)) {
            return null;
        }

        $objWaiting = $this->_establishmentRows($objUser, $dtMonth)
            ->filter(fn (array $arrRow) => ! $arrRow['listing']->reportingMethod()->isOnline()
                && $arrRow['listing']->lst_category !== 'destinations'
                && $arrRow['report'] === null
                && ! $arrRow['draftInProgress']
                && $arrRow['listing']->lst_id !== $objCurrent->lst_id)
            ->pluck('listing')
            ->sortBy(fn (Listing $objListing) => mb_strtolower($objListing->lst_name))
            ->values();
        $strCurrentName = mb_strtolower($objCurrent->lst_name);

        return $objWaiting->first(fn (Listing $objListing) => mb_strtolower($objListing->lst_name) > $strCurrentName)
            ?? $objWaiting->first();
    } // end _nextPaperListing

    /**
     * Manual Entry is for the LGU's own establishments only: another
     * municipality's is 403 (security-logged), a destination is 404.
     */
    private function _authorizeManualEntryListing(Request $request, Listing $listing): void
    {
        $this->authorizeOwnMunicipality($request, $listing);
        abort_if($listing->lst_category === 'destinations', 404);
    } // end _authorizeManualEntryListing

    /**
     * An Online iTOUR establishment submits its own report; encoding a
     * paper one too would give the month two sources.
     */
    private function _onlineEstablishmentRedirect(Listing $listing, CarbonImmutable $dtMonth): RedirectResponse
    {
        return redirect()->route('lgu.monthlyReports.manualEntry.index', ['period' => $dtMonth->format('Y-m')])
            ->with('toast', "{$listing->lst_name} reports through Online iTOUR, so it submits its own monthly report. Manual Entry is only for Manual/Paper establishments.")
            ->with('toast_tone', 'danger');
    } // end _onlineEstablishmentRedirect

    /**
     * The municipality's establishments (destinations never report).
     *
     * @return Collection<int, Listing>
     */
    private function _establishments(User $objUser): Collection
    {
        return Listing::query()
            ->visibleTo($objUser)
            // A destination records arrivals and submits its own monthly
            // report (Listing::requiresArrivalRecords()), so it is listed once
            // it has a report; otherwise its report would be dropped from the
            // municipal counts and the LGU could never submit to PTO.
            ->where(fn ($objQuery) => $objQuery
                ->where('lst_category', '!=', 'destinations')
                ->orWhereHas('monthlyArrivalReports'))
            ->with('categoryRecord')
            ->withExists('monthlyArrivalReports')
            ->orderBy('lst_name')
            ->get()
            ->reject(function (Listing $objListing): bool {
                // Decision R5 (2026-12-08): hide only an establishment whose
                // category is explicitly set to need no arrival records. A
                // missing category is not a reason to hide it, and one that
                // already has a report stays listed so the report still counts.
                $blnCategoryNeedsNoRecords = $objListing->categoryRecord !== null
                    && ! $objListing->categoryRecord->cat_is_qr_enabled
                    && $objListing->lst_category !== 'destinations';
                // Decision Q2 (2026-12-09): an Archived listing no longer
                // reports, so it is listed only while it has a report.
                $blnIsArchived = $objListing->lst_status === 'Archived';
                $blnIsHiddenWithoutReports = $blnCategoryNeedsNoRecords || $blnIsArchived;

                return $blnIsHiddenWithoutReports && ! $objListing->monthly_arrival_reports_exists;
            })
            ->values();
    } // end _establishments

    /**
     * One row per establishment for the month with its report and display
     * status. Establishments with no report show "Not Submitted" — a
     * display-only state, never written to the database, and never zero.
     *
     * @param  ?Collection<int, Listing>  $objEstablishments  Preloaded list, to avoid re-querying per month.
     * @return Collection<int, array{listing: Listing, report: ?MonthlyArrivalReport, status: string, draftInProgress: bool}>
     */
    private function _establishmentRows(User $objUser, CarbonImmutable $dtMonth, ?Collection $objEstablishments = null): Collection
    {
        $objEstablishments ??= $this->_establishments($objUser);

        $objReportsByListing = MonthlyArrivalReport::query()
            ->visibleTo($objUser)
            ->forPeriod($dtMonth)
            ->with(['submitter', 'verifier'])
            ->get()
            ->keyBy('lst_id');

        // Rows needing LGU attention surface at the top of the table.
        $arrStatusPriority = ['Not Submitted' => 0, 'Draft' => 1, 'Submitted' => 2, 'For Review' => 3, 'For Correction' => 4, 'Verified' => 5];

        return $objEstablishments->map(function (Listing $objListing) use ($objReportsByListing, $objUser) {
            $objReport = $objReportsByListing->get($objListing->lst_id);

            // An establishment's unsubmitted Draft is owner-only (see
            // MonthlyArrivalReportPolicy::view()), so it reads as Not
            // Submitted here — flagged only so the row doesn't offer a
            // Manual Entry link that would collide with that draft.
            $blnIsHiddenDraft = $objReport !== null && ! $objUser->can('view', $objReport);

            return [
                'listing' => $objListing,
                'report' => $blnIsHiddenDraft ? null : $objReport,
                'status' => $blnIsHiddenDraft ? 'Not Submitted' : ($objReport?->mar_status->label() ?? 'Not Submitted'),
                'draftInProgress' => $blnIsHiddenDraft,
            ];
        })->sortBy(fn (array $arrRow) => $arrStatusPriority[$arrRow['status']])->values();
    } // end _establishmentRows

    /**
     * The month's municipal-report picture, shared by both tabs and the
     * Submit to PTO check so they can never disagree.
     *
     * @param  Collection<int, array{listing: Listing, report: ?MonthlyArrivalReport, status: string, draftInProgress: bool}>  $objRows
     * @return array<string, mixed>
     */
    private function _municipalSummary(User $objUser, CarbonImmutable $dtMonth, Collection $objRows): array
    {
        $objReports = $objRows->pluck('report')->filter()->values();
        $countStatus = fn (array $arrStatuses) => $objReports->filter(fn (MonthlyArrivalReport $objReport) => in_array($objReport->mar_status, $arrStatuses, true))->count();

        $objVerifiedReports = $objReports->filter(fn (MonthlyArrivalReport $objReport) => $objReport->mar_status === MonthlyReportStatus::Verified)->values();
        $intAwaitingReviewCount = $countStatus(MonthlyReportStatus::awaitingReview());
        $intForCorrectionCount = $countStatus([MonthlyReportStatus::ForCorrection]);
        $intOwnDraftCount = $countStatus([MonthlyReportStatus::Draft]);
        $intPendingCount = $intAwaitingReviewCount + $intForCorrectionCount + $intOwnDraftCount;

        $objMunicipalReport = MunicipalReport::query()
            ->with(['submitter', 'reviewer'])
            ->where('mun_id', $objUser->mun_id)
            ->whereDate('mrp_period_start', $dtMonth->toDateString())
            ->whereDoesntHave('supersededBy')
            ->first();

        $blnIsSentToPto = $objMunicipalReport !== null && $objMunicipalReport->mrp_status !== MunicipalReport::STATUS_RETURNED;
        $blnHasVerified = $objVerifiedReports->isNotEmpty();
        $blnCanSubmit = ! $blnIsSentToPto && $blnHasVerified && $intPendingCount === 0;

        [$strStatus, $strTone] = match (true) {
            $objMunicipalReport?->mrp_status === MunicipalReport::STATUS_APPROVED => ['Verified by PTO', 'success'],
            $objMunicipalReport?->mrp_status === MunicipalReport::STATUS_REVIEWED => ['For PTO Review', 'warning'],
            $objMunicipalReport?->mrp_status === MunicipalReport::STATUS_SUBMITTED => ['Submitted to PTO', 'info'],
            $objMunicipalReport?->mrp_status === MunicipalReport::STATUS_RETURNED => ['Returned by PTO', 'danger'],
            $intPendingCount > 0 => ['Pending Establishment Reviews', 'warning'],
            $blnHasVerified => ['Ready for Submission', 'success'],
            default => ['No Verified Reports', 'neutral'],
        };

        return [
            'establishmentCount' => $objRows->count(),
            'notSubmittedCount' => $objRows->whereNull('report')->count(),
            'awaitingReviewCount' => $intAwaitingReviewCount,
            'forCorrectionCount' => $intForCorrectionCount,
            'verifiedCount' => $objVerifiedReports->count(),
            'submittedCount' => $intAwaitingReviewCount + $intForCorrectionCount + $objVerifiedReports->count(),
            'pendingCount' => $intPendingCount,
            'verifiedReports' => $objVerifiedReports,
            'verifiedTotal' => (int) $objVerifiedReports->sum('mar_total_visitors'),
            'municipalReport' => $objMunicipalReport,
            'isSentToPto' => $blnIsSentToPto,
            'canSubmit' => $blnCanSubmit,
            'status' => $strStatus,
            'statusTone' => $strTone,
        ];
    } // end _municipalSummary

    /**
     * Official Report data for the month's municipal report: the saved copy
     * once it has been sent to PTO (frozen snapshot once PTO verified it),
     * otherwise a live consolidation of the Verified establishment reports
     * — including after PTO returns it, since that is what will be resent.
     *
     * @param  array<string, mixed>  $arrSummary  From _municipalSummary().
     * @return array<string, mixed>
     */
    private function _municipalReportData(User $objUser, CarbonImmutable $dtMonth, array $arrSummary): array
    {
        $objMunicipalReport = $arrSummary['municipalReport'];

        if ($arrSummary['isSentToPto']) {
            return $objMunicipalReport->isFrozen() && $objMunicipalReport->mrp_frozen_snapshot
                ? $objMunicipalReport->mrp_frozen_snapshot
                : OfficialReportBuilder::fromMunicipalReport($objMunicipalReport);
        }

        return OfficialReportBuilder::fromLiveConsolidation(
            Municipality::query()->findOrFail($objUser->mun_id),
            $dtMonth,
            $arrSummary['verifiedReports'],
            $objUser->usr_name,
            $objUser->usr_role?->title(),
        );
    } // end _municipalReportData

    private function resolvePeriod(Request $objRequest): CarbonImmutable
    {
        $strPeriod = $objRequest->query('period');

        if (is_string($strPeriod) && preg_match('/^\d{4}-\d{2}$/', $strPeriod)) {
            return CarbonImmutable::createFromFormat('Y-m', $strPeriod)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /**
     * @return Collection<int, CarbonImmutable>
     */
    private function recentMonthOptions(): Collection
    {
        return collect(range(0, 11))
            ->map(fn (int $intIndex) => CarbonImmutable::now()->subMonthsNoOverflow($intIndex)->startOfMonth());
    }
}
