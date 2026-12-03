<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Generates a random temporary password for newly created accounts.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

class PassphraseGenerator
{
    public const LENGTH = 14;

    // Summary comment: look-alike characters (I, O, l, 0, 1) are left out
    // because the password may be copied by hand. The symbols are ones Blade
    // does not HTML-escape, so the plain-text welcome email shows them as is.
    private const UPPERCASE = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LOWERCASE = 'abcdefghijkmnopqrstuvwxyz';

    private const NUMBERS = '23456789';

    private const SYMBOLS = '!@#$%*?';

    /**
     * A 14-character temporary password with at least one uppercase letter,
     * one lowercase letter and one number. Symbols may appear but are not
     * required. Every character comes from random_int() (cryptographically
     * secure); a draw missing a required group is thrown away and redrawn
     * whole, so no position is predictable.
     */
    public static function generate(): string
    {
        $strAlphabet = self::UPPERCASE.self::LOWERCASE.self::NUMBERS.self::SYMBOLS;
        $intLastIndex = strlen($strAlphabet) - 1;

        do {
            $strPassword = '';

            for ($intPosition = 0; $intPosition < self::LENGTH; $intPosition++) {
                $strPassword .= $strAlphabet[random_int(0, $intLastIndex)];
            }

            $blnHasRequiredGroups = strpbrk($strPassword, self::UPPERCASE) !== false
                && strpbrk($strPassword, self::LOWERCASE) !== false
                && strpbrk($strPassword, self::NUMBERS) !== false;
        } while (! $blnHasRequiredGroups);

        return $strPassword;
    }
}
