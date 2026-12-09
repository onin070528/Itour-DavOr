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
use App\Rules\MinimumShortestSide;
use App\Rules\RealImageMimeType;
use App\Rules\WithinDavaoOrientalBounds;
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
     */
    public function authorize(): bool
    {
        $objEvent = $this->_event();

        return $objEvent !== null
            ? $this->user()->can('update', $objEvent)
            : $this->user()->can('create', TourismEvent::class);
    }

    /**
     * Title, description, and both dates are required; the end date may not
     * be before the start date. The venue is optional (many festivals take
     * place across a whole town); public pages hide it when empty. The municipality is chosen on the
     * form by the PTO only; an LGU event always belongs to the LGU's own
     * municipality, so no mun_id is accepted from an LGU request. The
     * coordinates are optional, both or neither, inside Davao Oriental. The
     * photo is checked by its real file type, size, and shortest side
     * (portrait posters are accepted); the credit is required unless the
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
            'image' => ['nullable', 'file', 'max:'.self::MAX_IMAGE_KB, new RealImageMimeType, new MinimumShortestSide((int) config('tourism_directory.event_image_min_shortest_side_px'))],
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
        ];
    }

    private function _event(): ?TourismEvent
    {
        $objEvent = $this->route('event');

        return $objEvent instanceof TourismEvent ? $objEvent : null;
    }
}
