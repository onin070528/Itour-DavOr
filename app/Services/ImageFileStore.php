<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The one place every photo pipeline stores, reads and removes a
 * processed photo — on the ordinary disk, or on the off-container photo
 * host while the deployment has no persistent disk.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Exceptions\ImageStorageFailedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Establishment, event and activity photos all keep a single "reference"
 * in their existing column (img_path, evt_image, act_image, ...). A
 * reference is either:
 *
 *  - a path on a Laravel disk, exactly as before ("event-images/ab12.jpg"), or
 *  - an "https://" URL, when the photo was stored on the host.
 *
 * Both shapes fit the existing varchar(255) columns, so no table changes
 * and no data migration are needed, and rows written before the host was
 * switched on keep working untouched.
 *
 * Which one a new upload becomes is decided only here, by
 * ImgbbImageHost::isEnabled(). Swapping ImgBB for real object storage
 * later means changing this class and nothing else.
 */
class ImageFileStore
{
    public function __construct(private readonly ImgbbImageHost $objHost = new ImgbbImageHost) {}

    /**
     * Whether a stored reference points at the photo host rather than a disk.
     */
    public static function isRemote(?string $strReference): bool
    {
        return $strReference !== null && str_starts_with($strReference, 'https://');
    }

    /**
     * Stores the processed bytes and returns the reference to keep in the
     * database. $strPath is the path the photo would have on $strDisk; it
     * is also the name given to the hosted copy, so hosted photos stay
     * recognisable. Falls back to the disk when the host is switched off.
     *
     * @throws ImageStorageFailedException When the host is on but the upload fails.
     */
    public function put(string $strDisk, string $strPath, string $strContents): string
    {
        if ($this->objHost->isEnabled()) {
            return $this->objHost->upload($strContents, basename($strPath));
        }

        if (! Storage::disk($strDisk)->put($strPath, $strContents)) {
            throw new ImageStorageFailedException(ImageStorageFailedException::REQUEST_FAILED);
        }

        return $strPath;
    }

    /**
     * Removes stored photos. Disk paths are deleted; a hosted photo cannot
     * be deleted with an API key alone, so its reference is simply dropped
     * by the caller and the file stays on the host — see ImgbbImageHost.
     *
     * @param  array<int, ?string>|string|null  $mixReferences
     */
    public function delete(string $strDisk, array|string|null $mixReferences): void
    {
        $arrPaths = collect(is_array($mixReferences) ? $mixReferences : [$mixReferences])
            ->filter(fn (?string $strReference) => $strReference !== null && $strReference !== '' && ! self::isRemote($strReference))
            ->values()
            ->all();

        if ($arrPaths === []) {
            return;
        }

        try {
            Storage::disk($strDisk)->delete($arrPaths);
        } catch (Throwable $errDelete) {
            report($errDelete);
        }
    }

    /**
     * Whether the photo a reference points at is still available. A hosted
     * photo is not checked over the network on every page render — that
     * would make every listing page wait on the host — so it counts as
     * present, and a hosted photo that has gone shows the browser's own
     * broken-image handling instead of the placeholder.
     */
    public function exists(string $strDisk, ?string $strReference): bool
    {
        if ($strReference === null || $strReference === '') {
            return false;
        }

        if (self::isRemote($strReference)) {
            return true;
        }

        return Storage::disk($strDisk)->exists($strReference);
    }

    /**
     * The photo's bytes, for a photo the application must serve itself
     * instead of linking to (an establishment photo behind
     * App\Policies\ImagePolicy).
     *
     * @throws ImageStorageFailedException
     */
    public function contents(string $strDisk, string $strReference): string
    {
        if (! self::isRemote($strReference)) {
            return (string) Storage::disk($strDisk)->get($strReference);
        }

        // Cached by URL: a stored photo never changes (a replacement is a
        // new upload with a new URL), so the host is called once per photo
        // instead of once per page view.
        $strCacheKey = 'hosted_photo:'.hash('sha256', $strReference);
        $strCached = Cache::get($strCacheKey);

        if (is_string($strCached)) {
            return $strCached;
        }

        $strContents = $this->objHost->contents($strReference);

        if (strlen($strContents) <= (int) config('services.imgbb.max_cached_bytes')) {
            Cache::put($strCacheKey, $strContents, (int) config('services.imgbb.cache_seconds'));
        }

        return $strContents;
    }
}
