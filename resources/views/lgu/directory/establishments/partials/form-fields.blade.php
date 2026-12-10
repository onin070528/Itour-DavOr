{{--
    Establishment detail fields shared by the Add and Edit pages (R14).
    Expects: $categories (establishment categories only), $listing (null on Add),
    $blnIsContentLocked (public destination content locked while a new request is with the PTO),
    optional $blnIsPublished (edits to public content are held for PTO review) and
    $strReviewRemarks (the PTO's remarks on returned held changes).
    The municipality is shown, never submitted — the server always uses the LGU's own.
--}}
@php
    $blnIsPublished ??= false;
    $strReviewRemarks ??= null;
    $strLockedNote = 'Locked while this establishment\'s destination listing request is with the PTO.';
    $fnLockedAttribute = fn (string $strField) => $blnIsContentLocked && in_array($strField, \App\Models\Listing::PUBLIC_CONTENT_FIELDS, true);
@endphp

@if ($blnIsContentLocked)
    <p class="flex items-start gap-2 rounded-sm border border-sand-200 bg-sand-50 px-3 py-2.5 text-xs text-sand-600">
        <i class="ti ti-lock mt-0.5" aria-hidden="true"></i>
        <span>Name, category, type, location, and description are part of the destination listing the PTO is reviewing, so they can't be changed until it decides. Contact and operating details can still be updated.</span>
    </p>
@elseif ($blnIsPublished)
    <div class="flex flex-col gap-2 rounded-sm border border-primary-300 bg-primary-100 px-3 py-2.5 text-xs text-primary-900">
        <p class="flex items-start gap-2">
            <i class="ti ti-world mt-0.5" aria-hidden="true"></i>
            <span>This establishment is a published tourist destination. Changes to its name, category, type, location, or description are sent to the PTO for review, and the published version stays on the public site until they are approved. Contact and operating details save straight away.</span>
        </p>
        @if ($strReviewRemarks)
            <p class="rounded-sm border border-warning/30 bg-warning-bg px-2.5 py-2 text-warning"><span class="font-semibold">PTO remarks:</span> {{ $strReviewRemarks }}</p>
        @endif
    </div>
@endif

{{-- Summary: basic information --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Basic information</h2>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="establishment-name" class="form-label">Establishment name <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-name" name="name" type="text" maxlength="255" required value="{{ old('name', $listing?->lst_name) }}" @disabled($fnLockedAttribute('name')) @if ($fnLockedAttribute('name')) title="{{ $strLockedNote }}" @endif class="form-input">
            @error('name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-category" class="form-label">Category <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="establishment-category" name="cat_id" required @disabled($fnLockedAttribute('cat_id')) class="form-input">
                <option value="">Select a category</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->cat_id }}" data-category-name="{{ $category->cat_name }}" @selected((string) old('cat_id', $listing?->cat_id) === (string) $category->cat_id)>{{ $category->cat_name }}</option>
                @endforeach
            </select>
            @error('cat_id') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-type" class="form-label">Establishment type <span class="text-danger" aria-hidden="true">*</span></label>
            <x-dashboard.establishment-type-select id="establishment-type" :categories="$categories" :selected="old('type', $listing?->lst_type)" :disabled="$fnLockedAttribute('type')" :data-locked="$fnLockedAttribute('type') ? 'true' : null" />
            <p class="form-hint">Choose the category first.</p>
            @error('type') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div data-show-when="others" class="hidden sm:col-span-2">
            <label for="establishment-category-note" class="form-label">Describe the establishment <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-category-note" name="category_note" type="text" maxlength="255" value="{{ old('category_note', $listing?->lst_category_note) }}" @disabled($fnLockedAttribute('category_note')) class="form-input">
            @error('category_note') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-owner" class="form-label">Owner / Manager <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-owner" name="owner_name" type="text" maxlength="255" value="{{ old('owner_name', $listing?->lst_owner_name) }}" class="form-input">
            @error('owner_name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div data-show-when="guide" class="hidden sm:col-span-2">
            <label for="establishment-license" class="form-label">License number <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-license" name="license_number" type="text" maxlength="255" value="{{ old('license_number', $listing?->lst_license_number) }}" class="form-input">
            @error('license_number') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="sm:col-span-2">
            <label for="establishment-description" class="form-label">Description <span class="font-normal text-sand-500">(optional)</span></label>
            <textarea id="establishment-description" name="description" rows="4" @disabled($fnLockedAttribute('description')) class="form-input">{{ old('description', $listing?->lst_description) }}</textarea>
            @error('description') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>
</section>

{{-- Summary: written visitor guide (optional; not for tour guides) --}}
<section class="dashboard-panel" data-hide-when="guide">
    <h2 class="dashboard-panel-title">Visitor guide <span class="text-sm font-normal text-sand-500">(optional)</span></h2>

    <div class="mt-4 grid grid-cols-1 gap-4">
        <div>
            <label for="establishment-how-to-get-there" class="form-label">How to get there</label>
            <textarea id="establishment-how-to-get-there" name="how_to_get_there" rows="3" maxlength="2000" @disabled($fnLockedAttribute('how_to_get_there')) class="form-input">{{ old('how_to_get_there', $listing?->lst_how_to_get_there) }}</textarea>
            @error('how_to_get_there') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-what-to-bring" class="form-label">What to bring</label>
            <textarea id="establishment-what-to-bring" name="what_to_bring" rows="2" maxlength="2000" @disabled($fnLockedAttribute('what_to_bring')) class="form-input">{{ old('what_to_bring', $listing?->lst_what_to_bring) }}</textarea>
            @error('what_to_bring') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-safety-rules" class="form-label">Rules and safety</label>
            <textarea id="establishment-safety-rules" name="safety_rules" rows="2" maxlength="2000" @disabled($fnLockedAttribute('safety_rules')) class="form-input">{{ old('safety_rules', $listing?->lst_safety_rules) }}</textarea>
            @error('safety_rules') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-best-time" class="form-label">Best time to visit</label>
            <input id="establishment-best-time" name="best_time" type="text" maxlength="255" value="{{ old('best_time', $listing?->lst_best_time) }}" @disabled($fnLockedAttribute('best_time')) class="form-input">
            @error('best_time') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>
</section>

{{-- Summary: location --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Location</h2>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <span class="form-label">Municipality / City</span>
            <p class="form-input bg-sand-50 text-sand-600" aria-readonly="true">{{ $municipality }}</p>
            <p class="form-hint">Assigned from your LGU account.</p>
        </div>

        <div>
            <label for="establishment-barangay" class="form-label">Barangay / Address <span data-hide-when="guide" class="text-danger" aria-hidden="true">*</span></label>
            @php
                $strSelectedBarangay = old('barangay', $listing?->lst_barangay);
            @endphp
            {{-- All barangays of the LGU's own municipality; an older saved value outside the list stays selectable. --}}
            <select id="establishment-barangay" name="barangay" @disabled($fnLockedAttribute('barangay')) class="form-input">
                <option value="">Select barangay</option>
                @foreach ($barangays as $strBarangay)
                    <option value="{{ $strBarangay }}" @selected($strSelectedBarangay === $strBarangay)>{{ $strBarangay }}</option>
                @endforeach
                @if ($strSelectedBarangay && ! in_array($strSelectedBarangay, $barangays, true))
                    <option value="{{ $strSelectedBarangay }}" selected>{{ $strSelectedBarangay }}</option>
                @endif
            </select>
            <p class="form-hint">All {{ count($barangays) }} barangays of {{ $municipality }}.</p>
            @error('barangay') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div data-hide-when="guide">
            <label for="establishment-lat" class="form-label">Latitude <span class="text-xs font-normal text-sand-500">(optional)</span></label>
            <input id="establishment-lat" name="lat" type="number" step="any" min="-90" max="90" value="{{ old('lat', $listing?->lst_lat) }}" @disabled($fnLockedAttribute('lat')) class="form-input">
            @error('lat') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div data-hide-when="guide">
            <label for="establishment-lng" class="form-label">Longitude <span class="text-xs font-normal text-sand-500">(optional)</span></label>
            <input id="establishment-lng" name="lng" type="number" step="any" min="-180" max="180" value="{{ old('lng', $listing?->lst_lng) }}" @disabled($fnLockedAttribute('lng')) class="form-input">
            @error('lng') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <x-dashboard.location-picker data-hide-when="guide" class="sm:col-span-2" latitude-input="establishment-lat" longitude-input="establishment-lng" :municipality="$municipality ?? null" :is-disabled="$fnLockedAttribute('lat')" />
    </div>
</section>

{{-- Summary: contact and operations --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Contact and operations</h2>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="establishment-contact-office" class="form-label">Contact person / office <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-contact-office" name="contact_office" type="text" maxlength="255" value="{{ old('contact_office', $listing?->lst_contact_office) }}" class="form-input">
            @error('contact_office') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-contact-phone" class="form-label">Contact number <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-contact-phone" name="contact_phone" type="tel" inputmode="numeric" autocomplete="tel" maxlength="16" data-contact-number placeholder="e.g. 0998 598 7121" value="{{ old('contact_phone', $listing?->lst_contact_phone) }}" class="form-input">
            <p class="form-hint">Numbers only, up to 11 digits.</p>
            @error('contact_phone') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-email" class="form-label">Email <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="establishment-email" name="email" type="email" maxlength="255" value="{{ old('email', $listing?->lst_email) }}" class="form-input">
            @error('email') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="establishment-website" class="form-label">Website or social page <span class="text-xs font-normal text-sand-500">(optional)</span></label>
            <input id="establishment-website" name="website" type="text" maxlength="255" value="{{ old('website', $listing?->lst_website) }}" class="form-input">
            @error('website') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="sm:col-span-2">
            @php
                // lst_hours is saved as "8:00 AM - 5:00 PM"; older free-text values leave the time inputs empty.
                $blnHoursParsed = preg_match('/^(\d{1,2}:\d{2} [AP]M) - (\d{1,2}:\d{2} [AP]M)$/', (string) $listing?->lst_hours, $arrHoursMatch);
                $strOpeningTime = old('opening_time', $blnHoursParsed ? date('H:i', strtotime($arrHoursMatch[1])) : '');
                $strClosingTime = old('closing_time', $blnHoursParsed ? date('H:i', strtotime($arrHoursMatch[2])) : '');
            @endphp
            <span class="form-label">Operating hours <span class="text-danger" aria-hidden="true">*</span></span>
            <div class="flex items-center gap-2">
                <input id="establishment-opening-time" name="opening_time" type="time" value="{{ $strOpeningTime }}" aria-label="Opening time" class="form-input !w-36 !py-1.5 !text-sm">
                <span class="text-sm text-sand-500">to</span>
                <input id="establishment-closing-time" name="closing_time" type="time" value="{{ $strClosingTime }}" aria-label="Closing time" class="form-input !w-36 !py-1.5 !text-sm">
            </div>
            @error('opening_time') <p class="form-error">{{ $message }}</p> @enderror
            @error('closing_time') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>
</section>
