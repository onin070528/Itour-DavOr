{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Festival and event create/edit form for the PTO and LGU dashboards. The PTO picks the
    municipality; an LGU event always belongs to the LGU's own municipality (shown locked, never
    submitted). All text is plain text. The server validates everything (SaveTourismEventRequest).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['event', 'isNew', 'routePrefix', 'municipalities' => null, 'lockedMunicipality' => null, 'maxImageKb'])

<form
    method="POST"
    action="{{ $isNew ? route($routePrefix.'.store') : route($routePrefix.'.update', $event) }}"
    enctype="multipart/form-data"
    class="mt-6 flex max-w-3xl flex-col gap-6"
>
    @csrf
    @unless ($isNew)
        @method('PUT')
    @endunless

    @if ($errors->any())
        <div role="alert" class="rounded-md border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">
            <p class="font-semibold">Please fix the following:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $strError)
                    <li>{{ $strError }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="dashboard-panel flex flex-col gap-4">
        <h2 class="dashboard-panel-title">Event details</h2>
        <div>
            <label for="event-title" class="form-label">Title <span class="text-danger" aria-hidden="true">*</span></label>
            <input id="event-title" name="evt_title" type="text" required maxlength="150" value="{{ old('evt_title', $event->evt_title) }}" class="form-input">
            <p class="form-hint"><span data-char-count-for="event-title">0</span>/150</p>
        </div>
        <div>
            <label for="event-description" class="form-label">Description <span class="text-danger" aria-hidden="true">*</span></label>
            <textarea id="event-description" name="evt_description" rows="6" required maxlength="5000" class="form-input">{{ old('evt_description', $event->evt_description) }}</textarea>
            <p class="form-hint">Plain text. Line breaks are kept. <span data-char-count-for="event-description">0</span>/5000</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="event-start-date" class="form-label">Start date <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="event-start-date" name="evt_start_date" type="date" required value="{{ old('evt_start_date', $event->evt_start_date?->format('Y-m-d')) }}" class="form-input">
            </div>
            <div>
                <label for="event-end-date" class="form-label">End date <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="event-end-date" name="evt_end_date" type="date" required value="{{ old('evt_end_date', $event->evt_end_date?->format('Y-m-d')) }}" class="form-input">
                <p class="form-hint">The same day as the start for a one-day event.</p>
            </div>
        </div>
        <div>
            <label for="event-contact" class="form-label">Contact information</label>
            <input id="event-contact" name="evt_contact_info" type="text" maxlength="255" value="{{ old('evt_contact_info', $event->evt_contact_info) }}" placeholder="e.g. Municipal Tourism Office, 0917 000 0000" class="form-input">
            <p class="form-hint">Optional. Shown on the public event page.</p>
        </div>
    </section>

    <section class="dashboard-panel flex flex-col gap-4">
        <h2 class="dashboard-panel-title">Location</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                @if ($municipalities !== null)
                    <label for="event-municipality" class="form-label">Municipality <span class="text-danger" aria-hidden="true">*</span></label>
                    <select id="event-municipality" name="mun_id" required class="form-input">
                        <option value="">Choose a municipality</option>
                        @foreach ($municipalities as $objMunicipality)
                            <option value="{{ $objMunicipality->mun_id }}" @selected((int) old('mun_id', $event->mun_id) === $objMunicipality->mun_id)>{{ $objMunicipality->mun_name }}</option>
                        @endforeach
                    </select>
                @else
                    <label for="event-municipality" class="form-label">Municipality</label>
                    <input id="event-municipality" type="text" value="{{ $lockedMunicipality }}" disabled class="form-input">
                    <p class="form-hint">Events are added for your own municipality.</p>
                @endif
            </div>
            <div>
                <label for="event-venue" class="form-label">Venue <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="event-venue" name="evt_venue" type="text" required maxlength="200" value="{{ old('evt_venue', $event->evt_venue) }}" placeholder="e.g. Municipal Plaza" class="form-input">
            </div>
            <div>
                <label for="event-lat" class="form-label">Latitude</label>
                <input id="event-lat" name="lat" type="number" step="any" min="-90" max="90" value="{{ old('lat', $event->evt_lat) }}" class="form-input">
            </div>
            <div>
                <label for="event-lng" class="form-label">Longitude</label>
                <input id="event-lng" name="lng" type="number" step="any" min="-180" max="180" value="{{ old('lng', $event->evt_lng) }}" class="form-input">
            </div>
            <x-dashboard.location-picker class="sm:col-span-2" latitude-input="event-lat" longitude-input="event-lng" />
        </div>
        <p class="form-hint">Optional. With a map location, the public event page shows the place on the iTOUR map.</p>
    </section>

    <section class="dashboard-panel flex flex-col gap-4">
        <h2 class="dashboard-panel-title">Photo</h2>
        @if ($event->evt_image)
            <img src="{{ $event->imageUrl() }}" alt="Current photo of {{ $event->evt_title }}" width="320" height="213" class="h-40 w-60 rounded-sm border border-sand-200 object-cover">
        @endif
        <div>
            <label for="event-image" class="form-label">{{ $event->evt_image ? 'Replace photo' : 'Photo' }}</label>
            <input id="event-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm text-sand-700 file:mr-3 file:rounded-sm file:border-0 file:bg-primary-100 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-primary-700">
            <p class="form-hint">Optional. JPG, PNG, or WebP, up to {{ intdiv($maxImageKb, 1024) }} MB. Landscape or portrait (a festival poster is fine); the shortest side must be at least {{ config('tourism_directory.event_image_min_shortest_side_px') }} px. Resized to at most 1600 px wide.</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-dashboard.photo-credit-fields
                prefix="event-photo"
                :status="old('photo_status', $event->evt_photo_status ?? 'own')"
                :credit="old('credit', $event->evt_photo_credit)"
                :short="old('credit_short', $event->evt_photo_credit_short)"
                :url="old('source_url', $event->evt_photo_source_url)"
            />
        </div>
    </section>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn-primary">{{ $isNew ? 'Save as Draft' : 'Save Event' }}</button>
        <a href="{{ $isNew ? route($routePrefix.'.index') : route($routePrefix.'.show', $event) }}" class="btn-secondary">Cancel</a>
    </div>
</form>
