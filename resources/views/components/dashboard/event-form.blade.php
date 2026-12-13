{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Festival and event create/edit form for the PTO and LGU dashboards, with a guidance panel
    (live preview card, "After you save" steps, "Make it engaging" checklist). The save buttons appear
    once, at the end of the form.
    The PTO picks the municipality; an LGU event always belongs to the LGU's own municipality (shown
    locked, never submitted). All text is plain text. The server validates everything
    (SaveTourismEventRequest) and decides what each save button may do (TourismEventService).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@use('App\Models\TourismEvent')
@props([
    'event',
    'isNew',
    'routePrefix',
    'formActions',
    'isPtoWorkflow',
    'municipalities' => null,
    'lockedMunicipality' => null,
    'maxImageKb',
])

@php
    $strFormId = 'event-form';
    $strCancelHref = $isNew ? route($routePrefix.'.index') : route($routePrefix.'.show', $event);

    // Summary comment: the map section starts open when it holds a value (or an error), closed otherwise.
    $blnShowMap = $event->hasCoordinates()
        || filled(old('lat'))
        || filled(old('lng'))
        || $errors->hasAny(['lat', 'lng']);

    // Summary comment: the save buttons, from TourismEventService::formActionsFor(); publish and
    // submit are held once with the "already ended" warning.
    $arrActions = array_map(fn (array $arrAction) => [
        'name' => 'after_save',
        'value' => $arrAction['step'],
        'label' => $arrAction['label'],
        'primary' => $arrAction['primary'],
        'requiresUpcoming' => $arrAction['step'] !== \App\Services\TourismEventService::NEXT_STEP_DRAFT,
    ], $formActions);

    // Summary comment: "After you save" — the PTO's own events skip the review step.
    $arrSteps = $isPtoWorkflow
        ? [TourismEvent::STATUS_DRAFT => 'Draft', TourismEvent::STATUS_PUBLISHED => 'Published', 'explore' => 'Appears on Explore']
        : [TourismEvent::STATUS_DRAFT => 'Draft', TourismEvent::STATUS_FOR_PTO_REVIEW => 'For PTO review', TourismEvent::STATUS_PUBLISHED => 'Published', 'explore' => 'Appears on Explore'];
    $strCurrentStep = match (true) {
        $isNew => null,
        $event->evt_status === TourismEvent::STATUS_FOR_CORRECTION => TourismEvent::STATUS_DRAFT,
        $event->evt_status === TourismEvent::STATUS_FOR_PTO_REVIEW && $isPtoWorkflow => TourismEvent::STATUS_DRAFT,
        default => $event->evt_status,
    };
    $blnIsReturned = ! $isNew && $event->evt_status === TourismEvent::STATUS_FOR_CORRECTION;

    $arrChecklist = [
        'basics' => ['label' => 'Title and dates', 'done' => filled($event->evt_title) && $event->evt_start_date !== null && $event->evt_end_date !== null],
        'municipality' => ['label' => 'Municipality', 'done' => $lockedMunicipality !== null || $event->mun_id !== null],
        'photo' => ['label' => 'A photo or poster', 'done' => $event->hasImageFile()],
        'contact' => ['label' => 'Contact information', 'done' => filled($event->evt_contact_info)],
        'map' => ['label' => 'Map location', 'done' => $event->hasCoordinates()],
    ];
@endphp

