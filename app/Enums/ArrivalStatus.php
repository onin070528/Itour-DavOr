<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verification status of an Arrival row, stored as-is on
 * tbl_arrivals.arr_status. A Manual Entry is "Recorded" (counted as soon as
 * staff save it); a QR Check-in starts "Pending" and is counted only once
 * establishment staff approve it (stored "Approved"). Both counted values
 * are shown as "Recorded" — recorded means counted; the Method column and
 * the history still tell a Manual Entry from a verified QR Check-in.
 * "Returned" exists only on older QR Check-ins (Return for Correction was
 * removed on 2026-12-16). "Under Review" is a legacy value kept on old
 * seeded rows only — never written now and never counted.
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
            self::Approved => 'Recorded',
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
     * The statuses shown in the Arrival Records filter. "Recorded" lists
     * every counted row (Recorded and Approved), as both are shown as
     * Recorded.
     *
     * @return array<int, self>
     */
    public static function filterOptions(): array
    {
        return [self::Pending, self::Recorded, self::Returned];
    } // end filterOptions
}
