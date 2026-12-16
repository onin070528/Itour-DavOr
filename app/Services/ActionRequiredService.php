<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single source of truth for "what needs this user's action": the
 * records waiting for the signed-in establishment, LGU or PTO user, counted
 * one by one and limited to that user's own scope. The sidebar badges, the
 * dashboard "Needs your attention" card and the report pages' "Needs
 * action" tabs all read from here, so their numbers always agree.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Enums\ArrivalStatus;
use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\ManagingLevel;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Models\Arrival;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\MunicipalReport;
use App\Models\TourismEvent;
use App\Models\User;
use App\Policies\ImagePolicy;
use App\Support\MonthlyReportReminder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Each item is one queue: ['key', 'label', 'count', 'href', 'nav'], where
 * `nav` is the sidebar entry whose badge includes it. A record is counted
 * in one queue only. Provincial Reports and Official DOT Reports are
 * generated outputs, not approval queues, and never appear here.
 *
 * Read-only: nothing here changes a record. Results are kept for the rest
 * of the current request only (the class is bound as a scoped singleton,
 * and the memo is dropped whenever the request changes), so the badges
 * and the dashboard card on one page cost one set of queries.
 */
class ActionRequiredService
{
    /** @var array<int, array<int, array{key: string, label: string, count: int, href: string, nav: string}>> */
    private array $arrItemsByUser = [];

    /** The request the memo above belongs to. */
    private ?object $objMemoRequest = null;

    public function __construct(private readonly ImagePolicy $objImagePolicy) {}

    /**
     * The user's queues with at least one record, in display order.
     *
     * @return array<int, array{key: string, label: string, count: int, href: string, nav: string}>
     */
    public function itemsFor(User $objUser): array
    {
        $intUserId = (int) $objUser->usr_id;
        $objRequest = app()->bound('request') ? app('request') : null;

        if ($objRequest !== $this->objMemoRequest) {
            $this->arrItemsByUser = [];
            $this->objMemoRequest = $objRequest;
        }

        if (! array_key_exists($intUserId, $this->arrItemsByUser)) {
            $arrItems = match (true) {
                $objUser->isPto() => $this->_ptoItems(),
                $objUser->isLgu() => $this->_lguItems($objUser),
                $objUser->isEstablishment() => $this->_establishmentItems($objUser),
                default => [],
            };

            $this->arrItemsByUser[$intUserId] = array_values(array_filter($arrItems, fn (array $arrItem) => $arrItem['count'] > 0));
        }

        return $this->arrItemsByUser[$intUserId];
    } // end itemsFor

    /**
     * Sidebar badge counts: nav key => records waiting.
     *
     * @return array<string, int>
     */
    public function navCountsFor(User $objUser): array
    {
        $arrCounts = [];

        foreach ($this->itemsFor($objUser) as $arrItem) {
            $arrCounts[$arrItem['nav']] = ($arrCounts[$arrItem['nav']] ?? 0) + $arrItem['count'];
        }

        return $arrCounts;
    } // end navCountsFor

    /**
     * Records waiting in one queue (0 when it is empty or not this role's).
     */
    public function countFor(User $objUser, string $strKey): int
    {
        $arrItem = collect($this->itemsFor($objUser))->firstWhere('key', $strKey);

        return $arrItem['count'] ?? 0;
    } // end countFor

    /**
     * Every record waiting for this user, across queues.
     */
    public function totalFor(User $objUser): int
    {
        return (int) array_sum(array_column($this->itemsFor($objUser), 'count'));
    } // end totalFor

    /**
     * The establishment's own online (Digital) monthly reports that need
     * it: returned For Correction, or a Draft that is due (decision R2 —
     * from the 12th of the following month until it is sent). Reports the
     * LGU encodes on paper are never the establishment's to act on.
     */
    public function establishmentReportsQuery(User $objUser): Builder
    {
        $dtmLatestDuePeriod = self::latestDueDraftPeriod();

        return MonthlyArrivalReport::query()
            ->where('lst_id', $objUser->lst_id ?? 0)
            ->where('mar_submission_source', ReportSubmissionSource::Digital->value)
            ->where(fn (Builder $objStatus) => $objStatus
                ->where('mar_status', MonthlyReportStatus::ForCorrection->value)
                ->orWhere(fn (Builder $objDue) => $objDue
                    ->where('mar_status', MonthlyReportStatus::Draft->value)
                    ->whereDate('mar_period_month', '<=', $dtmLatestDuePeriod->toDateString())));
    } // end establishmentReportsQuery

