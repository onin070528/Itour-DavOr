<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The effective establishment photo upload limits — the app's own
 * limits (config/establishment_images.php) combined with PHP's upload
 * limits — for messages, help text, and the browser-side pre-check.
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
