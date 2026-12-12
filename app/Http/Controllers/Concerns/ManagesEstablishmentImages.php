<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared Replace/Remove/Cover/Reorder/Credit actions behind the Establishment, LGU, and PTO
 * photo manager pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Concerns;

use App\Enums\PhotoStatus;
use App\Http\Requests\UploadEstablishmentImageRequest;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Policies\ImagePolicy;
use App\Services\EstablishmentImageManager;
use App\Services\EstablishmentImageUploader;
use App\Services\ListingPublishWorkflow;
use App\Support\PhotoCredit;
use App\Support\PhotoUploadLimits;
use App\Support\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * I4: remove, cover, order, and credit all apply immediately — no approval
 * — so these are plain authorize-then-act actions, unlike approve()/
 * return() which only PTO/LGU ever reach. Every method here is reached by
 * all three role controllers (Establishment, Lgu, Pto\DirectoryController's
 * photo manager), each gated by the SAME ImagePolicy::manage() check.
 */
trait ManagesEstablishmentImages
{
    public function replaceImage(Request $objRequest, EstablishmentImage $image, EstablishmentImageUploader $objUploader): RedirectResponse
    {
        abort_unless($objRequest->user()->can('replace', $image), 403);

        // Same per-file rules and messages as every other photo upload. On
        // failure the old photo is untouched and the old input (credit and
        // which Replace dialog was open) comes back; the file must be chosen again.
        $arrData = $objRequest->validate([
            'photo' => UploadEstablishmentImageRequest::photoFileRules(),
            'credit' => ['nullable', 'string', 'max:255'],
        ], UploadEstablishmentImageRequest::photoMessages('photo'));

        try {
            $objUploader->replace($objRequest->user(), $image, $arrData['photo'], $arrData['credit'] ?? null);

            // An establishment replacing a photo of its published profile opens its change request (QA D2).
            if ($objRequest->user()->isEstablishment() && $image->listing->isPubliclyVisible()) {
                app(ListingPublishWorkflow::class)->openEstablishmentChangeRequest($objRequest->user(), $image->listing);
            }
        } catch (ValidationException $objException) {
            return back()->withInput()->withErrors($objException->errors());
        } catch (\Throwable $objException) {
            return $this->_imageActionFailed('replace an establishment image', $objException, $image);
        }

        return back()
            ->with('toast', 'Replacement submitted.')
            ->with('photo_notice', PhotoUploadLimits::belowRecommendedNotice([$arrData['photo']]));
    }

    public function removeImage(Request $objRequest, EstablishmentImage $image, EstablishmentImageManager $objManager): RedirectResponse
    {
        abort_unless($objRequest->user()->can('manage', $image), 403);

        $arrData = $objRequest->validate(['reason' => ['nullable', 'string', 'max:500']]);

        try {
            $objManager->remove($objRequest->user(), $image, $arrData['reason'] ?? null);
        } catch (\Throwable $objException) {
            return $this->_imageActionFailed('remove an establishment image', $objException, $image);
        }

        return back()->with('toast', 'Photo removed.');
    }

    public function setCoverImage(Request $objRequest, EstablishmentImage $image, EstablishmentImageManager $objManager): RedirectResponse
    {
        abort_unless($objRequest->user()->can('manage', $image), 403);

        try {
            $objManager->setCover($objRequest->user(), $image);
        } catch (\Throwable $objException) {
            return $this->_imageActionFailed('set an establishment cover image', $objException, $image);
        }

        return back()->with('toast', 'Cover photo updated.');
    }

    public function updateImageCredit(Request $objRequest, EstablishmentImage $image, EstablishmentImageManager $objManager): RedirectResponse
    {
        abort_unless($objRequest->user()->can('manage', $image), 403);

        // Only the PTO and LGU edit the rights fields; an establishment edits the credit text alone.
        $strCreditRule = in_array($image->img_photo_status, [null, PhotoStatus::Own->value], true) ? 'nullable' : 'required';
        $arrData = $objRequest->validate($objRequest->user()->isEstablishment() || ! $objRequest->has('photo_status')
            ? ['credit' => [$strCreditRule, 'string', 'max:255']]
            : PhotoCredit::rules());

        try {
            $objManager->updateCredit($objRequest->user(), $image, $arrData['credit'] ?? null, isset($arrData['photo_status']) ? [
                'img_photo_status' => $arrData['photo_status'],
                'img_photo_credit_short' => $arrData['credit_short'] ?? null,
                'img_photo_source_url' => $arrData['source_url'] ?? null,
            ] : []);
        } catch (\Throwable $objException) {
            return $this->_imageActionFailed('update an establishment image credit', $objException, $image);
        }

        return back()->with('toast', 'Credit updated.');
    }

    public function reorderImages(Request $objRequest, Listing $listing, EstablishmentImageManager $objManager): RedirectResponse
    {
        // ImagePolicy is called directly here (its Listing argument would
        // resolve to ListingPolicy through the Gate), so a denial is
        // security-logged explicitly (a Gate denial is logged at the 403).
        if (! app(ImagePolicy::class)->manageListing($objRequest->user(), $listing)) {
            SecurityLogger::lguPolicyDenied($objRequest->user(), 'manageListing', $listing);
            abort(403);
        }

        $arrData = $objRequest->validate(['order' => ['required', 'array']]);

        try {
            $objManager->reorder($objRequest->user(), $listing, array_map('intval', $arrData['order']));
        } catch (\Throwable $objException) {
            Log::error('Failed to reorder establishment images.', ['exception' => $objException, 'lst_id' => $listing->lst_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        return back()->with('toast', 'Photo order updated.');
    }

    /**
     * Logs a failed photo action and sends the user back with a plain error toast.
     */
    private function _imageActionFailed(string $strAction, \Throwable $objException, EstablishmentImage $objImage): RedirectResponse
    {
        Log::error('Failed to '.$strAction.'.', ['exception' => $objException, 'img_id' => $objImage->img_id]);

        return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
    }
}
