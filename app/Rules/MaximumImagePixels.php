<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Rejects an uploaded photo whose resolution is too large to
 * process safely (config('establishment_images.max_pixels')).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Reads only the image header (getimagesize), never the pixels, so an
 * oversized or "decompression bomb" file is refused before GD would try
 * to decode it and exhaust PHP's memory. An unreadable file is left to
 * MinimumImageDimensions, which reports it.
 */
class MaximumImagePixels implements ValidationRule
{
    public function validate(string $strAttribute, mixed $objValue, Closure $fnFail): void
    {
        if (! $objValue instanceof UploadedFile) {
            return;
        }

        $arrImageSize = @getimagesize($objValue->getRealPath());

        if ($arrImageSize === false) {
            return;
        }

        $intMaxPixels = (int) config('establishment_images.max_pixels');
        [$intWidth, $intHeight] = $arrImageSize;

        if ($intWidth * $intHeight > $intMaxPixels) {
            $intMaxMegapixels = (int) floor($intMaxPixels / 1000000);

            $fnFail("This photo's resolution is too high ({$intWidth} × {$intHeight} pixels). Please resize it to {$intMaxMegapixels} megapixels or less.");
        }
    }
}
