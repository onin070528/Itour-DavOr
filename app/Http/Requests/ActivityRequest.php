<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates the PTO activity create/edit form ("Things to do").
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Requests;

use App\Models\Activity;
use App\Rules\MinimumImageDimensions;
use App\Rules\RealImageMimeType;
use App\Services\ActivityService;
use App\Support\PhotoCredit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActivityRequest extends FormRequest
{
    /** Largest activity photo upload, in kilobytes (5 MB). */
    public const MAX_IMAGE_KB = 5120;

    public function authorize(): bool
    {
        $objActivity = $this->_activity();

        return $objActivity !== null
            ? $this->user()->can('update', $objActivity)
            : $this->user()->can('create', Activity::class);
    }

    /**
     * Name, summary, and at least one tag are required. Tags must be ones
     * listings use (or ones this activity already has). The photo is
     * checked by its real file type, size, and dimensions; the credit is
     * required unless the photo is our own (PhotoCredit::rules()).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $objActivity = $this->_activity();
        $arrAllowedTags = array_values(array_unique([
            ...ActivityService::tagOptions(),
            ...($objActivity?->tagNames() ?? []),
        ]));

        return [
            'act_name' => ['required', 'string', 'max:60'],
            'act_slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('tbl_activities', 'act_slug')->ignore($objActivity?->act_id, 'act_id')],
            'act_summary' => ['required', 'string', 'max:160'],
            'act_tip' => ['nullable', 'string', 'max:80'],
            'tags' => ['required', 'array', 'min:1'],
            'tags.*' => ['string', 'distinct', Rule::in($arrAllowedTags)],
            'image' => ['nullable', 'file', 'max:'.self::MAX_IMAGE_KB, new RealImageMimeType, new MinimumImageDimensions],
            ...PhotoCredit::rules(),
            'act_is_signature' => ['nullable', 'boolean'],
            'act_water_based' => ['nullable', 'boolean'],
            'act_is_published' => ['nullable', 'boolean'],
            'act_sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * A photo is required to publish: an upload now or one already saved.
     */
    public function after(): array
    {
        return [
            function (Validator $objValidator) {
                $blnPublishing = $this->boolean('act_is_published');
                $blnHasImage = $this->hasFile('image') || $this->_activity()?->act_image !== null;

                if ($blnPublishing && ! $blnHasImage) {
                    $objValidator->errors()->add('image', 'Add a photo before publishing this activity.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'tags.required' => 'Choose at least one tag.',
            'tags.min' => 'Choose at least one tag.',
            'tags.*.in' => 'Choose tags from the list.',
            'act_slug.regex' => 'Use lowercase letters, numbers, and single hyphens only.',
            'image.max' => 'The photo must be 5 MB or smaller.',
            'credit.required_unless' => 'Enter the photo credit (required unless it is our own photo).',
        ];
    }

    public function attributes(): array
    {
        return [
            'act_name' => 'name',
            'act_slug' => 'slug',
            'act_summary' => 'summary',
            'act_tip' => 'tip',
            'act_sort_order' => 'sort order',
        ];
    }

    private function _activity(): ?Activity
    {
        $objActivity = $this->route('activity');

        return $objActivity instanceof Activity ? $objActivity : null;
    }
}
