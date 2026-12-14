{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The one public tourist feedback form (Objective 4), shared by
    the standalone page (/feedback, also reached from the feedback QR) and
    the inline form on a listing's detail page. Short by default: the
    place, the rating, and the feedback text; the aspect ratings with
    "recommend" and the name with visit date are optional groups that
    open by themselves when they hold an error or old input. Every mode
    posts to the same route (feedback.store) with the same CSRF token,
    honeypot, and Turnstile check. resources/js/tourist_feedback_form.js
    sends it with fetch and shows the result in place; without the script
    it is a normal POST.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props([
    // The listing the feedback is for; null shows the place selector.
    'listing' => null,
    // Selector option groups (TouristFeedbackController::_groupListings()), only used without a listing.
    'listingGroups' => [],
    // 'page': standalone page, Turnstile rendered by its own script tag. 'inline': detail page, Turnstile loaded when opened.
    'mode' => 'page',
    'maxVisitDate' => null,
])
@php
    $blnIsInline = $mode === 'inline';
    $strSelectedSlug = old('listing', $listing?->lst_slug);
    $intMaxLength = (int) config('tourist_feedback.feedback_max_length');
    $strMaxVisitDate = $maxVisitDate ?? today()->toDateString();
    $blnHasAspectError = $errors->has('aspects') || $errors->has('aspects.*');
    $blnIsAspectGroupOpen = $blnHasAspectError
        || $errors->has('would_recommend')
        || array_filter((array) old('aspects', []), fn ($mixScore) => filled($mixScore)) !== []
        || filled(old('would_recommend'));
    $blnIsVisitGroupOpen = $errors->has('tourist_name')
        || $errors->has('visit_date')
        || filled(old('tourist_name'))
        || filled(old('visit_date'));
@endphp

<div data-feedback-root {{ $attributes }}>
    {{-- Thank-you message after a script submission: always in the page so
         the polite live region exists before its text is filled in. --}}
    <div aria-live="polite">
        <div data-feedback-success tabindex="-1" hidden class="flex flex-col items-center rounded-md border border-sand-200 bg-sand-0 p-6 text-center shadow-sm focus:outline-none">
            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-success-bg text-success">
                <i class="ti ti-circle-check text-2xl" aria-hidden="true"></i>
            </span>
            <p data-feedback-success-message class="mt-3 font-display text-base font-bold text-sand-900"></p>
            @unless ($blnIsInline)
                <a href="{{ route('explore') }}" class="btn-primary mt-5 justify-center">
                    <i class="ti ti-compass" aria-hidden="true"></i>
                    Keep Exploring
                </a>
            @endunless
        </div>
    </div>

    <form method="POST" action="{{ route('feedback.store') }}" data-feedback-form data-feedback-mode="{{ $blnIsInline ? 'inline' : 'page' }}" class="flex flex-col gap-5 rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm sm:p-6">
        @csrf

        {{-- Honeypot: hidden from people, filled only by bots (see
             App\Services\FeedbackSubmissionService). --}}
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute left-[-9999px] h-0 w-0 opacity-0">

        @if ($listing)
            {{-- Reached through this listing's own QR code, its Share button, or its detail page: the place is fixed and cannot be changed.
                 The server still re-checks that the slug is eligible for feedback. --}}
            <div>
                <span class="form-label">Destination or establishment</span>
                <input type="hidden" name="listing" value="{{ $listing->lst_slug }}">
                <p class="form-input bg-sand-50 font-semibold text-sand-800" aria-readonly="true">{{ $listing->lst_name }}{{ $listing->lst_municipality ? ' — '.$listing->lst_municipality : '' }}</p>
                <p id="feedback-error-listing" data-error-for="listing" tabindex="-1" class="form-error" @unless ($errors->has('listing')) hidden @endunless>{{ $errors->first('listing') }}</p>
            </div>
        @else
            <div>
                <label for="feedback-listing" class="form-label">Destination or establishment <span class="text-danger">*</span></label>
                <select id="feedback-listing" name="listing" required aria-describedby="feedback-error-listing" class="form-input" @if ($errors->has('listing')) aria-invalid="true" @endif>
                    <option value="">Choose where you visited</option>
                    @foreach ($listingGroups as $strGroup => $arrListings)
                        <optgroup label="{{ $strGroup }}">
                            @foreach ($arrListings as $arrListing)
                                <option value="{{ $arrListing['slug'] }}" @selected($strSelectedSlug === $arrListing['slug'])>{{ $arrListing['name'] }}{{ $arrListing['municipality'] !== '' ? ' — '.$arrListing['municipality'] : '' }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <p id="feedback-error-listing" data-error-for="listing" tabindex="-1" class="form-error" @unless ($errors->has('listing')) hidden @endunless>{{ $errors->first('listing') }}</p>
            </div>
        @endif

        <fieldset aria-describedby="feedback-error-rating">
            <legend class="form-label">Your rating <span class="text-danger">*</span></legend>
            <div class="flex flex-wrap gap-2">
                @foreach ([1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent'] as $intStars => $strRatingLabel)
                    <label class="flex cursor-pointer items-center gap-1.5 rounded-sm border border-sand-300 px-3 py-2 text-sm text-sand-800 has-[:checked]:border-primary-700 has-[:checked]:bg-primary-100 has-[:checked]:font-semibold">
                        <input type="radio" name="rating" value="{{ $intStars }}" required @checked((int) old('rating') === $intStars) @if ($errors->has('rating')) aria-invalid="true" @endif>
                        {{ $intStars }} <i class="ti ti-star text-accent-500" aria-hidden="true"></i> {{ $strRatingLabel }}
                    </label>
                @endforeach
            </div>
            <p id="feedback-error-rating" data-error-for="rating" tabindex="-1" class="form-error" @unless ($errors->has('rating')) hidden @endunless>{{ $errors->first('rating') }}</p>
        </fieldset>

        <div>
            <label for="feedback-text" class="form-label">Your feedback <span class="text-danger">*</span></label>
            <textarea
                id="feedback-text"
                name="feedback"
                rows="5"
                required
                maxlength="{{ $intMaxLength }}"
                data-feedback-text
                aria-describedby="feedback-text-hint feedback-error-feedback"
                @if ($errors->has('feedback')) aria-invalid="true" @endif
                class="form-input"
                placeholder="What did you enjoy? What could be better?"
            >{{ old('feedback') }}</textarea>
            <div class="flex items-start justify-between gap-3">
                <p id="feedback-text-hint" class="form-hint">Please share your feedback. Avoid including personal information such as phone numbers, email addresses, or home addresses.</p>
                <p class="form-hint shrink-0 tabular-nums" aria-live="polite"><span data-feedback-count>{{ mb_strlen((string) old('feedback')) }}</span> / {{ $intMaxLength }}</p>
            </div>
            <p id="feedback-error-feedback" data-error-for="feedback" tabindex="-1" class="form-error" @unless ($errors->has('feedback')) hidden @endunless>{{ $errors->first('feedback') }}</p>
        </div>

        {{-- Optional group 1: aspect ratings and "recommend". --}}
        <details data-feedback-group="aspects" class="group rounded-sm border border-sand-200" @if ($blnIsAspectGroupOpen) open @endif>
            <summary class="flex cursor-pointer items-center gap-2 px-3.5 py-2.5 text-sm font-semibold text-sand-800 hover:text-primary-700">
                Rate specific aspects and recommend <span class="font-normal text-sand-500">(optional)</span>
                <i class="ti ti-chevron-down ml-auto transition-transform group-open:rotate-180" aria-hidden="true"></i>
            </summary>
            <div class="flex flex-col gap-5 border-t border-sand-200 p-3.5">
                <fieldset aria-describedby="feedback-error-aspects">
                    <legend class="form-label">Rate each aspect <span class="font-normal text-sand-500">(1 = Poor, 5 = Excellent)</span></legend>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach (config('tourist_feedback.rating_aspects') as $strKey => $strAspect)
                            <div>
                                <label for="feedback-aspect-{{ $strKey }}" class="mb-1 block text-xs text-sand-700">{{ $strAspect }}</label>
                                <select id="feedback-aspect-{{ $strKey }}" name="aspects[{{ $strKey }}]" class="form-input" @if ($errors->has("aspects.$strKey")) aria-invalid="true" @endif>
                                    <option value="">Not rated</option>
                                    @foreach (range(1, 5) as $intScore)
                                        <option value="{{ $intScore }}" @selected((int) old("aspects.$strKey") === $intScore)>{{ $intScore }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                    <p id="feedback-error-aspects" data-error-for="aspects" tabindex="-1" class="form-error" @unless ($blnHasAspectError) hidden @endunless>{{ $errors->first('aspects') ?: $errors->first('aspects.*') }}</p>
                </fieldset>

                <fieldset aria-describedby="feedback-error-would_recommend">
                    <legend class="form-label">Would you recommend this place?</legend>
                    <div class="flex gap-4 text-sm text-sand-800">
                        @foreach (['1' => 'Yes', '0' => 'No'] as $strValue => $strAnswer)
                            <label class="flex items-center gap-1.5">
                                <input type="radio" name="would_recommend" value="{{ $strValue }}" @checked(old('would_recommend') === (string) $strValue) @if ($errors->has('would_recommend')) aria-invalid="true" @endif>
                                {{ $strAnswer }}
                            </label>
                        @endforeach
                    </div>
                    <p id="feedback-error-would_recommend" data-error-for="would_recommend" tabindex="-1" class="form-error" @unless ($errors->has('would_recommend')) hidden @endunless>{{ $errors->first('would_recommend') }}</p>
                </fieldset>
            </div>
        </details>

        {{-- Optional group 2: name and visit date. --}}
        <details data-feedback-group="visit" class="group -mt-2 rounded-sm border border-sand-200" @if ($blnIsVisitGroupOpen) open @endif>
            <summary class="flex cursor-pointer items-center gap-2 px-3.5 py-2.5 text-sm font-semibold text-sand-800 hover:text-primary-700">
                Add your name and visit date <span class="font-normal text-sand-500">(optional)</span>
                <i class="ti ti-chevron-down ml-auto transition-transform group-open:rotate-180" aria-hidden="true"></i>
            </summary>
            <div class="grid grid-cols-1 gap-5 border-t border-sand-200 p-3.5 sm:grid-cols-2">
                <div>
                    <label for="feedback-name" class="form-label">Your name</label>
                    <input id="feedback-name" type="text" name="tourist_name" value="{{ old('tourist_name') }}" maxlength="{{ (int) config('tourist_feedback.tourist_name_max_length') }}" autocomplete="given-name" aria-describedby="feedback-error-tourist_name" class="form-input" @if ($errors->has('tourist_name')) aria-invalid="true" @endif>
                    <p id="feedback-error-tourist_name" data-error-for="tourist_name" tabindex="-1" class="form-error" @unless ($errors->has('tourist_name')) hidden @endunless>{{ $errors->first('tourist_name') }}</p>
                </div>

                <div>
                    <label for="feedback-visit-date" class="form-label">Visit date</label>
                    <input id="feedback-visit-date" type="date" name="visit_date" value="{{ old('visit_date') }}" max="{{ $strMaxVisitDate }}" aria-describedby="feedback-error-visit_date" class="form-input" @if ($errors->has('visit_date')) aria-invalid="true" @endif>
                    <p id="feedback-error-visit_date" data-error-for="visit_date" tabindex="-1" class="form-error" @unless ($errors->has('visit_date')) hidden @endunless>{{ $errors->first('visit_date') }}</p>
                </div>
            </div>
        </details>

        <div>
            <label class="flex items-start gap-2.5 text-sm text-sand-700">
                <input type="checkbox" name="consent" value="1" @checked(old('consent')) required aria-describedby="feedback-error-consent" class="mt-0.5 h-4 w-4 shrink-0 rounded-sm border-sand-300 text-primary-700" @if ($errors->has('consent')) aria-invalid="true" @endif>
                <span>
                    I agree that iTOUR may store this feedback and use it for tourism analysis by the Provincial Tourism Office and the
                    municipal tourism offices of Davao Oriental. Feedback that is not in English may be sent to an
                    <strong class="font-semibold">external translation service</strong> to be translated into English.
                    See the <a href="{{ route('privacy') }}" class="font-semibold text-primary-700 hover:text-primary-900">privacy notice</a>
                    and the <a href="{{ route('terms') }}" class="font-semibold text-primary-700 hover:text-primary-900">terms and conditions</a>.
                </span>
            </label>
            <p id="feedback-error-consent" data-error-for="consent" tabindex="-1" class="form-error" @unless ($errors->has('consent')) hidden @endunless>{{ $errors->first('consent') }}</p>
        </div>

        {{-- Cloudflare Turnstile — the same widget, keys, and server-side
             rule (App\Rules\Turnstile) as the login page. On the standalone
             page its script tag renders it (class cf-turnstile); inline, the
             script is loaded and the widget rendered when the form opens. --}}
        <div>
            <p class="form-label">Security check</p>
            <div class="flex min-h-[71px] justify-center rounded-sm border border-sand-300 bg-sand-50 py-3">
                <div @class(['cf-turnstile' => ! $blnIsInline]) data-turnstile data-sitekey="{{ config('services.turnstile.site_key') }}"></div>
            </div>
            <p id="feedback-error-cf-turnstile-response" data-error-for="cf-turnstile-response" tabindex="-1" class="form-error" @unless ($errors->has('cf-turnstile-response')) hidden @endunless>{{ $errors->first('cf-turnstile-response') }}</p>
        </div>

        {{-- Connection, time-limit, and rate-limit problems of a script submission. --}}
        <p data-feedback-alert role="alert" hidden class="rounded-md bg-danger-bg px-4 py-3 text-sm font-medium text-danger"></p>

        <button type="submit" data-feedback-submit class="btn-primary justify-center disabled:cursor-not-allowed disabled:opacity-60">
            <i class="ti ti-send" aria-hidden="true"></i>
            <span data-feedback-submit-label>Submit Feedback</span>
        </button>
    </form>
</div>
