<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Connects demo data to the accounts people sign in with — gives
 * each unlinked demo establishment account its listing, and moves demo
 * arrivals and reports off missing or Inactive accounts onto the active
 * PTO, LGU, and establishment accounts. Every change is written to the
 * operation log as a system action.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\MunicipalReport;
use App\Models\User;
use App\Support\OfficialReportBuilder;
use App\Support\OperationLogger;
use Database\Seeders\Concerns\RefusesProduction;
use Database\Seeders\Concerns\ResolvesDemoAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoAccountLinkSeeder extends Seeder
{
    use RefusesProduction, ResolvesDemoAccounts;

    /** The reason written on every operation-log row this seeder adds. */
    private const LOG_REASON = 'Demo data linked to its active account (DemoAccountLinkSeeder).';

    /** The remark that marks a seeded establishment monthly report. */
    private const DEMO_REPORT_REMARK = 'Demo data';

    /**
     * Demo establishment accounts that have no listing of their own, and
     * the Draft listing each one gets. Keyed by account email. The slug is
     * in TourismCatalog::DEMO_FIXTURE_SLUGS, so it is demo data everywhere.
     *
     * @var array<string, array{slug: string, name: string, municipality: string, barangay: string, type: string}>
     */
    private const ACCOUNT_LISTINGS = [
        'frontdesk@aliwagwageco.ph' => [
            'slug' => 'itour-demo-aliwagwag-eco-lodge',
            'name' => 'Aliwagwag Eco-Lodge',
            'municipality' => 'Cateel',
            'barangay' => 'Aliwagwag',
            'type' => 'Inn / Lodge',
        ],
    ];

    /**
     * Runs the repair in one transaction. Create-only for listings, and
     * narrow for links: only demo rows are touched, and only a link that
     * points at nobody or at an Inactive account is moved. A link to any
     * other account was set on purpose and is left alone, so running this
     * again changes nothing.
     */
    public function run(): void
    {
        if ($this->isRefusedInProduction('demo account links')) {
            return;
        }

        $arrCounts = DB::transaction(function () {
            $intListings = $this->_linkUnlinkedEstablishmentAccounts();
            $intArrivals = $this->_relinkArrivals();
            [$intMonthlyReports, $arrTouchedMunicipalReportIds] = $this->_relinkMonthlyReports();
            [$intMunicipalReports, $arrRelinkedMunicipalReportIds] = $this->_relinkMunicipalReports();
            $intSnapshots = $this->_rebuildFrozenSnapshots(array_unique([...$arrTouchedMunicipalReportIds, ...$arrRelinkedMunicipalReportIds]));

            return [$intListings, $intArrivals, $intMonthlyReports, $intMunicipalReports, $intSnapshots];
        });

        [$intListings, $intArrivals, $intMonthlyReports, $intMunicipalReports, $intSnapshots] = $arrCounts;

        $this->command?->info("DemoAccountLinkSeeder: {$intListings} accounts linked to a listing, {$intArrivals} arrivals, {$intMonthlyReports} establishment reports and {$intMunicipalReports} municipal reports relinked, {$intSnapshots} official report snapshots rebuilt.");
    }

    /**
     * Gives each demo establishment account in ACCOUNT_LISTINGS its Draft
     * listing (created only when the slug does not exist) and links the
     * account to it. An account that already has a listing, or a listing
     * already linked to another account, is left alone. Returns how many
     * accounts were linked.
     */
    private function _linkUnlinkedEstablishmentAccounts(): int
    {
        $intLinked = 0;
        $intAccommodationCategoryId = Category::query()->where('cat_name', 'Accommodation')->value('cat_id');

        foreach (self::ACCOUNT_LISTINGS as $strEmail => $arrFixture) {
            $objUser = User::query()
                ->where('usr_email', $strEmail)
                ->where('usr_role', UserRole::Establishment)
                ->whereNull('lst_id')
                ->first();
            $objMunicipality = Municipality::query()->where('mun_name', $arrFixture['municipality'])->first();

            if ($objUser === null || $objMunicipality === null) {
                continue;
            }

            // Draft, so this invented business is never public; it reports
            // online through the account it is linked to.
            $objListing = Listing::query()->firstOrCreate(
                ['lst_slug' => $arrFixture['slug']],
                [
                    'lst_name' => $arrFixture['name'],
                    'lst_category' => 'accommodation',
                    'lst_municipality' => $objMunicipality->mun_name,
                    'cat_id' => $intAccommodationCategoryId,
                    'lst_type' => $arrFixture['type'],
                    'mun_id' => $objMunicipality->mun_id,
                    'lst_barangay' => $arrFixture['barangay'],
                    'lst_description' => 'Demo establishment fixture — not a real establishment. Gives the demo establishment account a listing to manage and report for.',
                    'lst_status' => 'DRAFT',
                    'lst_reporting_mode' => ReportingMethod::OnlineItour,
                ]
            );

            if ($objListing->wasRecentlyCreated) {
                OperationLogger::systemCreated($objListing->auditEntityType(), $objListing->lst_id, $objListing->mun_id, $objListing->lst_id, [
                    'lst_name' => $objListing->lst_name,
                    'lst_status' => $objListing->lst_status,
                    'mun_id' => $objListing->mun_id,
                ], self::LOG_REASON);
            }

            $blnListingTaken = User::query()->where('lst_id', $objListing->lst_id)->whereKeyNot($objUser->usr_id)->exists();

            if ($blnListingTaken) {
                continue;
            }

            $arrBefore = $objUser->getOriginal();
            $objUser->forceFill(['lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id])->save();
            OperationLogger::systemUpdated('user', $objUser->usr_id, $objUser->mun_id, $objUser->lst_id, OperationLogger::diff($arrBefore, $objUser), self::LOG_REASON);
            $intLinked++;
        } // end foreach account listing

        Listing::backfillMissingUuids();

        return $intLinked;
    }

    /**
     * Front-desk (staff) arrivals with no recorder get the listing's own
     * establishment account. A real staff arrival always carries its
     * recorder, so only seeded rows match. Returns how many were relinked.
     */
    private function _relinkArrivals(): int
    {
        $intRelinked = 0;
        $objArrivals = Arrival::query()
            ->where('arr_source', 'staff')
            ->whereNull('recorded_by')
            ->with('listing')
            ->get();

        foreach ($objArrivals as $objArrival) {
            $objRecorder = $this->_establishmentAccount($objArrival->lst_id);

            if ($objRecorder === null) {
                continue;
            }

            $arrBefore = $objArrival->getOriginal();
            $objArrival->forceFill(['recorded_by' => $objRecorder->usr_id])->save();
            OperationLogger::systemUpdated('arrival', $objArrival->arr_id, $objArrival->listing?->mun_id, $objArrival->lst_id, OperationLogger::diff($arrBefore, $objArrival), self::LOG_REASON);
            $intRelinked++;
        } // end foreach arrival

        return $intRelinked;
    }

    /**
     * Seeded establishment monthly reports (remark "Demo data"):
     *  - Submitter: the listing's own establishment account (Digital), or,
     *    for a listing without one, its municipality's LGU, which encodes
     *    the paper report (Manual/Paper — the LGU then owns the report,
     *    see MonthlyArrivalReportPolicy).
     *  - Verifier: the municipality's LGU.
     * Returns how many reports changed and the municipal reports they
     * belong to, whose frozen snapshots carry these names.
     *
     * @return array{0: int, 1: list<int>}
     */
    private function _relinkMonthlyReports(): array
    {
        $intRelinked = 0;
        $arrMunicipalReportIds = [];
        $objReports = MonthlyArrivalReport::query()
            ->where('mar_remarks', self::DEMO_REPORT_REMARK)
            ->with(['submitter', 'verifier'])
            ->get();

        foreach ($objReports as $objReport) {
            $arrChanges = [];
            $objEstablishment = $this->_establishmentAccount($objReport->lst_id);
            $objLgu = $this->_activeLguAccount($objReport->mun_id);
            $objSubmitter = $objEstablishment ?? $objLgu;
            $blnMovesSubmitter = $objSubmitter !== null
                && $this->_isMissingOrInactive($objReport->submitter)
                && $objReport->mar_submitted_by !== $objSubmitter->usr_id;
            $blnMovesVerifier = $objLgu !== null
                && $this->_isMissingOrInactive($objReport->verifier)
                && $objReport->mar_verified_by !== $objLgu->usr_id;

            if ($blnMovesSubmitter) {
                $arrChanges['mar_submitted_by'] = $objSubmitter->usr_id;
                $arrChanges['mar_submission_source'] = $objEstablishment ? ReportSubmissionSource::Digital : ReportSubmissionSource::ManualPaper;
            }

            if ($blnMovesVerifier) {
                $arrChanges['mar_verified_by'] = $objLgu->usr_id;
            }

            if ($arrChanges === []) {
                continue;
            }

            $arrBefore = $objReport->getOriginal();
            $objReport->forceFill($arrChanges)->save();
            OperationLogger::systemUpdated('monthly_arrival_report', $objReport->mar_id, $objReport->mun_id, $objReport->lst_id, OperationLogger::diff($arrBefore, $objReport), self::LOG_REASON);
            $intRelinked++;

            if ($objReport->mrp_id !== null) {
                $arrMunicipalReportIds[] = $objReport->mrp_id;
            }
        } // end foreach report

        return [$intRelinked, array_values(array_unique($arrMunicipalReportIds))];
    }

    /**
     * Seeded municipal reports — every establishment report under them is
     * demo data — move their submitter to the municipality's LGU and their
     * PTO reviewer (when reviewed) to the active PTO account. Returns how
     * many changed and their ids.
     *
     * @return array{0: int, 1: list<int>}
     */
    private function _relinkMunicipalReports(): array
    {
        $arrRelinkedIds = [];
        $objPto = $this->_activePtoAccount();
        $objReports = MunicipalReport::query()
            ->whereHas('monthlyArrivalReports', fn ($objQuery) => $objQuery->where('mar_remarks', self::DEMO_REPORT_REMARK))
            ->whereDoesntHave('monthlyArrivalReports', fn ($objQuery) => $objQuery->where(fn ($objInner) => $objInner->whereNull('mar_remarks')->orWhere('mar_remarks', '!=', self::DEMO_REPORT_REMARK)))
            ->with(['submitter', 'reviewer'])
            ->get();

        foreach ($objReports as $objReport) {
            $arrChanges = [];
            $objLgu = $this->_activeLguAccount($objReport->mun_id);
            $blnMovesSubmitter = $objLgu !== null
                && $this->_isMissingOrInactive($objReport->submitter)
                && $objReport->mrp_submitted_by !== $objLgu->usr_id;
            // A report still waiting for the PTO has no reviewer, and keeps none.
            $blnMovesReviewer = $objPto !== null
                && $objReport->mrp_reviewed_by !== null
                && $this->_isMissingOrInactive($objReport->reviewer)
                && $objReport->mrp_reviewed_by !== $objPto->usr_id;

            if ($blnMovesSubmitter) {
                $arrChanges['mrp_submitted_by'] = $objLgu->usr_id;
            }

            if ($blnMovesReviewer) {
                $arrChanges['mrp_reviewed_by'] = $objPto->usr_id;
            }

            if ($arrChanges === []) {
                continue;
            }

            $arrBefore = $objReport->getOriginal();
            // Timestamps off, so the believable submission and review dates
            // the demo carries are not replaced by the repair time.
            $objReport->timestamps = false;
            $objReport->forceFill($arrChanges)->save();
            $objReport->timestamps = true;
            OperationLogger::systemUpdated('municipal_report', $objReport->mrp_id, $objReport->mun_id, null, OperationLogger::diff($arrBefore, $objReport), self::LOG_REASON);
            $arrRelinkedIds[] = $objReport->mrp_id;
        } // end foreach report

        return [count($arrRelinkedIds), $arrRelinkedIds];
    }

    /**
     * Rebuilds the frozen official report of each Verified municipal report
     * whose accounts changed, so "Prepared by", "Verified by", and the
     * establishment rows name the active accounts. Its verification code
     * stays. Returns how many snapshots were rebuilt.
     *
     * @param  array<int, int>  $arrMunicipalReportIds
     */
    private function _rebuildFrozenSnapshots(array $arrMunicipalReportIds): int
    {
        $intRebuilt = 0;
        $objReports = MunicipalReport::query()->whereIn('mrp_id', $arrMunicipalReportIds)->get();

        foreach ($objReports as $objReport) {
            $blnHasSnapshot = $objReport->isFrozen() && $objReport->mrp_frozen_snapshot;

            if (! $blnHasSnapshot) {
                continue;
            }

            $objReport->timestamps = false;
            $objReport->forceFill([
                'mrp_frozen_snapshot' => OfficialReportBuilder::fromMunicipalReport($objReport->fresh()),
            ])->save();
            $objReport->timestamps = true;
            $intRebuilt++;
        } // end foreach report

        return $intRebuilt;
    }
}
