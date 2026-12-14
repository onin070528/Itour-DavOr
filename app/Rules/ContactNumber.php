<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validation rule: a contact number has digits only (spaces and brackets allowed as formatting) and at most 11 digits — or, where international numbers are allowed (the arrival forms), a leading + and at most 15 digits.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Rules;

use App\Support\ContactNumber as ContactNumberFormat;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ContactNumber implements ValidationRule
{
    /**
     * @param  bool  $blnAllowInternational  also accept "+" and up to 15 digits (a foreign tourist's number)
     */
    public function __construct(private bool $blnAllowInternational = false) {}

    public function validate(string $strAttribute, mixed $mixValue, Closure $fnFail): void
    {
        if ($this->blnAllowInternational && ContactNumberFormat::isInternational($mixValue)) {
            $this->_validateInternational(trim((string) $mixValue), $fnFail);

            return;
        }

        if (! is_string($mixValue) || ! preg_match(ContactNumberFormat::ALLOWED_PATTERN, $mixValue)) {
            $fnFail('The contact number may contain numbers only.');

            return;
        }

        $intDigits = strlen(ContactNumberFormat::digits($mixValue));

        if ($intDigits === 0) {
            $fnFail('The contact number may contain numbers only.');
        } elseif ($intDigits > ContactNumberFormat::MAX_DIGITS) {
            $fnFail('The contact number can have at most '.ContactNumberFormat::MAX_DIGITS.' digits.');
        }
    }

    /**
     * A leading + then digits (spaces, brackets and hyphens as formatting), at most 15 digits.
     */
    private function _validateInternational(string $strValue, Closure $fnFail): void
    {
        $intDigits = strlen(ContactNumberFormat::digits($strValue));

        if (! preg_match(ContactNumberFormat::INTERNATIONAL_PATTERN, $strValue) || $intDigits === 0) {
            $fnFail('The contact number may contain numbers only, with + in front for an international number.');
        } elseif ($intDigits > ContactNumberFormat::MAX_INTERNATIONAL_DIGITS) {
            $fnFail('An international contact number can have at most '.ContactNumberFormat::MAX_INTERNATIONAL_DIGITS.' digits.');
        }
    } // end _validateInternational
}
