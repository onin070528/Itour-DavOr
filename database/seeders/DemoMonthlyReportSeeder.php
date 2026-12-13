<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds demo Verified monthly arrival reports for 2026 so the PTO
 * Tourism Monitoring Dashboard has live figures to show on a demo deployment.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\User;
use Database\Seeders\Concerns\RefusesProduction;
use Illuminate\Database\Seeder;

class DemoMonthlyReportSeeder extends Seeder
{
    use RefusesProduction;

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
     * so real submissions are never overwritten.
     */
    public function run(): void
    {
        if ($this->isRefusedInProduction('demo monthly reports')) {
            return;
        }

        // A fresh DatabaseSeeder run assigns check-in uuids only at the very end,
        // and QR eligibility needs one, so fill any missing uuid first.
        Listing::backfillMissingUuids();

        $objPto = User::query()->where('usr_role', UserRole::PtoAdministrator)->orderBy('usr_id')->first();
        $objListings = Listing::query()->whereNotNull('mun_id')->get()->filter(fn (Listing $objListing) => $objListing->isQrEnabled());

        foreach ($objListings as $objListing) {
            $objSubmitter = User::query()->where('lst_id', $objListing->lst_id)->first() ?? $objPto;
            $objVerifier = User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $objListing->mun_id)->first() ?? $objPto;

            for ($intMonth = 1; $intMonth <= self::LAST_MONTH; $intMonth++) {
                $this->_createReport($objListing, $intMonth, $objSubmitter, $objVerifier);
            } // end for month
        } // end foreach listing
    }

    /**
     * Creates the Verified report for one listing and month unless it exists.
     */
    private function _createReport(Listing $objListing, int $intMonth, ?User $objSubmitter, ?User $objVerifier): void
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
            'mar_submission_source' => ReportSubmissionSource::Digital,
            'mar_status' => MonthlyReportStatus::Verified,
            'mar_party_male' => $intMale,
            'mar_party_female' => $intTotal - $intMale,
            'mar_party_local' => $intLocal,
            'mar_party_foreign' => $intForeign,
            'mar_total_visitors' => $intTotal,
            'mar_submitted_by' => $objSubmitter?->usr_id,
            'mar_submitted_at' => now(),
            'mar_verified_by' => $objVerifier?->usr_id,
            'mar_verified_at' => now(),
            'mar_remarks' => 'Demo data',
        ]);
    }
}
