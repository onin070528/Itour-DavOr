<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Saves the credit of a listing's own (fallback) photo, for the LGU and PTO photo pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Concerns;

use App\Models\Listing;
use App\Support\OperationLogger;
use App\Support\PhotoCredit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait ManagesListingPhotoCredit
{
    /**
     * Applies immediately, like the credit of an uploaded photo.
     */
    public function updateListingPhotoCredit(Request $objRequest, Listing $listing): RedirectResponse
    {
        abort_unless($objRequest->user()->can('update', $listing), 403);

        $arrData = $objRequest->validate(PhotoCredit::rules());
        $arrBefore = $listing->getOriginal();

        $listing->forceFill([
            'lst_photo_status' => $arrData['photo_status'],
            'lst_photo_credit' => $arrData['credit'] ?? null,
            'lst_photo_credit_short' => $arrData['credit_short'] ?? null,
            'lst_photo_source_url' => $arrData['source_url'] ?? null,
        ])->save();

        OperationLogger::updated($objRequest->user(), 'listing', $listing->lst_id, $listing->mun_id, $listing->lst_id, OperationLogger::diff($arrBefore, $listing));

        return back()->with('toast', 'Photo credit saved.');
    }
}
