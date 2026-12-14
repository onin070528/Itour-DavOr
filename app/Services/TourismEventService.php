<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Saves festivals and events and moves them through the review
 * workflow (Draft → Pending PTO Review → For Correction → Published →
 * Archived), with photo processing and operation logging.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\TourismEvent;
use App\Models\User;
use App\Notifications\TourismEventPublished;
use App\Notifications\TourismEventReturned;
use App\Notifications\TourismEventSubmittedForReview;
use App\Support\OperationLogger;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The single place that changes an event. Controllers check the policy
 * (role and municipality) first; this service checks that the action is
 * allowed from the event's current status, under a row lock, and throws a
 * ValidationException with a friendly message when it is not.
 *
 * The workflow follows the listing workflow (CLAUDE.md section 9 and
 * decision E3, 2026-12-09):
 * - LGU: creates Drafts for its own municipality, edits only Draft and For
 *   Correction events, submits them for PTO review, and may withdraw its
 *   own unpublished event to Draft. It never publishes or archives.
 * - PTO: publishes events sent for review and its own Drafts, returns
 *   events for correction (remarks required), archives, restores an
 *   archived event to Draft, and hard-deletes Drafts only (decision E4).
 */
class TourismEventService
{
    /** Event photos are public content, stored on the public disk. */
    public const DISK = 'public';

    /** Event photos are resized to at most this width (never upscaled). */
    public const MAX_IMAGE_WIDTH = 1600;

    /** The audit-log entity type of an event. */
    public const ENTITY_TYPE = 'event';

    /** Form action: save only; the status does not change. */
    public const NEXT_STEP_DRAFT = 'draft';

    /** Form action: save, then send for PTO review (LGU; also the resubmit after a return). */
    public const NEXT_STEP_SUBMIT = 'submit';

    /** Form action: save, then publish (PTO). */
    public const NEXT_STEP_PUBLISH = 'publish';

    /** Every form action, as posted in the form's after_save field. */
    public const NEXT_STEPS = [self::NEXT_STEP_DRAFT, self::NEXT_STEP_SUBMIT, self::NEXT_STEP_PUBLISH];

    public function __construct(
        private readonly EstablishmentImageProcessor $objProcessor,
        private readonly ImageFileStore $objStore = new ImageFileStore,
    ) {}

    /**
     * One form request that saves the event, then runs the chosen workflow
     * step through the same methods as the event page buttons (submit()
     * or publish(): same status check, row lock, operation log entries, and
     * notifications). The policy has already allowed the step for this
     * role (SaveTourismEventRequest::authorize()).
     *
     * The save is kept even when the step is then refused (for example the
     * event changed status in another tab); 'stepError' holds the friendly
     * reason, and the event stays in the status the save left it in. The
     * form publishes only a new event or the PTO's own Draft
     * (_mayPublishFromForm()): an event sent for review, or any other, is
     * published separately from its page, so a forged publish is refused
     * here even though the policy would allow it.
     *
     * @param  array<string, mixed>  $arrData  SaveTourismEventRequest::validated()
     * @return array{event: TourismEvent, stepError: ?string}
     */
    public function saveAndContinue(User $objUser, ?TourismEvent $objEvent, array $arrData, ?UploadedFile $objImage, string $strNextStep): array
    {
        // Summary comment: decided from the status before the save.
        $blnMayPublishFromForm = $this->_mayPublishFromForm($objEvent);
        $objSaved = $this->save($objUser, $objEvent, $arrData, $objImage);
        $strStepError = null;

        try {
            switch ($strNextStep) {
                case self::NEXT_STEP_SUBMIT:
                    $this->submit($objUser, $objSaved);
                    break;
                case self::NEXT_STEP_PUBLISH:
                    if (! $blnMayPublishFromForm) {
                        $strStepError = 'Publishing this event is a separate step: open the event page and choose Publish.';
                        break;
                    }

                    $this->publish($objUser, $objSaved);
                    break;
                default:
                    // Summary comment: NEXT_STEP_DRAFT saves only.
                    break;
            }
        } catch (ValidationException $errStep) {
            $strStepError = $errStep->validator->errors()->first();
        }

        return ['event' => $objSaved->refresh(), 'stepError' => $strStepError];
    }

