<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds the consolidated municipal reports for the PTO review
 * screens, built from the Verified establishment reports of the same
 * municipality and month, so the establishment, LGU and provincial layers
 * all show the same figures.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\MonthlyReportStatus;
use App\Models\MonthlyArrivalReport;
use App\Models\MunicipalReport;
use App\Models\User;
use App\Support\OfficialReportBuilder;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\RefusesProduction;
use Database\Seeders\Concerns\ResolvesDemoAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Reproduces the real reporting chain for the demo year, in the order the
 * application itself follows:
 *
 *   establishment monthly report (Verified)
 *     -> Lgu\MonthlyReportsController::consolidate() — one municipal
 *        report per municipality and month, with every Verified
 *        establishment report attached through mrp_id
 *     -> Pto\MunicipalReportsController::approve() — verification code and
 *        frozen snapshot, which is what the Official DOT Reports render
 *
 * The totals are never invented: a municipal report's mrp_total_arrivals
 * is the sum of the establishment reports attached to it, exactly as
 * consolidate() computes it. Runs after DemoMonthlyReportSeeder, which
 * creates those establishment reports.
 *
 * Demo data, never in production. Create-only for the rows themselves: a
 * municipality and month that already has a report keeps its row, its
 * status and its remarks. Existing demo rows do get their total recomputed
 * and their establishment reports attached, because a municipal report
 * whose figures disagree with the establishment reports under it is not a
 * usable demo of the chain.
 */
class MunicipalReportSeeder extends Seeder
{
    use RefusesProduction, ResolvesDemoAccounts;

    /** The demo reporting year, matching DemoMonthlyReportSeeder. */
    private const YEAR = 2026;

    /** Last month of the demo year that has establishment reports. */
    private const LAST_MONTH = 11;

    /**
     * The curated rows that give the PTO review screens something other
     * than a wall of Verified reports: two still waiting for a decision
     * and one returned to its LGU. Municipality, month, status, remarks.
     * Every other municipality and month is Verified.
     *
     * @var array<int, array{0: string, 1: int, 2: string, 3: ?string}>
     */
    private const REVIEW_NARRATIVE = [
        ['City of Mati', 8, MunicipalReport::STATUS_SUBMITTED, null],
        ['Cateel', 8, MunicipalReport::STATUS_SUBMITTED, null],
        ['San Isidro', 7, MunicipalReport::STATUS_RETURNED, 'Arrival count looks low versus last quarter — please double-check the establishment tallies before resubmitting.'],
    ];

    /**
     * Builds one municipal report per municipality and month that has
     * Verified establishment reports, then verifies all but the curated
     * exceptions.
     */
    public function run(): void
    {
        if ($this->isRefusedInProduction('demo municipal reports')) {
            return;
        }

        $objPto = $this->_activePtoAccount();
        $objVerifiedReports = MonthlyArrivalReport::query()
            ->where('mar_status', MonthlyReportStatus::Verified)
            ->whereYear('mar_period_month', self::YEAR)
            ->whereNotNull('mun_id')
            ->with('listing')
            ->get()
            ->groupBy(fn (MonthlyArrivalReport $objReport) => $objReport->mun_id.'|'.$objReport->mar_period_month->month);
        $intCreated = 0;
        $intLinked = 0;

        foreach ($objVerifiedReports as $strKey => $objGroup) {
            [$intMunicipalityId, $intMonth] = array_map('intval', explode('|', $strKey));

            if ($intMonth > self::LAST_MONTH) {
                continue;
            }

            // Whether this month still has establishment reports that were
            // never consolidated. Once a month is consolidated, the seeder
            // only ever reads it again — see _consolidate() and _decide().
            $blnWasUnconsolidated = $objGroup->contains(fn (MonthlyArrivalReport $objReport) => $objReport->mrp_id === null);
            $objMunicipalReport = $this->_consolidate($intMunicipalityId, $intMonth, $objGroup, $objPto, $blnWasUnconsolidated);

            if ($objMunicipalReport === null) {
                continue;
            }

            $intCreated += $objMunicipalReport->wasRecentlyCreated ? 1 : 0;
            $intLinked += $this->_attachEstablishmentReports($objMunicipalReport, $objGroup);

            if ($objMunicipalReport->wasRecentlyCreated || $blnWasUnconsolidated) {
                $this->_decide($objMunicipalReport, $objPto);

                continue;
            }

            $this->_refreshFrozenSnapshot($objMunicipalReport);
        } // end foreach municipality-month

        $this->command?->info("MunicipalReportSeeder: {$intCreated} municipal reports created, {$intLinked} establishment reports attached.");
    }