    /**
     * Establishment reports in the LGU's municipality waiting for its
     * review or verification (Submitted, For Review). Drafts — including
     * paper drafts the LGU is still encoding — are not counted (D2).
     */
    public function lguEstablishmentReportsQuery(User $objUser): Builder
    {
        return MonthlyArrivalReport::query()
            ->where('mun_id', $objUser->mun_id ?? 0)
            ->whereIn('mar_status', [MonthlyReportStatus::Submitted->value, MonthlyReportStatus::ForReview->value]);
    } // end lguEstablishmentReportsQuery

    /**
     * The LGU's municipal reports the PTO returned, latest revision only.
     */
    public function lguMunicipalReportsQuery(User $objUser): Builder
    {
        return MunicipalReport::query()
            ->where('mun_id', $objUser->mun_id ?? 0)
            ->where('mrp_status', MunicipalReport::STATUS_RETURNED)
            ->whereDoesntHave('supersededBy');
    } // end lguMunicipalReportsQuery

    /**
     * Municipal reports waiting for the PTO's decision, latest revision
     * only — the same statuses MunicipalReport::isAwaitingPtoDecision()
     * accepts (SUBMITTED, and the legacy REVIEWED read the same way).
     */
    public function ptoMunicipalReportsQuery(): Builder
    {
        return MunicipalReport::query()
            ->whereIn('mrp_status', [MunicipalReport::STATUS_SUBMITTED, MunicipalReport::STATUS_REVIEWED])
            ->whereNotNull('mun_id')
            ->whereDoesntHave('supersededBy');
    } // end ptoMunicipalReportsQuery

    /**
     * The latest month whose unsent Draft is due today (decision R2): last
     * month from the 12th on, otherwise the month before. Older Drafts are
     * due too; the current month's never is.
     */
    public static function latestDueDraftPeriod(?CarbonImmutable $dtmNow = null): CarbonImmutable
    {
        $dtmToday = ($dtmNow ?? CarbonImmutable::now())->startOfDay();
        $dtmLastMonth = $dtmToday->startOfMonth()->subMonthNoOverflow();

        return MonthlyReportReminder::isDraftDue($dtmLastMonth, $dtmToday)
            ? $dtmLastMonth
            : $dtmLastMonth->subMonthNoOverflow();
    } // end latestDueDraftPeriod

    /**
     * Establishment queues: its arrivals, its online monthly reports, its
     * returned photos and its unsent change request.
     *
     * @return array<int, array{key: string, label: string, count: int, href: string, nav: string}>
     */
    private function _establishmentItems(User $objUser): array
    {
        $objListing = $objUser->lst_id !== null ? Listing::query()->with('categoryRecord')->find($objUser->lst_id) : null;

        if ($objListing === null) {
            return [];
        }

        $blnIsDestinationAccount = $objListing->lst_category === 'destinations';
        $strProfileNav = $blnIsDestinationAccount ? 'establishment.photos' : 'establishment.profile';
        $strProfileHref = route($blnIsDestinationAccount ? 'establishment.photos' : 'establishment.profile');
        $arrItems = [];

        if ($objListing->requiresArrivalRecords()) {
            $arrItems[] = $this->_item('arrivals_pending', 'QR check-ins waiting for your verification', $this->_pendingArrivalCount($objListing), route('establishment.arrivals.index', ['status' => ArrivalStatus::Pending->value]), 'arrivals');
            $arrItems[] = $this->_item('arrivals_returned', 'Returned check-ins you can correct and resend', $this->_returnedArrivalCount($objListing), route('establishment.arrivals.index', ['status' => ArrivalStatus::Returned->value]), 'arrivals');
            $arrItems[] = $this->_item('monthly_reports', 'Monthly reports to correct or submit', $this->establishmentReportsQuery($objUser)->count(), route('establishment.arrivals.monthly', ['tab' => 'needs-action']), 'reports.monthly');
        }

        $arrItems[] = $this->_item('photos_returned', 'Photos returned by a reviewer', $this->_returnedEstablishmentPhotoCount($objUser, $objListing), $strProfileHref, $strProfileNav);
        $arrItems[] = $this->_item('change_request_unsent', 'Profile changes not sent to your LGU yet', $this->_unsentChangeRequestCount($objListing), $strProfileHref, $strProfileNav);

        return $arrItems;
    } // end _establishmentItems

