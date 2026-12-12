<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO management of the landing page "Things to do" activities —
 * list, create, edit, publish, and delete (behind a confirm dialog).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Http\Requests\ActivityRequest;
use App\Models\Activity;
use App\Services\ActivityService;
use App\Support\PhotoUploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class ActivitiesController extends PtoController
{
    public function __construct(private readonly ActivityService $objActivities) {}

    /**
     * Every activity with its tags and the number of public listings it
     * matches (one query for the counts).
     */
    public function index(Request $objRequest): View
    {
        abort_unless($objRequest->user()->can('viewAny', Activity::class), 403);

        $colActivities = Activity::query()
            ->with('tags')
            ->withPublicListingCount()
            ->orderBy('act_sort_order')
            ->orderBy('act_name')
            ->get();

        return $this->renderPto($objRequest, 'pto.activities.index', 'activities', 'Activities', [
            'activities' => $colActivities,
        ]);
    }

    public function create(Request $objRequest): View
    {
        abort_unless($objRequest->user()->can('create', Activity::class), 403);

        return $this->_form($objRequest, new Activity(['act_photo_status' => 'own', 'act_sort_order' => 0]));
    }

    public function store(ActivityRequest $objRequest): RedirectResponse
    {
        try {
            $objActivity = $this->objActivities->save($objRequest->user(), null, $objRequest->validated(), $objRequest->file('image'));
        } catch (Throwable $errSave) {
            Log::error('Failed to create activity.', ['exception' => $errSave]);

            return back()->withInput()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        return redirect()->route('pto.activities.index')
            ->with('toast', "{$objActivity->act_name} was added.")
            ->with('photo_notice', PhotoUploadLimits::belowRecommendedNotice([$objRequest->file('image')]));
    }

    public function edit(Request $objRequest, Activity $activity): View
    {
        abort_unless($objRequest->user()->can('update', $activity), 403);

        return $this->_form($objRequest, $activity->load('tags'));
    }

    public function update(ActivityRequest $objRequest, Activity $activity): RedirectResponse
    {
        try {
            $this->objActivities->save($objRequest->user(), $activity, $objRequest->validated(), $objRequest->file('image'));
        } catch (Throwable $errSave) {
            Log::error('Failed to update activity.', ['exception' => $errSave, 'act_id' => $activity->act_id]);

            return back()->withInput()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        return redirect()->route('pto.activities.index')
            ->with('toast', 'Activity saved.')
            ->with('photo_notice', PhotoUploadLimits::belowRecommendedNotice([$objRequest->file('image')]));
    }

    public function destroy(Request $objRequest, Activity $activity): RedirectResponse
    {
        abort_unless($objRequest->user()->can('delete', $activity), 403);

        $strName = $activity->act_name;

        try {
            $this->objActivities->delete($objRequest->user(), $activity);
        } catch (Throwable $errDelete) {
            Log::error('Failed to delete activity.', ['exception' => $errDelete, 'act_id' => $activity->act_id]);

            return back()->with('toast', 'Something went wrong while deleting. Please try again.')->with('toast_tone', 'danger');
        }

        return redirect()->route('pto.activities.index')->with('toast', "{$strName} was deleted.");
    }

    private function _form(Request $objRequest, Activity $objActivity): View
    {
        $blnIsNew = ! $objActivity->exists;
        $arrTagOptions = array_values(array_unique([...ActivityService::tagOptions(), ...($blnIsNew ? [] : $objActivity->tagNames())]));
        sort($arrTagOptions, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->renderPto($objRequest, 'pto.activities.form', 'activities', $blnIsNew ? 'Add Activity' : 'Edit Activity', [
            'activity' => $objActivity,
            'isNew' => $blnIsNew,
            'tagOptions' => $arrTagOptions,
            'selectedTags' => $blnIsNew ? [] : $objActivity->tagNames(),
            'maxImageKb' => ActivityRequest::MAX_IMAGE_KB,
        ]);
    }
}
