<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The effective establishment photo upload limits — the app's own
 * limits (config/establishment_images.php) combined with PHP's upload
 * limits — for messages, help text, and the browser-side pre-check; and
 * the photo resolution policy (mandatory minimum, recommended size) shared
 * by listing and activity photos.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * PHP rejects a file above upload_max_filesize, and discards the whole
 * form (every typed field included) when the request is above
 * post_max_size, before Laravel can validate anything. The browser-side
 * check uses these numbers to stop such a submit before it is sent.
 */
class PhotoUploadLimits
{
    // Room left in post_max_size for the other form fields.
    private const FORM_OVERHEAD_BYTES = 262144;

    /**
     * Largest single photo accepted: the app limit, or PHP's
     * upload_max_filesize if that is lower.
     */
    public static function maxPhotoBytes(): int
    {
        $intAppLimitBytes = (int) config('establishment_images.max_file_size_kb') * 1024;
        $intPhpLimitBytes = (int) UploadedFile::getMaxFilesize();

        return $intPhpLimitBytes > 0 ? min($intAppLimitBytes, $intPhpLimitBytes) : $intAppLimitBytes;
    }

    /**
     * Largest total size of the photos in one submit, so the request stays
     * under post_max_size. 0 means PHP sets no limit.
     */
    public static function maxTotalBytes(): int
    {
        $intPostLimitBytes = self::_iniBytes((string) ini_get('post_max_size'));

        return $intPostLimitBytes > 0 ? max($intPostLimitBytes - self::FORM_OVERHEAD_BYTES, 0) : 0;
    }

    /**
     * The single-photo limit for people, e.g. "5 MB".
     */
    public static function maxPhotoLabel(): string
    {
        return self::sizeLabel(self::maxPhotoBytes());
    }

    /**
     * A byte count for people, in whole MB when exact, e.g. "5 MB" or "7.8 MB".
     */
    public static function sizeLabel(int $intBytes): string
    {
        $fltMegabytes = $intBytes / 1048576;
        $strNumber = rtrim(rtrim(number_format($fltMegabytes, 1, '.', ''), '0'), '.');

        return "{$strNumber} MB";
    }

    /**
     * The mandatory minimum resolution for people, e.g. "640 × 426 pixels".
     * Below it a photo is refused (App\Rules\MinimumImageDimensions).
     */
    public static function minimumSizeLabel(): string
    {
        return (int) config('establishment_images.min_width_px').' × '.(int) config('establishment_images.min_height_px').' pixels';
    }

    /**
     * The recommended resolution for people, e.g. "1200 × 800 pixels".
     * Below it a photo is still accepted, with an informational note.
     */
    public static function recommendedSizeLabel(): string
    {
        return (int) config('establishment_images.recommended_width_px').' × '.(int) config('establishment_images.recommended_height_px').' pixels';
    }

    /**
     * Whether a photo of this size meets the mandatory minimum.
     */
    public static function isAboveMinimum(int $intWidth, int $intHeight): bool
    {
        return $intWidth >= (int) config('establishment_images.min_width_px')
            && $intHeight >= (int) config('establishment_images.min_height_px');
    }

    /**
     * Whether a photo of this size is smaller than the recommended resolution.
     */
    public static function isBelowRecommended(int $intWidth, int $intHeight): bool
    {
        return $intWidth < (int) config('establishment_images.recommended_width_px')
            || $intHeight < (int) config('establishment_images.recommended_height_px');
    }

    /**
     * The refusal message for a photo below the mandatory minimum. The
     * browser pre-check (resources/js/establishment_form.js) uses the same words.
     */
    public static function tooSmallMessage(int $intWidth, int $intHeight): string
    {
        return "This photo is {$intWidth} × {$intHeight} pixels, which is too small. Please use a photo at least ".self::minimumSizeLabel().'.';
    }

    /**
     * The informational note shown after saving when one or more accepted
     * photos are smaller than the recommended resolution; null when every
     * photo meets it. Reads only the image header, as the rules do.
     *
     * @param  array<int, mixed>  $arrFiles
     */
    public static function belowRecommendedNotice(array $arrFiles): ?string
    {
        $intBelowCount = 0;
        $intFileCount = 0;

        foreach ($arrFiles as $objFile) {
            if (! $objFile instanceof UploadedFile) {
                continue;
            }

            $intFileCount++;
            $arrImageSize = @getimagesize($objFile->getRealPath());
            $blnIsBelow = $arrImageSize !== false && self::isBelowRecommended((int) $arrImageSize[0], (int) $arrImageSize[1]);

            if ($blnIsBelow) {
                $intBelowCount++;
            }
        } // end foreach file

        if ($intBelowCount === 0) {
            return null;
        }

        $strRecommended = self::recommendedSizeLabel();

        if ($intFileCount === 1) {
            return "Note: this photo is smaller than the recommended {$strRecommended}. It was accepted, but it may look less sharp on large screens.";
        }

        $strCount = $intBelowCount === 1 ? '1 of these photos is' : "{$intBelowCount} of these photos are";

        return "Note: {$strCount} smaller than the recommended {$strRecommended}. They were accepted, but they may look less sharp on large screens.";
    }

    /**
     * Converts a php.ini size such as "8M" or "1G" to bytes.
     */
    private static function _iniBytes(string $strValue): int
    {
        $strValue = trim($strValue);

        if ($strValue === '') {
            return 0;
        }

        $intNumber = (int) $strValue;
        $strUnit = strtolower(substr($strValue, -1));

        return match ($strUnit) {
            'g' => $intNumber * 1073741824,
            'm' => $intNumber * 1048576,
            'k' => $intNumber * 1024,
            default => $intNumber,
        };
    }
}
