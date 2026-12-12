<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Handles the Establishment role's arrival records — the Record
 * Arrival form (Manual Entry, aligned with DOT Form DTA-1), the Arrival
 * Records list with QR Check-in verification (Edit on Behalf, Approve,
 * Return for Correction, Resubmit), and the monthly reports built from
 * verified arrivals.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Establishment;

use App\Enums\ArrivalResidence;
use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Exports\DtaFormPdf;
use App\Exports\DtaOneReportExport;
use App\Http\Requests\SaveArrivalRequest;
use App\Models\Arrival;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\OperationLog;
use App\Models\User;
use App\Notifications\MonthlyArrivalReportSubmittedToLgu;
use App\Services\ActionRequiredService;
use App\Services\ArrivalRecorder;
use App\Support\DtaOneReportBuilder;
use App\Support\MonthlyReportReminder;
use App\Support\OfficialReportBuilder;
use App\Support\OperationLogger;
use App\Support\ReportRefusal;
use App\Support\SecurityLogger;
use App\Support\TourismAnalytics;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArrivalsController extends EstablishmentController
{
    /** Arrival Records rows per page. */
    private const RECORDS_PER_PAGE = 15;

    /**
     * Record Arrival: the two-column, Alpine.js-driven Manual Entry form —
     * required reported total plus the optional DTA-1 residence breakdown,
     * with a live Registration Summary.
     */
    public function record(Request $objRequest): View
    {
        $objListing = $this->ensureArrivalRecordsRequired($objRequest);
        $dtPeriod = $this->_openPastPeriod($objListing, $objRequest->query('period'));

        return $this->renderEstablishment($objRequest, 'establishment.arrivals.record', 'arrivals.record', 'Record Arrival', [
            ...$this->_establishmentContext($objListing),
            'period' => $dtPeriod,
            'periodReport' => $dtPeriod ? $objListing->monthlyArrivalReports()->forPeriod($dtPeriod)->first() : null,
            'arrival' => null,
            'formAction' => route('establishment.arrivals.store'),
            'pendingTodayCount' => $objListing->arrivals()
                ->where('arr_source', ArrivalSource::SelfCheckin->value)
                ->where('arr_status', ArrivalStatus::Pending->value)
                ->whereDate('arr_date', now()->toDateString())
                ->count(),
        ]);
    }

    /**
     * Submits the Record Arrival form (called via fetch by arrivalForm() in
     * resources/js/establishment.js, which then shows a toast rather than
     * reloading the page). A Manual Entry is saved as Recorded — counted
     * toward the month's verified total right away. The form's
     * submissionKey makes a repeated submit return the existing record
     * instead of counting the group twice.
     */
    public function store(SaveArrivalRequest $objRequest, ArrivalRecorder $arrivalRecorder): JsonResponse
    {
        $objListing = $this->ensureArrivalRecordsRequired($objRequest);
        $arrData = $objRequest->validated();

        try {
            $arrResult = $arrivalRecorder->recordOnce($objListing, $arrData, ArrivalSource::Staff, $objRequest->user()->usr_id, $arrData['date']);
        } catch (\Throwable $objException) {
            Log::error('Failed to record arrival.', ['exception' => $objException, 'listing_id' => $objListing->lst_id]);

            return response()->json(['message' => 'Something went wrong while recording the arrival. Please try again.'], 500);
        }

        if ($arrResult['arrival'] === null) {
            return response()->json(['message' => "Couldn't save this arrival — please reload the page and try again."], 422);
        }

        if (! $arrResult['duplicate']) {
            $objArrival = $arrResult['arrival'];

            OperationLogger::created($objRequest->user(), 'arrival', $objArrival->arr_id, $objListing->mun_id, $objListing->lst_id, [
                'source' => ArrivalSource::Staff->value,
                'status' => ArrivalStatus::Recorded->value,
                'date' => $objArrival->arr_date->toDateString(),
                'visit_type' => $objArrival->arr_visit_type,
                'total_visitors' => $objArrival->arr_party_size,
            ]);
        }

        return response()->json([
            'message' => $arrResult['duplicate'] ? 'This arrival was already recorded.' : 'Arrival recorded.',
            'duplicate' => $arrResult['duplicate'],
        ]);
    }

    /**
     * Arrival Records: this establishment's arrivals (Manual Entries and QR
     * Check-ins), filtered, searched and paginated on the server — scoped to
     * the account's own lst_id, never a client-side filter over other rows.
     * Summary cards count records, not visitors.
     */
    public function index(Request $objRequest): View
    {
        $objListing = $this->ensureArrivalRecordsRequired($objRequest);
        $arrFilters = $this->_recordFilters($objRequest);

        $objRecords = $this->_filteredArrivals($objListing, $arrFilters)
            ->with(['recorder', 'verifier'])
            ->orderByDesc('arr_date')
            ->orderByDesc('arr_id')
            ->paginate(self::RECORDS_PER_PAGE)
            ->withQueryString();

        $this->_preloadPeriodLocks($objListing, $objRecords->getCollection());

        return $this->renderEstablishment($objRequest, 'establishment.arrivals.index', 'arrivals.index', 'Arrival Records', [
            ...$this->_establishmentContext($objListing),
            'records' => $objRecords,
            'filters' => $arrFilters,
            'summary' => $this->_recordSummary($objListing),
            'statusOptions' => ArrivalStatus::filterOptions(),
            'history' => $this->_historyFor($objRecords->getCollection()),
            'overlaps' => $this->_possibleOverlaps($objListing, $objRecords->getCollection()),
        ]);
    }

    /**
     * Edit form: the Record Arrival form pre-filled with the record —
     * Manual Entry edit, or Edit on Behalf of a tourist's QR Check-in.
     */
    public function edit(Request $objRequest, Arrival $arrival): View|RedirectResponse
    {
        $objListing = $this->_ownListing($objRequest);
        $this->_authorizeOwnArrival($objRequest, $arrival, 'edit');

        if (! $objRequest->user()->can('update', $arrival)) {
            return redirect()->route('establishment.arrivals.index')
                ->with('toast', "{$arrival->displayId()} can no longer be edited — its month's report has been submitted.")
                ->with('toast_tone', 'danger');
        }

        return $this->renderEstablishment($objRequest, 'establishment.arrivals.record', 'arrivals.index', 'Edit Arrival', [
            ...$this->_establishmentContext($objListing),
            'arrival' => $arrival,
            'formAction' => route('establishment.arrivals.update', $arrival),
            'pendingTodayCount' => 0,
        ]);
    }

    /**
     * Saves a correction to the existing record (never a new record), with
     * the reason logged next to the old and new values — the original
     * tourist-submitted values stay traceable in the operation log. Saving
     * never approves; an approved QR Check-in goes back to Pending.
     */
    public function update(SaveArrivalRequest $objRequest, Arrival $arrival, ArrivalRecorder $arrivalRecorder): JsonResponse
    {
        $objListing = $this->_ownListing($objRequest);
        $arrData = $objRequest->validated();
        $arrBefore = $arrival->getOriginal();

        try {
            $arrivalRecorder->applyCorrection($arrival, $arrData);
        } catch (\Throwable $objException) {
            Log::error('Failed to correct arrival.', ['exception' => $objException, 'arrival_id' => $arrival->arr_id]);

            return response()->json(['message' => 'Something went wrong while saving the changes. Please try again.'], 500);
        }

        OperationLogger::updated(
            $objRequest->user(),
            'arrival',
            $arrival->arr_id,
            $objListing->mun_id,
            $objListing->lst_id,
            OperationLogger::diff($arrBefore, $arrival),
            $arrData['reason'] ?? null,
        );

        $strMessage = $arrival->isQrCheckin()
            ? "{$arrival->displayId()} updated. It still needs to be approved before it counts."
            : "{$arrival->displayId()} updated.";

        // Shown as a toast on Arrival Records, where the form redirects to.
        session()->flash('toast', $strMessage);

        return response()->json([
            'message' => $strMessage,
            'redirect' => route('establishment.arrivals.index'),
        ]);
    }

    /**
     * Approve a pending QR Check-in: staff confirm the arrival and its
     * headcount, and only then does it count. One conditional update, so a
     * repeated approval never counts it twice.
     */
    public function approve(Request $objRequest, Arrival $arrival, ArrivalRecorder $arrivalRecorder): RedirectResponse
    {
        $this->_authorizeOwnArrival($objRequest, $arrival, 'approve');

        if ($arrival->hasCountDiscrepancy()) {
            return $this->_backWithToast("{$arrival->displayId()} has a headcount that doesn't add up. Edit it first, then approve.", 'danger');
        }

        if (! $objRequest->user()->can('approve', $arrival) || ! $arrivalRecorder->approve($arrival, $objRequest->user())) {
            return $this->_backWithToast("{$arrival->displayId()} is not awaiting verification, or its month's report has been submitted.", 'danger');
        }

        OperationLogger::approved(
            $objRequest->user(),
            'arrival',
            $arrival->arr_id,
            $arrival->listing->mun_id,
            ['old' => ['arr_status' => ArrivalStatus::Pending->value], 'new' => ['arr_status' => ArrivalStatus::Approved->value, 'arr_party_size' => $arrival->arr_party_size]],
            $arrival->lst_id,
        );

        return $this->_backWithToast("{$arrival->displayId()} approved — {$arrival->arr_party_size} ".str('visitor')->plural($arrival->arr_party_size).' counted.');
    }

    /**
     * Return a pending QR Check-in for correction, with a required reason.
     * A returned registration is not counted.
     */
    public function returnForCorrection(Request $objRequest, Arrival $arrival, ArrivalRecorder $arrivalRecorder): RedirectResponse
    {
        $this->_authorizeOwnArrival($objRequest, $arrival, 'returnForCorrection');

        $arrData = $objRequest->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Give a reason for returning this registration.',
        ]);

        if (! $objRequest->user()->can('returnForCorrection', $arrival) || ! $arrivalRecorder->returnForCorrection($arrival, $arrData['reason'])) {
            return $this->_backWithToast("{$arrival->displayId()} is not awaiting verification.", 'danger');
        }

        $blnIsLateForReport = $arrival->isPeriodLocked();

        OperationLogger::returned(
            $objRequest->user(),
            'arrival',
            $arrival->arr_id,
            $arrData['reason'],
            $arrival->listing->mun_id,
            ['old' => ['arr_status' => ArrivalStatus::Pending->value], 'new' => ['arr_status' => ArrivalStatus::Returned->value, 'report_already_submitted' => $blnIsLateForReport]],
            $arrival->lst_id,
        );

        if ($blnIsLateForReport) {
            return $this->_backWithToast("{$arrival->displayId()} returned for correction. It is not counted, and the {$arrival->arr_date->format('F Y')} report is unchanged. If this group must be counted, ask your LGU to correct that report.");
        }

        return $this->_backWithToast("{$arrival->displayId()} returned for correction. It won't be counted unless it is resubmitted and approved.");
    }

    /**
     * Send a corrected, returned QR Check-in back for verification.
     */
    public function resubmit(Request $objRequest, Arrival $arrival, ArrivalRecorder $arrivalRecorder): RedirectResponse
    {
        $this->_authorizeOwnArrival($objRequest, $arrival, 'resubmit');

        if (! $objRequest->user()->can('resubmit', $arrival) || ! $arrivalRecorder->resubmit($arrival)) {
            return $this->_backWithToast("{$arrival->displayId()} is not returned for correction, or its month's report has been submitted.", 'danger');
        }

        OperationLogger::submitted(
            $objRequest->user(),
            'arrival',
            $arrival->arr_id,
            $arrival->listing->mun_id,
            ['old' => ['arr_status' => ArrivalStatus::Returned->value], 'new' => ['arr_status' => ArrivalStatus::Pending->value]],
            $arrival->lst_id,
        );

        return $this->_backWithToast("{$arrival->displayId()} is pending verification again.");
    }

    /**
     * The signed-in establishment account's own listing (via lst_id, never
     * a name match or a request value).
     */
    private function _ownListing(Request $objRequest): Listing
    {
        abort_if($objRequest->user()->lst_id === null, 403, 'Your account is not linked to an establishment yet.');

        return $objRequest->user()->establishment()->with('municipalityRecord')->firstOrFail();
    } // end _ownListing

    /**
     * The account's own listing, for the pages that exist only when the
     * establishment's category requires arrival records
     * (Listing::requiresArrivalRecords()): Record Arrival, Arrival Records
     * and Monthly Reports. Any other establishment gets 403 on the server;
     * its menu also hides these pages (DashboardNavigation).
     */
    private function ensureArrivalRecordsRequired(Request $objRequest): Listing
    {
        $objListing = $this->_ownListing($objRequest);
        $objListing->loadMissing('categoryRecord');
        abort_unless($objListing->requiresArrivalRecords(), 403, 'Your establishment type does not need arrival records.');

        return $objListing;
    } // end ensureArrivalRecordsRequired

    /**
     * The registered identity shown on the arrival pages — the listing's
     * own name, municipality and establishment type (not the account's
     * organization label).
     *
     * @return array{establishmentName: string, establishmentMunicipality: ?string, establishmentType: ?string, municipalityName: ?string, residenceCategories: array<int, ArrivalResidence>}
     */
    private function _establishmentContext(Listing $objListing): array
    {
        $strMunicipality = $objListing->municipalityRecord?->mun_name ?? $objListing->lst_municipality;

        return [
            'establishmentName' => $objListing->lst_name,
            'establishmentMunicipality' => $strMunicipality,
            'establishmentType' => $objListing->lst_type,
            'municipalityName' => $strMunicipality,
            'residenceCategories' => ArrivalResidence::cases(),
        ];
    } // end _establishmentContext

    /**
     * 403 for another establishment's record, security-logged (the record
     * exists but isn't this account's).
     */
    private function _authorizeOwnArrival(Request $objRequest, Arrival $objArrival, string $strAbility): void
    {
        if ($objRequest->user()->can('view', $objArrival)) {
            return;
        }

        SecurityLogger::accessDenied($objRequest->user(), "arrival_{$strAbility}", Arrival::class, $objArrival->listing?->mun_id);

        abort(403);
    } // end _authorizeOwnArrival

    private function _backWithToast(string $strMessage, string $strTone = 'success'): RedirectResponse
    {
        return back()->with('toast', $strMessage)->with('toast_tone', $strTone);
    } // end _backWithToast

    /**
     * The Arrival Records filters from the query string; anything invalid is
     * ignored rather than trusted.
     *
     * @return array{search: string, from: ?string, to: ?string, method: ?string, status: ?string, visitType: ?string}
     */
    private function _recordFilters(Request $objRequest): array
    {
        $fnDate = function (mixed $mixValue): ?string {
            $blnIsDate = is_string($mixValue) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $mixValue) === 1 && strtotime($mixValue) !== false;

            return $blnIsDate ? $mixValue : null;
        };
        $strMethod = $objRequest->query('method');
        $strStatus = $objRequest->query('status');
        $strVisitType = $objRequest->query('visitType');

        return [
            'search' => mb_substr(trim((string) $objRequest->query('search', '')), 0, 100),
            'from' => $fnDate($objRequest->query('from')),
            'to' => $fnDate($objRequest->query('to')),
            'method' => is_string($strMethod) && ArrivalSource::tryFrom($strMethod) ? $strMethod : null,
            'status' => is_string($strStatus) && ArrivalStatus::tryFrom($strStatus) ? $strStatus : null,
            'visitType' => in_array($strVisitType, ArrivalRecorder::VISIT_TYPES, true) ? $strVisitType : null,
        ];
    } // end _recordFilters

    /**
     * @param  array{search: string, from: ?string, to: ?string, method: ?string, status: ?string, visitType: ?string}  $arrFilters
     */
    private function _filteredArrivals(Listing $objListing, array $arrFilters): HasMany
    {
        $strSearch = $arrFilters['search'];
        $blnIsRecordId = preg_match('/^gr-?(\d+)$/i', $strSearch, $arrMatch) === 1;

        return $objListing->arrivals()
            ->when($strSearch !== '' && $blnIsRecordId, fn ($objQuery) => $objQuery->whereKey((int) $arrMatch[1]))
            ->when($strSearch !== '' && ! $blnIsRecordId, fn ($objQuery) => $objQuery->whereRaw('LOWER(arr_visitor_name) LIKE ?', ['%'.mb_strtolower($strSearch).'%']))
            ->when($arrFilters['from'], fn ($objQuery, string $strFrom) => $objQuery->whereDate('arr_date', '>=', $strFrom))
            ->when($arrFilters['to'], fn ($objQuery, string $strTo) => $objQuery->whereDate('arr_date', '<=', $strTo))
            ->when($arrFilters['method'], fn ($objQuery, string $strMethod) => $objQuery->where('arr_source', $strMethod))
            ->when($arrFilters['status'], fn ($objQuery, string $strStatus) => $objQuery->where('arr_status', $strStatus))
            ->when($arrFilters['visitType'], fn ($objQuery, string $strVisitType) => $objQuery->where('arr_visit_type', $strVisitType));
    } // end _filteredArrivals

    /**
     * Record counts (not visitor counts) for the summary cards, plus the
     * verified visitor headcount kept separate from them.
     *
     * @return array{total: int, pending: int, approvedQr: int, manual: int, countedVisitors: int}
     */
    private function _recordSummary(Listing $objListing): array
    {
        $objRow = $objListing->arrivals()
            ->toBase()
            ->selectRaw('
                COUNT(*) AS total_records,
                SUM(CASE WHEN arr_status = ? THEN 1 ELSE 0 END) AS pending_records,
                SUM(CASE WHEN arr_source = ? AND arr_status = ? THEN 1 ELSE 0 END) AS approved_qr_records,
                SUM(CASE WHEN arr_source = ? THEN 1 ELSE 0 END) AS manual_records
            ', [ArrivalStatus::Pending->value, ArrivalSource::SelfCheckin->value, ArrivalStatus::Approved->value, ArrivalSource::Staff->value])
            ->first();

        return [
            'total' => (int) $objRow->total_records,
            'pending' => (int) $objRow->pending_records,
            'approvedQr' => (int) $objRow->approved_qr_records,
            'manual' => (int) $objRow->manual_records,
            'countedVisitors' => (int) $objListing->arrivals()->counted()->sum('arr_party_size'),
        ];
    } // end _recordSummary

    /**
     * Sets each row's period lock from one query over the page's months.
     *
     * @param  Collection<int, Arrival>  $objArrivals
     */
    private function _preloadPeriodLocks(Listing $objListing, Collection $objArrivals): void
    {
        $objLockedMonths = $objListing->monthlyArrivalReports()
            ->get(['mar_period_month', 'mar_status'])
            ->reject(fn (MonthlyArrivalReport $objReport) => $objReport->mar_status->isEditableByOwner())
            ->map(fn (MonthlyArrivalReport $objReport) => $objReport->mar_period_month->format('Y-m'))
            ->flip();

        $objArrivals->each(fn (Arrival $objArrival) => $objArrival->setPeriodLocked($objLockedMonths->has($objArrival->arr_date->format('Y-m'))));
    } // end _preloadPeriodLocks

    /**
     * Each row's change and verification history from the operation log,
     * oldest first, in one query.
     *
     * @param  Collection<int, Arrival>  $objArrivals
     * @return Collection<int, Collection<int, OperationLog>>
     */
    private function _historyFor(Collection $objArrivals): Collection
    {
        if ($objArrivals->isEmpty()) {
            return collect();
        }

        return OperationLog::query()
            ->with('user')
            ->where('opl_entity_type', 'arrival')
            ->whereIn('opl_entity_id', $objArrivals->pluck('arr_id'))
            ->orderBy('opl_created_at')
            ->orderBy('opl_id')
            ->get()
            ->groupBy('opl_entity_id');
    } // end _historyFor

    /**
     * Possible overlaps for QR Check-ins awaiting a decision: a Manual Entry
     * on the same visit date with the same lead name or the same total. A
     * hint for staff only — the data can't prove two records are the same
     * visitors, so nothing is merged, hidden or discounted automatically.
     *
     * @param  Collection<int, Arrival>  $objArrivals
     * @return array<int, array<int, string>> arr_id => display ids of matching Manual Entries
     */
    private function _possibleOverlaps(Listing $objListing, Collection $objArrivals): array
    {
        $objOpenQr = $objArrivals->filter(fn (Arrival $objArrival) => $objArrival->isQrCheckin() && in_array($objArrival->arr_status, [ArrivalStatus::Pending, ArrivalStatus::Returned], true));

        if ($objOpenQr->isEmpty()) {
            return [];
        }

        $objDates = $objOpenQr->map(fn (Arrival $objArrival) => $objArrival->arr_date->toDateString());

        $objManualByDate = $objListing->arrivals()
            ->where('arr_source', ArrivalSource::Staff->value)
            ->whereDate('arr_date', '>=', $objDates->min())
            ->whereDate('arr_date', '<=', $objDates->max())
            ->get()
            ->groupBy(fn (Arrival $objArrival) => $objArrival->arr_date->toDateString());

        $arrOverlaps = [];

        foreach ($objOpenQr as $objQr) {
            $strQrName = mb_strtolower(trim((string) $objQr->arr_visitor_name));

            $arrMatches = $objManualByDate->get($objQr->arr_date->toDateString(), collect())
                ->filter(function (Arrival $objManual) use ($objQr, $strQrName) {
                    $strManualName = mb_strtolower(trim((string) $objManual->arr_visitor_name));
                    $blnSameName = $strQrName !== '' && $strManualName === $strQrName;

                    return $blnSameName || $objManual->arr_party_size === $objQr->arr_party_size;
                })
                ->map(fn (Arrival $objManual) => $objManual->displayId())
                ->values()
                ->all();

            if ($arrMatches !== []) {
                $arrOverlaps[$objQr->arr_id] = $arrMatches;
            }
        } // end foreach open QR check-in

        return $arrOverlaps;
    } // end _possibleOverlaps

    /**
     * One month's figures from its counted arrivals (Manual Entries and
     * approved QR Check-ins only): the total is the sum of reported group
     * totals; each breakdown sums only the values that were provided, so a
     * missing breakdown never lowers the total — the difference is the
     * "not specified" portion on the official report.
     *
     * @return array<string, int>
     */
    private function _monthFigures(Listing $objListing, CarbonImmutable $dtMonth): array
    {
        // DTA-1 residence groups: SUM() without COALESCE, so a group no
        // counted arrival recorded stays NULL (not recorded), never 0.
        $strResidenceSums = collect(ArrivalResidence::cases())
            ->flatMap(fn (ArrivalResidence $objResidence) => array_map(
                fn (string $strPart) => "SUM({$objResidence->column($strPart)}) AS {$objResidence->reportColumn($strPart)}",
                ['male', 'female', 'total']
            ))
            ->implode(', ');

        $objTotals = $objListing->arrivals()
            ->counted()
            ->inMonth($dtMonth)
            ->toBase()
            ->selectRaw('
                COALESCE(SUM(arr_party_size), 0) AS total_visitors,
                COALESCE(SUM(arr_party_male), 0) AS party_male,
                COALESCE(SUM(arr_party_female), 0) AS party_female,
                COALESCE(SUM(arr_party_local), 0) AS party_local,
                COALESCE(SUM(arr_party_foreign), 0) AS party_foreign,
            '.$strResidenceSums)
            ->first();

        return [
            'mar_party_male' => (int) $objTotals->party_male,
            'mar_party_female' => (int) $objTotals->party_female,
            'mar_party_local' => (int) $objTotals->party_local,
            'mar_party_foreign' => (int) $objTotals->party_foreign,
            'mar_total_visitors' => (int) $objTotals->total_visitors,
            ...array_map(
                fn (string $strColumn) => $objTotals->{$strColumn} === null ? null : (int) $objTotals->{$strColumn},
                array_combine(MonthlyArrivalReport::residenceColumns(), MonthlyArrivalReport::residenceColumns())
            ),
        ];
    } // end _monthFigures

    /**
     * QR Check-ins in the month still waiting for staff verification — they
     * block submitting that month's report (D5).
     */
    private function _pendingQrCount(Listing $objListing, CarbonImmutable $dtMonth): int
    {
        return $objListing->arrivals()
            ->inMonth($dtMonth)
            ->where('arr_status', ArrivalStatus::Pending->value)
            ->count();
    } // end _pendingQrCount

    /**
     * Summarises where the party came from, e.g. "Local 2 (Davao City) · Foreign 1 (Japan)".
     */
    private function describeOrigin(Arrival $objArrival): string
    {
        $arrParts = [];

        if ($objArrival->arr_party_local > 0) {
            $strPlace = $objArrival->arr_local_origin_place ?? $objArrival->arr_local_origin_scope?->value;
            $arrParts[] = 'Local '.$objArrival->arr_party_local.($strPlace ? ' ('.$strPlace.')' : '');
        }

        if ($objArrival->arr_party_foreign > 0) {
            $arrParts[] = 'Foreign '.$objArrival->arr_party_foreign
                .($objArrival->arr_foreign_country ? ' ('.$objArrival->arr_foreign_country.')' : '');
        }

        return $arrParts ? implode(' · ', $arrParts) : ($objArrival->arr_classification ?? '—');
    }

    /**
     * Monthly Reports: the establishment's one reporting workspace. A single
     * Reporting Year drives three in-page tabs — Overview (how reporting is
     * going this year), Monthly Records (every month up to now, with the
     * action each one needs: Prepare / Continue / Correct / View) and
     * Statistics (verified-only arrival figures). The report itself is
     * still prepared, reviewed and submitted through the existing Save
     * Draft -> Review -> Submit to LGU flow.
     */
    public function monthlyReports(Request $objRequest, ActionRequiredService $objActionRequired): View
    {
        $objListing = $this->ensureArrivalRecordsRequired($objRequest);

        $objReports = $objListing->monthlyArrivalReports()
            ->with(['submitter', 'verifier'])
            ->orderByDesc('mar_period_month')
            ->get();

        $arrYearOptions = TourismAnalytics::scopedYearOptions(null, $objListing->lst_id);
        $intYear = in_array((int) $objRequest->query('year'), $arrYearOptions, true) ? (int) $objRequest->query('year') : CarbonImmutable::now()->year;
        $strTab = in_array($objRequest->query('tab'), ['records', 'statistics', 'needs-action'], true) ? $objRequest->query('tab') : 'overview';

        // Monthly Records: every month of the selected year that has
        // started (newest first). A month with no report is "Not
        // Submitted" — shown, never treated as zero.
        $objReportsByMonth = $objReports->keyBy(fn (MonthlyArrivalReport $objReport) => $objReport->mar_period_month->format('Y-m'));
        $dtCurrentMonth = CarbonImmutable::now()->startOfMonth();

        $objMonths = collect(range(12, 1))
            ->map(fn (int $intMonth) => CarbonImmutable::create($intYear, $intMonth, 1))
            ->reject(fn (CarbonImmutable $dtMonth) => $dtMonth->greaterThan($dtCurrentMonth))
            ->map(fn (CarbonImmutable $dtMonth) => [
                'month' => $dtMonth,
                'report' => $objReportsByMonth->get($dtMonth->format('Y-m')),
                'isCurrentMonth' => $dtMonth->equalTo($dtCurrentMonth),
            ])
            ->values();

        return $this->renderEstablishment($objRequest, 'establishment.arrivals.monthly', 'reports.monthly', 'Monthly Reports', [
            'year' => $intYear,
            'yearOptions' => $arrYearOptions,
            'activeTab' => $strTab,
            'months' => $objMonths,
            // Needs action (decision R4): every month, the same reports as the sidebar badge.
            'needsActionCount' => $objActionRequired->countFor($objRequest->user(), 'monthly_reports'),
            'needsActionRows' => $objActionRequired->establishmentReportsQuery($objRequest->user())
                ->orderByDesc('mar_period_month')
                ->get()
                ->map(fn (MonthlyArrivalReport $objReport) => [
                    'period' => $objReport->mar_period_month->format('F Y'),
                    'title' => 'Monthly report',
                    'subtitle' => $objReport->mar_status === MonthlyReportStatus::ForCorrection
                        ? 'Returned by your LGU: '.($objReport->mar_remarks ?: 'see the remarks')
                        : 'Due on '.MonthlyReportReminder::dueDateFor($objReport->mar_period_month)->format('F j, Y'),
                    'status' => $objReport->mar_status->label(),
                    'tone' => $objReport->mar_status->badgeTone(),
                    'href' => route('establishment.arrivals.monthly.show', $objReport),
                    'action' => $objReport->mar_status === MonthlyReportStatus::ForCorrection ? 'Correct & resubmit' : 'Finish & submit',
                ])
                ->all(),
            ...$this->_attentionContext($objRequest, $objListing, $objReports),
            'overview' => $this->_reportingOverview($objListing->lst_id, $intYear, $objReports, $objRequest->boolean('compare')),
        ]);
    }

    /**
     * Read-only: last month's report (the one due on the 15th) and every
     * report, of any year, the establishment still has to finish — returned
     * first, then drafts, then last month when it isn't prepared yet.
     *
     * @param  Collection<int, MonthlyArrivalReport>  $objReports
     * @return array<string, mixed>
     */
    private function _attentionContext(Request $objRequest, Listing $objListing, Collection $objReports): array
    {
        $dtToday = CarbonImmutable::now()->startOfDay();
        $dtDueMonth = $dtToday->subMonthNoOverflow()->startOfMonth();
        $objDueReport = $objReports->first(fn (MonthlyArrivalReport $objReport) => $objReport->mar_period_month->format('Y-m') === $dtDueMonth->format('Y-m'));

        $objAttention = $objReports
            ->filter(fn (MonthlyArrivalReport $objReport) => $objRequest->user()->can('editDraft', $objReport))
            ->sortBy(fn (MonthlyArrivalReport $objReport) => ($objReport->mar_status === MonthlyReportStatus::ForCorrection ? '0' : '1').$objReport->mar_period_month->format('Y-m'))
            ->map(fn (MonthlyArrivalReport $objReport) => ['month' => CarbonImmutable::parse($objReport->mar_period_month), 'report' => $objReport])
            ->values();

        if ($objDueReport === null) {
            $objAttention->push(['month' => $dtDueMonth, 'report' => null]);
        }

        return [
            'dueMonth' => $dtDueMonth,
            'dueDate' => $dtToday->startOfMonth()->day(MonthlyReportReminder::DUE_DAY),
            'dueReport' => $objDueReport,
            'attention' => $objAttention->map(fn (array $arrRow) => [
                ...$arrRow,
                'pendingQrCount' => $this->_pendingQrCount($objListing, $arrRow['month']),
            ]),
        ];
    } // end _attentionContext

    /**
     * The past month named by ?period=Y-m that can still take arrivals;
     * NULL (record for today, as usual) for the current or a future month,
     * a bad value, or a month whose report is already submitted.
     */
    private function _openPastPeriod(Listing $objListing, mixed $mixPeriod): ?CarbonImmutable
    {
        if (! is_string($mixPeriod) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mixPeriod) !== 1) {
            return null;
        }

        $dtPeriod = CarbonImmutable::createFromFormat('!Y-m', $mixPeriod);

        if (! $dtPeriod->lessThan(CarbonImmutable::now()->startOfMonth())) {
            return null;
        }

        return Arrival::isMonthLockedFor($objListing->lst_id, $dtPeriod) ? null : $dtPeriod;
    } // end _openPastPeriod

    /**
     * The establishment's own yearly figures: report counts for the year
     * plus verified-only arrival statistics (monthly trend, highest /
     * lowest / average month, visitor classifications, and a previous-year
     * comparison that is offered only when that year has verified data).
     *
     * @param  Collection<int, MonthlyArrivalReport>  $objReports
     * @return array<string, mixed>
     */
    private function _reportingOverview(int $intListingId, int $intYear, Collection $objReports, bool $blnCompare): array
    {
        $arrFilters = ['year' => $intYear, 'month' => null, 'municipalityId' => null, 'listingId' => $intListingId, 'classification' => null];
        $objRecords = TourismAnalytics::monthlyRecords($arrFilters);
        $objPreviousRecords = TourismAnalytics::monthlyRecords([...$arrFilters, 'year' => $intYear - 1]);
        $blnHasPrevious = $objPreviousRecords->contains('hasData', true);

        $objYearReports = $objReports->filter(fn (MonthlyArrivalReport $objReport) => $objReport->mar_period_month->year === $intYear);

        return [
            'year' => $intYear,
            'records' => $objRecords,
            'summary' => TourismAnalytics::yearSummary($objRecords),
            'submittedCount' => $objYearReports->reject(fn (MonthlyArrivalReport $objReport) => $objReport->mar_status === MonthlyReportStatus::Draft)->count(),
            'verifiedCount' => $objYearReports->where('mar_status', MonthlyReportStatus::Verified)->count(),
            'forCorrectionCount' => $objYearReports->where('mar_status', MonthlyReportStatus::ForCorrection)->count(),
            'hasPrevious' => $blnHasPrevious,
            'compare' => $blnCompare && $blnHasPrevious,
            'previousRecords' => $objPreviousRecords,
            'yearComparison' => TourismAnalytics::yearComparison($objRecords, $objPreviousRecords, $intYear),
            'visitorBreakdown' => TourismAnalytics::visitorBreakdown($arrFilters),
        ];
    } // end _reportingOverview

    /**
     * Save Draft: sums one calendar month's Arrival rows (staff-logged and
     * self-checkin alike) into this establishment's MonthlyArrivalReport for
     * that month — creating it as a Draft, or recomputing an existing Draft /
     * For Correction report — and links those rows to it. Totals are always
     * computed here on the server, never typed in. A month with no recorded
     * arrivals still saves, as a zero-arrival report — a missing report is
     * never the same thing as a submitted zero one.
     */
    public function saveMonthlyDraft(Request $objRequest): RedirectResponse
    {
        $objListing = $this->ensureArrivalRecordsRequired($objRequest);

        $arrData = $objRequest->validate([
            'period_month' => ['required', 'date_format:Y-m'],
        ]);

        $dtMonth = CarbonImmutable::createFromFormat('Y-m', $arrData['period_month'])->startOfMonth();
        $objExisting = $objListing->monthlyArrivalReports()->forPeriod($dtMonth)->first();

        if ($objExisting && ! $objRequest->user()->can('editDraft', $objExisting)) {
            return back()->with('toast', "The {$dtMonth->format('F Y')} report has already been submitted and can no longer be edited.")->with('toast_tone', 'danger');
        }

        $arrFigures = $this->_monthFigures($objListing, $dtMonth);

        $arrBefore = $objExisting?->getOriginal();

        try {
            $objReport = DB::transaction(function () use ($objListing, $dtMonth, $arrFigures, $objExisting) {
                // An existing Draft / For Correction report is recomputed in
                // place (keeping its status and the LGU's remarks); otherwise
                // a new Draft is created.
                $objReport = $objExisting
                    ? tap($objExisting)->update($arrFigures)
                    : MonthlyArrivalReport::query()->create([
                        'lst_id' => $objListing->lst_id,
                        'mun_id' => $objListing->mun_id,
                        'mar_period_month' => $dtMonth->toDateString(),
                        'mar_submission_source' => ReportSubmissionSource::Digital,
                        'mar_status' => MonthlyReportStatus::Draft,
                        ...$arrFigures,
                    ]);

                // Only counted arrivals belong to the report; a row that is no
                // longer counted (returned, back to pending) or no longer in
                // this month is unlinked.
                $objListing->arrivals()
                    ->where('mar_id', $objReport->mar_id)
                    ->update(['mar_id' => null]);
                $objListing->arrivals()
                    ->counted()
                    ->inMonth($dtMonth)
                    ->update(['mar_id' => $objReport->mar_id]);

                return $objReport;
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to save monthly report draft.', ['exception' => $objException, 'listing_id' => $objListing->lst_id]);

            return back()->with('toast', 'Something went wrong while saving the draft. Please try again.')->with('toast_tone', 'danger');
        }

        if ($objExisting) {
            OperationLogger::updated(
                $objRequest->user(),
                'monthly_arrival_report',
                $objReport->mar_id,
                $objListing->mun_id,
                $objListing->lst_id,
                OperationLogger::diff($arrBefore, $objReport),
            );
        } else {
            OperationLogger::created(
                $objRequest->user(),
                'monthly_arrival_report',
                $objReport->mar_id,
                $objListing->mun_id,
                $objListing->lst_id,
                [
                    'period_month' => $dtMonth->toDateString(),
                    'submission_source' => ReportSubmissionSource::Digital->value,
                    'status' => MonthlyReportStatus::Draft->value,
                    'total_visitors' => $objReport->mar_total_visitors,
                ],
            );
        }

        return redirect()->route('establishment.arrivals.monthly.show', $objReport)
            ->with('toast', "{$dtMonth->format('F Y')} draft saved. Review it before submitting to the LGU.");
    } // end saveMonthlyDraft

    /**
     * Review step: the saved report, read-only, with Edit (record any
     * missing arrivals, then Save Draft again) and Submit to LGU. Shows the
     * LGU's remarks when the report was returned For Correction.
     */
    public function showMonthlyReport(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): View
    {
        abort_unless($objRequest->user()->can('view', $monthlyArrivalReport), 403);

        $monthlyArrivalReport->loadMissing(['submitter', 'verifier', 'listing.categoryRecord']);

        // The guest arrivals this report was added up from, so the owner
        // can check them before submitting (and later, as a record).
        $objArrivals = $monthlyArrivalReport->arrivals()->orderBy('arr_date')->orderBy('arr_id')->get();
        $dtMonth = CarbonImmutable::parse($monthlyArrivalReport->mar_period_month);
        $blnCanSubmit = $objRequest->user()->can('submit', $monthlyArrivalReport);

        return $this->renderEstablishment($objRequest, 'establishment.arrivals.monthly-show', 'reports.monthly', 'Monthly Report', [
            'report' => $monthlyArrivalReport,
            'arrivals' => $objArrivals,
            'canSubmit' => $blnCanSubmit,
            'isOutOfDate' => $blnCanSubmit && $this->_isDraftOutOfDate($monthlyArrivalReport->listing, $monthlyArrivalReport, $dtMonth),
            'returnedCount' => $blnCanSubmit ? $monthlyArrivalReport->listing->arrivals()->inMonth($dtMonth)->where('arr_status', ArrivalStatus::Returned->value)->count() : 0,
            'activeView' => $objRequest->query('view') === 'a4' ? 'a4' : 'details',
            'originBreakdown' => $monthlyArrivalReport->originBreakdown(),
            'pendingQrCount' => $this->_pendingQrCount($monthlyArrivalReport->listing, CarbonImmutable::parse($monthlyArrivalReport->mar_period_month)),
            'dtaOneUrl' => DtaOneReportBuilder::isAvailableFor($monthlyArrivalReport) ? route('establishment.arrivals.monthly.dtaOne', $monthlyArrivalReport) : null,
        ]);
    } // end showMonthlyReport

    /**
     * A4 Preview of the establishment's own report — the same official
     * document layout the LGU and PTO use (DRAFT watermark until Verified).
     */
    public function previewMonthlyReport(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): View
    {
        abort_unless($objRequest->user()->can('view', $monthlyArrivalReport), 403);

        return view('pdf.official-report', [
            'report' => OfficialReportBuilder::fromMonthlyArrivalReport($monthlyArrivalReport),
            'preview' => true,
            'pdfUrl' => route('establishment.arrivals.monthly.pdf', $monthlyArrivalReport),
        ]);
    } // end previewMonthlyReport

    /**
     * Download PDF — the same A4 document as the preview, through the
     * existing DomPDF setup.
     */
    public function downloadMonthlyReportPdf(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): Response
    {
        abort_unless($objRequest->user()->can('view', $monthlyArrivalReport), 403);

        $arrReport = OfficialReportBuilder::fromMonthlyArrivalReport($monthlyArrivalReport);

        try {
            return Pdf::loadView('pdf.official-report', ['report' => $arrReport, 'preview' => false])
                ->setPaper('a4')
                ->download("{$arrReport['reference_number']}.pdf");
        } catch (\Throwable $objException) {
            Log::error('Failed to generate monthly report PDF.', ['exception' => $objException, 'report_id' => $monthlyArrivalReport->mar_id]);

            ReportRefusal::backWith('The PDF could not be generated. Please use Print instead.', route('establishment.arrivals.monthly'));
        }
    } // end downloadMonthlyReportPdf

    /**
     * Download DOT Form DTA-1 (Excel) — the month's counted arrivals, day
     * by day, in the official template. Another establishment's report is
     * refused and security-logged.
     */
    public function downloadMonthlyReportDtaOne(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): StreamedResponse
    {
        $this->_authorizeDtaOne($objRequest, $monthlyArrivalReport);

        return DtaOneReportExport::download($monthlyArrivalReport, $objRequest->user());
    } // end downloadMonthlyReportDtaOne

    /**
     * Official DOT Reports: the establishment's Monthly Tourist Arrival
     * Report (DOT Form DTA-1) for a month it has a monthly report for —
     * the preview on the form's own page, PDF and Excel. Official once the
     * LGU verified the report, a working copy before that. Only months
     * with a monthly report are offered; a missing report is never zero.
     * Viewing changes nothing.
     */
    public function officialReports(Request $objRequest): View
    {
        $objListing = $this->_ownListing($objRequest);
        $objReports = MonthlyArrivalReport::query()
            ->where('lst_id', $objListing->lst_id)
            ->orderByDesc('mar_period_month')
            ->get()
            ->keyBy(fn (MonthlyArrivalReport $objReport) => CarbonImmutable::parse($objReport->mar_period_month)->format('Y-m'));

        $strPeriod = (string) $objRequest->query('period');
        $objReport = $objReports->get($strPeriod)
            ?? $objReports->get(CarbonImmutable::now()->subMonthNoOverflow()->format('Y-m'))
            ?? $objReports->first();

        return $this->renderEstablishment($objRequest, 'establishment.arrivals.official-reports', 'reports.officialReports', 'Official DOT Reports', [
            'periodOptions' => $objReports->map(fn (MonthlyArrivalReport $objMonthReport) => CarbonImmutable::parse($objMonthReport->mar_period_month)->format('F Y'))->all(),
            'period' => $objReport === null ? null : CarbonImmutable::parse($objReport->mar_period_month)->format('Y-m'),
            'reportStatus' => $objReport === null ? null : $this->_dtaOneStatus($objReport),
            'reportUrl' => $objReport === null ? null : route('establishment.arrivals.monthly.show', $objReport),
        ]);
    } // end officialReports

    /**
     * Preview of the Monthly Tourist Arrival Report on its A4 page.
     */
    public function previewMonthlyReportDtaOne(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): View
    {
        $this->_authorizeDtaOne($objRequest, $monthlyArrivalReport);

        return DtaFormPdf::preview(
            DtaOneReportExport::document(DtaOneReportBuilder::build($monthlyArrivalReport)),
            route('establishment.arrivals.monthly.dtaOne.pdf', $monthlyArrivalReport),
            route('establishment.arrivals.monthly.dtaOne', $monthlyArrivalReport),
        );
    } // end previewMonthlyReportDtaOne

    /**
     * PDF of the Monthly Tourist Arrival Report — the same document as the
     * preview, logged like the Excel download.
     */
    public function downloadMonthlyReportDtaOnePdf(Request $objRequest, MonthlyArrivalReport $monthlyArrivalReport): Response
    {
        $this->_authorizeDtaOne($objRequest, $monthlyArrivalReport);

        $arrReport = DtaOneReportBuilder::build($monthlyArrivalReport);

        return DtaFormPdf::download(
            DtaOneReportExport::document($arrReport),
            "{$arrReport['reference']}_Monthly-Tourist-Arrival-Report_{$arrReport['period']->format('Y-m')}",
            $objRequest->user(),
            'monthly_arrival_report',
            $monthlyArrivalReport->mun_id,
            ['action' => 'export_dta1', 'report_id' => $monthlyArrivalReport->mar_id, 'listing_id' => $monthlyArrivalReport->lst_id, 'period' => $arrReport['period']->toDateString()],
        );
    } // end downloadMonthlyReportDtaOnePdf

    /**
     * The Monthly Tourist Arrival Report may be generated only for the
     * establishment's own report (anything else is refused and
     * security-logged) that has daily arrival records (422 otherwise).
     */
    private function _authorizeDtaOne(Request $objRequest, MonthlyArrivalReport $objReport): void
    {
        if (! $objRequest->user()->can('view', $objReport)) {
            SecurityLogger::accessDenied($objRequest->user(), 'monthly_report_export', MonthlyArrivalReport::class, $objReport->mun_id);

            abort(403);
        }

        if (! DtaOneReportBuilder::isAvailableFor($objReport)) {
            ReportRefusal::backWith(DtaOneReportBuilder::UNAVAILABLE_MESSAGE, route('establishment.arrivals.monthly'));
        }
    } // end _authorizeDtaOne

    /**
     * What the Official DOT Reports page shows about one monthly report:
     * whether the form can be generated, whether it is official or a
     * working copy, and the links.
     *
     * @return array<string, mixed>
     */
    private function _dtaOneStatus(MonthlyArrivalReport $objReport): array
    {
        $blnIsAvailable = DtaOneReportBuilder::isAvailableFor($objReport);
        $blnIsOfficial = $objReport->mar_status === MonthlyReportStatus::Verified;

        return [
            'available' => $blnIsAvailable,
            'isOfficial' => $blnIsOfficial,
            'statusLabel' => $objReport->mar_status->label(),
            'statusTone' => $objReport->mar_status->badgeTone(),
            'message' => match (true) {
                ! $blnIsAvailable => DtaOneReportBuilder::UNAVAILABLE_MESSAGE,
                $blnIsOfficial => 'Official report: your LGU verified this monthly report.',
                default => 'Working copy — not yet approved. It becomes the official report once your LGU verifies this monthly report.',
            },
            'facts' => [
                'Reference' => sprintf('MAR-%06d', $objReport->mar_id),
                'Monthly report status' => $objReport->mar_status->label(),
                'Total visitors on the report' => number_format((int) $objReport->mar_total_visitors),
            ],
            'gaps' => [],
            'previewUrl' => $blnIsAvailable ? route('establishment.arrivals.monthly.dtaOne.preview', $objReport) : null,
            'pdfUrl' => $blnIsAvailable ? route('establishment.arrivals.monthly.dtaOne.pdf', $objReport) : null,
            'excelUrl' => $blnIsAvailable ? route('establishment.arrivals.monthly.dtaOne', $objReport) : null,
        ];
    } // end _dtaOneStatus

    /**
     * Submit to LGU: sends the saved Draft / For Correction report for the
     * chosen month to the LGU (status Submitted) and stamps who submitted
     * it and when; it is no longer editable by the establishment after
     * this. Submits exactly what was saved and reviewed — if arrivals were
     * recorded for that month after the draft was saved, the draft must be
     * saved and reviewed again first.
     */
    public function submitMonthlyReport(Request $objRequest): RedirectResponse
    {
        $objListing = $this->ensureArrivalRecordsRequired($objRequest);

        $arrData = $objRequest->validate([
            'period_month' => ['required', 'date_format:Y-m'],
        ]);

        $dtMonth = CarbonImmutable::createFromFormat('Y-m', $arrData['period_month'])->startOfMonth();
        $objReport = $objListing->monthlyArrivalReports()->forPeriod($dtMonth)->first();

        if (! $objReport) {
            return back()->with('toast', "Save a draft of the {$dtMonth->format('F Y')} report and review it before submitting.")->with('toast_tone', 'danger');
        }

        if (! $objRequest->user()->can('submit', $objReport)) {
            return back()->with('toast', "A report for {$dtMonth->format('F Y')} has already been submitted.")->with('toast_tone', 'danger');
        }

        $intPendingQr = $this->_pendingQrCount($objListing, $dtMonth);

        if ($intPendingQr > 0) {
            return redirect()->route('establishment.arrivals.monthly.show', $objReport)
                ->with('toast', "{$intPendingQr} QR ".str('registration')->plural($intPendingQr)." for {$dtMonth->format('F Y')} ".($intPendingQr === 1 ? 'is' : 'are').' still pending verification. Approve or return '.($intPendingQr === 1 ? 'it' : 'them').' in Arrival Records before submitting.')
                ->with('toast_tone', 'danger');
        }

        if ($this->_isDraftOutOfDate($objListing, $objReport, $dtMonth)) {
            return redirect()->route('establishment.arrivals.monthly.show', $objReport)
                ->with('toast', 'Arrivals were recorded or changed since this draft was saved. Save the draft again and review it before submitting.')
                ->with('toast_tone', 'danger');
        }

        // Summary comment: the status is re-checked under a row lock, so a
        // double click or a resent request submits (and notifies) once.
        $objSubmitted = DB::transaction(function () use ($objRequest, $objReport, $objListing) {
            $objLocked = MonthlyArrivalReport::query()->lockForUpdate()->findOrFail($objReport->mar_id);

            if (! $objLocked->mar_status->isEditableByOwner()) {
                return null;
            }

            $arrBefore = $objLocked->getOriginal();

            $objLocked->update([
                'mar_status' => MonthlyReportStatus::Submitted,
                'mar_submitted_by' => $objRequest->user()->usr_id,
                'mar_submitted_at' => now(),
            ]);

            OperationLogger::submitted(
                $objRequest->user(),
                'monthly_arrival_report',
                $objLocked->mar_id,
                $objListing->mun_id,
                OperationLogger::diff($arrBefore, $objLocked),
                $objListing->lst_id,
            );

            return $objLocked;
        });

        if ($objSubmitted === null) {
            return back()->with('toast', "A report for {$dtMonth->format('F Y')} has already been submitted.")->with('toast_tone', 'danger');
        }

        $this->_notifyLguOfSubmission($objSubmitted, $objListing);

        // Back to Monthly Records so the owner immediately sees the new status.
        return redirect()->route('establishment.arrivals.monthly', ['year' => $dtMonth->year, 'tab' => 'records'])
            ->with('toast', "{$dtMonth->format('F Y')} report submitted for LGU review.");
    }

    /**
     * Whether a saved draft no longer matches its month's counted arrivals:
     * one was added since it was saved, or the totals changed (an edit,
     * approval or return). Such a draft must be saved again before Submit.
     */
    private function _isDraftOutOfDate(Listing $objListing, MonthlyArrivalReport $objReport, CarbonImmutable $dtMonth): bool
    {
        $blnHasUnsavedArrivals = $objListing->arrivals()
            ->counted()
            ->inMonth($dtMonth)
            ->whereNull('mar_id')
            ->exists();
        // Residence figures may be NULL (not recorded), which is not 0.
        $blnFiguresChanged = collect($this->_monthFigures($objListing, $dtMonth))
            ->contains(function (?int $intValue, string $strColumn) use ($objReport) {
                $mixSaved = $objReport->getAttribute($strColumn);

                return ($mixSaved === null ? null : (int) $mixSaved) !== $intValue;
            });

        return $blnHasUnsavedArrivals || $blnFiguresChanged;
    } // end _isDraftOutOfDate

    /**
     * Tells the LGU users of the establishment's own municipality that its
     * monthly report was submitted. Only after a real transition into
     * Submitted — never for a draft save, a refresh, or an export. A
     * notification failure is logged and never undoes the submission.
     */
    private function _notifyLguOfSubmission(MonthlyArrivalReport $objReport, Listing $objListing): void
    {
        if ($objReport->mun_id === null) {
            return;
        }

        try {
            User::query()
                ->where('usr_role', UserRole::Lgu)
                ->where('mun_id', $objReport->mun_id)
                ->get()
                ->each(fn (User $objLguUser) => $objLguUser->notify(new MonthlyArrivalReportSubmittedToLgu($objReport, $objListing)));
        } catch (\Throwable $objException) {
            Log::error('Failed to notify the LGU of a monthly report submission.', ['exception' => $objException, 'mar_id' => $objReport->mar_id]);
        }
    }
}
