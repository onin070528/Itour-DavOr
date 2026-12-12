<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates an uploaded photo meets the configured minimum width/height (I2).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Rules;

use App\Support\PhotoUploadLimits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class MinimumImageDimensions implements ValidationRule
{
    public function validate(string $strAttribute, mixed $objValue, Closure $fnFail): void
    {
        if (! $objValue instanceof UploadedFile) {
            $fnFail('Please choose a photo to upload.');

            return;
        }

        $arrImageSize = @getimagesize($objValue->getRealPath());

        if ($arrImageSize === false) {
            $fnFail('This file is not a readable photo. Please use a different one.');

            return;
        }

        [$intWidth, $intHeight] = $arrImageSize;

        // Only the mandatory minimum is enforced here; a photo below the
        // recommended size is accepted with a note (PhotoUploadLimits).
        if (! PhotoUploadLimits::isAboveMinimum((int) $intWidth, (int) $intHeight)) {
            $fnFail(PhotoUploadLimits::tooSmallMessage((int) $intWidth, (int) $intHeight));
        }
    }
}
