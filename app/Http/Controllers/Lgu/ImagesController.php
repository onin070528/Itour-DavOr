<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: LGU photo upload on behalf of paper/no-account establishments, and the LGU's approval
 * queue.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Lgu;

use App\Http\Controllers\Concerns\AuthorizesOwnMunicipality;
use App\Http\Controllers\Concerns\ManagesEstablishmentImages;
use App\Http\Controllers\Concerns\ManagesListingPhotoCredit;
use App\Http\Controllers\Concerns\ReviewsEstablishmentImageQueue;
use App\Http\Requests\UploadEstablishmentImageRequest;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Policies\ImagePolicy;
use App\Services\EstablishmentImageReviewer;
use App\Services\EstablishmentImageUploader;
use App\Support\PhotoUploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ImagesController extends LguController
{
    use AuthorizesOwnMunicipality;
    use ManagesEstablishmentImages;
    use ManagesListingPhotoCredit;
    use ReviewsEstablishmentImageQueue;

    /**
     * Photos page: approval queue only — establishments upload their own
     * photos from their accounts and the LGU approves or returns them.
     */
    public function index(Request $objRequest): View
    {
        $objUser = $objRequest->user();

        $objQueuedImages = EstablishmentImage::query()
            ->with(['listing', 'uploadedBy', 'replaces'])
            ->awaitingLguDecision($objUser)
            ->orderBy('img_created_at')
            ->get();

        return $this->renderLgu($objRequest, 'lgu.images.index', 'images.index', 'Photos', [
            'cards' => $this->_queueCards($objQueuedImages),
        ]);
    }

    public function store(UploadEstablishmentImageRequest $objRequest, EstablishmentImageUploader $objUploader): RedirectResponse
    {
        $arrData = $objRequest->validated();
        $objListing = Listing::query()->findOrFail($arrData['listing_id']);

        $arrUploadedImages = $objUploader->upload($objRequest->user(), $objListing, $arrData['photos'], $arrData['credit'] ?? null);

        return back()
            ->with('toast', count($arrUploadedImages) === 1
                ? 'The photo was submitted for approval.'
                : count($arrUploadedImages).' photos were submitted for approval.')
            ->with('photo_notice', PhotoUploadLimits::belowRecommendedNotice($arrData['photos']));
    }

    /**
     * Photo management page for one establishment — thumbnails, status,
     * Add/Replace/Remove/Set Cover/reorder. Reached from the LGU's
     * Establishments directory list.
     */
    public function manage(Request $objRequest, Listing $listing, ImagePolicy $objPolicy): View
    {
        $this->authorizeOwnMunicipality($objRequest, $listing);

        return $this->renderLgu($objRequest, 'lgu.images.manage', 'directory.establishments', 'Photos', [
            'listing' => $listing,
            'images' => $listing->establishmentImages,
            'canUpload' => $objPolicy->uploadFor($objRequest->user(), $listing),
        ]);
    }

    /**
     * The old, separate Photo Approvals page no longer exists — the Photos
     * page is the approval queue now.
     */
    public function queue(): RedirectResponse
    {
        return redirect()->route('lgu.images.index');
    }

    /**
     * $image — not $objImage — matches the {image} route segment so
     * Laravel's implicit model binding resolves it (framework-required;
     * ITD naming is exempt here).
     */
    public function approve(Request $objRequest, EstablishmentImage $image, EstablishmentImageReviewer $objReviewer): RedirectResponse
    {
        // Refused or stale before anything else; the reviewer re-checks
        // the photo again under a row lock.
        $objRefusal = $this->_photoDecisionRefusal($objRequest, $image, $objReviewer);

        if ($objRefusal !== null) {
            return $objRefusal;
        }

        $strDecision = $objReviewer->approve($objRequest->user(), $image);

        if ($strDecision === null) {
            return $this->_photoAlreadyHandled();
        }

        return back()->with('toast', $strDecision === EstablishmentImageReviewer::DECISION_VERIFIED
            ? 'Photo verified — sent to the Provincial Tourism Office for approval.'
            : 'Photo approved — it is now live.');
    }

    public function return(Request $objRequest, EstablishmentImage $image, EstablishmentImageReviewer $objReviewer): RedirectResponse
    {
        // Refused or stale before anything else; the reviewer re-checks
        // the photo again under a row lock.
        $objRefusal = $this->_photoDecisionRefusal($objRequest, $image, $objReviewer);

        if ($objRefusal !== null) {
            return $objRefusal;
        }

        $arrData = $objRequest->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if (! $objReviewer->returnImage($objRequest->user(), $image, $arrData['reason'])) {
            return $this->_photoAlreadyHandled();
        }

        return back()->with('toast', 'Photo returned to the uploader.');
    }

    /**
     * "Approve all" on one establishment's card — approves every id in
     * $arrImageIds that is still Pending and passes a fresh per-image
     * authorization re-check; anything else is silently skipped.
     */
    public function approveBatch(Request $objRequest, Listing $listing, EstablishmentImageReviewer $objReviewer): RedirectResponse
    {
        $this->authorizeOwnMunicipality($objRequest, $listing);

        $arrData = $objRequest->validate([
            'image_ids' => ['required', 'array', 'min:1'],
            'image_ids.*' => ['integer'],
        ]);

        $arrResult = $objReviewer->approveBatch($objRequest->user(), $listing, $arrData['image_ids']);

        // The LGU's approval of establishment photos verifies them for the PTO (QA P2).
        return back()->with('toast', $this->_batchOutcomeMessage($arrResult, 'verified and sent to the PTO'));
    }

    /**
     * "Return all" (every pending id on the card) and "Return this one" (a
     * single id) both post here — the reviewer always supplies a reason.
     */
    public function returnBatch(Request $objRequest, Listing $listing, EstablishmentImageReviewer $objReviewer): RedirectResponse
    {
        $this->authorizeOwnMunicipality($objRequest, $listing);

        $arrData = $objRequest->validate([
            'image_ids' => ['required', 'array', 'min:1'],
            'image_ids.*' => ['integer'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $arrResult = $objReviewer->returnBatch($objRequest->user(), $listing, $arrData['image_ids'], $arrData['reason']);

        return back()->with('toast', $this->_batchOutcomeMessage($arrResult, 'returned'));
    }

    /**
     * @return Collection<int, Listing>
     */
    private function _eligibleListings(Request $objRequest): Collection
    {
        $objUser = $objRequest->user();

        // The same rule as the upload itself (ImagePolicy::uploadFor()), so the
        // list never offers a listing the upload would refuse.
        return Listing::query()
            ->where('mun_id', $objUser->mun_id)
            ->orderBy('lst_name')
            ->get()
            ->filter(fn (Listing $objListing) => app(ImagePolicy::class)->uploadFor($objUser, $objListing))
            ->values();
    }

    /**
     * WHO may decide this photo: a genuine refusal (another municipality,
     * the LGU's own upload, a profile not sent yet) is a 403; a photo that
     * was already decided gets a friendly "nothing was changed" instead.
     * Returns null when the reviewer may go ahead.
     */
    private function _photoDecisionRefusal(Request $objRequest, EstablishmentImage $objImage, EstablishmentImageReviewer $objReviewer): ?RedirectResponse
    {
        $objUser = $objRequest->user();

        if ($objUser->can('approve', $objImage)) {
            return null;
        }

        $blnIsStale = $objUser->can('view', $objImage) && $objReviewer->isAlreadyDecidedFor($objUser, $objImage);
        abort_unless($blnIsStale, 403);

        return $this->_photoAlreadyHandled();
    } // end _photoDecisionRefusal

    /** The friendly answer for a photo someone already decided. */
    private function _photoAlreadyHandled(): RedirectResponse
    {
        return back()
            ->with('toast', 'This photo was already handled — it is no longer waiting for your decision. Nothing was changed.')
            ->with('toast_tone', 'warning');
    } // end _photoAlreadyHandled
}
