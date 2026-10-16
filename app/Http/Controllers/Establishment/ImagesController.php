<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Establishment photo upload for the account's own listing (sent to the LGU for approval).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/*
 * System     : iTOUR - Integrated Tourism Information and Monitoring System
 * Purpose    : Establishment photo upload — for the account's own establishment only. The
 *              Photos page itself is merged into the Establishment Profile page (see
 *              routes/web.php's redirect and Establishment\ProfileController); this
 *              controller now only handles the upload action.
 * Programmer : <name(s)>
 * Copyright  : 2026 University of Mindanao. All rights reserved.
 */

namespace App\Http\Controllers\Establishment;

use App\Http\Controllers\Concerns\ManagesEstablishmentImages;
use App\Http\Requests\UploadEstablishmentImageRequest;
use App\Models\Listing;
use App\Services\EstablishmentImageUploader;
use App\Services\ListingPublishWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImagesController extends EstablishmentController
{
    use ManagesEstablishmentImages;

    public function store(UploadEstablishmentImageRequest $objRequest, EstablishmentImageUploader $objUploader, ListingPublishWorkflow $objWorkflow): RedirectResponse
    {
        $objListing = $this->_ownListing($objRequest);
        $arrData = $objRequest->validated();

        $arrUploadedImages = $objUploader->upload($objRequest->user(), $objListing, $arrData['photos'], $arrData['credit'] ?? null);

        // On a published profile the photo is part of the change request (QA D2).
        if ($objListing->isPubliclyVisible()) {
            $objWorkflow->openEstablishmentChangeRequest($objRequest->user(), $objListing);
        }

        // Establishment uploads only happen while the profile or its change request is unsent (ImagePolicy::uploadFor()).
        return back()->with('toast', count($arrUploadedImages) === 1
            ? 'Photo added. It is sent for review when you submit to the LGU.'
            : count($arrUploadedImages).' photos added. They are sent for review when you submit to the LGU.');
    }

    private function _ownListing(Request $objRequest): Listing
    {
        abort_if($objRequest->user()->lst_id === null, 403, 'Your account is not linked to an establishment yet.');

        return Listing::query()->findOrFail($objRequest->user()->lst_id);
    }
}
