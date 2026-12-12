<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Ends a report request that cannot go ahead right now (nothing to
 * export, figures that do not add up, a PDF that failed to render) with a
 * friendly message on the page the user came from, instead of a bare 422 or
 * 500 error page. Authorization refusals stay 403 and never come here.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;

class ReportRefusal
{
    /**
     * Sends the user back with $strMessage as a toast. $strFallbackUrl is
     * used when the browser sent no referrer — for example a download
     * opened in a new tab — so the user always lands on a working page.
     * The message must be user-facing text only, never internal details.
     */
    public static function backWith(string $strMessage, string $strFallbackUrl, string $strTone = 'danger'): never
    {
        throw new HttpResponseException(
            redirect()->back(302, [], $strFallbackUrl)
                ->with('toast', $strMessage)
                ->with('toast_tone', $strTone)
        );
    } // end backWith
}
