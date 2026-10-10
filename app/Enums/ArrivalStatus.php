<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verification status of an Arrival row, stored as-is on
 * tbl_arrivals.arr_status. A Manual Entry is "Recorded" (counted as soon as
 * staff save it); a QR Check-in starts "Pending" and is counted only once
 * establishment staff approve it. "Under Review" is a legacy value kept on
 * old seeded rows only — never written now and never counted.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Enums;

enum ArrivalStatus: string
{
    case Recorded = 'Recorded';
    case Pending = 'Pending';
    case Approved = 'Approved';
    case Returned = 'Returned';
    case UnderReview = 'Under Review';

    public function label(): string
    {
        return match ($this) {
            self::Recorded => 'Recorded',
            self::Pending => 'Pending Verification',
            self::Approved => 'Approved',
            self::Returned => 'Returned for Correction',
            self::UnderReview => 'Under Review (legacy)',
        };
    }

    /**
     * Tone for <x-dashboard.status-badge>.
     */
    public function badgeTone(): string
    {
        return match ($this) {
            self::Recorded, self::Approved => 'success',
            self::Pending => 'warning',
            self::Returned => 'danger',
            self::UnderReview => 'neutral',
        };
    }

    /**
     * Whether a row with this status counts toward the establishment's
     * verified arrival totals (the monthly report).
     */
    public function isCounted(): bool
    {
        return $this === self::Recorded || $this === self::Approved;
    } // end isCounted

    /**
     * @return array<int, string> The stored values of every counted status.
     */
    public static function countedValues(): array
    {
        return [self::Recorded->value, self::Approved->value];
    } // end countedValues

    /**
     * @return array<int, self> The statuses shown in the Arrival Records filter.
     */
    public static function filterOptions(): array
    {
        return [self::Pending, self::Approved, self::Returned, self::Recorded];
    } // end filterOptions
}
