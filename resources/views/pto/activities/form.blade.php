{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO create/edit form for a landing page "Things to do" activity.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $arrChecked = old('tags', $selectedTags);
    $strInput = 'w-full rounded-sm border border-sand-300 px-3 py-2 text-sm';
    $strLabel = 'mb-1 block text-xs font-semibold text-sand-700';
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')">
    <a href="{{ route('pto.activities.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
        <i class="ti ti-arrow-left" aria-hidden="true"></i> All activities
    </a>

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add Activity' : 'Edit '.$activity->act_name"
            description="Activities link visitors to places through listing tags: a listing with any of the chosen tags appears under the activity in Explore."
        />
    </div>

    @if ($errors->any())
        <div role="alert" class="mt-6 max-w-3xl rounded-md border border-danger/30 bg-danger-bg px-4 py-3 text-sm text-danger">
            <p class="font-semibold">Please fix the following:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $strError)
                    <li>{{ $strError }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        method="POST"
        action="{{ $isNew ? route('pto.activities.store') : route('pto.activities.update', $activity) }}"
        enctype="multipart/form-data"
        class="mt-6 flex max-w-3xl flex-col gap-6"
    >
        @csrf
        @unless ($isNew)
            @method('PUT')
        @endunless

        <section class="flex flex-col gap-4 rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm">
            <h2 class="text-base font-bold text-sand-900">Text</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="activity-name" class="{{ $strLabel }}">Name <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="activity-name" name="act_name" type="text" required maxlength="60" value="{{ old('act_name', $activity->act_name) }}" @if ($isNew) data-slug-source="activity-slug" @endif class="{{ $strInput }}">
                    <p class="mt-1 text-[11px] text-sand-500"><span data-char-count-for="activity-name">0</span>/60</p>
                </div>
                <div>
                    <label for="activity-slug" class="{{ $strLabel }}">Slug</label>
                    <input id="activity-slug" name="act_slug" type="text" maxlength="255" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('act_slug', $activity->act_slug) }}" class="{{ $strInput }}">
                    <p class="mt-1 text-[11px] text-sand-500">Used in the Explore link (/explore?activity=…). Made from the name when left blank.</p>
                </div>
            </div>
            <div>
                <label for="activity-summary" class="{{ $strLabel }}">Summary <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea id="activity-summary" name="act_summary" rows="2" required maxlength="160" class="{{ $strInput }}">{{ old('act_summary', $activity->act_summary) }}</textarea>
                <p class="mt-1 text-[11px] text-sand-500"><span data-char-count-for="activity-summary">0</span>/160 · One line under the name. Shown on the signature card.</p>
            </div>
            <div>
                <label for="activity-tip" class="{{ $strLabel }}">Tip</label>
                <input id="activity-tip" name="act_tip" type="text" maxlength="80" value="{{ old('act_tip', $activity->act_tip) }}" placeholder="e.g. Arrive before dawn" class="{{ $strInput }}">
                <p class="mt-1 text-[11px] text-sand-500"><span data-char-count-for="activity-tip">0</span>/80 · Optional. Shown on the signature card.</p>
            </div>
        </section>

        <section class="flex flex-col gap-4 rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm">
            <h2 class="text-base font-bold text-sand-900">Photo</h2>
            @if ($activity->act_image && ! $activity->hasImageFile())
                <p class="mt-2 flex items-start gap-1.5 rounded-sm border border-warning/40 bg-warning-bg px-3 py-2 text-xs font-medium text-warning-strong" role="status">
                    <i class="ti ti-photo-off mt-0.5" aria-hidden="true"></i>
                    <span>The saved photo file can no longer be found in storage, so public pages show the placeholder. Upload the photo again.</span>
                </p>
            @elseif ($activity->act_image)
                <img src="{{ $activity->imageUrl() }}" alt="Current photo of {{ $activity->act_name }}" width="320" height="213" class="h-40 w-60 rounded-sm border border-sand-200 object-cover">
            @endif
            <div>
                <label for="activity-image" class="{{ $strLabel }}">{{ $activity->act_image ? 'Replace photo' : 'Photo' }}</label>
                <input id="activity-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm text-sand-700 file:mr-3 file:rounded-sm file:border-0 file:bg-primary-100 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-primary-700">
                <p class="mt-1 text-[11px] text-sand-500">JPG, PNG, or WebP, up to {{ intdiv($maxImageKb, 1024) }} MB, at least {{ \App\Support\PhotoUploadLimits::minimumSizeLabel() }} ({{ \App\Support\PhotoUploadLimits::recommendedSizeLabel() }} or larger recommended). Larger photos are scaled down to 1600 px wide. Required to publish.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-dashboard.photo-credit-fields
                    prefix="activity-photo"
                    :status="old('photo_status', $activity->act_photo_status ?? 'own')"
                    :credit="old('credit', $activity->act_photo_credit)"
                    :short="old('credit_short', $activity->act_photo_credit_short)"
                    :url="old('source_url', $activity->act_photo_source_url)"
                />
            </div>
        </section>

        <fieldset class="flex flex-col gap-3 rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm">
            <legend class="sr-only">Tags</legend>
            <h2 class="text-base font-bold text-sand-900" aria-hidden="true">Tags <span class="text-danger">*</span></h2>
            <p class="text-xs text-sand-600">Choose at least one. Listings with any of these tags appear under this activity.</p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                @forelse ($tagOptions as $strTag)
                    <label class="flex items-center gap-2 text-sm text-sand-800">
                        <input type="checkbox" name="tags[]" value="{{ $strTag }}" @checked(in_array($strTag, $arrChecked, true)) class="h-4 w-4 rounded border-sand-300 text-primary-700 focus:ring-primary-500">
                        {{ $strTag }}
                    </label>
                @empty
                    <p class="col-span-full text-sm text-sand-500">No listing has tags yet.</p>
                @endforelse
            </div>
        </fieldset>

        <section class="flex flex-col gap-4 rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm">
            <h2 class="text-base font-bold text-sand-900">Display</h2>
            <div class="flex flex-col gap-3">
                <input type="hidden" name="act_is_signature" value="0">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="act_is_signature" value="1" @checked(old('act_is_signature', $activity->act_is_signature)) class="mt-0.5 h-4 w-4 rounded border-sand-300 text-primary-700 focus:ring-primary-500">
                    <span class="text-sm text-sand-800">Signature activity <span class="block text-[11px] text-sand-500">The one large card. Turning this on turns it off for any other activity.</span></span>
                </label>
                <input type="hidden" name="act_water_based" value="0">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="act_water_based" value="1" @checked(old('act_water_based', $activity->act_water_based)) class="mt-0.5 h-4 w-4 rounded border-sand-300 text-primary-700 focus:ring-primary-500">
                    <span class="text-sm text-sand-800">Water-based <span class="block text-[11px] text-sand-500">Shows a “Suspended” tag while an advisory suspends water activities.</span></span>
                </label>
                <input type="hidden" name="act_is_published" value="0">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="act_is_published" value="1" @checked(old('act_is_published', $activity->act_is_published)) class="mt-0.5 h-4 w-4 rounded border-sand-300 text-primary-700 focus:ring-primary-500">
                    <span class="text-sm text-sand-800">Published <span class="block text-[11px] text-sand-500">Needs a photo. Shown on the landing page once it matches a public listing.</span></span>
                </label>
            </div>
            <div class="max-w-40">
                <label for="activity-sort-order" class="{{ $strLabel }}">Sort order</label>
                <input id="activity-sort-order" name="act_sort_order" type="number" min="0" max="9999" step="1" value="{{ old('act_sort_order', $activity->act_sort_order ?? 0) }}" class="{{ $strInput }}">
                <p class="mt-1 text-[11px] text-sand-500">Lower numbers come first.</p>
            </div>
        </section>

        <div class="flex items-center gap-2">
            <button type="submit" class="rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">{{ $isNew ? 'Add Activity' : 'Save Activity' }}</button>
            <a href="{{ route('pto.activities.index') }}" class="rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">Cancel</a>
        </div>
    </form>
</x-layouts.dashboard>
