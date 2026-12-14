<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Lets a model ask whether a photo file it points to is still in
 * storage, so pages show their normal placeholder instead of a broken
 * image when a file has gone missing. The database row is never changed.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models\Concerns;

use App\Services\ImageFileStore;
use Illuminate\Support\Facades\Storage;
use Throwable;

trait ChecksStoredFiles
{
    /**
     * Answers already looked up for this model instance, keyed by
     * "disk|path", so a page that asks several times checks storage once.
     *
     * @var array<string, bool>
     */
    private array $arrStoredFileChecks = [];

    /**
     * Whether $strPath exists on $strDisk. A null or empty path is false. A
     * storage error is reported and treated as missing, so the page falls
     * back to its placeholder instead of failing.
     */
    protected function storedFileExists(string $strDisk, ?string $strPath): bool
    {
        if ($strPath === null || $strPath === '') {
            return false;
        }

        // A photo on the off-container host counts as present without a
        // network call: checking it here would make every page that shows a
        // photo wait on the host. See App\Services\ImageFileStore.
        if (ImageFileStore::isRemote($strPath)) {
            return true;
        }

        $strKey = $strDisk.'|'.$strPath;

        if (! array_key_exists($strKey, $this->arrStoredFileChecks)) {
            try {
                $this->arrStoredFileChecks[$strKey] = Storage::disk($strDisk)->exists($strPath);
            } catch (Throwable $errStorage) {
                report($errStorage);
                $this->arrStoredFileChecks[$strKey] = false;
            }
        }

        return $this->arrStoredFileChecks[$strKey];
    }
}
