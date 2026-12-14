<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Normalizes and formats hotline, establishment and arrival contact numbers (up to 11 digits; the arrival forms also accept an international number, + and up to 15 digits).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

/**
 * Digits are what count: spaces, brackets, and hyphens are formatting only.
 * The same grouping runs in the browser (resources/js/contact_number.js):
 *   09xx mobile        -> 0998 598 7121
 *   02 Metro Manila    -> (02) 8123 4567
 *   0 + area code      -> (087) 388 3611
 *   up to 5 digits     -> 911 (as typed)
 *   other local number -> 388 3611 / 8123 4567
 * Values are stored formatted, like the numbers already saved.
 */
class ContactNumber
{
    public const MAX_DIGITS = 11;

    /** Most digits of an international number (ITU-T E.164), used only where allowed. */
    public const MAX_INTERNATIONAL_DIGITS = 15;

    /**
     * Characters a contact number may contain before formatting.
     */
    public const ALLOWED_PATTERN = '/^[0-9\s()\-]*$/';

    /**
     * An international number: a leading + then the same characters.
     */
    public const INTERNATIONAL_PATTERN = '/^\+[0-9\s()\-]*$/';

    /**
     * Whether the value is written as an international number (starts with +).
     */
    public static function isInternational(mixed $mixValue): bool
    {
        return is_string($mixValue) && str_starts_with(trim($mixValue), '+');
    } // end isInternational

    /**
     * Like normalize(), but an international number (+ and digits) is
     * stored as "+" followed by its digits. Used by the arrival forms, where
     * foreign tourists give their own country's number.
     */
    public static function normalizeAllowingInternational(mixed $mixValue): mixed
    {
        if (! self::isInternational($mixValue)) {
            return self::normalize($mixValue);
        }

        $strValue = trim((string) $mixValue);

        return preg_match(self::INTERNATIONAL_PATTERN, $strValue) ? '+'.self::digits($strValue) : $mixValue;
    } // end normalizeAllowingInternational

    public static function digits(?string $strValue): string
    {
        return preg_replace('/\D/', '', (string) $strValue);
    }

    /**
     * The formatted number for valid input; anything else is returned
     * unchanged so validation can reject it with a clear message.
     */
    public static function normalize(mixed $mixValue): mixed
    {
        if (! is_string($mixValue) || trim($mixValue) === '' || ! preg_match(self::ALLOWED_PATTERN, $mixValue)) {
            return $mixValue;
        }

        return self::format(self::digits($mixValue));
    }

    /**
     * Like normalize(), but an edit that keeps the same digits as the saved
     * number keeps the saved value as it is, so re-saving a form never
     * counts as a change (no change request, no audit entry) just because an
     * older number was stored in another format.
     */
    public static function normalizeAgainst(mixed $mixValue, ?string $strSaved): mixed
    {
        $blnIsSameNumber = is_string($mixValue)
            && $strSaved !== null
            && preg_match(self::ALLOWED_PATTERN, $mixValue)
            && self::digits($mixValue) !== ''
            && self::digits($mixValue) === self::digits($strSaved);

        return $blnIsSameNumber ? $strSaved : self::normalize($mixValue);
    }

    public static function format(string $strDigits): string
    {
        $intLength = strlen($strDigits);

        if (str_starts_with($strDigits, '09')) {
            return self::_group($strDigits, [4, 3, 4]);
        }

        if (str_starts_with($strDigits, '02') && $intLength > 2) {
            return '(02) '.self::_group(substr($strDigits, 2), [4, 4]);
        }

        if (str_starts_with($strDigits, '0') && $intLength > 3) {
            return '('.substr($strDigits, 0, 3).') '.self::_group(substr($strDigits, 3), [3, 4]);
        }

        if ($intLength <= 5) {
            return $strDigits;
        }

        return self::_group($strDigits, $intLength === 8 ? [4, 4] : [3, 4]);
    }

    /**
     * Splits digits into groups of the given sizes; any rest is one more group.
     *
     * @param  array<int, int>  $arrSizes
     */
    private static function _group(string $strDigits, array $arrSizes): string
    {
        $arrGroups = [];
        $intAt = 0;

        foreach ($arrSizes as $intSize) {
            if ($intAt >= strlen($strDigits)) {
                break;
            }
            $arrGroups[] = substr($strDigits, $intAt, $intSize);
            $intAt += $intSize;
        }

        if ($intAt < strlen($strDigits)) {
            $arrGroups[] = substr($strDigits, $intAt);
        }

        return implode(' ', $arrGroups);
    }
}
