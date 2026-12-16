<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The specific origins of a visitor group (the "Group Breakdown"
 * of both arrival forms): the province and country options with their
 * pinned entries, validation of a submitted origin list, its normalized
 * shape stored in tbl_arrivals.arr_origin_details, and its aggregation into
 * the four existing DOT DTA-1 residence groups (arr_res_* columns).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Enums\ArrivalOriginScope;
use App\Enums\ArrivalResidence;
use App\Models\Arrival;

/**
 * One origin row = one residence group (bucket) plus, for Other Province
 * and Foreign Country, the specific province or country. A row is either a
 * Male / Female split (its total is Male + Female) or, when the visitor
 * does not know the split, a total only (gender not specified). A blank
 * count is "not specified" (null), never zero.
 *
 * The rows only add detail: the official DOT figures stay in the existing
 * arr_res_<group>_{male,female,total} columns, filled here by summing the
 * rows of each group exactly as one row of the old grid would have been.
 */
class ArrivalOrigins
{
    /** Most origin rows one group may list. */
    public const MAX_ROWS = 20;

    /**
     * Davao Region places pinned at the top of the Other Province list.
     * Davao City is an independent highly urbanized city (not part of a
     * province), so it is offered by name; Davao Oriental itself is never
     * an "Other Province".
     */
    public const PINNED_PROVINCES = ['Davao City', 'Davao del Sur', 'Davao del Norte', 'Davao de Oro', 'Davao Occidental'];

    /** Places offered under Other Province that are not provinces. */
    public const EXTRA_PROVINCE_OPTIONS = ['Davao City'];

    /** Common visitor countries pinned at the top of the Foreign Country list. */
    public const PINNED_COUNTRIES = ['South Korea', 'United States', 'Japan', 'China', 'Australia', 'Canada', 'Taiwan', 'United Kingdom'];

    /** The home province; never valid as an Other Province origin. */
    public const HOME_PROVINCE = 'Davao Oriental';

    /**
     * Every Other Province option: the pinned places first, then the
     * remaining provinces of config/ph_provinces.php.
     *
     * @return array{pinned: array<int, string>, all: array<int, string>}
     */
    public static function provinceOptions(): array
    {
        $arrAll = array_values(array_unique([...self::EXTRA_PROVINCE_OPTIONS, ...(array) config('ph_provinces')]));
        sort($arrAll, SORT_NATURAL | SORT_FLAG_CASE);

        return ['pinned' => self::PINNED_PROVINCES, 'all' => $arrAll];
    } // end provinceOptions

    /**
     * Every Foreign Country option (config/countries.php), common ones pinned.
     *
     * @return array{pinned: array<int, string>, all: array<int, string>}
     */
    public static function countryOptions(): array
    {
        return ['pinned' => self::PINNED_COUNTRIES, 'all' => array_values((array) config('countries'))];
    } // end countryOptions

    /**
     * Whether $strName is an accepted specific origin for $objBucket. Only
     * Other Province and Foreign Country have specific names.
     */
    public static function isValidName(ArrivalResidence $objBucket, string $strName): bool
    {
        return match ($objBucket) {
            ArrivalResidence::OtherProvince => in_array($strName, self::provinceOptions()['all'], true),
            ArrivalResidence::ForeignCountry => in_array($strName, self::countryOptions()['all'], true),
            default => false,
        };
    } // end isValidName

    /**
     * Whether a bucket's rows carry a specific province or country name.
     */
    public static function hasNamedOrigins(ArrivalResidence $objBucket): bool
    {
        return $objBucket === ArrivalResidence::OtherProvince || $objBucket === ArrivalResidence::ForeignCountry;
    } // end hasNamedOrigins

