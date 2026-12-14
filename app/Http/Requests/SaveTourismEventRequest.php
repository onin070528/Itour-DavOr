<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates the LGU and PTO festival/event create and edit form.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Requests;

use App\Models\TourismEvent;
use App\Models\User;
use App\Rules\MinimumShortestSide;
use App\Rules\RealImageMimeType;
use App\Rules\WithinDavaoOrientalBounds;
use App\Services\TourismEventService;
use App\Support\PhotoCredit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTourismEventRequest extends FormRequest
{
    /** Largest event photo upload, in kilobytes (5 MB). */
    public const MAX_IMAGE_KB = 5120;

    /**
     * Create: PTO or LGU. Edit: the policy's role and municipality check
     * (TourismEventPolicy::update()); the status check is the service's.
     * A combined action ("Save and publish", "Save and submit for review")
     * must also be allowed by the policy for that step, before anything is
     * saved: an LGU posting after_save=publish gets 403, recorded through
     * SecurityLogger::forbiddenResponse() at the 403.
     */
    public function authorize(): bool
    {
        $objUser = $this->user();
        $objEvent = $this->_event();
        $blnMaySave = $objEvent !== null
            ? $objUser->can('update', $objEvent)
            : $objUser->can('create', TourismEvent::class);

        if (! $blnMaySave) {
            return false;
        }

        $mixNextStep = $this->input('after_save');
        $blnIsWorkflowStep = in_array($mixNextStep, [TourismEventService::NEXT_STEP_SUBMIT, TourismEventService::NEXT_STEP_PUBLISH], true);

        // Summary comment: the policy ability names match the step names (submit, publish).
        return ! $blnIsWorkflowStep || $objUser->can($mixNextStep, $objEvent ?? $this->_unsavedEventFor($objUser));
    }

    /**
     * Title, description, and both dates are required; the end date may not
     * be before the start date. The venue is optional (many festivals take
     * place across a whole town); public pages hide it when empty. The municipality is chosen on the
     * form by the PTO only; an LGU event always belongs to the LGU's own
     * municipality, so no mun_id is accepted from an LGU request. The
     * coordinates are optional, both or neither, inside Davao Oriental. The
     * photo is checked by its real file type, size, and shortest side
     * (portrait posters are accepted); remove_image removes the saved photo
     * (a new photo in the same request replaces it instead); the credit is required unless the
     * photo is our own (PhotoCredit::rules()).
     * Text is stored as plain text and always shown with Blade escaping.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $arrRules = [
            'evt_title' => ['required', 'string', 'max:150'],
            'evt_description' => ['required', 'string', 'max:5000'],
            'evt_venue' => ['nullable', 'string', 'max:200'],
            'lat' => WithinDavaoOrientalBounds::latitudeRules(),
            'lng' => WithinDavaoOrientalBounds::longitudeRules(),
            'evt_start_date' => ['required', 'date_format:Y-m-d'],
            'evt_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:evt_start_date'],
            'evt_contact_info' => ['nullable', 'string', 'max:255'],
            'after_save' => ['nullable', 'string', Rule::in(TourismEventService::NEXT_STEPS)],
            'image' => ['nullable', 'file', 'max:'.self::MAX_IMAGE_KB, new RealImageMimeType, new MinimumShortestSide((int) config('tourism_directory.event_image_min_shortest_side_px'))],
            'evt_image_focus_x' => ['nullable', 'integer', 'between:0,100'],
            'evt_image_focus_y' => ['nullable', 'integer', 'between:0,100'],
            'remove_image' => ['nullable', 'boolean'],
            ...PhotoCredit::rules(),
        ];

        if ($this->user()->isPto()) {
            $arrRules['mun_id'] = ['required', 'integer', Rule::exists('tbl_municipalities', 'mun_id')];
        }

        return $arrRules;
    }

    public function messages(): array
    {
        return [
            'evt_end_date.after_or_equal' => 'The end date cannot be before the start date.',
            'image.max' => 'The photo must be 5 MB or smaller.',
            'evt_image_focus_x.*' => 'Choose the focus point again: it must be a whole number from 0 to 100.',
            'evt_image_focus_y.*' => 'Choose the focus point again: it must be a whole number from 0 to 100.',
            'credit.required_unless' => 'Enter the photo credit (required unless it is our own photo).',
            'mun_id.required' => 'Choose the municipality of the event.',
            'mun_id.exists' => 'Choose a municipality from the list.',
        ];
    }

    public function attributes(): array
    {
        return [
            'evt_title' => 'title',
            'evt_description' => 'description',
            'evt_venue' => 'venue',
            'evt_start_date' => 'start date',
            'evt_end_date' => 'end date',
            'evt_contact_info' => 'contact information',
            'lat' => 'latitude',
            'lng' => 'longitude',
            'mun_id' => 'municipality',
            'after_save' => 'save action',
        ];
    }

    /**
     * Stands in for a new event when the policy checks a combined action on
     * create: it carries only the municipality the service will assign (the
     * LGU's own; none for the PTO). It is never saved.
     */
    private function _unsavedEventFor(User $objUser): TourismEvent
    {
        $objEvent = new TourismEvent;
        $objEvent->mun_id = $objUser->isPto() ? null : $objUser->mun_id;

        return $objEvent;
    }

    private function _event(): ?TourismEvent
    {
        $objEvent = $this->route('event');

        return $objEvent instanceof TourismEvent ? $objEvent : null;
    }
}
