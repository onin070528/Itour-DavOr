<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validation rule: a contact number has digits only (spaces and brackets allowed as formatting) and at most 11 digits.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Rules;

use App\Support\ContactNumber as ContactNumberFormat;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ContactNumber implements ValidationRule
{
    public function validate(string $strAttribute, mixed $mixValue, Closure $fnFail): void
    {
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
}
