<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Approves or returns a pending establishment image, including the Replace workflow's
 * cover/sort-order handoff.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Enums\ImageSourceRole;
use App\Enums\ImageStatus;
use App\Enums\UserRole;
use App\Models\EstablishmentImage;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\EstablishmentImageApproved;
use App\Notifications\EstablishmentImageBatchDecided;
use App\Notifications\EstablishmentImageReturned;
use App\Support\OperationLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EstablishmentImageReviewer
{
    /** approve() outcome: the LGU verified the photo (it stays PENDING for the PTO). */
    public const DECISION_VERIFIED = 'verified';

    /** approve() outcome: the photo was published. */
    public const DECISION_APPROVED = 'approved';

    /**
     * Approving a plain upload just publishes it. Approving a Replace
     * request does both halves in the SAME transaction — the new image
     * becomes Published (inheriting the old one's cover flag and sort
     * order), and the old one becomes Archived — and archives the OLD row
     * FIRST, before publishing the new one, so the database's
     * one-published-cover-per-establishment partial unique index is never
     * violated even for a single instant in between.
     *
     * The photo is re-read under a row lock and decided only while it is
     * still PENDING and still this reviewer's to decide; otherwise nothing
     * changes and null is returned (someone decided it first, or the page
     * was out of date). $blnIsSystemDecision skips only the policy
     * re-check, for the system's own auto-publish of a PTO upload.
     *
     * @return string|null self::DECISION_VERIFIED, self::DECISION_APPROVED, or null when nothing changed
     */
    public function approve(User $objReviewer, EstablishmentImage $objImage, bool $blnIsSystemDecision = false): ?string
    {
        $arrBefore = [];
        $blnIsVerification = false;

        try {
            $objDecided = DB::transaction(function () use ($objReviewer, $objImage, $blnIsSystemDecision, &$arrBefore, &$blnIsVerification): ?EstablishmentImage {
                $objLocked = EstablishmentImage::query()->lockForUpdate()->find($objImage->img_id);

                if (! $this->_isStillDecidable($objLocked, $objReviewer, $blnIsSystemDecision)) {
                    return null;
                }

                $arrBefore = $objLocked->getOriginal();

                // Summary comment: the LGU's "approve" on an establishment photo is
                // its verification — the photo stays PENDING and moves to the PTO,
                // which alone publishes it (QA P2).
                $blnIsVerification = $this->isLguVerification($objReviewer, $objLocked);

                if ($blnIsVerification) {
                    $this->_applyVerification($objReviewer, $objLocked);
                } else {
                    $this->_applyApproval($objReviewer, $objLocked);
                }

                return $objLocked;
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to approve establishment image.', ['exception' => $objException, 'image_id' => $objImage->img_id]);

            throw ValidationException::withMessages(['image' => 'Something went wrong while saving. Please try again.']);
        }

        if ($objDecided === null) {
            return null;
        }

        // The caller's instance reflects the decision, as before.
        $objImage->setRawAttributes($objDecided->getAttributes(), true);

        if ($blnIsVerification) {
            $this->_logVerification($objReviewer, $objDecided, $arrBefore);
            $this->_notifyUploadersOfBatchDecision(collect([$objDecided]), fn () => 'Your photo was verified by your LGU and sent to the Provincial Tourism Office for approval.');

            return self::DECISION_VERIFIED;
        }

        OperationLogger::approved(
            $objReviewer,
            'establishment_image',
            $objDecided->img_id,
            $objDecided->listing->mun_id,
            OperationLogger::diff($arrBefore, $objDecided),
        );

        $objDecided->uploadedBy?->notify(new EstablishmentImageApproved($objDecided));

        return self::DECISION_APPROVED;
    }

    /**
     * Returning leaves the old (if this was a Replace request) or
     * surrounding images untouched — only this one row moves to Returned,
     * with the reviewer's note attached for the uploader to see. Like
     * approve(), only a photo still PENDING (and still this reviewer's to
     * decide) under the row lock is returned; false means nothing changed.
     */
    public function returnImage(User $objReviewer, EstablishmentImage $objImage, string $strReason): bool
    {
        $arrBefore = [];

        try {
            $objReturned = DB::transaction(function () use ($objReviewer, $objImage, $strReason, &$arrBefore): ?EstablishmentImage {
                $objLocked = EstablishmentImage::query()->lockForUpdate()->find($objImage->img_id);

                if (! $this->_isStillDecidable($objLocked, $objReviewer, false)) {
                    return null;
                }

                $arrBefore = $objLocked->getOriginal();
                $this->_applyReturn($objReviewer, $objLocked, $strReason);

                return $objLocked;
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to return establishment image.', ['exception' => $objException, 'image_id' => $objImage->img_id]);

            throw ValidationException::withMessages(['reason' => 'Something went wrong while saving. Please try again.']);
        }

        if ($objReturned === null) {
            return false;
        }

        $objImage->setRawAttributes($objReturned->getAttributes(), true);

        OperationLogger::returned(
            $objReviewer,
            'establishment_image',
            $objReturned->img_id,
            $strReason,
            $objReturned->listing->mun_id,
            OperationLogger::diff($arrBefore, $objReturned),
        );

        $objReturned->uploadedBy?->notify(new EstablishmentImageReturned($objReturned));

        return true;
    }

    /**
     * Whether $objImage has already been decided as far as $objReviewer is
     * concerned — no longer PENDING, or an establishment photo this LGU
     * already verified (it now waits on the PTO). Used to tell a stale
     * page (friendly "already handled") from a genuine refusal (403).
     */
    public function isAlreadyDecidedFor(User $objReviewer, EstablishmentImage $objImage): bool
    {
        if (! $objImage->isPending()) {
            return true;
        }

        return $objReviewer->usr_role === UserRole::Lgu
            && $objImage->img_source_role === ImageSourceRole::Establishment
            && $objImage->isVerifiedByLgu();
    } // end isAlreadyDecidedFor

    /**
     * Whether a single photo, re-read under its row lock, may still be
     * decided: it exists, is still PENDING (never a Published, Returned or
     * Archived one), and — unless the system itself is deciding — the
     * reviewer is still its approver (an LGU that already verified it is
     * not; the PTO is next).
     */
    private function _isStillDecidable(?EstablishmentImage $objImage, User $objReviewer, bool $blnIsSystemDecision): bool
    {
        if ($objImage === null || ! $objImage->isPending()) {
            return false;
        }

        return $blnIsSystemDecision || $objReviewer->can('approve', $objImage);
    } // end _isStillDecidable

    /**
     * Approves every still-PENDING id in $arrImageIds belonging to
     * $objListing, in ONE transaction — all succeed or none do (a genuine
     * failure rolls everything back and throws). An id that is no longer
     * PENDING by the time its turn comes (decided by someone else since
     * the page was loaded, or simply stale) — or that fails a fresh
     * per-image App\Policies\ImagePolicy::approve() re-check, since a
     * tampered-in id must never be trusted just because it rode along with
     * a listing the reviewer legitimately has access to — is skipped, not
     * treated as a failure. Every uploader whose photo(s) were actually
     * decided gets exactly one combined notification afterward.
     *
     * @param  array<int, int>  $arrImageIds
     * @return array{decided: int, skipped: int}
     */
    public function approveBatch(User $objReviewer, Listing $objListing, array $arrImageIds): array
    {
        $objDecidedImages = new Collection;
        $intSkipped = 0;
        $blnIsVerification = false;

        try {
            DB::transaction(function () use ($objReviewer, $objListing, $arrImageIds, &$objDecidedImages, &$intSkipped, &$blnIsVerification) {
                foreach ($arrImageIds as $intImageId) {
                    $objImage = EstablishmentImage::query()->lockForUpdate()->find($intImageId);

                    if (! $this->_isEligibleForBatchDecision($objImage, $objListing, $objReviewer)) {
                        $intSkipped++;

                        continue;
                    }

                    $arrBefore = $objImage->getOriginal();

                    if ($this->isLguVerification($objReviewer, $objImage)) {
                        $this->_applyVerification($objReviewer, $objImage);
                        $this->_logVerification($objReviewer, $objImage, $arrBefore);
                        $blnIsVerification = true;
                    } else {
                        $this->_applyApproval($objReviewer, $objImage);

                        OperationLogger::approved(
                            $objReviewer,
                            'establishment_image',
                            $objImage->img_id,
                            $objImage->listing->mun_id,
                            OperationLogger::diff($arrBefore, $objImage),
                        );
                    }

                    $objDecidedImages->push($objImage);
                }
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to approve a batch of establishment images.', ['exception' => $objException, 'listing_id' => $objListing->lst_id]);

            throw ValidationException::withMessages([
                'photos' => 'Something went wrong while saving your decision. Please try again.',
            ]);
        }

        $this->_notifyUploadersOfBatchDecision($objDecidedImages, fn (int $intCount) => $blnIsVerification
            ? sprintf('%d %s verified by your LGU and sent to the Provincial Tourism Office for approval.', $intCount, Str::plural('photo', $intCount))
            : sprintf('%d %s approved.', $intCount, Str::plural('photo', $intCount)));

        return ['decided' => $objDecidedImages->count(), 'skipped' => $intSkipped];
    }

    /**
     * Whether this decision is the LGU verifying an establishment photo
     * (QA P2) rather than a publishing approval.
     */
    public function isLguVerification(User $objReviewer, EstablishmentImage $objImage): bool
    {
        return $objReviewer->usr_role === UserRole::Lgu
            && $objImage->img_source_role === ImageSourceRole::Establishment
            && ! $objImage->isVerifiedByLgu();
    }

    /**
     * The LGU verification mutation: who and when, nothing else — the
     * photo stays PENDING (and a replacement leaves the old photo public)
     * until the PTO decides.
     */
    private function _applyVerification(User $objReviewer, EstablishmentImage $objImage): void
    {
        $objImage->forceFill([
            'img_lgu_verified_by' => $objReviewer->usr_id,
            'img_lgu_verified_at' => now(),
        ])->save();
    }

    /**
     * Audit entry for an LGU verification — kept apart from the PTO's
     * approval ('validate', not 'approve').
     *
     * @param  array<string, mixed>  $arrBefore
     */
    private function _logVerification(User $objReviewer, EstablishmentImage $objImage, array $arrBefore): void
    {
        OperationLogger::validated(
            $objReviewer,
            'establishment_image',
            $objImage->img_id,
            $objImage->listing->mun_id,
            $objImage->lst_id,
            OperationLogger::diff($arrBefore, $objImage),
        );
    }

    /**
     * Returns every still-PENDING id in $arrImageIds belonging to
     * $objListing with the same reason, in ONE transaction — used for both
     * "Return all" (every pending id on the card) and "Return this one" (a
     * single id). Same eligibility/skip/notification rules as
     * approveBatch() above.
     *
     * @param  array<int, int>  $arrImageIds
     * @return array{decided: int, skipped: int}
     */
    public function returnBatch(User $objReviewer, Listing $objListing, array $arrImageIds, string $strReason): array
    {
        $objDecidedImages = new Collection;
        $intSkipped = 0;

        try {
            DB::transaction(function () use ($objReviewer, $objListing, $arrImageIds, $strReason, &$objDecidedImages, &$intSkipped) {
                foreach ($arrImageIds as $intImageId) {
                    $objImage = EstablishmentImage::query()->lockForUpdate()->find($intImageId);

                    if (! $this->_isEligibleForBatchDecision($objImage, $objListing, $objReviewer)) {
                        $intSkipped++;

                        continue;
                    }

                    $arrBefore = $objImage->getOriginal();
                    $this->_applyReturn($objReviewer, $objImage, $strReason);

                    OperationLogger::returned(
                        $objReviewer,
                        'establishment_image',
                        $objImage->img_id,
                        $strReason,
                        $objImage->listing->mun_id,
                        OperationLogger::diff($arrBefore, $objImage),
                    );

                    $objDecidedImages->push($objImage);
                }
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to return a batch of establishment images.', ['exception' => $objException, 'listing_id' => $objListing->lst_id]);

            throw ValidationException::withMessages([
                'reason' => 'Something went wrong while saving your decision. Please try again.',
            ]);
        }

        $this->_notifyUploadersOfBatchDecision($objDecidedImages, fn (int $intCount) => sprintf(
            '%d %s returned: %s',
            $intCount,
            Str::plural('photo', $intCount),
            $strReason,
        ));

        return ['decided' => $objDecidedImages->count(), 'skipped' => $intSkipped];
    }

    /**
     * Whether $objImage may be acted on right now as part of a batch
     * decision for $objListing — null (id didn't resolve), a foreign
     * listing_id (a tampered-in id), no-longer-PENDING (raced), or a
     * failed policy re-check all make it ineligible, and the caller skips
     * it rather than trusting the batch's listing id alone.
     */
    private function _isEligibleForBatchDecision(?EstablishmentImage $objImage, Listing $objListing, User $objReviewer): bool
    {
        if ($objImage === null || $objImage->lst_id !== $objListing->lst_id || ! $objImage->isPending()) {
            return false;
        }

        return $objReviewer->can('approve', $objImage);
    }

    /**
     * The actual approve mutation, with no transaction/logging/notification
     * of its own — approve() wraps this for a single image, approveBatch()
     * calls it once per decided image inside ONE outer transaction.
     */
    private function _applyApproval(User $objReviewer, EstablishmentImage $objImage): void
    {
        $objOldImage = $objImage->img_replaces_id !== null
            ? EstablishmentImage::query()->lockForUpdate()->find($objImage->img_replaces_id)
            : null;

        if ($objOldImage !== null) {
            // Captured before the old row is mutated below — otherwise the
            // inherited values would read back the just-archived
            // (false/already-overwritten) ones instead of the originals.
            $blnInheritedCover = $objOldImage->img_is_cover;
            $intInheritedSortOrder = $objOldImage->img_sort_order;

            $objOldImage->update([
                'img_status' => ImageStatus::Archived,
                'img_is_cover' => false,
                'img_archived_at' => now(),
            ]);

            $objImage->update([
                'img_status' => ImageStatus::Published,
                'img_is_cover' => $blnInheritedCover,
                'img_sort_order' => $intInheritedSortOrder,
                'img_reviewed_by' => $objReviewer->usr_id,
                'img_reviewed_at' => now(),
            ]);
        } else {
            // Part C: "the first approved image becomes the cover if none
            // exists" — a plain (non-Replace) upload is never marked cover
            // at upload time, so without this a listing's very first photo
            // would publish with no cover at all. Checked AFTER acquiring
            // no lock of its own, but still inside the caller's
            // transaction, against every OTHER image on the same listing.
            $blnListingHasNoPublishedCover = ! EstablishmentImage::query()
                ->where('lst_id', $objImage->lst_id)
                ->where('img_id', '!=', $objImage->img_id)
                ->where('img_status', ImageStatus::Published->value)
                ->where('img_is_cover', true)
                ->exists();

            $objImage->update([
                'img_status' => ImageStatus::Published,
                'img_is_cover' => $blnListingHasNoPublishedCover,
                'img_reviewed_by' => $objReviewer->usr_id,
                'img_reviewed_at' => now(),
            ]);
        }
    }

    /**
     * The actual return mutation, with no logging/notification of its own —
     * returnImage() wraps this for a single image, returnBatch() calls it
     * once per decided image inside ONE outer transaction.
     */
    private function _applyReturn(User $objReviewer, EstablishmentImage $objImage, string $strReason): void
    {
        $objImage->update([
            'img_status' => ImageStatus::Rejected,
            'img_review_note' => $strReason,
            'img_reviewed_by' => $objReviewer->usr_id,
            'img_reviewed_at' => now(),
        ]);
    }

    /**
     * One App\Notifications\EstablishmentImageBatchDecided per uploader
     * represented in $objDecidedImages, each counting only that uploader's
     * own share of the batch — never one notification per photo.
     */
    private function _notifyUploadersOfBatchDecision(Collection $objDecidedImages, \Closure $fnMessageForCount): void
    {
        $objDecidedImages->groupBy('img_uploaded_by')->each(function (Collection $objImagesForUploader) use ($fnMessageForCount) {
            $objFirstImage = $objImagesForUploader->first();
            $objUploader = $objFirstImage->uploadedBy;

            if ($objUploader === null) {
                return;
            }

            $objUploader->notify(new EstablishmentImageBatchDecided(
                $objFirstImage->listing,
                $fnMessageForCount($objImagesForUploader->count()),
            ));
        });
    }
}
