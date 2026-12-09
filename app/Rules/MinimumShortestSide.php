<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates that an uploaded photo's shortest side is at least the
 * configured number of pixels, so portrait images (festival posters) and
 * landscape photos are both accepted.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Used for event photos (config 'tourism_directory.event_image_min_shortest_side_px').
 * Listing and activity photos keep MinimumImageDimensions (landscape
 * minimum width and height).
 */
class MinimumShortestSide implements ValidationRule
{
    public function __construct(private readonly int $intMinimumPixels) {}

    public function validate(string $strAttribute, mixed $mixValue, Closure $fnFail): void
    {
        if (! $mixValue instanceof UploadedFile) {
            $fnFail('Please choose a photo to upload.');

            return;
        }

        $arrImageSize = @getimagesize($mixValue->getRealPath());

        if ($arrImageSize === false) {
            $fnFail('This file is not a readable photo. Please use a different one.');

            return;
        }

        [$intWidth, $intHeight] = $arrImageSize;

        if (min($intWidth, $intHeight) < $this->intMinimumPixels) {
            $fnFail("This photo is {$intWidth} × {$intHeight} px, which is too small. Its shortest side must be at least {$this->intMinimumPixels} px.");
        }
    }
}
