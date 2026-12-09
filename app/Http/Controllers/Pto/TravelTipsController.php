<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO management of the Explore "Know before you go" travel tips —
 * list, create, edit, reorder (sort order), publish/unpublish, and delete
 * (behind a confirm dialog). Every change is operation-logged.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Http\Requests\SaveTravelTipRequest;
use App\Models\TravelTip;
use App\Support\OperationLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class TravelTipsController extends PtoController
{
    /** The audit-log entity type of a travel tip. */
    private const ENTITY_TYPE = 'travel_tip';

    public function index(Request $objRequest): View
    {
        abort_unless($objRequest->user()->can('viewAny', TravelTip::class), 403);

        $colTips = TravelTip::query()
            ->orderBy('tip_sort_order')
            ->orderBy('tip_title')
            ->orderBy('tip_id')
            ->get();

        return $this->renderPto($objRequest, 'pto.travel-tips.index', 'travelTips', 'Travel Tips', [
            'tips' => $colTips,
        ]);
    }

    public function create(Request $objRequest): View
    {
        abort_unless($objRequest->user()->can('create', TravelTip::class), 403);

        return $this->_form($objRequest, new TravelTip(['tip_icon' => 'ti-info-circle', 'tip_sort_order' => 0]));
    }

    public function store(SaveTravelTipRequest $objRequest): RedirectResponse
    {
        $objUser = $objRequest->user();
        $arrData = $objRequest->validated();
        $objTip = new TravelTip($this->_fields($arrData));

        // Summary comment: publication and audit columns are set here, never mass assigned.
        $objTip->tip_is_published = (bool) ($arrData['tip_is_published'] ?? false);
        $objTip->tip_created_by = $objUser->usr_id;
        $objTip->tip_updated_by = $objUser->usr_id;

        try {
            $objTip->save();
        } catch (Throwable $errSave) {
            Log::error('Failed to create a travel tip.', ['exception' => $errSave]);

            return back()->withInput()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        $arrValues = collect($objTip->getAttributes())->except(['tip_created_at', 'tip_updated_at'])->all();
        OperationLogger::created($objUser, self::ENTITY_TYPE, $objTip->tip_id, null, null, $arrValues);

        return redirect()->route('pto.travelTips.index')->with('toast', $this->_savedMessage($objTip));
    }

    public function edit(Request $objRequest, TravelTip $travelTip): View
    {
        abort_unless($objRequest->user()->can('update', $travelTip), 403);

        return $this->_form($objRequest, $travelTip);
    }

    public function update(SaveTravelTipRequest $objRequest, TravelTip $travelTip): RedirectResponse
    {
        $objUser = $objRequest->user();
        $arrData = $objRequest->validated();
        $arrBefore = $travelTip->getAttributes();

        $travelTip->fill($this->_fields($arrData));
        $travelTip->tip_is_published = (bool) ($arrData['tip_is_published'] ?? false);
        $travelTip->tip_updated_by = $objUser->usr_id;

        try {
            $travelTip->save();
        } catch (Throwable $errSave) {
            Log::error('Failed to update a travel tip.', ['exception' => $errSave, 'tip_id' => $travelTip->tip_id]);

            return back()->withInput()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        $this->_logUpdate($objRequest, $travelTip, $arrBefore);

        return redirect()->route('pto.travelTips.index')->with('toast', $this->_savedMessage($travelTip));
    }

    /**
     * Publishes an unpublished tip or unpublishes a published one.
     */
    public function togglePublish(Request $objRequest, TravelTip $travelTip): RedirectResponse
    {
        abort_unless($objRequest->user()->can('update', $travelTip), 403);

        $arrBefore = $travelTip->getAttributes();
        $travelTip->tip_is_published = ! $travelTip->tip_is_published;
        $travelTip->tip_updated_by = $objRequest->user()->usr_id;

        try {
            $travelTip->save();
        } catch (Throwable $errSave) {
            Log::error('Failed to publish or unpublish a travel tip.', ['exception' => $errSave, 'tip_id' => $travelTip->tip_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        $this->_logUpdate($objRequest, $travelTip, $arrBefore);

        return back()->with('toast', $travelTip->tip_is_published ? 'The travel tip is now published.' : 'The travel tip is now unpublished.');
    }

    /**
     * Hard-deletes a tip and logs the full row so it can still be read
     * from the operation log.
     */
    public function destroy(Request $objRequest, TravelTip $travelTip): RedirectResponse
    {
        abort_unless($objRequest->user()->can('delete', $travelTip), 403);

        $arrOldValues = $travelTip->getAttributes();
        $intTipId = $travelTip->tip_id;

        try {
            $travelTip->delete();
        } catch (Throwable $errDelete) {
            Log::error('Failed to delete a travel tip.', ['exception' => $errDelete, 'tip_id' => $intTipId]);

            return back()->with('toast', 'Something went wrong while deleting. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::deleted($objRequest->user(), self::ENTITY_TYPE, $intTipId, null, null, $arrOldValues);

        return redirect()->route('pto.travelTips.index')->with('toast', 'The travel tip was deleted.');
    }

    /**
     * The mass-assignable fields from validated input.
     *
     * @param  array<string, mixed>  $arrData
     * @return array<string, mixed>
     */
    private function _fields(array $arrData): array
    {
        return [
            'tip_title' => $arrData['tip_title'],
            'tip_icon' => $arrData['tip_icon'],
            'tip_content' => $arrData['tip_content'],
            'tip_link_route' => $arrData['tip_link_route'] ?? null,
            'tip_sort_order' => (int) ($arrData['tip_sort_order'] ?? 0),
        ];
    }

    /**
     * The toast after the form's "Save and publish" or "Save as draft".
     */
    private function _savedMessage(TravelTip $objTip): string
    {
        return $objTip->tip_is_published
            ? 'The travel tip was saved and published. It appears on Explore.'
            : 'The travel tip was saved as a draft. It is not on Explore until it is published.';
    }

    /**
     * @param  array<string, mixed>  $arrBefore
     */
    private function _logUpdate(Request $objRequest, TravelTip $objTip, array $arrBefore): void
    {
        $arrDiff = OperationLogger::diff($arrBefore, $objTip);

        if ($arrDiff !== null) {
            OperationLogger::updated($objRequest->user(), self::ENTITY_TYPE, $objTip->tip_id, null, null, $arrDiff);
        }
    }

    private function _form(Request $objRequest, TravelTip $objTip): View
    {
        $blnIsNew = ! $objTip->exists;

        return $this->renderPto($objRequest, 'pto.travel-tips.form', 'travelTips', $blnIsNew ? 'Add travel tip' : 'Edit travel tip', [
            'tip' => $objTip,
            'isNew' => $blnIsNew,
            'iconOptions' => (array) config('tourism_directory.travel_tip_icons'),
            'linkOptions' => (array) config('tourism_directory.travel_tip_link_routes'),
        ]);
    }
}
