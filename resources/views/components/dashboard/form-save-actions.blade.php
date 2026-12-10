{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The save buttons of a dashboard form with a guidance panel (events, travel tips), shown
    under the form and again in the side panel on wide screens. Exactly one primary button.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['actions', 'formId', 'cancelHref', 'endedWarning' => false, 'stacked' => false])

{{-- $actions: list of ['name', 'value', 'label', 'primary', 'requiresUpcoming'].
     Each button submits the form (form="…", so the panel copy works from
     outside the <form>) with its own name/value; the server decides what
     the value may do. requiresUpcoming marks publish/submit buttons, which
     resources/js/form_preview_panel.js holds once with the "already ended"
     warning; saving as a draft is never held. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-2']) }}>
    @if ($endedWarning)
        <p data-ended-warning role="alert" hidden class="flex items-start gap-1.5 rounded-sm border border-warning/40 bg-warning-bg px-3 py-2 text-xs font-medium text-warning-strong">
            <i class="ti ti-calendar-x mt-0.5" aria-hidden="true"></i>
            <span>This event has already ended and won't appear in upcoming events. Choose the button again to continue, or save it as a draft.</span>
        </p>
    @endif

    <div @class(['flex gap-2', 'flex-col' => $stacked, 'flex-wrap items-center' => ! $stacked])>
        @foreach ($actions as $arrAction)
            <button
                type="submit"
                form="{{ $formId }}"
                name="{{ $arrAction['name'] }}"
                value="{{ $arrAction['value'] }}"
                @class([
                    'justify-center',
                    'btn-primary' => $arrAction['primary'],
                    'btn-secondary' => ! $arrAction['primary'],
                ])
                @if ($arrAction['requiresUpcoming'] ?? false) data-requires-upcoming @endif
            >{{ $arrAction['label'] }}</button>
        @endforeach
        <a href="{{ $cancelHref }}" @class(['btn-secondary justify-center', 'sm:ml-auto' => ! $stacked])>Cancel</a>
    </div>
</div>
