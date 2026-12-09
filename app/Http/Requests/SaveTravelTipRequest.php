<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Validates the PTO "Know before you go" travel tip form.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Requests;

use App\Models\TravelTip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTravelTipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $objTip = $this->_tip();

        return $objTip !== null
            ? $this->user()->can('update', $objTip)
            : $this->user()->can('create', TravelTip::class);
    }

    /**
     * Title, icon, and content are required. The icon and the optional
     * link must come from the allowlists in config/tourism_directory.php.
     * The content is plain text, always shown with Blade escaping.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tip_title' => ['required', 'string', 'max:100'],
            'tip_icon' => ['required', 'string', Rule::in(array_keys((array) config('tourism_directory.travel_tip_icons')))],
            'tip_content' => ['required', 'string', 'max:2000'],
            'tip_link_route' => ['nullable', 'string', Rule::in(array_keys((array) config('tourism_directory.travel_tip_link_routes')))],
            'tip_sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'tip_is_published' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'tip_icon.in' => 'Choose an icon from the list.',
            'tip_link_route.in' => 'Choose a page from the list.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tip_title' => 'title',
            'tip_icon' => 'icon',
            'tip_content' => 'content',
            'tip_link_route' => 'link',
            'tip_sort_order' => 'sort order',
        ];
    }

    private function _tip(): ?TravelTip
    {
        $objTip = $this->route('travelTip');

        return $objTip instanceof TravelTip ? $objTip : null;
    }
}