    /**
     * The municipal report for one municipality and month: the existing row
     * when there is one, otherwise a new submitted report from the
     * municipality's own LGU account.
     *
     * An existing row's total is recomputed only while the month has never
     * been consolidated — a demo report written before the chain existed,
     * whose figure was never tied to any establishment report. After that
     * the row is read-only to this seeder, so a figure an administrator
     * edited is never reverted by re-seeding.
     *
     * @param  Collection<int, MonthlyArrivalReport>  $objGroup
     */
    private function _consolidate(int $intMunicipalityId, int $intMonth, Collection $objGroup, ?User $objPto, bool $blnWasUnconsolidated): ?MunicipalReport
    {
        $dtmMonth = CarbonImmutable::create(self::YEAR, $intMonth, 1);
        $intTotal = (int) $objGroup->sum('mar_total_visitors');
        $strMunicipality = (string) $objGroup->first()->listing?->lst_municipality;
        $objSubmitter = $this->_activeLguAccount($intMunicipalityId) ?? $objPto;

        if ($objSubmitter === null) {
            return null;
        }

        $objExisting = MunicipalReport::query()
            ->where('mun_id', $intMunicipalityId)
            ->whereDate('mrp_period_start', $dtmMonth->toDateString())
            ->whereDoesntHave('supersededBy')
            ->first();

        if ($objExisting !== null) {
            $blnTotalChanges = $blnWasUnconsolidated && (int) $objExisting->mrp_total_arrivals !== $intTotal;

            if ($blnTotalChanges) {
                // The row, its status and its remarks stay; only the total is
                // brought in step with the establishment reports below it.
                // A frozen official document showing the old total is
                // cleared, so _refreshFrozenSnapshot() rebuilds it once the
                // new establishment reports are attached.
                $objExisting->forceFill(['mrp_total_arrivals' => $intTotal, 'mrp_frozen_snapshot' => null])->save();
            }

            return $objExisting;
        }

        // Submitted a few days into the following month, so the demo has a
        // believable submission history instead of one seeding timestamp.
        $dtmSubmitted = $dtmMonth->addMonthNoOverflow()->setDay(3)->setTime(10, 30);
        $objMunicipalReport = MunicipalReport::query()->create([
            'mrp_municipality' => $strMunicipality !== '' ? $strMunicipality : $objSubmitter->usr_organization_subtitle,
            'mun_id' => $intMunicipalityId,
            'mrp_submitted_by' => $objSubmitter->usr_id,
            'mrp_period_start' => $dtmMonth->toDateString(),
            'mrp_period_end' => $dtmMonth->endOfMonth()->toDateString(),
            'mrp_total_arrivals' => $intTotal,
            'mrp_status' => $this->_narrativeStatus($strMunicipality, $intMonth) ?? MunicipalReport::STATUS_SUBMITTED,
            'mrp_remarks' => $this->_narrativeRemarks($strMunicipality, $intMonth),
        ]);

        // Timestamps off for this one save, so the submission date set here
        // is not immediately overwritten by the automatic updated_at.
        $objMunicipalReport->timestamps = false;
        $objMunicipalReport->forceFill(['mrp_created_at' => $dtmSubmitted, 'mrp_updated_at' => $dtmSubmitted])->save();
        $objMunicipalReport->timestamps = true;
        $objMunicipalReport->wasRecentlyCreated = true;

        return $objMunicipalReport;
    }