    /**
     * Problems in a submitted origin list, keyed by the request field they
     * belong to ("origins.2.name"). Rows already passed the field rules
     * (bucket is a valid group, counts are whole numbers).
     *
     * @param  array<int, array<string, mixed>>  $arrOrigins
     * @return array<string, string>
     */
    public static function problems(array $arrOrigins): array
    {
        $arrProblems = [];
        $arrSeen = [];

        foreach (array_values($arrOrigins) as $intIndex => $arrRow) {
            $objBucket = ArrivalResidence::from((string) $arrRow['bucket']);
            $strName = trim((string) ($arrRow['name'] ?? ''));
            $strField = "origins.{$intIndex}.name";

            if (! self::hasNamedOrigins($objBucket) && $strName !== '') {
                $arrProblems[$strField] = "{$objBucket->label()} does not take a place name.";

                continue;
            }

            if ($objBucket === ArrivalResidence::OtherProvince && strcasecmp($strName, self::HOME_PROVINCE) === 0) {
                $arrProblems[$strField] = 'Davao Oriental is not an Other Province. Use This City/Municipality or Other City/Municipality in Davao Oriental.';

                continue;
            }

            if ($strName !== '' && ! self::isValidName($objBucket, $strName)) {
                $arrProblems[$strField] = $objBucket === ArrivalResidence::OtherProvince
                    ? "\"{$strName}\" is not on the province list. Choose a province from the list."
                    : "\"{$strName}\" is not on the country list. Choose a country from the list.";

                continue;
            }

            // One row per group and place; for unnamed rows, one per group.
            $strKey = $objBucket->value.'|'.mb_strtolower($strName);

            if (isset($arrSeen[$strKey])) {
                $arrProblems[$strField] = $strName !== ''
                    ? "{$strName} is listed twice. Add its visitors to one row."
                    : "{$objBucket->label()} is listed twice. Add its visitors to one row.";

                continue;
            }

            $arrSeen[$strKey] = true;
        } // end foreach origin row

        return $arrProblems;
    } // end problems

