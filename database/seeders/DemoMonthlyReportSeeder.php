<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds demo Verified monthly arrival reports for 2026 — and a
 * reporting establishment for any municipality that has none — so the PTO
 * Tourism Monitoring Dashboard has live figures on a demo deployment.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\ArrivalResidence;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\Concerns\RefusesProduction;
use Database\Seeders\Concerns\ResolvesDemoAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoMonthlyReportSeeder extends Seeder
{
    use RefusesProduction, ResolvesDemoAccounts;

    private const YEAR = 2026;

    /** Last fully completed month of the demo year. */
    private const LAST_MONTH = 11;

    /** Relative monthly volume (Jan..Dec), so the trend chart has a shape. */
    private const SEASONALITY = [0.8, 0.75, 0.9, 1.15, 1.1, 1.05, 1.0, 1.05, 0.9, 0.85, 0.8, 1.3];

    /**
     * One Verified report per reporting establishment per month, January to
     * November 2026. Numbers are derived from the listing id and month — no
     * randomness — so every run produces the same demo figures.
     *
     * Create-only and never in production (unless ALLOW_DEMO_SEEDING): a
     * report that already exists for a listing and month is left untouched,
     * so real submissions are never overwritten. Demo reports seeded before
     * the DOT Form DTA-1 place-of-residence figures existed get those
     * figures filled in afterwards by _fillMissingResidenceFigures().
     */
    public function run(): void
    {
        if ($this->isRefusedInProduction('demo monthly reports')) {
            return;
        }

        $this->_ensureReportingListings();

        // A fresh DatabaseSeeder run assigns check-in uuids only at the very end,
        // and QR eligibility needs one, so fill any missing uuid first.
        Listing::backfillMissingUuids();

        $objPto = $this->_activePtoAccount();
        $objListings = Listing::query()->whereNotNull('mun_id')->get()->filter(fn (Listing $objListing) => $objListing->isQrEnabled());

        // Summary comment: each report is linked to the accounts that would
        // really handle it. A listing with its own account submits online;
        // one without is encoded on paper by its municipality's LGU. The
        // municipality's LGU verifies either way. Active accounts are
        // preferred, so demo data never lands on a retired account.
        foreach ($objListings as $objListing) {
            $objEstablishment = $this->_establishmentAccount($objListing->lst_id);
            $objLgu = $this->_activeLguAccount($objListing->mun_id);
            $objSubmitter = $objEstablishment ?? $objLgu ?? $objPto;
            $objSource = $objEstablishment ? ReportSubmissionSource::Digital : ReportSubmissionSource::ManualPaper;
            $objVerifier = $objLgu ?? $objPto;

            for ($intMonth = 1; $intMonth <= self::LAST_MONTH; $intMonth++) {
                $this->_createReport($objListing, $intMonth, $objSubmitter, $objVerifier, $objSource);
            } // end for month
        } // end foreach listing

        $this->_fillMissingResidenceFigures();
    }

    /**
     * Creates the Verified report for one listing and month unless it exists.
     */
    private function _createReport(Listing $objListing, int $intMonth, ?User $objSubmitter, ?User $objVerifier, ReportSubmissionSource $objSource): void
    {
        $dtmPeriod = sprintf('%d-%02d-01', self::YEAR, $intMonth);

        $blnExists = MonthlyArrivalReport::query()
            ->where('lst_id', $objListing->lst_id)
            ->whereDate('mar_period_month', $dtmPeriod)
            ->exists();

        if ($blnExists) {
            return;
        }

        $intBase = 60 + (($objListing->lst_id * 37) % 9) * 25;
        $intTotal = (int) round($intBase * self::SEASONALITY[$intMonth - 1]);
        $intForeign = (int) round($intTotal * (0.04 + (($objListing->lst_id + $intMonth) % 4) * 0.01));
        $intLocal = $intTotal - $intForeign;
        $intMale = (int) round($intTotal * 0.48);

        MonthlyArrivalReport::query()->create([
            'lst_id' => $objListing->lst_id,
            'mun_id' => $objListing->mun_id,
            'mar_period_month' => $dtmPeriod,
            'mar_submission_source' => $objSource,
            'mar_status' => MonthlyReportStatus::Verified,
            'mar_party_male' => $intMale,
            'mar_party_female' => $intTotal - $intMale,
            'mar_party_local' => $intLocal,
            'mar_party_foreign' => $intForeign,
            'mar_total_visitors' => $intTotal,
            ...$this->_residenceFigures($objListing->lst_id, $intTotal, $intMale, $intLocal, $intForeign),
            'mar_submitted_by' => $objSubmitter?->usr_id,
            'mar_submitted_at' => now(),
            'mar_verified_by' => $objVerifier?->usr_id,
            'mar_verified_at' => now(),
            'mar_remarks' => 'Demo data',
        ]);
    }

    /**
     * Gives every municipality that has no reporting listing of its own one
     * demo establishment, so each of the province's 11 LGUs has something
     * to report and the municipal and provincial screens are not blank for
     * half the province.
     *
     * The fixtures follow the two RbacDemoAccountSeeder already creates:
     * named "iTOUR Demo Establishment (<Municipality>)", listed in
     * TourismCatalog::DEMO_FIXTURE_SLUGS, and left in Draft, so they are
     * never publicly visible and no invented business appears in the public
     * directory. They report on paper through their LGU (no account).
     *
     * Create-only: a municipality that already has a QR-enabled listing is
     * skipped, and an existing fixture is never updated.
     */
    private function _ensureReportingListings(): void
    {
        $intAccommodationCategoryId = Category::query()->where('cat_name', 'Accommodation')->value('cat_id');
        $objListingsByMunicipality = Listing::query()->whereNotNull('mun_id')->get()->groupBy('mun_id');

        foreach (Municipality::query()->orderBy('mun_name')->get() as $objMunicipality) {
            $blnHasReportingListing = $objListingsByMunicipality
                ->get($objMunicipality->mun_id, collect())
                ->contains(fn (Listing $objListing) => $objListing->isQrEnabled());

            if ($blnHasReportingListing) {
                continue;
            }

            Listing::query()->firstOrCreate(
                ['lst_slug' => 'itour-demo-establishment-'.Str::slug($objMunicipality->mun_name)],
                [
                    'lst_name' => "iTOUR Demo Establishment ({$objMunicipality->mun_name})",
                    'lst_category' => 'accommodation',
                    'lst_municipality' => $objMunicipality->mun_name,
                    'cat_id' => $intAccommodationCategoryId,
                    'lst_type' => 'Resort',
                    'mun_id' => $objMunicipality->mun_id,
                    'lst_barangay' => 'Poblacion',
                    'lst_description' => 'Demo reporting fixture — not a real establishment. Gives this municipality a monthly arrival report so the LGU and provincial reporting screens have data.',
                    'lst_status' => 'DRAFT',
                    // No linked account, so its reports are encoded by its LGU.
                    'lst_reporting_mode' => ReportingMethod::ManualPaper,
                ]
            );
        } // end foreach municipality
    }

    /**
     * The DOT Form DTA-1 place-of-residence figures for one demo report,
     * derived from the figures the report already carries, so the two
     * always agree:
     *  - Foreign Country Residence is the report's foreign total.
     *  - The Philippine total is split between This City/Municipality,
     *    Other City/Municipality and Other Province by a share set that
     *    depends on the listing id, so municipalities do not all look the
     *    same.
     *  - Male is distributed over the four groups in proportion to their
     *    totals and Female is the remainder, so each group's Male + Female
     *    is its Total, and the four groups add up to the report's Male,
     *    Female and Total exactly (no "Not specified" rest, no row that
     *    OfficialReportBuilder::validateColumnSums() would flag).
     *
     * @return array<string, int> Column name => figure, for the twelve
     *                            mar_res_* columns.
     */
    private function _residenceFigures(int $intListingId, int $intTotal, int $intMale, int $intLocal, int $intForeign): array
    {
        $arrShareSets = [
            [0.30, 0.26, 0.44],
            [0.38, 0.22, 0.40],
            [0.34, 0.30, 0.36],
        ];
        $arrShares = $arrShareSets[$intListingId % count($arrShareSets)];
        [$intThisMun, $intOtherMun, $intOtherProv] = $this->_splitByWeights($intLocal, $arrShares);

        $arrGroupTotals = [
            ArrivalResidence::ThisMunicipality->value => $intThisMun,
            ArrivalResidence::OtherMunicipality->value => $intOtherMun,
            ArrivalResidence::OtherProvince->value => $intOtherProv,
            ArrivalResidence::ForeignCountry->value => $intForeign,
        ];
        $arrGroupMales = $this->_splitByWeights($intMale, array_values($arrGroupTotals));
        $arrFigures = [];
        $intGroupIndex = 0;

        foreach ($arrGroupTotals as $strGroup => $intGroupTotal) {
            // A group can never hold more men than visitors; any excess
            // moves on to the next group, which then has the room for it.
            $intGroupMale = min($arrGroupMales[$intGroupIndex], $intGroupTotal);
            $intCarry = $arrGroupMales[$intGroupIndex] - $intGroupMale;
            $intGroupIndex++;

            if ($intCarry > 0 && isset($arrGroupMales[$intGroupIndex])) {
                $arrGroupMales[$intGroupIndex] += $intCarry;
            }

            $arrFigures["mar_res_{$strGroup}_male"] = $intGroupMale;
            $arrFigures["mar_res_{$strGroup}_female"] = $intGroupTotal - $intGroupMale;
            $arrFigures["mar_res_{$strGroup}_total"] = $intGroupTotal;
        } // end foreach group

        return $arrFigures;
    }

    /**
     * Splits a whole number by the given weights with the largest-remainder
     * method, so the parts are whole numbers that add up to the amount
     * exactly. An amount of zero, or weights that are all zero, gives
     * zeros.
     *
     * @param  array<int, float|int>  $arrWeights
     * @return array<int, int> One part per weight, in the same order.
     */
    private function _splitByWeights(int $intAmount, array $arrWeights): array
    {
        $fltWeightSum = array_sum($arrWeights);
        $arrParts = array_fill(0, count($arrWeights), 0);

        if ($intAmount <= 0 || $fltWeightSum <= 0) {
            return $arrParts;
        }

        $arrRemainders = [];

        foreach ($arrWeights as $intIndex => $fltWeight) {
            $fltExact = $intAmount * ($fltWeight / $fltWeightSum);
            $arrParts[$intIndex] = (int) floor($fltExact);
            $arrRemainders[$intIndex] = $fltExact - $arrParts[$intIndex];
        } // end foreach weight

        arsort($arrRemainders);
        $intRest = $intAmount - array_sum($arrParts);

        foreach (array_keys($arrRemainders) as $intIndex) {
            if ($intRest <= 0) {
                break;
            }

            $arrParts[$intIndex]++;
            $intRest--;
        } // end foreach remainder

        return $arrParts;
    }

    /**
     * Fills the place-of-residence figures on demo reports that were seeded
     * before those columns were part of this seeder.
     *
     * Additive only, and deliberately narrow: a report is touched only when
     * it is one of this seeder's own rows (mar_remarks = 'Demo data') AND
     * every one of its twelve mar_res_* columns is still NULL. No existing
     * figure is ever overwritten, and a real submission — which never
     * carries that remark — is never touched.
     */
    private function _fillMissingResidenceFigures(): void
    {
        $objReports = MonthlyArrivalReport::query()
            ->where('mar_remarks', 'Demo data')
            ->whereNotNull('mar_total_visitors')
            ->get()
            ->reject(fn (MonthlyArrivalReport $objReport) => $objReport->hasResidenceBreakdown());

        foreach ($objReports as $objReport) {
            $intTotal = (int) $objReport->mar_total_visitors;
            $intForeign = min((int) $objReport->mar_party_foreign, $intTotal);
            $intLocal = min((int) $objReport->mar_party_local, $intTotal - $intForeign);
            $intMale = min((int) $objReport->mar_party_male, $intTotal);

            $objReport->forceFill($this->_residenceFigures($objReport->lst_id, $intTotal, $intMale, $intLocal, $intForeign))->save();
        } // end foreach report

        if ($objReports->isNotEmpty()) {
            $this->command?->info("DemoMonthlyReportSeeder: place-of-residence figures filled in on {$objReports->count()} demo reports.");
        }
    }
}
