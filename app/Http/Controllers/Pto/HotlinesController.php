<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO management of the province-wide hotline directory — add,
 * edit (primary number plus extra numbers), deactivate (never hard
 * delete), and reorder.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Models\Hotline;
use App\Models\HotlineNumber;
use App\Rules\ContactNumber;
use App\Support\ContactNumber as ContactNumberFormat;
use App\Support\OperationLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HotlinesController extends PtoController
{
    private const AGENCY_TYPES = ['Police', 'Fire', 'Hospital/Medical', 'Disaster Office', 'Coast Guard', 'Other'];

    public function index(Request $objRequest): View
    {
        $objHotlines = Hotline::query()->with('extraNumbers')->orderBy('hot_sort_order')->get();
        $arrScopes = Hotline::availableScopes();

        // Summary comment: scopes saved before the dropdown existed stay
        // selectable, so editing such a hotline never changes its scope.
        $arrEarlierScopes = $objHotlines->pluck('hot_scope')
            ->filter(fn (?string $strScope) => filled($strScope) && ! in_array($strScope, $arrScopes, true))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $this->renderPto($objRequest, 'pto.hotlines.index', 'hotlines', 'Hotlines', [
            'hotlines' => $objHotlines,
            'agencyTypes' => self::AGENCY_TYPES,
            'scopes' => $arrScopes,
            'earlierScopes' => $arrEarlierScopes,
        ]);
    }

    public function store(Request $objRequest): RedirectResponse
    {
        abort_unless($objRequest->user()->can('create', Hotline::class), 403);

        [$arrData, $arrNumbers] = $this->validatedFields($objRequest);

        try {
            // Summary comment: the hotline and its extra numbers are saved together or not at all.
            $objHotline = DB::transaction(function () use ($objRequest, $arrData, $arrNumbers) {
                $objHotline = Hotline::query()->create([
                    ...$arrData,
                    'hot_sort_order' => ((int) Hotline::query()->max('hot_sort_order')) + 1,
                    'hot_created_by' => $objRequest->user()->usr_id,
                ]);
                $this->_syncExtraNumbers($objHotline, [], $arrNumbers);

                return $objHotline;
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to create hotline.', ['exception' => $objException]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::created($objRequest->user(), 'hotline', $objHotline->hot_id, null, null, [...$arrData, 'extra_numbers' => $arrNumbers]);

        return back()->with('toast', "{$objHotline->hot_agency_name} was added.");
    }

    public function update(Request $objRequest, Hotline $hotline): RedirectResponse
    {
        abort_unless($objRequest->user()->can('update', $hotline), 403);

        [$arrData, $arrNumbers] = $this->validatedFields($objRequest);
        $arrBefore = $hotline->getOriginal();
        $arrNumbersBefore = $hotline->extraNumberList();

        try {
            DB::transaction(function () use ($objRequest, $hotline, $arrData, $arrNumbers, $arrNumbersBefore) {
                $hotline->update([...$arrData, 'hot_updated_by' => $objRequest->user()->usr_id]);
                $this->_syncExtraNumbers($hotline, $arrNumbersBefore, $arrNumbers);
            });
        } catch (\Throwable $objException) {
            Log::error('Failed to update hotline.', ['exception' => $objException, 'hotline_id' => $hotline->hot_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        $arrDiff = OperationLogger::diff($arrBefore, $hotline);

        // Summary comment: the extra numbers are not columns of tbl_hotlines, so
        // their before/after lists are added to the same log entry.
        if ($arrNumbersBefore !== $arrNumbers) {
            $arrDiff ??= ['old' => [], 'new' => []];
            $arrDiff['old']['extra_numbers'] = $arrNumbersBefore;
            $arrDiff['new']['extra_numbers'] = $arrNumbers;
        }

        OperationLogger::updated($objRequest->user(), 'hotline', $hotline->hot_id, null, null, $arrDiff);

        return back()->with('toast', 'Hotline saved.');
    }

    /**
     * Deactivate only — hotlines are never hard-deleted (A3-style audit
     * trail requirement: PTO actions always leave a record).
     */
    public function deactivate(Request $objRequest, Hotline $hotline): RedirectResponse
    {
        abort_unless($objRequest->user()->can('deactivate', $hotline), 403);

        $arrBefore = $hotline->getOriginal();

        try {
            $hotline->update(['hot_is_active' => ! $hotline->hot_is_active, 'hot_updated_by' => $objRequest->user()->usr_id]);
        } catch (\Throwable $objException) {
            Log::error('Failed to toggle hotline activation.', ['exception' => $objException, 'hot_id' => $hotline->hot_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::updated($objRequest->user(), 'hotline', $hotline->hot_id, null, null, OperationLogger::diff($arrBefore, $hotline));

        return back()->with('toast', $hotline->hot_is_active ? "{$hotline->hot_agency_name} reactivated." : "{$hotline->hot_agency_name} deactivated.");
    }

    /**
     * Swaps this hotline's sort order with its immediate neighbor in the
     * requested direction — simple, no drag-and-drop JS required.
     */
    public function reorder(Request $objRequest, Hotline $hotline): RedirectResponse
    {
        abort_unless($objRequest->user()->can('reorder', $hotline), 403);

        $arrData = $objRequest->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        $objNeighbor = Hotline::query()
            ->when($arrData['direction'] === 'up', fn ($objQuery) => $objQuery->where('hot_sort_order', '<', $hotline->hot_sort_order)->orderByDesc('hot_sort_order'))
            ->when($arrData['direction'] === 'down', fn ($objQuery) => $objQuery->where('hot_sort_order', '>', $hotline->hot_sort_order)->orderBy('hot_sort_order'))
            ->first();

        if ($objNeighbor) {
            [$hotlineOrder, $neighborOrder] = [$hotline->hot_sort_order, $objNeighbor->hot_sort_order];

            try {
                DB::transaction(function () use ($hotline, $objNeighbor, $hotlineOrder, $neighborOrder) {
                    $hotline->update(['hot_sort_order' => $neighborOrder]);
                    $objNeighbor->update(['hot_sort_order' => $hotlineOrder]);
                });
            } catch (\Throwable $objException) {
                Log::error('Failed to reorder hotlines.', ['exception' => $objException, 'hot_id' => $hotline->hot_id]);

                return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
            }
        }

        return back();
    }

    /**
     * The validated form: the hotline's own fields, and its extra numbers
     * as label/number pairs. The scope is Province-wide or a municipality
     * name (Hotline::availableScopes()); when editing, the hotline's own
     * saved scope is also accepted, so a value saved before the dropdown
     * existed is kept, never rewritten. An empty scope means Province-wide.
     * Extra-number rows left completely empty are ignored; a number may
     * not repeat the primary number or another extra number (compared by
     * digits).
     *
     * @return array{0: array<string, mixed>, 1: list<array{label: ?string, number: string}>}
     */
    private function validatedFields(Request $objRequest): array
    {
        $objSaved = $objRequest->route('hotline');
        $arrAllowedScopes = Hotline::availableScopes();

        if ($objSaved instanceof Hotline && filled($objSaved->hot_scope)) {
            $arrAllowedScopes[] = $objSaved->hot_scope;
        }

        $objRequest->merge([
            'hot_contact_number' => ContactNumberFormat::normalizeAgainst($objRequest->input('hot_contact_number'), $objSaved instanceof Hotline ? $objSaved->hot_contact_number : null),
            'numbers' => $this->_preparedNumberRows($objRequest->input('numbers')),
        ]);

        $arrValidated = $objRequest->validate([
            'hot_agency_name' => ['required', 'string', 'max:255'],
            'hot_agency_type' => ['required', 'string', Rule::in(self::AGENCY_TYPES)],
            'hot_contact_number' => ['required', 'string', new ContactNumber],
            'hot_scope' => ['nullable', 'string', 'max:255', Rule::in($arrAllowedScopes)],
            'numbers' => ['nullable', 'array', 'max:'.Hotline::MAX_EXTRA_NUMBERS],
            'numbers.*' => ['array:label,number'],
            'numbers.*.label' => ['nullable', 'string', 'max:60'],
            'numbers.*.number' => ['required', 'string', new ContactNumber, $this->_uniqueNumberRule($objRequest)],
        ], [
            'hot_scope.in' => 'Choose Province-wide or a municipality from the list.',
            'numbers.max' => 'A hotline can have at most '.Hotline::MAX_EXTRA_NUMBERS.' extra numbers.',
            'numbers.*.number.required' => 'Enter the extra contact number, or remove its row.',
            'numbers.*.label.max' => 'A number label can have at most 60 characters.',
        ]);

        $arrData = [
            'hot_agency_name' => $arrValidated['hot_agency_name'],
            'hot_agency_type' => $arrValidated['hot_agency_type'],
            'hot_contact_number' => $arrValidated['hot_contact_number'],
            'hot_scope' => ($arrValidated['hot_scope'] ?? null) ?: Hotline::SCOPE_PROVINCE_WIDE,
            'hot_is_24_7' => $objRequest->boolean('hot_is_24_7'),
        ];

        $arrNumbers = array_map(fn (array $arrRow) => [
            'label' => filled($arrRow['label'] ?? null) ? trim($arrRow['label']) : null,
            'number' => $arrRow['number'],
        ], array_values($arrValidated['numbers'] ?? []));

        return [$arrData, $arrNumbers];
    }

    /**
     * The submitted extra-number rows, ready to validate: completely empty
     * rows (a row added and left blank) are dropped and the numbers are
     * formatted. Anything that is not a list is returned as it is, so
     * validation rejects it.
     */
    private function _preparedNumberRows(mixed $mixRows): mixed
    {
        if (! is_array($mixRows)) {
            return $mixRows;
        }

        $arrRows = [];

        foreach ($mixRows as $mixRow) {
            if (! is_array($mixRow)) {
                $arrRows[] = $mixRow;

                continue;
            }

            $blnIsEmptyRow = blank($mixRow['label'] ?? null) && blank($mixRow['number'] ?? null);

            if (! $blnIsEmptyRow) {
                $arrRows[] = [...$mixRow, 'number' => ContactNumberFormat::normalize($mixRow['number'] ?? null)];
            }
        }

        return $arrRows;
    }

    /**
     * Refuses an extra number whose digits repeat the primary number or an
     * earlier extra number of the same hotline.
     */
    private function _uniqueNumberRule(Request $objRequest): \Closure
    {
        return function (string $strAttribute, mixed $mixValue, \Closure $fnFail) use ($objRequest) {
            $strDigits = ContactNumberFormat::digits(is_string($mixValue) ? $mixValue : '');
            $intRow = (int) explode('.', $strAttribute)[1];
            $arrRows = $objRequest->input('numbers', []);

            if ($strDigits === '') {
                return;
            }

            $arrEarlierDigits = [ContactNumberFormat::digits((string) $objRequest->input('hot_contact_number'))];

            for ($intIndex = 0; $intIndex < $intRow; $intIndex++) {
                $arrEarlierDigits[] = ContactNumberFormat::digits((string) ($arrRows[$intIndex]['number'] ?? ''));
            }

            if (in_array($strDigits, $arrEarlierDigits, true)) {
                $fnFail('This number is already listed for this hotline.');
            }
        };
    }

    /**
     * Replaces the hotline's extra numbers with $arrNumbers, in that order,
     * only when the list changed. Runs inside the caller's transaction.
     *
     * @param  list<array{label: ?string, number: string}>  $arrNumbersBefore
     * @param  list<array{label: ?string, number: string}>  $arrNumbers
     */
    private function _syncExtraNumbers(Hotline $objHotline, array $arrNumbersBefore, array $arrNumbers): void
    {
        if ($arrNumbersBefore === $arrNumbers) {
            return;
        }

        HotlineNumber::query()->where('hot_id', $objHotline->hot_id)->delete();

        foreach ($arrNumbers as $intIndex => $arrNumber) {
            $objHotline->extraNumbers()->create([
                'hln_label' => $arrNumber['label'],
                'hln_contact_number' => $arrNumber['number'],
                'hln_sort_order' => $intIndex + 1,
            ]);
        }

        $objHotline->unsetRelation('extraNumbers');
    }
}
