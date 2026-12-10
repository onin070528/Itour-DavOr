{{--
    Tourist attraction (destination-only) fields shared by the Add and Edit pages (R9; Objective 3:
    destination type, visitor information, and entrance fee).
    Expects: $listing (null on Add), $blnIsContentLocked (public content locked while a request is
    with the PTO), $barangays (the LGU's own municipality) and $contactOffice (the locked managing
    office), both from Lgu\AttractionsController and enforced by SaveAttractionRequest; optional $blnIsLive (edits to public content are held for PTO review) and
    $strReviewRemarks. No municipality, account, QR, or reporting field: the municipality comes
    from the LGU's own account and an attraction has none of the others.
--}}
@php
    $blnIsLive ??= false;
    $strReviewRemarks ??= null;
    // Form field names are the column names without the lst_ prefix.
    $fnIsLocked = fn (string $strField) => $blnIsContentLocked && in_array('lst_'.$strField, \App\Models\Listing::PUBLIC_CONTENT_FIELDS, true);
    $strSelectedType = old('type', $listing?->lst_type);
@endphp

@if ($blnIsContentLocked)
    <p class="flex items-start gap-2 rounded-sm border border-sand-200 bg-sand-50 px-3 py-2.5 text-xs text-sand-600">
        <i class="ti ti-lock mt-0.5" aria-hidden="true"></i>
        <span>Name, type, location, description, visitor information, and entrance fee are part of the listing the PTO is reviewing, so they can't be changed until it decides. Contact details and visiting hours can still be updated.</span>
    </p>
@elseif ($blnIsLive)
    <div class="flex flex-col gap-2 rounded-sm border border-primary-300 bg-primary-100 px-3 py-2.5 text-xs text-primary-900">
        <p class="flex items-start gap-2">
            <i class="ti ti-world mt-0.5" aria-hidden="true"></i>
            <span>This attraction is published. Changes to its name, type, location, description, visitor information, or entrance fee are sent to the PTO for review, and the published version stays on the public site until they are approved. Contact details and visiting hours save straight away.</span>
        </p>
        @if ($strReviewRemarks)
            <p class="rounded-sm border border-warning/30 bg-warning-bg px-2.5 py-2 text-warning"><span class="font-semibold">PTO remarks:</span> {{ $strReviewRemarks }}</p>
        @endif
    </div>
@endif

