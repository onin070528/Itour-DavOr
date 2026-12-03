{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Photo credit form fields shared by the photo management forms.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['prefix', 'credit' => null, 'short' => null, 'url' => null, 'status' => 'own'])

<div>
    <label for="{{ $prefix }}-status" class="mb-1 block text-xs font-semibold text-sand-700">Photo status</label>
    <select id="{{ $prefix }}-status" name="photo_status" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
        @foreach (\App\Enums\PhotoStatus::cases() as $objStatus)
            <option value="{{ $objStatus->value }}" @selected(($status ?? 'own') === $objStatus->value)>{{ $objStatus->label() }}</option>
        @endforeach
    </select>
</div>
<div>
    <label for="{{ $prefix }}-credit" class="mb-1 block text-xs font-semibold text-sand-700">Photo credit (required unless it is our own photo)</label>
    <input id="{{ $prefix }}-credit" name="credit" type="text" maxlength="255" value="{{ $credit }}" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
</div>
<div>
    <label for="{{ $prefix }}-short" class="mb-1 block text-xs font-semibold text-sand-700">Short credit</label>
    <input id="{{ $prefix }}-short" name="credit_short" type="text" maxlength="50" value="{{ $short }}" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
</div>
<div>
    <label for="{{ $prefix }}-url" class="mb-1 block text-xs font-semibold text-sand-700">Source URL (https)</label>
    <input id="{{ $prefix }}-url" name="source_url" type="url" maxlength="500" value="{{ $url }}" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
</div>
