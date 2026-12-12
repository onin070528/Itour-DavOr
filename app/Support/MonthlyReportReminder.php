<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Works out whether an establishment should currently be reminded
 * to submit last month's tourist-arrival report to its LGU, or an LGU to
 * submit its municipal report to the PTO. The report for a month is due on
 * the 15th of the following month; a heads-up is shown for the three days
 * before that, and a "due" / "overdue" notice from the 15th until the
 * report is submitted. An establishment may still submit at any time
 * before the 15th; the deadline only drives the reminders.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Models\Listing;
use App\Models\MunicipalReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class MonthlyReportReminder
{
    public const DUE_DAY = 15;

    public const LEAD_DAYS = 3;

    /**
     * Null when no reminder applies (too early in the month, or already submitted).
     *
     * @return array{stage: string, period: CarbonImmutable, due: CarbonImmutable, daysLeft: int}|null
     */
    public static function forListing(Listing $objListing, ?CarbonImmutable $dtmNow = null): ?array
    {
        if (! $objListing->requiresArrivalRecords()) {
            return null;
        }

        $arrDeadline = self::_deadline($dtmNow);

        if ($arrDeadline === null) {
            return null;
        }

        if ($objListing->monthlyArrivalReports()->forPeriod($arrDeadline['period'])->exists()) {
            return null;
        }

        return $arrDeadline;
    }

    /**
     * The same 15th-of-month deadline for an LGU: last month's municipal
     * report must reach the PTO by the 15th. Null when no reminder applies
     * (too early in the month, or the municipality already has a current
     * report for that month waiting on, or accepted by, the PTO — a report
     * the PTO returned still counts as outstanding).
     *
     * @return array{stage: string, period: CarbonImmutable, due: CarbonImmutable, daysLeft: int}|null
     */
    public static function forMunicipality(int $intMunicipalityId, ?CarbonImmutable $dtmNow = null): ?array
    {
        $arrDeadline = self::_deadline($dtmNow);

        if ($arrDeadline === null) {
            return null;
        }

        $blnAlreadySent = MunicipalReport::query()
            ->where('mun_id', $intMunicipalityId)
            ->whereDate('mrp_period_start', $arrDeadline['period']->toDateString())
            ->whereDoesntHave('supersededBy')
            ->whereIn('mrp_status', [
                MunicipalReport::STATUS_SUBMITTED,
                MunicipalReport::STATUS_REVIEWED,
                MunicipalReport::STATUS_APPROVED,
            ])
            ->exists();

        return $blnAlreadySent ? null : $arrDeadline;
    }

    /**
     * The deadline of the report for $dtmPeriod's month: the DUE_DAY (15th)
     * of the following month.
     */
    public static function dueDateFor(CarbonInterface $dtmPeriod): CarbonImmutable
    {
        return CarbonImmutable::instance($dtmPeriod)->startOfMonth()->addMonthNoOverflow()->day(self::DUE_DAY)->startOfDay();
    } // end dueDateFor

    /**
     * The day reminders start for $dtmPeriod's report: LEAD_DAYS before its
     * deadline (the 12th of the following month).
     */
    public static function reminderStartFor(CarbonInterface $dtmPeriod): CarbonImmutable
    {
        return self::dueDateFor($dtmPeriod)->subDays(self::LEAD_DAYS);
    } // end reminderStartFor

    /**
     * Whether an unsent Draft for $dtmPeriod's month needs its owner's
     * attention: from the day reminders start (the 12th of the following
     * month) until it is submitted. A Draft for the current month is never
     * due — its reminders start next month.
     */
    public static function isDraftDue(CarbonInterface $dtmPeriod, ?CarbonInterface $dtmNow = null): bool
    {
        $dtmToday = CarbonImmutable::instance($dtmNow ?? CarbonImmutable::now())->startOfDay();

        return $dtmToday->greaterThanOrEqualTo(self::reminderStartFor($dtmPeriod));
    } // end isDraftDue

    /**
     * Where today sits against the 15th-of-month deadline for last month's
     * report; null while it is still more than LEAD_DAYS away.
     *
     * @return array{stage: string, period: CarbonImmutable, due: CarbonImmutable, daysLeft: int}|null
     */
    private static function _deadline(?CarbonImmutable $dtmNow): ?array
    {
        $dtmToday = ($dtmNow ?? CarbonImmutable::now())->startOfDay();
        $dtmPeriod = $dtmToday->subMonthNoOverflow()->startOfMonth();
        $dtmDue = self::dueDateFor($dtmPeriod);
        $intDaysLeft = (int) $dtmToday->diffInDays($dtmDue, false);

        if ($intDaysLeft > self::LEAD_DAYS) {
            return null;
        }

        return [
            'stage' => $intDaysLeft > 0 ? 'upcoming' : ($intDaysLeft === 0 ? 'due' : 'overdue'),
            'period' => $dtmPeriod,
            'due' => $dtmDue,
            'daysLeft' => $intDaysLeft,
        ];
    }
}