    /**
     * The save buttons the event form shows for this role and the event's
     * current status (a new event when $objEvent is null), the primary one
     * first. Only actions the workflow allows are offered; the server still
     * checks each one on save (policy, then the step's status check).
     *
     * @return list<array{step: string, label: string, primary: bool}>
     */
    public function formActionsFor(User $objUser, ?TourismEvent $objEvent): array
    {
        if ($objUser->isPto()) {
            // Summary comment: the form publishes only new events and the PTO's own drafts;
            // an event sent for review is published or returned from its page.
            $blnMayPublish = $this->_mayPublishFromForm($objEvent);

            if (! $blnMayPublish) {
                return [$this->_formAction(self::NEXT_STEP_DRAFT, 'Save changes', true)];
            }

            return [
                $this->_formAction(self::NEXT_STEP_PUBLISH, 'Save and publish', true),
                $this->_formAction(self::NEXT_STEP_DRAFT, $objEvent === null ? 'Save as draft' : 'Save changes', false),
            ];
        }

        $strStatus = $objEvent?->evt_status ?? TourismEvent::STATUS_DRAFT;

        switch ($strStatus) {
            case TourismEvent::STATUS_DRAFT:
                $strSubmitLabel = 'Save and submit for review';
                break;
            case TourismEvent::STATUS_FOR_CORRECTION:
                $strSubmitLabel = 'Save and resubmit';
                break;
            default:
                // Summary comment: the LGU cannot edit any other status (the edit page redirects).
                return [];
        }

        return [
            $this->_formAction(self::NEXT_STEP_SUBMIT, $strSubmitLabel, true),
            $this->_formAction(self::NEXT_STEP_DRAFT, 'Save as draft', false),
        ];
    }

    /**
     * Creates ($objEvent null) or updates an event from validated
     * SaveTourismEventRequest data. A new event starts as Draft. An LGU
     * event always belongs to the LGU's own municipality ($arrData's
     * mun_id is used for the PTO only). A new photo is stored first and
     * removed again if the save fails; the old photo is removed only after
     * a successful save. remove_image clears the saved photo; a new photo
     * in the same request wins, so a replacement is never removed. The
     * file deleted is the one the locked row held, so a removal can only
     * ever touch this event's own current photo.
     *
     * @param  array<string, mixed>  $arrData  SaveTourismEventRequest::validated()
     */
    public function save(User $objUser, ?TourismEvent $objEvent, array $arrData, ?UploadedFile $objImage): TourismEvent
    {
        $blnIsNew = $objEvent === null;

        if (! $blnIsNew) {
            $this->_assertEditable($objUser, $objEvent);
        }

        $objEvent ??= new TourismEvent;
        $arrBefore = $objEvent->getAttributes();
        $strOldImage = null;
        $strNewImage = $objImage !== null ? $this->storeImage($objImage) : null;
        $blnRemoveImage = $strNewImage === null && filter_var($arrData['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            DB::transaction(function () use ($objUser, $objEvent, $arrData, $strNewImage, $blnRemoveImage, $blnIsNew, &$strOldImage) {
                if (! $blnIsNew) {
                    // Summary comment: re-check the status under a row lock so an
                    // edit cannot slip in after a concurrent submit or publish.
                    $objLocked = TourismEvent::query()->lockForUpdate()->findOrFail($objEvent->evt_id);
                    $this->_assertEditable($objUser, $objLocked);
                    $strOldImage = $objLocked->evt_image;
                }

                $objEvent->fill([
                    'evt_title' => $arrData['evt_title'],
                    'evt_description' => $arrData['evt_description'],
                    'evt_venue' => $arrData['evt_venue'] ?? null,
                    'evt_lat' => $arrData['lat'] ?? null,
                    'evt_lng' => $arrData['lng'] ?? null,
                    'evt_start_date' => $arrData['evt_start_date'],
                    'evt_end_date' => $arrData['evt_end_date'],
                    'evt_contact_info' => $arrData['evt_contact_info'] ?? null,
                    'evt_photo_status' => $arrData['photo_status'],
                    'evt_photo_credit' => $arrData['credit'] ?? null,
                    'evt_photo_credit_short' => $arrData['credit_short'] ?? null,
                    'evt_photo_source_url' => $arrData['source_url'] ?? null,
                    // Summary comment: a missing focus point keeps the saved one (the centre for a new event).
                    'evt_image_focus_x' => $arrData['evt_image_focus_x'] ?? $objEvent->evt_image_focus_x ?? 50,
                    'evt_image_focus_y' => $arrData['evt_image_focus_y'] ?? $objEvent->evt_image_focus_y ?? 50,
                ]);

                // Summary comment: municipality, slug, status, photo path, and
                // audit columns are set here, never mass assigned.
                $objEvent->mun_id = $this->_municipalityFor($objUser, $objEvent, $arrData);
                $objEvent->evt_updated_by = $objUser->usr_id;

                if ($strNewImage !== null) {
                    $objEvent->evt_image = $strNewImage;
                } elseif ($blnRemoveImage && $strOldImage !== null) {
                    $objEvent->evt_image = null;
                    $objEvent->evt_image_focus_x = 50;
                    $objEvent->evt_image_focus_y = 50;
                }

                if ($blnIsNew) {
                    $objEvent->evt_slug = $this->_uniqueSlug($arrData['evt_title']);
                    $objEvent->evt_status = TourismEvent::STATUS_DRAFT;
                    $objEvent->evt_created_by = $objUser->usr_id;
                }

                $objEvent->save();
            });
        } catch (Throwable $errSave) {
            if ($strNewImage !== null) {
                $this->deleteImage($strNewImage);
            }

            throw $errSave;
        }

