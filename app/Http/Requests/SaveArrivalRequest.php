<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates and authorizes the establishment Record Arrival form
 * (Manual Entry) and its edit mode (Manual Entry edit / QR Edit on Behalf):
 * the visit date and type, the required reported total, the optional DOT
 * DTA-1 residence breakdown, and the duplicate-submission key.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Arrival;
use App\Services\ArrivalRecorder;
use App\Support\ContactNumber as ContactNumberFormat;
use App\Support\SecurityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Used by Establishment\ArrivalsController::store() and ::update(). The
 * establishment is never read from the request: it is the signed-in
 * account's own lst_id, and on edit the {arrival} route row must belong to
 * it (a cross-establishment attempt is security-logged and answered with
 * 403). Status, source, owner, encoder and verification fields are not in
 * rules(), so they never reach validated().
 */
class SaveArrivalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $objUser = $this->user();

        if ($objUser === null || $objUser->usr_role !== UserRole::Establishment || $objUser->lst_id === null) {
            return false;
        }

        $objArrival = $this->_routeArrival();

        if ($objArrival === null) {
            return true;
        }

        if (! $objUser->can('view', $objArrival)) {
            SecurityLogger::accessDenied($objUser, 'arrival_scope', Arrival::class, $objArrival->listing?->mun_id);

            return false;
        }

        return $objUser->can('update', $objArrival);
    }

    /**
     * A new arrival's contact number is stored formatted, like the other
     * contact numbers (0917 123 4567, or + and digits for a foreign one).
     */
    protected function prepareForValidation(): void
    {
        if ($this->_routeArrival() === null && $this->filled('visitorContact')) {
            $this->merge(['visitorContact' => ContactNumberFormat::normalizeAllowingInternational($this->input('visitorContact'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $objArrival = $this->_routeArrival();

        $arrRules = [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'visitorName' => ['nullable', 'string', 'max:255'],
            ...app(ArrivalRecorder::class)->getRules($this),
        ];

        if ($objArrival === null) {
            $arrRules['submissionKey'] = ['required', 'uuid'];
        } else {
            // A material correction of a tourist's QR submission needs a reason (D6).
            $arrRules['reason'] = [$objArrival->isQrCheckin() ? 'required' : 'nullable', 'string', 'max:1000'];
            // A correction never changes the contact number (ArrivalRecorder::applyCorrection()),
            // so an older record's stored value is not re-checked against today's format.
            $arrRules['visitorContact'] = ['nullable', 'string', 'max:255'];
        }

        return $arrRules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'totalVisitors.required' => 'Enter the total number of visitors in the group.',
            'totalVisitors.min' => 'The group must have at least one visitor.',
            'totalVisitors.integer' => 'Total Visitors must be a whole number.',
            'totalVisitors.max' => 'Total Visitors can\'t be more than '.ArrivalRecorder::MAX_COUNT.' in one record.',
            'date.required' => 'Enter the visit date.',
            'date.before_or_equal' => 'The visit date cannot be in the future.',
            'reason.required' => 'Give a reason for correcting the tourist\'s submission.',
            'originProvince.prohibited' => 'A home province can only be given when Other Province visitors are counted.',
            'foreignCountry.prohibited' => 'A country can only be given when Foreign Country visitors are counted.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $objValidator) => app(ArrivalRecorder::class)->checkHeadcount($objValidator, $this),
            fn (Validator $objValidator) => $this->_checkPeriodOpen($objValidator),
        ];
    }

    /**
     * Arrivals can't be added to, moved into, or changed in a month whose
     * monthly report was already submitted or verified — the report would
     * no longer match its arrivals.
     */
    private function _checkPeriodOpen(Validator $objValidator): void
    {
        if ($objValidator->errors()->has('date')) {
            return;
        }

        $dtDate = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('date'));

        if (Arrival::isMonthLockedFor((int) $this->user()->lst_id, $dtDate)) {
            $objValidator->errors()->add('date', "The {$dtDate->format('F Y')} monthly report has already been submitted, so arrivals for that month can no longer be added or changed.");
        }
    } // end _checkPeriodOpen

    private function _routeArrival(): ?Arrival
    {
        $objArrival = $this->route('arrival');

        return $objArrival instanceof Arrival ? $objArrival : null;
    } // end _routeArrival
}
