<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Uploads an already-processed photo to ImgBB and reads it back —
 * the temporary off-container photo store used while the deployment has no
 * persistent disk.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Exceptions\ImageStorageFailedException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Only the storage step: the photo is validated, re-encoded and resized by
 * the existing processors before it ever reaches this class, so nothing an
 * uploader sent is passed through untouched.
 *
 * ImgBB's free API has no delete call that an API key alone can make (a
 * delete only works through the one-time delete_url it returns), so
 * removing a photo here removes the database row and stops the application
 * showing it, but the file itself stays on ImgBB. That is one more reason
 * this is a temporary measure — see config/services.php 'imgbb'.
 *
 * The API key is read from configuration and never logged, never put in a
 * URL that is reported, and never sent to the browser.
 */
class ImgbbImageHost
{
    /**
     * Whether uploads should go to ImgBB: switched on explicitly and a key
     * is configured. Either missing means the ordinary disks are used.
     */
    public function isEnabled(): bool
    {
        return (bool) config('services.imgbb.enabled') && $this->_key() !== '';
    }

    /**
     * Uploads the photo's bytes and returns the direct image URL.
     *
     * @param  string  $strContents  The processed image bytes.
     * @param  string  $strName  A name for the file on ImgBB; never the uploader's own filename.
     *
     * @throws ImageStorageFailedException
     */
    public function upload(string $strContents, string $strName): string
    {
        if (! $this->isEnabled()) {
            throw new ImageStorageFailedException(ImageStorageFailedException::NOT_CONFIGURED);
        }

        try {
            $objResponse = Http::asForm()
                ->connectTimeout((int) config('services.imgbb.connect_timeout_seconds'))
                ->timeout((int) config('services.imgbb.timeout_seconds'))
                ->retry(2, 500, throw: false)
                ->post(config('services.imgbb.endpoint').'?key='.urlencode($this->_key()), [
                    'name' => $strName,
                    'image' => base64_encode($strContents),
                ]);
        } catch (Throwable $errRequest) {
            // The message is reported without the request, so the key in the
            // query string is never written to the log.
            report(new ImageStorageFailedException(ImageStorageFailedException::REQUEST_FAILED.' ('.class_basename($errRequest).')'));

            throw new ImageStorageFailedException(ImageStorageFailedException::REQUEST_FAILED);
        }

        if (! $objResponse->successful()) {
            throw new ImageStorageFailedException(ImageStorageFailedException::REQUEST_FAILED);
        }

        $strUrl = (string) $objResponse->json('data.url', '');

        if (! str_starts_with($strUrl, 'https://')) {
            throw new ImageStorageFailedException(ImageStorageFailedException::INVALID_RESPONSE);
        }

        return $strUrl;
    }

    /**
     * Reads a hosted photo's bytes back, so a photo that must stay behind
     * the application's own access check is streamed by the server instead
     * of linked to directly.
     *
     * @throws ImageStorageFailedException
     */
    public function contents(string $strUrl): string
    {
        try {
            $objResponse = Http::connectTimeout((int) config('services.imgbb.connect_timeout_seconds'))
                ->timeout((int) config('services.imgbb.timeout_seconds'))
                ->retry(2, 500, throw: false)
                ->get($strUrl);
        } catch (Throwable $errRequest) {
            report($errRequest);

            throw new ImageStorageFailedException(ImageStorageFailedException::REQUEST_FAILED);
        }

        if (! $objResponse->successful()) {
            throw new ImageStorageFailedException(ImageStorageFailedException::REQUEST_FAILED);
        }

        return $objResponse->body();
    }

    private function _key(): string
    {
        return trim((string) config('services.imgbb.key'));
    }
}