    /**
     * Attaches a month's Verified establishment reports to their municipal
     * report, the way consolidate() does, and returns how many were newly
     * attached. A report already attached to this municipal report is left
     * alone; one attached to a different report is never stolen.
     *
     * @param  Collection<int, MonthlyArrivalReport>  $objGroup
     */
    private function _attachEstablishmentReports(MunicipalReport $objMunicipalReport, Collection $objGroup): int
    {
        $arrUnlinkedIds = $objGroup
            ->filter(fn (MonthlyArrivalReport $objReport) => $objReport->mrp_id === null)
            ->pluck('mar_id')
            ->all();

        if ($arrUnlinkedIds === []) {
            return 0;
        }

        MonthlyArrivalReport::query()->whereIn('mar_id', $arrUnlinkedIds)->update(['mrp_id' => $objMunicipalReport->mrp_id]);

        return count($arrUnlinkedIds);
    }

    /**
     * The PTO decision on a report that was just created or just
     * consolidated: everything except the curated narrative rows is
     * verified, which is what gives a Verified report its verification code
     * and its frozen snapshot — the Official DOT Report for a verified
     * month renders from that snapshot, never from the live establishment
     * reports. A report that is already Verified or Returned is left
     * exactly as it is.
     */
    private function _decide(MunicipalReport $objMunicipalReport, ?User $objPto): void
    {
        $strNarrativeStatus = $this->_narrativeStatus($objMunicipalReport->mrp_municipality, $objMunicipalReport->mrp_period_start->month);
        $blnIsAwaitingDecision = $objMunicipalReport->isAwaitingPtoDecision();

        if ($strNarrativeStatus !== null || ! $blnIsAwaitingDecision) {
            // Still refresh a Verified report's snapshot when it has none,
            // so a row verified before this seeder linked its establishment
            // reports does not keep an empty official report.
            $this->_refreshFrozenSnapshot($objMunicipalReport);

            return;
        }

        // Reviewed two days after submission, so Verified reports carry a
        // believable review date instead of the seeding timestamp.
        $dtmReviewed = $objMunicipalReport->mrp_created_at->addDays(2)->setTime(14, 0);

        $objMunicipalReport->forceFill([
            'mrp_status' => MunicipalReport::STATUS_APPROVED,
            'mrp_reviewed_by' => $objPto?->usr_id,
            'mrp_reviewed_at' => $dtmReviewed,
            'mrp_verification_code' => $objMunicipalReport->mrp_verification_code ?: OfficialReportBuilder::generateVerificationCode(),
        ])->save();

        $this->_refreshFrozenSnapshot($objMunicipalReport);
    }

    /**
     * Freezes a Verified report's official document, as the PTO's Verify
     * action does. Built only once the establishment reports are attached,
     * so the snapshot carries the full breakdown. A report that already has
     * a snapshot keeps it.
     */
    private function _refreshFrozenSnapshot(MunicipalReport $objMunicipalReport): void
    {
        $blnNeedsSnapshot = $objMunicipalReport->isFrozen() && ! $objMunicipalReport->mrp_frozen_snapshot;

        if (! $blnNeedsSnapshot) {
            return;
        }

        if (! $objMunicipalReport->mrp_verification_code) {
            $objMunicipalReport->forceFill(['mrp_verification_code' => OfficialReportBuilder::generateVerificationCode()])->save();
        }

        $objMunicipalReport->forceFill([
            'mrp_frozen_snapshot' => OfficialReportBuilder::fromMunicipalReport($objMunicipalReport->fresh(['submitter', 'reviewer'])),
        ])->save();
    }

    /**
     * The curated status for one municipality and month, or null when the
     * report follows the normal path and is verified.
     */
    private function _narrativeStatus(?string $strMunicipality, int $intMonth): ?string
    {
        foreach (self::REVIEW_NARRATIVE as [$strNarrativeMunicipality, $intNarrativeMonth, $strStatus, $strRemarks]) {
            if ($strNarrativeMunicipality === $strMunicipality && $intNarrativeMonth === $intMonth) {
                return $strStatus;
            }
        } // end foreach narrative row

        return null;
    }

    /**
     * The curated remarks for one municipality and month, if any.
     */
    private function _narrativeRemarks(?string $strMunicipality, int $intMonth): ?string
    {
        foreach (self::REVIEW_NARRATIVE as [$strNarrativeMunicipality, $intNarrativeMonth, $strStatus, $strRemarks]) {
            if ($strNarrativeMunicipality === $strMunicipality && $intNarrativeMonth === $intMonth) {
                return $strRemarks;
            }
        } // end foreach narrative row

        return null;
    }
}