    /**
     * LGU queues, all within its own municipality: listings, change
     * requests, returned events, establishment reports, returned municipal
     * reports and photos. PTO-managed destinations are never counted: only
     * the PTO can act on them.
     *
     * @return array<int, array{key: string, label: string, count: int, href: string, nav: string}>
     */
    private function _lguItems(User $objUser): array
    {
        if ($objUser->mun_id === null) {
            return [];
        }

        $strDirectoryHref = route('lgu.directory.establishments');

        return [
            $this->_item('listings_lgu_review', 'Listings waiting for your review', $this->_lguListingQuery($objUser)->where('lst_status', 'FOR_LGU_REVIEW')->count(), $strDirectoryHref, 'directory'),
            $this->_item('change_requests_lgu', 'Profile change requests to review', $this->_lguChangeRequestCount($objUser), $strDirectoryHref, 'directory'),
            $this->_item('listings_returned', 'Listings returned by the PTO for correction', $this->_lguReturnedListingCount($objUser), $strDirectoryHref, 'directory'),
            $this->_item('photos_lgu_review', 'Photos waiting for your verification', $this->_lguPhotoReviewCount($objUser), route('lgu.images.index'), 'directory'),
            $this->_item('photos_returned_lgu', 'Your photos returned by the PTO', $this->_returnedLguPhotoCount($objUser), $strDirectoryHref, 'directory'),
            $this->_item('events_returned', 'Events returned by the PTO for correction', TourismEvent::query()->where('mun_id', $objUser->mun_id)->where('evt_status', TourismEvent::STATUS_FOR_CORRECTION)->count(), route('lgu.events.index', ['status' => TourismEvent::STATUS_FOR_CORRECTION]), 'events'),
            $this->_item('establishment_reports', 'Establishment reports to review or verify', $this->lguEstablishmentReportsQuery($objUser)->count(), route('lgu.monthlyReports.index', ['tab' => 'needs-action']), 'reports.monthly'),
            $this->_item('municipal_reports_returned', 'Municipal reports returned by the PTO', $this->lguMunicipalReportsQuery($objUser)->count(), route('lgu.monthlyReports.municipal', ['tab' => 'needs-action']), 'reports.municipal'),
        ];
    } // end _lguItems

    /**
     * PTO queues, province-wide.
     *
     * @return array<int, array{key: string, label: string, count: int, href: string, nav: string}>
     */
    private function _ptoItems(): array
    {
        return [
            $this->_item('listings_pto_review', 'Listings and changes waiting for your decision', Listing::query()->awaitingPtoDecision()->count(), route('pto.destinationReviews.index'), 'directory'),
            $this->_item('photos_pto_review', 'Photos waiting for your approval', EstablishmentImage::query()->awaitingPtoDecision()->count(), route('pto.directory.index', ['photos' => 'pending']), 'directory'),
            $this->_item('events_pto_review', 'Events waiting for your review', TourismEvent::query()->where('evt_status', TourismEvent::STATUS_FOR_PTO_REVIEW)->count(), route('pto.events.index', ['status' => TourismEvent::STATUS_FOR_PTO_REVIEW]), 'events'),
            // Reviewed in the existing LGU Submissions workflow.
            $this->_item('municipal_reports_pto_review', 'Municipal reports waiting for your review', $this->ptoMunicipalReportsQuery()->count(), route('pto.municipalReports.index', ['tab' => 'needs-action']), 'municipalReports'),
        ];
    } // end _ptoItems

