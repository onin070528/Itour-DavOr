{{--
    Photos section of the Add Establishment form (R11). Files go through the
    existing photo workflow in the same save as the establishment
    (EstablishmentImageUploader: same type/size/dimension checks, random stored
    names, LGU uploads reviewed by the PTO); if a photo fails, nothing is saved
    and every typed value comes back. Existing photos are managed on the Edit
    page with <x-dashboard.photo-manager>.
--}}
@php($intMaxPhotos = (int) config('establishment_images.max_live_images_per_listing'))

<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Photos</h2>
    <p class="mt-1 text-xs text-sand-500">Optional. Up to {{ $intMaxPhotos }} JPG, PNG, or WebP photos, under {{ \App\Support\PhotoUploadLimits::maxPhotoLabel() }} each. The Provincial Tourism Office approves photos before they appear publicly.</p>

    <div class="mt-4 flex flex-col gap-4">
        <x-dashboard.photo-file-input
            id="establishment-photos"
            label="Choose photos"
            :max-files="$intMaxPhotos"
            input-class="form-input file:mr-3 file:rounded-sm file:border-0 file:bg-primary-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-primary-700"
        />

        <div>
            <label for="establishment-photo-credit" class="form-label">Photo credit</label>
            <input id="establishment-photo-credit" name="credit" type="text" maxlength="255" placeholder="e.g. Mati City Tourism Office" value="{{ old('credit') }}" class="form-input">
            @error('credit') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-start gap-2 text-sm text-sand-700">
            <input type="checkbox" name="ownership_declared" value="1" @checked(old('ownership_declared')) class="mt-0.5 rounded-sm border-sand-300">
            <span>I confirm the LGU has permission to use these photos.</span>
        </label>
        @error('ownership_declared') <p class="form-error -mt-3">{{ $message }}</p> @enderror
    </div>
</section>