        // Summary comment: the old file goes only after the save succeeded; a
        // file that is already missing is not an error (deleteImage()).
        $blnImageReplacedOrRemoved = $strNewImage !== null || $blnRemoveImage;

        if ($strOldImage !== null && $blnImageReplacedOrRemoved) {
            $this->deleteImage($strOldImage);
        }

        $this->_logSave($objUser, $objEvent, $blnIsNew, $arrBefore);

        return $objEvent;
    }

    /**
     * LGU: Draft or For Correction → Pending PTO Review. Keeps the PTO's
     * previous remarks visible to the PTO until it decides again.
     */
    public function submit(User $objLgu, TourismEvent $objEvent): void
    {
        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => in_array($objLocked->evt_status, TourismEvent::LGU_EDITABLE_STATUSES, true),
            'This event can only be sent for review from Draft or For Correction. Please refresh and try again.',
            function (TourismEvent $objLocked) use ($objLgu) {
                $arrBefore = $objLocked->getOriginal();
                $objLocked->forceFill(['evt_status' => TourismEvent::STATUS_FOR_PTO_REVIEW, 'evt_updated_by' => $objLgu->usr_id])->save();

                OperationLogger::workflowStep($objLgu, 'submit', self::ENTITY_TYPE, $objLocked->evt_id, $objLocked->mun_id, OperationLogger::diff($arrBefore, $objLocked));
                $this->_notifyPto(new TourismEventSubmittedForReview($objLocked->load('municipality')));
            },
        );
    } // end submit

    /**
     * LGU: takes its own unpublished event (Pending PTO Review or For
     * Correction) back to Draft.
     */
    public function withdraw(User $objLgu, TourismEvent $objEvent): void
    {
        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => in_array($objLocked->evt_status, [TourismEvent::STATUS_FOR_PTO_REVIEW, TourismEvent::STATUS_FOR_CORRECTION], true),
            'Only an event waiting for review or returned for correction can be withdrawn to Draft. Please refresh and try again.',
            function (TourismEvent $objLocked) use ($objLgu) {
                $arrBefore = $objLocked->getOriginal();
                $objLocked->forceFill(['evt_status' => TourismEvent::STATUS_DRAFT, 'evt_updated_by' => $objLgu->usr_id])->save();

                OperationLogger::updated($objLgu, self::ENTITY_TYPE, $objLocked->evt_id, $objLocked->mun_id, null, OperationLogger::diff($arrBefore, $objLocked), 'Withdrawn to Draft by the LGU.');
            },
        );
    } // end withdraw

    /**
     * PTO: Pending PTO Review → Published, or a PTO-created Draft →
     * Published (TourismEvent::isPublishableByPto()). Clears old remarks.
     */
    public function publish(User $objPto, TourismEvent $objEvent): void
    {
        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => $objLocked->isPublishableByPto(),
            'This event cannot be published from its current status. An LGU draft must be sent for review first. Please refresh and try again.',
            function (TourismEvent $objLocked) use ($objPto) {
                $arrBefore = $objLocked->getOriginal();
                $blnWasSentForReview = $objLocked->evt_status === TourismEvent::STATUS_FOR_PTO_REVIEW;
                $objLocked->forceFill([
                    'evt_status' => TourismEvent::STATUS_PUBLISHED,
                    'evt_review_remarks' => null,
                    'evt_updated_by' => $objPto->usr_id,
                ])->save();

                OperationLogger::workflowStep($objPto, 'publish', self::ENTITY_TYPE, $objLocked->evt_id, $objLocked->mun_id, OperationLogger::diff($arrBefore, $objLocked));

                // Summary comment: the LGU hears back on an event it sent for
                // review; a PTO-created draft published directly needs no notice.
                if ($blnWasSentForReview) {
                    $this->_notifyLgu($objLocked, new TourismEventPublished($objLocked));
                }
            },
        );
    } // end publish

    /**
     * PTO: Pending PTO Review → For Correction, with the required remarks
     * the LGU sees on the event.
     */
    public function returnForCorrection(User $objPto, TourismEvent $objEvent, string $strRemarks): void
    {
        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => $objLocked->evt_status === TourismEvent::STATUS_FOR_PTO_REVIEW,
            'Only an event waiting for PTO review can be returned for correction. Please refresh and try again.',
            function (TourismEvent $objLocked) use ($objPto, $strRemarks) {
                $arrBefore = $objLocked->getOriginal();
                $objLocked->forceFill([
                    'evt_status' => TourismEvent::STATUS_FOR_CORRECTION,
                    'evt_review_remarks' => $strRemarks,
                    'evt_updated_by' => $objPto->usr_id,
                ])->save();

                OperationLogger::returned($objPto, self::ENTITY_TYPE, $objLocked->evt_id, $strRemarks, $objLocked->mun_id, OperationLogger::diff($arrBefore, $objLocked));
                $this->_notifyLgu($objLocked, new TourismEventReturned($objLocked, $strRemarks));
            },
        );
    } // end returnForCorrection

    /**
     * PTO: any status but Archived → Archived. The event is kept as a
     * historical record and is never public again until restored and
     * published again.
     */
    public function archive(User $objPto, TourismEvent $objEvent): void
    {
        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => $objLocked->evt_status !== TourismEvent::STATUS_ARCHIVED,
            'This event is already archived. Please refresh and try again.',
            function (TourismEvent $objLocked) use ($objPto) {
                $arrBefore = $objLocked->getOriginal();
                $objLocked->forceFill(['evt_status' => TourismEvent::STATUS_ARCHIVED, 'evt_updated_by' => $objPto->usr_id])->save();

                OperationLogger::updated($objPto, self::ENTITY_TYPE, $objLocked->evt_id, $objLocked->mun_id, null, OperationLogger::diff($arrBefore, $objLocked), 'Archived by the PTO.');
            },
        );
    } // end archive

    /**
     * PTO: Archived → Draft. It must pass review again before it is public.
     */
    public function restore(User $objPto, TourismEvent $objEvent): void
    {
        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => $objLocked->evt_status === TourismEvent::STATUS_ARCHIVED,
            'Only an archived event can be restored. Please refresh and try again.',
            function (TourismEvent $objLocked) use ($objPto) {
                $arrBefore = $objLocked->getOriginal();
                $objLocked->forceFill([
                    'evt_status' => TourismEvent::STATUS_DRAFT,
                    'evt_review_remarks' => null,
                    'evt_updated_by' => $objPto->usr_id,
                ])->save();

                OperationLogger::updated($objPto, self::ENTITY_TYPE, $objLocked->evt_id, $objLocked->mun_id, null, OperationLogger::diff($arrBefore, $objLocked), 'Restored to Draft by the PTO.');
            },
        );
    } // end restore

    /**
     * PTO: hard-deletes a Draft (decision E4) and logs the full row so it
     * can still be read from the operation log. Any other status is
     * refused: archived events are kept as historical records. The photo
     * is removed after the delete succeeds.
     */
    public function delete(User $objPto, TourismEvent $objEvent): void
    {
        $arrOldValues = [];
        $strImage = null;

        $this->_transition(
            $objEvent,
            fn (TourismEvent $objLocked) => $objLocked->evt_status === TourismEvent::STATUS_DRAFT,
            'Only a Draft event can be deleted. Archive it instead.',
            function (TourismEvent $objLocked) use (&$arrOldValues, &$strImage) {
                $arrOldValues = $objLocked->getAttributes();
                $strImage = $objLocked->evt_image;
                $objLocked->delete();
            },
        );

        if ($strImage !== null) {
            $this->deleteImage($strImage);
        }

        OperationLogger::deleted($objPto, self::ENTITY_TYPE, (int) $arrOldValues['evt_id'], (int) $arrOldValues['mun_id'], null, $arrOldValues);
    } // end delete

    /**
     * Re-encodes (stripping metadata), resizes to 1600px wide, and stores a
     * photo under a random name in its original format. Returns the stored
     * path on the public disk.
     */
    public function storeImage(UploadedFile $objImage): string
    {
        $strContents = $this->objProcessor->processFull($objImage, self::MAX_IMAGE_WIDTH);
        $strPath = TourismEvent::IMAGE_FOLDER.'/'.Str::random(40).'.'.$this->_extensionFor($objImage);

        return $this->objStore->put(self::DISK, $strPath, $strContents);
    }

    /**
     * Removes a stored event photo. Only paths inside the event photo
     * folder are ever removed.
     */
    public function deleteImage(string $strPath): void
    {
        // A photo on the off-container host carries no folder path to
        // check; the store knows it cannot be deleted there and skips it.
        $blnIsOwnPhoto = ImageFileStore::isRemote($strPath)
            || (str_starts_with($strPath, TourismEvent::IMAGE_FOLDER.'/') && ! str_contains($strPath, '..'));

        if (! $blnIsOwnPhoto) {
            return;
        }

        $this->objStore->delete(self::DISK, $strPath);
    }

    /**
     * Whether the edit form may publish this event in the same request: a
     * new event, or a Draft the PTO itself created. An LGU event sent for
     * review is published separately, from the event page, after the PTO
     * has checked it there; every other status is never published here.
     */
    private function _mayPublishFromForm(?TourismEvent $objEvent): bool
    {
        if ($objEvent === null) {
            return true;
        }

        return $objEvent->evt_status === TourismEvent::STATUS_DRAFT && $objEvent->isPublishableByPto();
    }

    /**
     * Refuses an edit the event's status does not allow for this role:
     * the LGU only Draft and For Correction events, the PTO anything but
     * an archived one.
     */
    private function _assertEditable(User $objUser, TourismEvent $objEvent): void
    {
        $blnIsEditable = $objUser->isPto() ? $objEvent->isEditableByPto() : $objEvent->isEditableByLgu();

        if (! $blnIsEditable) {
            $strMessage = $objUser->isPto()
                ? 'An archived event cannot be edited. Restore it to Draft first.'
                : 'This event can no longer be edited here. Only Draft and For Correction events can be edited; withdraw a pending event to Draft first.';

            throw ValidationException::withMessages(['status' => $strMessage]);
        }
    }

    /**
     * The event's municipality: always the LGU's own; for the PTO, the one
     * chosen on the form (validated to exist).
     *
     * @param  array<string, mixed>  $arrData
     */
    private function _municipalityFor(User $objUser, TourismEvent $objEvent, array $arrData): int
    {
        if ($objUser->isPto()) {
            return (int) ($arrData['mun_id'] ?? $objEvent->mun_id);
        }

        return (int) $objUser->mun_id;
    }

    /**
     * A unique slug made from the title, generated once on create and kept
     * when the event is renamed (like listing slugs).
     */
    private function _uniqueSlug(string $strTitle): string
    {
        $strBase = Str::slug($strTitle) ?: 'event';
        $strSlug = $strBase;
        $intSuffix = 2;

        while (TourismEvent::query()->where('evt_slug', $strSlug)->exists()) {
            $strSlug = $strBase.'-'.$intSuffix;
            $intSuffix++;
        }

        return $strSlug;
    }

    /**
     * Every active PTO Administrator — the same recipients as the listing
     * review notifications (ListingPublishWorkflow::_notifyPto()).
     */
    private function _notifyPto(Notification $objNotification): void
    {
        User::query()
            ->where('usr_role', UserRole::PtoAdministrator)
            ->where('usr_status', Listing::ACCOUNT_STATUS_ACTIVE)
            ->get()
            ->each(fn (User $objPtoUser) => $objPtoUser->notify($objNotification));
    }

    /**
     * Every LGU user of the event's own municipality — the same recipients
     * as the listing notifications (ListingPublishWorkflow::_notifyLgu()).
     */
    private function _notifyLgu(TourismEvent $objEvent, Notification $objNotification): void
    {
        User::query()
            ->where('usr_role', UserRole::Lgu)
            ->where('mun_id', $objEvent->mun_id)
            ->get()
            ->each(fn (User $objLguUser) => $objLguUser->notify($objNotification));
    }

    /**
     * Runs $fnMutate on a locked copy of the event when $fnPreconditionHolds
     * on it; otherwise throws a ValidationException with $strStaleMessage.
     * Any other failure is logged and reported as a friendly message.
     */
    private function _transition(TourismEvent $objEvent, Closure $fnPreconditionHolds, string $strStaleMessage, Closure $fnMutate): void
    {
        try {
            DB::transaction(function () use ($objEvent, $fnPreconditionHolds, $strStaleMessage, $fnMutate) {
                $objLocked = TourismEvent::query()->with('createdBy')->lockForUpdate()->findOrFail($objEvent->evt_id);

                if (! $fnPreconditionHolds($objLocked)) {
                    throw ValidationException::withMessages(['status' => $strStaleMessage]);
                }

                $fnMutate($objLocked);
            });
        } catch (ValidationException $errValidation) {
            throw $errValidation;
        } catch (Throwable $errTransition) {
            Log::error('Failed to change an event in the review workflow.', ['exception' => $errTransition, 'evt_id' => $objEvent->evt_id]);

            throw ValidationException::withMessages(['status' => 'Something went wrong while saving. Please try again.']);
        }
    }

    /**
     * @return array{step: string, label: string, primary: bool}
     */
    private function _formAction(string $strStep, string $strLabel, bool $blnIsPrimary): array
    {
        return ['step' => $strStep, 'label' => $strLabel, 'primary' => $blnIsPrimary];
    }

    /**
     * @param  array<string, mixed>  $arrBefore
     */
    private function _logSave(User $objUser, TourismEvent $objEvent, bool $blnIsNew, array $arrBefore): void
    {
        if ($blnIsNew) {
            $arrValues = collect($objEvent->getAttributes())
                ->except(['evt_created_at', 'evt_updated_at'])
                ->all();
            OperationLogger::created($objUser, self::ENTITY_TYPE, $objEvent->evt_id, $objEvent->mun_id, null, $arrValues);

            return;
        }

        $arrDiff = OperationLogger::diff($arrBefore, $objEvent);

        if ($arrDiff !== null) {
            OperationLogger::updated($objUser, self::ENTITY_TYPE, $objEvent->evt_id, $objEvent->mun_id, null, $arrDiff);
        }
    }

    /**
     * File extension from the photo's real (content-sniffed) type.
     */
    private function _extensionFor(UploadedFile $objImage): string
    {
        $objFileInfo = finfo_open(FILEINFO_MIME_TYPE);
        $strRealMimeType = finfo_file($objFileInfo, $objImage->getRealPath());
        finfo_close($objFileInfo);

        return match ($strRealMimeType) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }
}