    /**
     * The stored shape of validated origin rows: bucket, name (null for
     * the two Davao Oriental groups), male, female, total, gender_unknown.
     * A split row's total is Male + Female (null when both are blank),
     * unless it also carries a larger Total — the form sends one when the
     * whole group is from one place but Male / Female are partly blank — in
     * which case that Total is kept and the rest stays sex Not Specified. A
     * total-only row keeps its total and leaves Male and Female null — the
     * split is never invented.
     *
     * @param  array<int, array<string, mixed>>  $arrOrigins
     * @return array<int, array{bucket: string, name: ?string, male: ?int, female: ?int, total: ?int, gender_unknown: bool}>
     */
    public static function normalize(array $arrOrigins): array
    {
        $arrRows = [];

        foreach ($arrOrigins as $arrRow) {
            $objBucket = ArrivalResidence::from((string) $arrRow['bucket']);
            $strName = trim((string) ($arrRow['name'] ?? ''));
            $blnGenderUnknown = filter_var($arrRow['totalOnly'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($blnGenderUnknown) {
                $intMale = null;
                $intFemale = null;
                $intTotal = self::_countOrNull($arrRow['total'] ?? null);
            } else {
                $intMale = self::_countOrNull($arrRow['male'] ?? null);
                $intFemale = self::_countOrNull($arrRow['female'] ?? null);
                $intSexTotal = ArrivalResidence::effectiveTotal($intMale, $intFemale, null);
                $intGivenTotal = self::_countOrNull($arrRow['total'] ?? null);
                $blnKeepGivenTotal = $intGivenTotal !== null && ($intSexTotal === null || $intGivenTotal > $intSexTotal);
                $intTotal = $blnKeepGivenTotal ? $intGivenTotal : $intSexTotal;
            }

            $arrRows[] = [
                'bucket' => $objBucket->value,
                'name' => self::hasNamedOrigins($objBucket) && $strName !== '' ? $strName : null,
                'male' => $intMale,
                'female' => $intFemale,
                'total' => $intTotal,
                'gender_unknown' => $blnGenderUnknown,
            ];
        } // end foreach origin row

        return $arrRows;
    } // end normalize

    /**
     * The four DTA-1 residence groups summed from normalized rows, in the
     * `residence` input shape ArrivalRecorder already stores: each part is
     * the sum of the rows that gave it, or null when no row did.
     *
     * @param  array<int, array{bucket: string, male: ?int, female: ?int, total: ?int}>  $arrRows
     * @return array<string, array{male: ?int, female: ?int, total: ?int}>
     */
    public static function residenceFromRows(array $arrRows): array
    {
        $arrResidence = [];

        foreach (ArrivalResidence::cases() as $objBucket) {
            $arrResidence[$objBucket->value] = ['male' => null, 'female' => null, 'total' => null];
        } // end foreach residence group

        foreach ($arrRows as $arrRow) {
            foreach (['male', 'female', 'total'] as $strPart) {
                if ($arrRow[$strPart] !== null) {
                    $arrResidence[$arrRow['bucket']][$strPart] = (int) $arrResidence[$arrRow['bucket']][$strPart] + $arrRow[$strPart];
                }
            } // end foreach part
        } // end foreach origin row

        return $arrResidence;
    } // end residenceFromRows

    /**
     * The name with the most visitors in one group (ties: the first
     * listed), for the existing single-name columns arr_local_origin_place
     * and arr_foreign_country that the "Top Origin Provinces / Countries"
     * report lines read. Null when no named row has a visitor.
     *
     * @param  array<int, array{bucket: string, name: ?string, total: ?int}>  $arrRows
     */
    public static function largestName(array $arrRows, ArrivalResidence $objBucket): ?string
    {
        $strName = null;
        $intMost = 0;

        foreach ($arrRows as $arrRow) {
            $blnCandidate = $arrRow['bucket'] === $objBucket->value && $arrRow['name'] !== null && (int) $arrRow['total'] > $intMost;

            if ($blnCandidate) {
                $strName = $arrRow['name'];
                $intMost = (int) $arrRow['total'];
            }
        } // end foreach origin row

        return $strName;
    } // end largestName

    /**
     * The origin rows the Group Breakdown starts with when editing
     * $objArrival: its saved rows, or — for a record saved before origin
     * details existed — one row per residence group that has figures. A
     * legacy province or country name not on today's list is left out of
     * the row (it could not be saved again) and returned as legacyName so
     * the form can say so; a legacy group whose Total is larger than its
     * Male + Female opens as a total-only row and reports the sex figures
     * it can no longer keep as legacyNote.
     *
     * @return array<int, array{bucket: string, name: ?string, male: string|int, female: string|int, total: string|int, totalOnly: bool, legacyName: ?string, legacyNote: ?string}>
     */
    public static function formRows(?Arrival $objArrival): array
    {
        if ($objArrival === null) {
            return [];
        }

        $arrSaved = $objArrival->originDetails();

        if ($arrSaved !== []) {
            return array_map(fn (array $arrRow) => [
                'bucket' => $arrRow['bucket'],
                'name' => $arrRow['name'],
                'male' => $arrRow['male'] ?? '',
                'female' => $arrRow['female'] ?? '',
                'total' => $arrRow['total'] ?? '',
                'totalOnly' => $arrRow['gender_unknown'],
                'legacyName' => null,
                'legacyNote' => null,
            ], $arrSaved);
        }

        return self::_legacyFormRows($objArrival);
    } // end formRows

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function _legacyFormRows(Arrival $objArrival): array
    {
        $arrRows = [];
        $blnHasResidence = false;

        foreach ($objArrival->residenceBreakdown() as $arrPart) {
            $blnHasResidence = $blnHasResidence || $arrPart['total'] !== null || $arrPart['male'] !== null || $arrPart['female'] !== null;
        } // end foreach residence group

        foreach ($objArrival->residenceBreakdown() as $strBucket => $arrPart) {
            $objBucket = $arrPart['category'];
            $intMale = $arrPart['male'];
            $intFemale = $arrPart['female'];
            $intTotal = $arrPart['total'];

            // Before the DTA-1 columns, only the foreign count was placeable.
            if (! $blnHasResidence && $objBucket === ArrivalResidence::ForeignCountry && $objArrival->arr_party_foreign !== null) {
                $intTotal = (int) $objArrival->arr_party_foreign;
            }

            if ($intMale === null && $intFemale === null && $intTotal === null) {
                continue;
            }

            $strStoredName = match ($objBucket) {
                ArrivalResidence::OtherProvince => $objArrival->arr_local_origin_scope === ArrivalOriginScope::OutsideProvince ? $objArrival->arr_local_origin_place : null,
                ArrivalResidence::ForeignCountry => $objArrival->arr_foreign_country,
                default => null,
            };
            $blnNameValid = $strStoredName !== null && self::isValidName($objBucket, $strStoredName);
            $intKnownSex = (int) $intMale + (int) $intFemale;
            $blnSexPartial = ($intMale !== null || $intFemale !== null) && $intTotal !== null && $intTotal > $intKnownSex;
            $blnTotalOnly = ($intMale === null && $intFemale === null) || $blnSexPartial;

            $arrRows[] = [
                'bucket' => $strBucket,
                'name' => $blnNameValid ? $strStoredName : null,
                // Kept in the row even when it opens total-only, so switching
                // to the split restores them; only the active mode is sent.
                'male' => $intMale ?? '',
                'female' => $intFemale ?? '',
                'total' => $intTotal ?? '',
                'totalOnly' => $blnTotalOnly,
                'legacyName' => $strStoredName !== null && ! $blnNameValid ? $strStoredName : null,
                'legacyNote' => $blnSexPartial
                    ? 'The earlier record also had '.($intMale ?? 0).' male and '.($intFemale ?? 0).' female in this group. Use the male/female split to keep them.'
                    : null,
            ];
        } // end foreach residence group

        return $arrRows;
    } // end _legacyFormRows

    private static function _countOrNull(mixed $mixValue): ?int
    {
        return $mixValue === null || $mixValue === '' ? null : (int) $mixValue;
    } // end _countOrNull
}
