<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The four place-of-residence groups of DOT Form DTA-1 (Tourism
 * Attraction Visitor Record): under "Philippines" — This City/Municipality,
 * Other City/Municipality (same province), Other Province — and Foreign
 * Country Residence. Each maps to the arr_res_<value>_{male,female,total}
 * columns on tbl_arrivals.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Enums;

enum ArrivalResidence: string
{
    case ThisMunicipality = 'this_mun';
    case OtherMunicipality = 'other_mun';
    case OtherProvince = 'other_prov';
    case ForeignCountry = 'foreign';

    /**
     * DTA-1 label. $strMunicipalityName names "this" city/municipality (the
     * establishment's own) when known.
     */
    public function label(?string $strMunicipalityName = null): string
    {
        return match ($this) {
            self::ThisMunicipality => $strMunicipalityName ? "This City/Municipality ({$strMunicipalityName})" : 'This City/Municipality',
            self::OtherMunicipality => 'Other City/Municipality in Davao Oriental',
            self::OtherProvince => 'Other Province (Philippines)',
            self::ForeignCountry => 'Foreign Country Residence',
        };
    }

    /**
     * Whether this group lives in the Philippines (domestic visitors).
     */
    public function isPhilippines(): bool
    {
        return $this !== self::ForeignCountry;
    } // end isPhilippines

    /**
     * Column on tbl_arrivals for one part of this group ('male', 'female' or 'total').
     */
    public function column(string $strPart): string
    {
        return "arr_res_{$this->value}_{$strPart}";
    } // end column

    /**
     * Column on tbl_monthly_arrival_reports for one part of this group
     * ('male', 'female' or 'total').
     */
    public function reportColumn(string $strPart): string
    {
        return "mar_res_{$this->value}_{$strPart}";
    } // end reportColumn

    /**
     * A group's effective total: its Total when given, else Male + Female
     * when either is given, else NULL (not recorded) — never zero for
     * "unknown".
     */
    public static function effectiveTotal(?int $intMale, ?int $intFemale, ?int $intTotal): ?int
    {
        if ($intTotal !== null) {
            return $intTotal;
        }

        if ($intMale === null && $intFemale === null) {
            return null;
        }

        return (int) $intMale + (int) $intFemale;
    } // end effectiveTotal
}
