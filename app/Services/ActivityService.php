<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Saves and deletes "Things to do" activities for the PTO: the
 * single-signature rule, tag sync, photo processing, and operation logging.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Models\Activity;
use App\Models\Listing;
use App\Models\User;
use App\Support\OperationLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ActivityService
{
    /** Activity photos are public content, stored on the public disk. */
    public const DISK = 'public';

    /** Activity photos are resized to at most this width (never upscaled). */
    public const MAX_IMAGE_WIDTH = 1600;

    public function __construct(
        private readonly EstablishmentImageProcessor $objProcessor,
        private readonly ImageFileStore $objStore = new ImageFileStore,
    ) {}

    /**
     * Creates ($objActivity null) or updates an activity from validated
     * ActivityRequest data. Setting the signature flag clears it on every
     * other activity in the same transaction. A new photo is processed and
     * stored first; it is removed again if the save fails, and the old
     * photo is removed only after a successful save.
     *
     * @param  array<string, mixed>  $arrData  ActivityRequest::validated()
     */
    public function save(User $objUser, ?Activity $objActivity, array $arrData, ?UploadedFile $objImage): Activity
    {
        $blnIsNew = $objActivity === null;
        $objActivity ??= new Activity;
        $arrBefore = $objActivity->getAttributes();
        $arrTagsBefore = $blnIsNew ? [] : $objActivity->tagNames();
        $arrTags = array_values(array_unique($arrData['tags']));
        sort($arrTags, SORT_NATURAL | SORT_FLAG_CASE);
        $strOldImage = $objActivity->act_image;
        $strNewImage = $objImage !== null ? $this->storeImage($objImage) : null;
        $arrClearedSignatures = [];

        try {
            DB::transaction(function () use ($objUser, $objActivity, $arrData, $arrTags, $strNewImage, $blnIsNew, &$arrClearedSignatures) {
                $blnIsSignature = (bool) ($arrData['act_is_signature'] ?? false);

                if ($blnIsSignature) {
                    $arrClearedSignatures = $this->_clearOtherSignatures($objUser, $objActivity->act_id);
                }

                $objActivity->fill([
                    'act_name' => $arrData['act_name'],
                    'act_slug' => $this->_slugFor($arrData['act_slug'] ?? null, $arrData['act_name'], $objActivity),
                    'act_summary' => $arrData['act_summary'],
                    'act_tip' => $arrData['act_tip'] ?? null,
                    'act_photo_status' => $arrData['photo_status'],
                    'act_photo_credit' => $arrData['credit'] ?? null,
                    'act_photo_credit_short' => $arrData['credit_short'] ?? null,
                    'act_photo_source_url' => $arrData['source_url'] ?? null,
                    'act_water_based' => (bool) ($arrData['act_water_based'] ?? false),
                    'act_sort_order' => (int) ($arrData['act_sort_order'] ?? 0),
                ]);

                // Summary comment: publication, signature, photo path, and
                // audit columns are set here, never mass assigned.
                $objActivity->act_is_published = (bool) ($arrData['act_is_published'] ?? false);
                $objActivity->act_is_signature = $blnIsSignature;
                $objActivity->act_updated_by = $objUser->usr_id;

                if ($strNewImage !== null) {
                    $objActivity->act_image = $strNewImage;
                }

                if ($blnIsNew) {
                    $objActivity->act_created_by = $objUser->usr_id;
                }

                $objActivity->save();
                $this->_syncTags($objActivity, $arrTags);
            });
        } catch (Throwable $errSave) {
            if ($strNewImage !== null) {
                $this->deleteImage($strNewImage);
            }

            throw $errSave;
        }

        // Summary comment: a tag-only change saves no activity column, so
        // the cached landing section is cleared here as well.
        ThingsToDoShowcase::forget();

        if ($strNewImage !== null && $strOldImage !== null) {
            $this->deleteImage($strOldImage);
        }

        $this->_logSave($objUser, $objActivity, $blnIsNew, $arrBefore, $arrTagsBefore, $arrTags);

        foreach ($arrClearedSignatures as $intActivityId) {
            OperationLogger::updated($objUser, 'activity', $intActivityId, null, null, [
                'old' => ['act_is_signature' => true],
                'new' => ['act_is_signature' => false],
            ], 'Another activity was made the signature activity.');
        }

        return $objActivity->load('tags');
    }

    /**
     * Hard-deletes an activity (its tags go with it) and logs the full row
     * so it can still be read from the operation log. Its photo is removed
     * after the delete succeeds.
     */
    public function delete(User $objUser, Activity $objActivity): void
    {
        $arrOldValues = [...$objActivity->getAttributes(), 'tags' => $objActivity->tagNames()];
        $intActivityId = $objActivity->act_id;
        $strImage = $objActivity->act_image;

        $objActivity->delete();

        if ($strImage !== null) {
            $this->deleteImage($strImage);
        }

        OperationLogger::deleted($objUser, 'activity', $intActivityId, null, null, $arrOldValues);
    }

    /**
     * Re-encodes (stripping metadata), resizes to 1600px wide, and stores a
     * photo under a random name in its original format. Returns the stored
     * path on the public disk.
     */
    public function storeImage(UploadedFile $objImage): string
    {
        $strContents = $this->objProcessor->processFull($objImage, self::MAX_IMAGE_WIDTH);
        $strPath = Activity::IMAGE_FOLDER.'/'.Str::random(40).'.'.$this->_extensionFor($objImage);

        return $this->objStore->put(self::DISK, $strPath, $strContents);
    }

    /**
     * Removes a stored activity photo. Only paths inside the activity photo
     * folder are ever removed, never the shared iTOUR photo library.
     */
    public function deleteImage(string $strPath): void
    {
        // A photo on the off-container host carries no folder path to
        // check; the store knows it cannot be deleted there and skips it.
        $blnIsOwnPhoto = ImageFileStore::isRemote($strPath)
            || (str_starts_with($strPath, Activity::IMAGE_FOLDER.'/') && ! str_contains($strPath, '..'));

        if (! $blnIsOwnPhoto) {
            return;
        }

        $this->objStore->delete(self::DISK, $strPath);
    }

    /**
     * Every tag that listings use today, sorted — the choices of the
     * activity form's tag picker.
     *
     * @return array<int, string>
     */
    public static function tagOptions(): array
    {
        $arrTags = Listing::query()
            ->whereNotNull('lst_tags')
            ->pluck('lst_tags')
            ->flatten()
            ->filter(fn (mixed $mixTag) => is_string($mixTag) && trim($mixTag) !== '')
            ->unique()
            ->values()
            ->all();

        sort($arrTags, SORT_NATURAL | SORT_FLAG_CASE);

        return $arrTags;
    }

    /**
     * A unique slug: the one typed (already validated as unique), the
     * current one when left blank on edit, or one made from the name.
     */
    private function _slugFor(?string $strTyped, string $strName, Activity $objActivity): string
    {
        if (filled($strTyped)) {
            return $strTyped;
        }

        if ($objActivity->exists && filled($objActivity->act_slug)) {
            return $objActivity->act_slug;
        }

        $strBase = Str::slug($strName) ?: 'activity';
        $strSlug = $strBase;
        $intSuffix = 2;

        while (Activity::query()->where('act_slug', $strSlug)->exists()) {
            $strSlug = $strBase.'-'.$intSuffix;
            $intSuffix++;
        }

        return $strSlug;
    }

    /**
     * Clears the signature flag on every other activity and returns their ids.
     *
     * @return array<int, int>
     */
    private function _clearOtherSignatures(User $objUser, ?int $intActivityId): array
    {
        $objOthers = Activity::query()
            ->where('act_is_signature', true)
            ->when($intActivityId !== null, fn ($objQuery) => $objQuery->where('act_id', '!=', $intActivityId))
            ->lockForUpdate();
        $arrIds = $objOthers->pluck('act_id')->all();

        if ($arrIds !== []) {
            Activity::query()->whereIn('act_id', $arrIds)->update([
                'act_is_signature' => false,
                'act_updated_by' => $objUser->usr_id,
                'act_updated_at' => now(),
            ]);
        }

        return $arrIds;
    }

    /**
     * Makes the activity's tags exactly $arrTags.
     *
     * @param  array<int, string>  $arrTags
     */
    private function _syncTags(Activity $objActivity, array $arrTags): void
    {
        $objActivity->tags()->whereNotIn('atg_tag', $arrTags)->delete();
        $arrExisting = $objActivity->tags()->pluck('atg_tag')->all();

        foreach (array_diff($arrTags, $arrExisting) as $strTag) {
            $objActivity->tags()->create(['atg_tag' => $strTag]);
        }

        $objActivity->unsetRelation('tags');
    }

    /**
     * @param  array<string, mixed>  $arrBefore
     * @param  array<int, string>  $arrTagsBefore
     * @param  array<int, string>  $arrTags
     */
    private function _logSave(User $objUser, Activity $objActivity, bool $blnIsNew, array $arrBefore, array $arrTagsBefore, array $arrTags): void
    {
        if ($blnIsNew) {
            $arrValues = collect($objActivity->getAttributes())
                ->except(['act_created_at', 'act_updated_at'])
                ->all();
            OperationLogger::created($objUser, 'activity', $objActivity->act_id, null, null, [...$arrValues, 'tags' => $arrTags]);

            return;
        }

        $arrDiff = OperationLogger::diff($arrBefore, $objActivity) ?? ['old' => [], 'new' => []];

        if ($arrTagsBefore !== $arrTags) {
            $arrDiff['old']['tags'] = $arrTagsBefore;
            $arrDiff['new']['tags'] = $arrTags;
        }

        if ($arrDiff['old'] !== [] || $arrDiff['new'] !== []) {
            OperationLogger::updated($objUser, 'activity', $objActivity->act_id, null, null, $arrDiff);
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
