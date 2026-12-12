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
use App\Support\PhotoUploadLimits;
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

        return back()
            ->with('toast', $this->_uploadMessage($objListing, count($arrUploadedImages)))
            ->with('photo_notice', PhotoUploadLimits::belowRecommendedNotice($arrData['photos']));
    }

    /**
     * An establishment sends its photos with its own submission
     * (ImagePolicy::uploadFor() allows uploads only while that is unsent).
     * A destination account has no submit step: its photos go to the LGU at
     * once, or when a Draft record is submitted for review.
     */
    private function _uploadMessage(Listing $objListing, int $intCount): string
    {
        $blnIsOne = $intCount === 1;
        $strAdded = $blnIsOne ? 'Photo added.' : "{$intCount} photos added.";
        $strSubject = $blnIsOne ? 'It is' : 'They are';

        if (! $objListing->isDestinationOnly()) {
            return "{$strAdded} {$strSubject} sent for review when you submit to the LGU.";
        }

        if (in_array($objListing->lst_status, Listing::UNSUBMITTED_STATUSES, true)) {
            return "{$strAdded} {$strSubject} sent to your LGU once this destination is submitted for review.";
        }

        return "{$strAdded} {$strSubject} now waiting for your LGU's approval.";
    }

    private function _ownListing(Request $objRequest): Listing
    {
        abort_if($objRequest->user()->lst_id === null, 403, 'Your account is not linked to an establishment yet.');

        return Listing::query()->findOrFail($objRequest->user()->lst_id);
    }
}