    /**
     * QR check-ins still Pending that can still be approved: only those in
     * a month whose report is not sent yet (ArrivalPolicy::approve() — the
     * existing month lock). One left in a sent month is simply not
     * counted, so it no longer waits here.
     */
    private function _pendingArrivalCount(Listing $objListing): int
    {
        return $this->_openMonthArrivalCount($objListing, ArrivalStatus::Pending);
    } // end _pendingArrivalCount

    /**
     * Returned check-ins (older rows) the establishment can still resend:
     * only those in a month whose report is not sent yet
     * (ArrivalPolicy::resubmit() — the existing month lock,
     * Arrival::isMonthLockedFor()).
     */
    private function _returnedArrivalCount(Listing $objListing): int
    {
        return $this->_openMonthArrivalCount($objListing, ArrivalStatus::Returned);
    } // end _returnedArrivalCount

    /**
     * The listing's arrivals with $objStatus whose month's report is not
     * sent yet (Draft, For Correction, or none).
     */
    private function _openMonthArrivalCount(Listing $objListing, ArrivalStatus $objStatus): int
    {
        $arrLockedMonths = MonthlyArrivalReport::query()
            ->where('lst_id', $objListing->lst_id)
            ->whereNotIn('mar_status', [MonthlyReportStatus::Draft->value, MonthlyReportStatus::ForCorrection->value])
            ->get(['mar_period_month'])
            ->map(fn (MonthlyArrivalReport $objReport) => $objReport->mar_period_month->format('Y-m'))
            ->flip()
            ->all();

        return Arrival::query()
            ->where('lst_id', $objListing->lst_id)
            ->where('arr_status', $objStatus->value)
            ->get(['arr_date'])
            ->reject(fn (Arrival $objArrival) => isset($arrLockedMonths[$objArrival->arr_date->format('Y-m')]))
            ->count();
    } // end _openMonthArrivalCount

    /**
     * Decision R3: the establishment's own photos a reviewer returned,
     * while it may still remove them (ImagePolicy::manage(), which applies
     * manageListing() — an editable profile). Removing one clears it;
     * uploading a replacement does not.
     */
    private function _returnedEstablishmentPhotoCount(User $objUser, Listing $objListing): int
    {
        return EstablishmentImage::query()
            ->where('lst_id', $objListing->lst_id)
            ->where('img_source_role', ImageSourceRole::Establishment->value)
            ->where('img_status', ImageStatus::Rejected->value)
            ->get()
            ->each(fn (EstablishmentImage $objImage) => $objImage->setRelation('listing', $objListing))
            ->filter(fn (EstablishmentImage $objImage) => $this->objImagePolicy->manage($objUser, $objImage))
            ->count();
    } // end _returnedEstablishmentPhotoCount

    /**
     * A change request to the live profile still with the establishment
     * (stage ESTABLISHMENT): not sent to the LGU yet.
     */
    private function _unsentChangeRequestCount(Listing $objListing): int
    {
        $blnIsUnsent = $objListing->isPubliclyVisible() && $objListing->lst_pending_stage === Listing::PENDING_STAGE_ESTABLISHMENT;

        return $blnIsUnsent ? 1 : 0;
    } // end _unsentChangeRequestCount

    /**
     * The LGU's own listings it may manage: its municipality, never a
     * PTO-managed destination (Listing::isManagedByPto()).
     */
    private function _lguListingQuery(User $objUser): Builder
    {
        return $this->_whereNotManagedByPto(Listing::query()->where('mun_id', $objUser->mun_id));
    } // end _lguListingQuery

    /**
     * Listings that are not PTO-managed destinations — the query form of
     * ! Listing::isManagedByPto() (an unset managing level is the LGU).
     */
    private function _whereNotManagedByPto(Builder $objListingQuery): Builder
    {
        return $objListingQuery->where(fn (Builder $objManaged) => $objManaged
            ->where('lst_category', '!=', 'destinations')
            ->orWhereNull('lst_category')
            ->orWhereNull('lst_managing_level')
            ->orWhere('lst_managing_level', '!=', ManagingLevel::Pto->value));
    } // end _whereNotManagedByPto

