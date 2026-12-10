{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Blade view — establishment / profile.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{--
    System     : iTOUR - Integrated Tourism Information and Monitoring System
    Purpose    : Merged Establishment Profile & Photos page — status banner, details form,
                 and the reviewed photo manager, in that order, on one scroll.
    Programmer : <name(s)>
    Copyright  : 2026 University of Mindanao. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('establishment.settings')">
    <x-dashboard.page-header
        title="Establishment Profile"
        :description="'This is the public tourism information visitors see about '.$establishmentName.'.'"
    >
        <x-slot:actions>
            <a href="{{ route('establishment.qr') }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                <i class="ti ti-qrcode" aria-hidden="true"></i>
                View QR Code
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    {{-- 1. Status banner --}}
    <x-establishment.status-banner :label="$strStatusLabel" :tone="$strStatusTone" :reason="$strReturnReason" />

    {{-- A published profile is edited as a change request (QA D2). --}}
    @if ($blnIsLive)
        <div class="mt-4 rounded-md border border-sand-200 bg-sand-50 p-4 text-sm text-sand-700">
            <p class="flex items-start gap-2">
                <i class="ti ti-eye mt-0.5 text-primary-700" aria-hidden="true"></i>
                <span class="sm:text-justify sm:hyphens-auto">Your profile is published. Changes you make here — including contact details, hours, and photos — are reviewed by your LGU and approved by the Provincial Tourism Office before they appear. Visitors keep seeing the published profile until then.</span>
            </p>
            @if ($changeRows->isNotEmpty())
                <p class="mt-3 text-xs font-semibold tracking-wide text-sand-500 uppercase">Your changes</p>
                <ul class="mt-1 flex flex-col gap-1">
                    @foreach ($changeRows as $arrRow)
                        <li><span class="font-semibold text-sand-800">{{ $arrRow['label'] }}:</span> {{ $arrRow['current'] }} → {{ $arrRow['proposed'] }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if (session('arrMissingFields'))
        <div class="mt-4 rounded-md border border-danger/40 bg-danger-bg p-4 text-sm text-danger">
            <p class="font-semibold">A few things are missing before this can be submitted:</p>
            <ul class="mt-1.5 list-disc pl-5">
                @foreach (session('arrMissingFields') as $strMissingField)
                    <li>{{ $strMissingField }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 2. Details form --}}
    <form id="establishment-profile-form" method="POST" action="{{ route('establishment.profile.update') }}" class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
        @csrf
        @method('PUT')
        <h2 class="font-display text-base font-bold text-sand-900">Establishment Information</h2>

        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">Establishment Name <span class="text-danger" aria-hidden="true">*</span></label>
                <input name="name" type="text" value="{{ old('name', $formListing->lst_name) }}" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('name') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field>
                <label for="profile-category" class="mb-1 block text-xs font-semibold text-sand-700">Category <span class="text-danger" aria-hidden="true">*</span></label>
                <select id="profile-category" name="cat_id" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                    <option value="">Select a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->cat_id }}" @selected((string) old('cat_id', $formListing->cat_id) === (string) $category->cat_id)>{{ $category->cat_name }}</option>
                    @endforeach
                </select>
                @error('cat_id') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            {{-- Same Category -> Type list and server-side check as the LGU establishment form (config/establishment_categories.php). --}}
            <div data-field>
                <label for="profile-type" class="mb-1 block text-xs font-semibold text-sand-700">Establishment Type <span class="text-danger" aria-hidden="true">*</span></label>
                <x-dashboard.establishment-type-select id="profile-type" :categories="$categories" :selected="old('type', $formListing->lst_type)" :disabled="$blnIsReadOnly" :data-locked="$blnIsReadOnly ? 'true' : null" />
                @error('type') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Municipality</label>
                <input type="text" value="{{ $listing->lst_municipality }}" disabled class="w-full rounded-sm border border-sand-200 bg-sand-100 px-3 py-2 text-sm text-sand-500">
                <p class="mt-1 text-[11px] text-sand-500">Municipality changes go through your LGU tourism office.</p>
            </div>

            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">Address / Barangay <span class="text-danger" aria-hidden="true">*</span></label>
                <input name="address" type="text" value="{{ old('address', $formListing->lst_barangay) }}" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('address') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">Description <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea name="description" rows="3" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">{{ old('description', $formListing->lst_description) }}</textarea>
                @error('description') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">How to Get There <span class="font-normal text-sand-500">(optional)</span></label>
                <textarea name="how_to_get_there" rows="3" maxlength="2000" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">{{ old('how_to_get_there', $formListing->lst_how_to_get_there) }}</textarea>
                @error('how_to_get_there') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">What to Bring <span class="font-normal text-sand-500">(optional)</span></label>
                <textarea name="what_to_bring" rows="2" maxlength="2000" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">{{ old('what_to_bring', $formListing->lst_what_to_bring) }}</textarea>
                @error('what_to_bring') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">Rules and Safety <span class="font-normal text-sand-500">(optional)</span></label>
                <textarea name="safety_rules" rows="2" maxlength="2000" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">{{ old('safety_rules', $formListing->lst_safety_rules) }}</textarea>
                @error('safety_rules') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-sand-700">Best Time to Visit <span class="font-normal text-sand-500">(optional)</span></label>
                <input name="best_time" type="text" maxlength="255" value="{{ old('best_time', $formListing->lst_best_time) }}" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('best_time') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Contact Number</label>
                <input name="phone" type="text" inputmode="numeric" autocomplete="tel" maxlength="16" data-contact-number placeholder="e.g. 0998 598 7121" value="{{ old('phone', $formListing->lst_contact_phone) }}" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('phone') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Operating Hours</label>
                <input name="hours" type="text" value="{{ old('hours', $formListing->lst_hours) }}" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('hours') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div data-field>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Email</label>
                <input name="email" type="email" value="{{ old('email', $formListing->lst_email) }}" placeholder="you@example.com" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('email') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                <p class="mt-1 text-[11px] text-sand-500">A public phone number or email is required before submitting.</p>
            </div>

            <div data-field>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Website / Social Media</label>
                <input name="website" type="text" value="{{ old('website', $formListing->lst_website) }}" placeholder="Optional" @disabled($blnIsReadOnly) class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                @error('website') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>
        </div>
    </form>

    {{-- 3. Photos --}}
    <section id="photos" class="mt-6">
        <x-dashboard.photo-manager
            :listing="$listing"
            :images="$images"
            :upload-route="route('establishment.images.store')"
            replace-route-name="establishment.images.replace"
            remove-route-name="establishment.images.remove"
            cover-route-name="establishment.images.cover"
            credit-route-name="establishment.images.credit"
            reorder-route-name="establishment.images.reorder"
            :read-only="$blnIsReadOnly"
            :can-change-published="! $blnIsLive"
        />
    </section>

    @unless ($blnIsReadOnly)
        <div class="mt-6 flex justify-end gap-2">
            <button type="submit" form="establishment-profile-form" class="rounded-sm border border-sand-300 bg-sand-0 px-5 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                {{ $blnIsLive ? 'Save Changes' : 'Save Draft' }}
            </button>
            <button
                type="button"
                form="establishment-profile-form"
                data-confirm-trigger
                formaction="{{ route('establishment.profile.submit') }}"
                formmethod="PATCH"
                data-confirm-title="{{ $blnIsLive ? 'Send your changes to your LGU tourism office?' : 'Submit to your LGU tourism office?' }}"
                data-confirm-message="{{ $blnIsLive ? 'Your changes and new photos will be reviewed by your LGU and approved by the PTO. Visitors keep seeing your published profile until then.' : 'Your details and photos will be sent for review. You won\'t be able to make further changes until it\'s returned or submitted onward.' }}"
                data-confirm-label="Submit"
                class="rounded-sm bg-primary-700 px-5 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900"
            >
                {{ $blnIsLive ? 'Submit Changes to LGU' : 'Save and Submit to LGU' }}
            </button>
        </div>
    @endunless
</x-layouts.dashboard>