<div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    {{-- Enter in a text field "clicks" the first submit button of the form; this keeps it a plain save. --}}
    <button type="submit" form="{{ $strFormId }}" name="after_save" value="draft" class="sr-only" tabindex="-1" aria-hidden="true">Save</button>

    {{-- Guidance panel. Beside the form (sticky) from 1280px; above the form as a collapsible
         "Preview" section on tablets and phones. Rendered open, so it stays visible without JavaScript. --}}
    <details open data-preview-panel class="group rounded-md border border-sand-200 bg-sand-0 xl:sticky xl:top-0 xl:order-2 xl:max-h-[calc(100dvh-7rem)] xl:overflow-y-auto xl:border-0 xl:bg-transparent">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 font-display text-base font-bold text-sand-900 xl:hidden [&::-webkit-details-marker]:hidden">
            <span class="flex items-center gap-2"><i class="ti ti-eye text-primary-700" aria-hidden="true"></i> Preview</span>
            <i class="ti ti-chevron-down text-sand-500 transition-transform group-open:rotate-180" aria-hidden="true"></i>
        </summary>

        <div class="flex flex-col gap-4 px-4 pb-4 xl:p-0">
            <section class="dashboard-panel flex flex-col gap-3" aria-labelledby="event-preview-title">
                <h2 id="event-preview-title" class="dashboard-panel-title">Live preview</h2>
                <p class="text-xs text-sand-500">How the card looks on Explore and the events page.</p>
                <x-event-card :event="$event" preview />
            </section>

            <section class="dashboard-panel flex flex-col gap-3" aria-labelledby="event-steps-title">
                <h2 id="event-steps-title" class="dashboard-panel-title">After you save</h2>
                <ol class="flex flex-col gap-2" data-workflow-steps>
                    @foreach ($arrSteps as $strStep => $strLabel)
                        @php
                            $blnIsCurrent = $strCurrentStep === $strStep;
                        @endphp
                        <li
                            @class([
                                'flex items-center gap-2.5 rounded-sm px-2.5 py-1.5 text-sm',
                                'bg-primary-100 font-semibold text-primary-900' => $blnIsCurrent,
                                'text-sand-700' => ! $blnIsCurrent,
                            ])
                            data-workflow-step="{{ $strStep }}"
                            @if ($blnIsCurrent) aria-current="step" @endif
                        >
                            <span @class([
                                'flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                'bg-primary-700 text-sand-0' => $blnIsCurrent,
                                'bg-sand-100 text-sand-600' => ! $blnIsCurrent,
                            ])>{{ $loop->iteration }}</span>
                            <span class="flex-1">{{ $strLabel }}</span>
                            @if ($blnIsCurrent)
                                <span class="text-[11px] font-semibold tracking-wide text-primary-700 uppercase">Now</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @if ($blnIsReturned)
                    <p class="text-xs text-warning-strong">For correction: fix the items in the PTO remarks, then save and resubmit.</p>
                @elseif ($isPtoWorkflow)
                    <p class="text-xs text-sand-500">Published events appear on Explore and the events page until their end date.</p>
                @else
                    <p class="text-xs text-sand-500">The Provincial Tourism Office reviews the event. It is public only after the PTO publishes it.</p>
                @endif
            </section>

            <section class="dashboard-panel flex flex-col gap-3" aria-labelledby="event-engage-title">
                <h2 id="event-engage-title" class="dashboard-panel-title">Make it engaging</h2>
                <ul class="flex flex-col gap-1.5 text-sm">
                    @foreach ($arrChecklist as $strKey => $arrItem)
                        <li class="flex items-center gap-2" data-engage-item="{{ $strKey }}" data-done="{{ $arrItem['done'] ? 'true' : 'false' }}">
                            <i data-engage-icon @class([
                                'ti text-base',
                                'ti-circle-check text-success' => $arrItem['done'],
                                'ti-circle text-sand-400' => ! $arrItem['done'],
                            ]) aria-hidden="true"></i>
                            <span class="text-sand-800">{{ $arrItem['label'] }}</span>
                            <span class="sr-only" data-engage-status>{{ $arrItem['done'] ? 'Done' : 'Not yet' }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="text-xs text-sand-500">Suggestions only. You can save at any time.</p>
            </section>
        </div>
    </details>

    <form
        id="{{ $strFormId }}"
        method="POST"
        action="{{ $isNew ? route($routePrefix.'.store') : route($routePrefix.'.update', $event) }}"
        enctype="multipart/form-data"
        data-event-form
        data-today="{{ today()->format('Y-m-d') }}"
        data-has-photo="{{ $event->hasImageFile() ? 'true' : 'false' }}"
        data-photo-min-px="{{ (int) config('tourism_directory.event_image_min_shortest_side_px') }}"
        data-photo-soft-px="{{ (int) config('tourism_directory.event_image_soft_shortest_side_px') }}"
        class="flex min-w-0 flex-col gap-6 xl:order-1"
    >
        @csrf
        @unless ($isNew)
            @method('PUT')
        @endunless

        @if ($blnIsReturned && filled($event->evt_review_remarks))
            <div role="note" class="rounded-md border border-warning/40 bg-warning-bg px-4 py-3 text-sm text-warning-strong">
                <p class="font-semibold">Returned for correction by the PTO</p>
                <p class="mt-1 break-words whitespace-pre-line">{{ $event->evt_review_remarks }}</p>
            </div>
        @endif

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
                <textarea id="event-description" name="evt_description" rows="5" required maxlength="5000" placeholder="A week-long celebration of Mati's Mandaya culture with street dancing, drum and lyre competitions, and a trade fair." class="form-input">{{ old('evt_description', $event->evt_description) }}</textarea>
                <p class="form-hint">One or two sentences is enough. Plain text; line breaks are kept. <span data-char-count-for="event-description">0</span>/5000</p>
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
                    <label for="event-venue" class="form-label">Venue (optional)</label>
                    <input id="event-venue" name="evt_venue" type="text" maxlength="200" value="{{ old('evt_venue', $event->evt_venue) }}" placeholder="e.g. Municipal Plaza" class="form-input">
                    <p class="form-hint">Leave it empty for a town-wide event; the municipality is shown instead.</p>
                </div>
            </div>

            {{-- Map location: collapsed behind "Add map location" unless it already holds a value. --}}
            <div class="flex flex-col gap-3">
                <div>
                    <button type="button" data-map-section-toggle aria-expanded="{{ $blnShowMap ? 'true' : 'false' }}" aria-controls="event-map-section" class="btn-small" @if ($blnShowMap) hidden @endif>
                        <i class="ti ti-map-pin-plus" aria-hidden="true"></i>
                        Add map location
                    </button>
                    <p class="form-hint">Optional. With a map location, the public event page shows the place on the iTOUR map.</p>
                </div>
                <div id="event-map-section" data-map-section class="grid gap-4 sm:grid-cols-2" @unless ($blnShowMap) hidden @endunless>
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
            </div>
        </section>

        <section class="dashboard-panel flex flex-col gap-4">
            <h2 class="dashboard-panel-title">Photo</h2>
            @php
                $intFocusX = (int) old('evt_image_focus_x', $event->evt_image_focus_x ?? 50);
                $intFocusY = (int) old('evt_image_focus_y', $event->evt_image_focus_y ?? 50);
            @endphp
            {{-- Focus point: shown once a photo is saved or chosen. resources/js/form_preview_panel.js
                 moves the marker (click, tap, or arrow keys) and fills the hidden fields. --}}
            <div data-focus-picker class="flex flex-col gap-2" @unless ($event->hasImageFile()) hidden @endunless>
                <p id="event-focus-label" class="form-label">Choose what stays visible</p>
                <p id="event-focus-hint" class="form-hint">Cards crop the photo. Click or tap the part that must stay visible, or use the arrow keys. The event page always shows the whole photo.</p>
                <div
                    data-focus-area
                    tabindex="0"
                    role="group"
                    aria-labelledby="event-focus-label"
                    aria-describedby="event-focus-hint event-focus-status"
                    class="relative inline-block max-w-full cursor-crosshair self-start overflow-hidden rounded-sm border border-sand-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    <img data-focus-image @if ($event->hasImageFile()) src="{{ $event->imageUrl() }}" @endif alt="Current photo of {{ $event->evt_title }}" class="block max-h-64 w-auto max-w-full select-none" draggable="false">
                    <span data-focus-marker class="pointer-events-none absolute h-6 w-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-primary-600/40 shadow-md ring-2 ring-primary-600" style="left: {{ $intFocusX }}%; top: {{ $intFocusY }}%" aria-hidden="true"></span>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" data-focus-reset class="btn-small">
                        <i class="ti ti-focus-centered" aria-hidden="true"></i>
                        Reset to center
                    </button>
                    <span id="event-focus-status" data-focus-status class="text-xs text-sand-600" aria-live="polite">Focus: {{ $intFocusX }}% across, {{ $intFocusY }}% down</span>
                </div>
                <input type="hidden" name="evt_image_focus_x" value="{{ $intFocusX }}" data-focus-x>
                <input type="hidden" name="evt_image_focus_y" value="{{ $intFocusY }}" data-focus-y>
            </div>
            @php
                // Summary comment: which photo controls show before any script runs (resources/js/form_preview_panel.js keeps them in step).
                $blnMarkedForRemoval = (bool) old('remove_image');
                $blnShowsSavedPhoto = $event->hasImageFile() && ! $blnMarkedForRemoval;
                $blnHasMissingFile = $event->evt_image && ! $event->hasImageFile() && ! $blnMarkedForRemoval;
                $strPhotoStatus = match (true) {
                    $blnShowsSavedPhoto => 'Current photo',
                    $blnHasMissingFile => 'Saved photo file is missing',
                    default => 'No photo chosen',
                };
            @endphp
            <div data-photo-controls>
                <p id="event-photo-label" class="form-label">Photo</p>
                <div class="flex flex-wrap items-center gap-2 rounded-sm border border-sand-200 bg-sand-50 px-3 py-2.5">
                    <i class="ti ti-photo text-sand-500" aria-hidden="true"></i>
                    <span data-photo-filename class="min-w-0 flex-1 truncate text-sm text-sand-800" aria-live="polite">{{ $strPhotoStatus }}</span>
                    <button type="button" data-photo-choose class="btn-small bg-sand-0" @if ($blnShowsSavedPhoto) hidden @endif>
                        <i class="ti ti-upload" aria-hidden="true"></i>
                        Choose photo
                    </button>
                    <button type="button" data-photo-change class="btn-small bg-sand-0" @unless ($blnShowsSavedPhoto) hidden @endunless>
                        <i class="ti ti-replace" aria-hidden="true"></i>
                        Change photo
                    </button>
                    <button type="button" data-photo-remove class="btn-small bg-sand-0 text-danger hover:border-danger" @unless ($blnShowsSavedPhoto || $blnHasMissingFile) hidden @endunless>
                        <i class="ti ti-trash" aria-hidden="true"></i>
                        Remove photo
                    </button>
                </div>
                {{-- The real file field, opened by Choose / Change photo. --}}
                <input id="event-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" tabindex="-1" aria-labelledby="event-photo-label" class="sr-only">
                <p class="form-hint">JPG, PNG or WebP, up to {{ intdiv($maxImageKb, 1024) }} MB. Any photo works; larger photos look sharper.</p>
                @if ($event->evt_image && ! $event->hasImageFile())
                    <p class="mt-2 flex items-start gap-1.5 rounded-sm border border-warning/40 bg-warning-bg px-3 py-2 text-xs font-medium text-warning-strong" role="status">
                    <i class="ti ti-photo-off mt-0.5" aria-hidden="true"></i>
                    <span>The saved photo file can no longer be found in storage, so public pages show the placeholder. Choose the photo again, or remove it to clear it.</span>
                </p>
                @endif
                @if ($event->evt_image)
                    {{-- Set by Remove photo; the photo is removed only when the form is saved, and a newly chosen photo replaces it instead. --}}
                    <input type="checkbox" name="remove_image" value="1" data-remove-photo @checked($blnMarkedForRemoval) hidden>
                    <div data-photo-removed-note role="status" class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-sm border border-warning/40 bg-warning-bg px-3 py-2 text-xs text-warning-strong" @unless ($blnMarkedForRemoval) hidden @endunless>
                        <span class="flex items-start gap-1.5">
                            <i class="ti ti-photo-off mt-0.5" aria-hidden="true"></i>
                            <span>The photo will be removed when you save. The event then shows the standard placeholder until a new photo is added.</span>
                        </span>
                        <button type="button" data-photo-undo-remove class="btn-small bg-sand-0">
                            <i class="ti ti-arrow-back-up" aria-hidden="true"></i>
                            Undo
                        </button>
                    </div>
                @endif
                {{-- Filled by resources/js/form_preview_panel.js from the chosen file's real size. --}}
                <p data-photo-size-error role="alert" class="form-error" hidden></p>
                <p data-photo-size-note role="status" class="mt-2 flex items-start gap-1.5 rounded-sm border border-sand-200 bg-sand-50 px-3 py-2 text-xs text-sand-700" hidden>
                    <i class="ti ti-info-circle mt-0.5 text-sand-500" aria-hidden="true"></i>
                    <span data-photo-size-note-text></span>
                </p>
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

        <x-dashboard.form-save-actions :actions="$arrActions" :form-id="$strFormId" :cancel-href="$strCancelHref" ended-warning />
    </form>
</div>