{{-- Summary: about the attraction --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">About the attraction</h2>

    <div class="mt-4 grid grid-cols-1 gap-4">
        <div>
            <label for="attraction-name" class="form-label">Attraction name <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="attraction-name" name="name" type="text" maxlength="255" required placeholder="e.g. Aliwagwag Falls" value="{{ old('name', $listing?->lst_name) }}" @disabled($fnIsLocked('name')) class="form-input">
            @error('name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-type" class="form-label">Destination type</label>
            <select id="attraction-type" name="type" @disabled($fnIsLocked('type')) class="form-input">
                <option value="">Not set</option>
                @foreach (config('tourism_directory.destination_types') as $strType)
                    <option value="{{ $strType }}" @selected($strSelectedType === $strType)>{{ $strType }}</option>
                @endforeach
            </select>
            @error('type') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-description" class="form-label">Description</label>
            <textarea id="attraction-description" name="description" rows="5" maxlength="5000" placeholder="What visitors can see and do here." @disabled($fnIsLocked('description')) class="form-input">{{ old('description', $listing?->lst_description) }}</textarea>
            @error('description') <p class="form-error">{{ $message }}</p> @enderror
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
            <label for="attraction-barangay" class="form-label">Barangay <span class="text-danger" aria-hidden="true">*</span></label>
            @php
                $strSelectedBarangay = old('barangay', $listing?->lst_barangay);
            @endphp
            {{-- All barangays of the LGU's own municipality; an older saved value outside the list stays selectable. --}}
            <select id="attraction-barangay" name="barangay" required @disabled($fnIsLocked('barangay')) class="form-input">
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

        <div>
            <label for="attraction-lat" class="form-label">Latitude</label>
            <input id="attraction-lat" name="lat" type="number" step="any" min="-90" max="90" value="{{ old('lat', $listing?->lst_lat) }}" @disabled($fnIsLocked('lat')) class="form-input">
            @error('lat') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-lng" class="form-label">Longitude</label>
            <input id="attraction-lng" name="lng" type="number" step="any" min="-180" max="180" value="{{ old('lng', $listing?->lst_lng) }}" @disabled($fnIsLocked('lng')) class="form-input">
            @error('lng') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <x-dashboard.location-picker class="sm:col-span-2" latitude-input="attraction-lat" longitude-input="attraction-lng" :municipality="$municipality ?? null" :is-disabled="$fnIsLocked('lat')" />
    </div>
</section>

{{-- Summary: visitor information (reviewed by the PTO, like the description) --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Visitor information</h2>

    <div class="mt-4 grid grid-cols-1 gap-4">
        <div>
            <label for="attraction-visitor-information" class="form-label">What visitors should know</label>
            <textarea id="attraction-visitor-information" name="visitor_information" rows="4" maxlength="5000" placeholder="Permits, what to bring, safety reminders, best time to visit." @disabled($fnIsLocked('visitor_information')) class="form-input">{{ old('visitor_information', $listing?->lst_visitor_information) }}</textarea>
            @error('visitor_information') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-entrance-fee" class="form-label">Entrance fee</label>
            <input id="attraction-entrance-fee" name="entrance_fee" type="text" maxlength="255" placeholder="e.g. PHP 50 adults, PHP 20 children; free for residents" value="{{ old('entrance_fee', $listing?->lst_entrance_fee) }}" @disabled($fnIsLocked('entrance_fee')) class="form-input">
            @error('entrance_fee') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>
</section>

{{-- Summary: written visitor guide (reviewed by the PTO, like the description) --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Visitor guide</h2>

    <div class="mt-4 grid grid-cols-1 gap-4">
        <div>
            <label for="attraction-how-to-get-there" class="form-label">How to get there</label>
            <textarea id="attraction-how-to-get-there" name="how_to_get_there" rows="3" maxlength="2000" placeholder="Routes, transport, travel time from the town center." @disabled($fnIsLocked('how_to_get_there')) class="form-input">{{ old('how_to_get_there', $listing?->lst_how_to_get_there) }}</textarea>
            @error('how_to_get_there') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-what-to-bring" class="form-label">What to bring</label>
            <textarea id="attraction-what-to-bring" name="what_to_bring" rows="2" maxlength="2000" placeholder="Water, sunscreen, extra clothes." @disabled($fnIsLocked('what_to_bring')) class="form-input">{{ old('what_to_bring', $listing?->lst_what_to_bring) }}</textarea>
            @error('what_to_bring') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-safety-rules" class="form-label">Rules and safety</label>
            <textarea id="attraction-safety-rules" name="safety_rules" rows="2" maxlength="2000" placeholder="Rules, restricted areas, safety reminders." @disabled($fnIsLocked('safety_rules')) class="form-input">{{ old('safety_rules', $listing?->lst_safety_rules) }}</textarea>
            @error('safety_rules') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-best-time" class="form-label">Best time to visit</label>
            <input id="attraction-best-time" name="best_time" type="text" maxlength="255" placeholder="e.g. March to May, early morning" value="{{ old('best_time', $listing?->lst_best_time) }}" @disabled($fnIsLocked('best_time')) class="form-input">
            @error('best_time') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>
</section>

{{-- Summary: contact details and visiting hours (not reviewed by the PTO) --}}
<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Contact details and visiting hours</h2>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="attraction-contact-office" class="form-label">Managing office</label>
            {{-- Locked: always the LGU's own tourism office, set by the server (no name, so nothing is submitted). --}}
            <input id="attraction-contact-office" type="text" value="{{ $contactOffice }}" readonly aria-readonly="true" tabindex="-1" class="form-input cursor-not-allowed bg-sand-50 text-sand-600">
            <p class="form-hint">Your LGU's tourism office manages this attraction and answers visitor inquiries.</p>
        </div>

        <div>
            <label for="attraction-contact-phone" class="form-label">Contact number</label>
            <input id="attraction-contact-phone" name="contact_phone" type="text" maxlength="255" value="{{ old('contact_phone', $listing?->lst_contact_phone) }}" class="form-input">
            @error('contact_phone') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            @php
                // lst_hours is saved as "8:00 AM - 5:00 PM"; older free-text values leave the time inputs empty.
                $blnHoursParsed = preg_match('/^(\d{1,2}:\d{2} [AP]M) - (\d{1,2}:\d{2} [AP]M)$/', (string) $listing?->lst_hours, $arrHoursMatch);
                $strOpeningTime = old('opening_time', $blnHoursParsed ? date('H:i', strtotime($arrHoursMatch[1])) : '');
                $strClosingTime = old('closing_time', $blnHoursParsed ? date('H:i', strtotime($arrHoursMatch[2])) : '');
            @endphp
            <span class="form-label">Visiting hours</span>
            <div class="flex items-center gap-2">
                <input id="attraction-opening-time" name="opening_time" type="time" value="{{ $strOpeningTime }}" aria-label="Opening time" class="form-input !w-36 !py-1.5 !text-sm">
                <span class="text-sm text-sand-500">to</span>
                <input id="attraction-closing-time" name="closing_time" type="time" value="{{ $strClosingTime }}" aria-label="Closing time" class="form-input !w-36 !py-1.5 !text-sm">
            </div>
            @if ($listing?->lst_hours && ! $blnHoursParsed)
                <p class="mt-1 text-xs text-sand-500">Current hours: {{ $listing->lst_hours }}. Pick times to replace them.</p>
            @endif
            @error('opening_time') <p class="form-error">{{ $message }}</p> @enderror
            @error('closing_time') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attraction-website" class="form-label">Website or social page</label>
            <input id="attraction-website" name="website" type="text" maxlength="255" value="{{ old('website', $listing?->lst_website) }}" class="form-input">
            @error('website') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>
</section>