    /**
     * Decision R5: establishment photos waiting for this LGU's verification
     * (EstablishmentImage::scopeAwaitingLguDecision()), never one on a
     * PTO-managed destination — those are not counted as the LGU's work.
     * The queue scope itself (and so the approval workflow) is unchanged.
     */
    private function _lguPhotoReviewCount(User $objUser): int
    {
        return EstablishmentImage::query()
            ->awaitingLguDecision($objUser)
            ->whereHas('listing', fn (Builder $objListing) => $this->_whereNotManagedByPto($objListing))
            ->count();
    } // end _lguPhotoReviewCount

    /**
     * Live listings: Published establishments and Active destinations
     * (the query form of Listing::isPubliclyVisible()).
     */
    private function _whereLive(Builder $objQuery): Builder
    {
        return $objQuery->where(fn (Builder $objLive) => $objLive
            ->where(fn (Builder $objDestination) => $objDestination->where('lst_category', 'destinations')->where('lst_status', 'Active'))
            ->orWhere(fn (Builder $objEstablishment) => $objEstablishment->where('lst_category', '!=', 'destinations')->where('lst_status', 'PUBLISHED')));
    } // end _whereLive

    /**
     * Establishment change requests with the LGU (Listing::
     * isEstablishmentRequestWithLgu()): newly sent, or sent back to the
     * LGU by the PTO. Counted here only, never also as "returned".
     */
    private function _lguChangeRequestCount(User $objUser): int
    {
        return $this->_whereLive($this->_lguListingQuery($objUser))
            ->where('lst_pending_stage', Listing::PENDING_STAGE_LGU)
            ->count();
    } // end _lguChangeRequestCount

    /**
     * Listings the PTO returned to the LGU: a returned request (For
     * Correction), or returned LGU-held changes to a live listing. Same
     * rule as Listing::scopeReturnedForCorrection() minus establishment
     * change requests, which _lguChangeRequestCount() already counts.
     */
    private function _lguReturnedListingCount(User $objUser): int
    {
        return $this->_lguListingQuery($objUser)
            ->where(fn (Builder $objReturned) => $objReturned
                ->where('lst_status', Listing::STATUS_FOR_CORRECTION)
                ->orWhere(fn (Builder $objHeld) => $this->_whereLive($objHeld)
                    ->whereNotNull('lst_review_remarks')
                    ->whereNull('lst_pending_stage')
                    ->whereNotNull('lst_pending_changes')))
            ->count();
    } // end _lguReturnedListingCount

    /**
     * Decision R5: photos the LGU uploaded that the PTO returned. The LGU
     * is the one to remove them (and upload a new one if needed), so they
     * count while it may still manage that listing's photos
     * (ImagePolicy::manageListing() — never a PTO-managed destination,
     * which the PTO fixes itself). Removing one clears it.
     */
    private function _returnedLguPhotoCount(User $objUser): int
    {
        return EstablishmentImage::query()
            ->with('listing')
            ->where('img_source_role', ImageSourceRole::Lgu->value)
            ->where('img_status', ImageStatus::Rejected->value)
            ->whereHas('listing', fn (Builder $objListing) => $objListing->where('mun_id', $objUser->mun_id))
            ->get()
            ->filter(fn (EstablishmentImage $objImage) => $objImage->listing !== null && $this->objImagePolicy->manageListing($objUser, $objImage->listing))
            ->count();
    } // end _returnedLguPhotoCount

    /**
     * One queue entry.
     *
     * @return array{key: string, label: string, count: int, href: string, nav: string}
     */
    private function _item(string $strKey, string $strLabel, int $intCount, string $strHref, string $strNav): array
    {
        return ['key' => $strKey, 'label' => $strLabel, 'count' => $intCount, 'href' => $strHref, 'nav' => $strNav];
    } // end _item
}
