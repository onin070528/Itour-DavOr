<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The only route that ever serves an establishment image file — enforces who may see what.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Exceptions\ImageStorageFailedException;
use App\Models\EstablishmentImage;
use App\Services\ImageFileStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files live on the 'local' disk (storage/app/private — outside the public
 * webroot, never directly reachable, never executed) and are only ever
 * reachable through this one controlled route. A PUBLISHED image's file is
 * served to anyone with long cache headers; anything else (Pending,
 * Returned, Archived) only to a signed-in user App\Policies\ImagePolicy
 * allows to see it.
 */
class EstablishmentImageFileController extends Controller
{
    /**
     * $image/$variant — not the usual Hungarian-prefixed $objImage/$strVariant
     * — because Laravel's implicit route-model binding matches a controller
     * parameter to its route segment by name (framework-required; ITD
     * naming is exempt here).
     */
    public function show(Request $objRequest, EstablishmentImage $image, string $variant): StreamedResponse
    {
        abort_unless(in_array($variant, ['full', 'thumbnail'], true), 404);

        if (! $image->isPublished()) {
            abort_unless($objRequest->user()?->can('view', $image), 404);
        }

        // 404 for a Published image whose establishment isn't publicly
        // visible right now (Suspended/Archived/UNPUBLISHED/not yet
        // published) — "all their images are hidden on public pages"
        // applies here too, not only to the listing pages that link to them.
        if ($image->isPublished() && ! $image->listing->isPubliclyVisible() && ! $objRequest->user()?->can('view', $image)) {
            abort(404);
        }

        $strPath = $variant === 'thumbnail' ? $image->img_thumbnail_path : $image->img_path;

        $arrHeaders = $image->isPublished()
            ? ['Cache-Control' => 'public, max-age=604800, immutable']
            : ['Cache-Control' => 'private, no-store'];

        // A photo kept on the off-container host is fetched and streamed by
        // the server, never linked to: the host's URL is public to anyone
        // holding it, so letting the browser see it would hand out photos
        // this check exists to protect (Pending, Returned, Archived).
        if (ImageFileStore::isRemote($strPath)) {
            return $this->_streamHostedPhoto($strPath, $arrHeaders);
        }

        abort_unless(Storage::disk('local')->exists($strPath), 404);

        return Storage::disk('local')->response($strPath, null, $arrHeaders);
    }

    /**
     * Streams a hosted photo's bytes under this route's own headers. A host
     * that cannot be reached is a 404, so a page shows its placeholder
     * instead of failing.
     *
     * @param  array<string, string>  $arrHeaders
     */
    private function _streamHostedPhoto(string $strUrl, array $arrHeaders): StreamedResponse
    {
        try {
            $strContents = app(ImageFileStore::class)->contents('local', $strUrl);
        } catch (ImageStorageFailedException $errPhoto) {
            report($errPhoto);

            abort(404);
        }

        return response()->stream(
            fn () => print $strContents,
            200,
            [...$arrHeaders, 'Content-Type' => $this->_contentTypeFor($strUrl), 'Content-Length' => (string) strlen($strContents)],
        );
    }

    /**
     * The image type from the hosted file's extension; anything else is
     * served as JPEG, the type every stored photo is re-encoded into unless
     * it is a PNG or WebP.
     */
    private function _contentTypeFor(string $strUrl): string
    {
        return match (strtolower(pathinfo(parse_url($strUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
