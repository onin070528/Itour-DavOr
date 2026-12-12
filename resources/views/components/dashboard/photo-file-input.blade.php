{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Establishment photo file field — accepted formats and limits,
    server validation errors, the "choose the photo again" notice after a
    failed submit, and the browser-side preview and size/type/dimension
    pre-check (resources/js/establishment_form.js). Used by LGU Add
    Establishment and the photo manager's Add Photo and Replace dialogs.
    The server re-checks every file; the browser check only saves a trip.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props([
    'id',
    'name' => 'photos[]',
    'label' => 'Photos',
    'multiple' => true,
    'required' => false,
    // Error keys this field reports, e.g. ['photos', 'photos.*'] or ['photo', 'photos'].
    'errorKeys' => ['photos', 'photos.*'],
    // False when the errors in the session belong to a different photo form on the page.
    'showErrors' => true,
    'maxFiles' => null,
    'labelClass' => 'form-label',
    'inputClass' => 'form-input',
    'previewClass' => 'grid-cols-2 sm:grid-cols-4',
])

@php
    $intMinWidth = (int) config('establishment_images.min_width_px');
    $intMinHeight = (int) config('establishment_images.min_height_px');
    $intRecommendedWidth = (int) config('establishment_images.recommended_width_px');
    $intRecommendedHeight = (int) config('establishment_images.recommended_height_px');
    $arrServerMessages = $showErrors
        ? collect($errorKeys)->map(fn (string $strKey) => $errors->get($strKey))->flatten()->unique()->values()->all()
        : [];
@endphp

<div
    data-photo-upload-preview
    data-max-file-bytes="{{ \App\Support\PhotoUploadLimits::maxPhotoBytes() }}"
    data-max-total-bytes="{{ \App\Support\PhotoUploadLimits::maxTotalBytes() }}"
    data-min-width="{{ $intMinWidth }}"
    data-min-height="{{ $intMinHeight }}"
    data-recommended-width="{{ $intRecommendedWidth }}"
    data-recommended-height="{{ $intRecommendedHeight }}"
    data-max-pixels="{{ (int) config('establishment_images.max_pixels') }}"
    data-accept="{{ implode(',', config('establishment_images.allowed_mime_types')) }}"
    @if ($maxFiles) data-max-files="{{ (int) $maxFiles }}" @endif
>
    <label for="{{ $id }}" class="{{ $labelClass }}">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="file"
        accept="{{ implode(',', config('establishment_images.allowed_mime_types')) }}"
        @if ($multiple) multiple @endif
        @if ($required) required @endif
        aria-describedby="{{ $id }}-help"
        @if ($arrServerMessages) aria-invalid="true" @endif
        data-photo-input
        class="{{ $inputClass }}"
    >
    <p id="{{ $id }}-help" class="mt-1 text-xs text-sand-500">
        JPG, PNG, or WebP · up to {{ \App\Support\PhotoUploadLimits::maxPhotoLabel() }}{{ $multiple ? ' each' : '' }} · at least {{ $intMinWidth }} × {{ $intMinHeight }} pixels ({{ $intRecommendedWidth }} × {{ $intRecommendedHeight }} or larger recommended){{ $maxFiles ? ' · up to '.(int) $maxFiles.' photos' : '' }}.
    </p>

    {{-- After a full-page redirect the browser has cleared the file input; say so plainly. --}}
    @if ($arrServerMessages)
        <div role="alert" data-photo-server-errors class="mt-2 rounded-sm bg-danger-bg px-3 py-2 text-xs text-danger">
            <ul class="flex flex-col gap-1">
                @foreach ($arrServerMessages as $strMessage)
                    <li>{{ $strMessage }}</li>
                @endforeach
            </ul>
            <p class="mt-1.5 font-semibold">Please choose the {{ $multiple ? 'photos' : 'photo' }} again. Browsers clear selected files when the page reloads; your other entries were kept.</p>
        </div>
    @endif

    {{-- Filled by resources/js/establishment_form.js. --}}
    <ul data-photo-client-errors role="alert" hidden class="mt-2 flex flex-col gap-1 rounded-sm bg-danger-bg px-3 py-2 text-xs text-danger"></ul>
    {{-- Informational notes (below the recommended size); they never block the upload. --}}
    <ul data-photo-client-notes role="status" hidden class="mt-2 flex flex-col gap-1 rounded-sm bg-warning-bg px-3 py-2 text-xs text-warning-strong"></ul>
    <ul data-photo-preview-list class="mt-3 grid {{ $previewClass }} gap-3 empty:hidden"></ul>
</div>
