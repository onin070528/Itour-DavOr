<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates a public QR Check-in submission: the lead visitor's
 * name and contact, the visit type, the required reported total, the
 * optional DOT DTA-1 residence breakdown (the shared ArrivalRecorder rules),
 * the duplicate-submission key, and the honeypot.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Requests;

use App\Http\Controllers\CheckinController;
use App\Models\Listing;
use App\Rules\ContactNumber;
use App\Services\ArrivalRecorder;
use App\Support\ContactNumber as ContactNumberFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;

/**
 * Public form, no account: authorize() is always true. The establishment
 * comes only from the {establishment} QR uuid in the URL, resolved by
 * CheckinController — any establishment, municipality, owner, source or
 * status value in the body is not in rules() and is never read.
 */
class StoreCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Resolve the QR before validating the body, as before: an unknown QR is
     * a 404, and an establishment that isn't accepting registrations gets
     * the refusal message rather than field errors.
     */
    protected function prepareForValidation(): void
    {
        $objListing = Listing::query()->where('lst_uuid', (string) $this->route('establishment'))->first();

        abort_if($objListing === null, 404);

        if (! $objListing->isAcceptingRegistrations()) {
            throw new HttpResponseException(response()->json(['message' => CheckinController::NOT_ACCEPTING_MESSAGE], 422));
        }

        if ($this->has('visitorContact')) {
            $this->merge(['visitorContact' => ContactNumberFormat::normalizeAllowingInternational($this->input('visitorContact'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // The shared rules come first: they make the name and contact
        // optional (for staff entries), and a later key overrides an earlier
        // one, so the public form's required rules below must stay after them.
        return [
            ...app(ArrivalRecorder::class)->getRules($this),
            // Honeypot: real visitors never see or fill this field (see
            // resources/views/lgu/establishmentQR.blade.php). A filled value
            // means a bot submitted the form, so nothing is saved.
            'website' => ['prohibited'],
            'visitorName' => ['required', 'string', 'max:255'],
            'visitorContact' => ['required', 'string', new ContactNumber(true)],
            'submissionKey' => ['required', 'uuid'],
            // Set only when a check-in was saved offline and sent later.
            'visitedDate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.now()->subDays(7)->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'visitorName.required' => 'Please enter your full name.',
            'visitorContact.required' => 'Please enter your contact number.',
            'visitType.required' => 'Please choose Day Tour or Overnight.',
            'totalVisitors.required' => 'Please enter how many people are in your group, including you.',
            'totalVisitors.min' => 'Please enter how many people are in your group, including you.',
            'submissionKey.required' => 'Your registration could not be submitted. Please reload the page and try again.',
            'submissionKey.uuid' => 'Your registration could not be submitted. Please reload the page and try again.',
            'website.prohibited' => 'Your registration could not be submitted.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $objValidator) => app(ArrivalRecorder::class)->checkHeadcount($objValidator, $this),
        ];
    }
}
