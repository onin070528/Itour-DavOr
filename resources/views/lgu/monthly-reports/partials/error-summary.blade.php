{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Error summary at the top of the Manual Entry and Correct Report
    forms — every server validation message, each linked to the box it is
    about, so the encoder can see all problems at once. Focused on load by
    resources/js/manual_entry_form.js.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@if ($errors->any())
    <div id="form-error-summary" role="alert" tabindex="-1" data-error-summary class="mb-5 rounded-sm border border-danger/40 bg-danger-bg px-4 py-3 text-sm text-danger">
        <p class="font-semibold">Please correct {{ $errors->count() === 1 ? 'this problem' : 'these '.$errors->count().' problems' }} before saving:</p>
        <ul class="mt-1.5 list-disc pl-5">
            @foreach ($errors->messages() as $strField => $arrMessages)
                @php($strAnchor = $strField === 'residence' ? 'residence-breakdown' : $strField)
                @foreach ($arrMessages as $strMessage)
                    <li><a href="#{{ $strAnchor }}" class="underline hover:no-underline">{{ $strMessage }}</a></li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif
