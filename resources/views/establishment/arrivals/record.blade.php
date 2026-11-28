{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Establishment Record Arrival form (Manual Entry), aligned with
    DOT Form DTA-1 — also the edit form for a Manual Entry and for Edit on
    Behalf of a tourist's QR Check-in.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $isEdit = $arrival !== null;
    $isQrEdit = $isEdit && $arrival->isQrCheckin();
    $countValue = fn ($value) => $value === null ? '' : (int) $value;

    $initialResidence = [];
    foreach ($residenceCategories as $category) {
        $initialResidence[$category->value] = [
            'male' => $isEdit ? $countValue($arrival->{$category->column('male')}) : '',
            'female' => $isEdit ? $countValue($arrival->{$category->column('female')}) : '',
            'total' => $isEdit ? $countValue($arrival->{$category->column('total')}) : '',
        ];
    }

    // An older record (before the DTA-1 columns) only knows Local/Foreign:
    // its foreign count maps straight to Foreign Country; its local count
    // can't be placed in a DTA-1 category, so staff are told about it.
    $isLegacyRecord = $isEdit && collect($initialResidence)->every(fn ($part) => $part['total'] === '');
    if ($isLegacyRecord && $arrival->arr_party_foreign !== null) {
        $initialResidence['foreign']['total'] = (int) $arrival->arr_party_foreign;
    }
    $legacyLocalCount = $isLegacyRecord ? (int) $arrival->arr_party_local : 0;

    // The residence section starts closed, except when editing a record
    // that already has figures in it (so nothing recorded is hidden). Age
    // groups are no longer asked for; an edit keeps any stored ones.
    $hasResidenceValues = collect($initialResidence)->flatten()->contains(fn ($value) => $value !== '') || $legacyLocalCount > 0;

    $formConfig = [
        'actionUrl' => $formAction,
        'method' => $isEdit ? 'PUT' : 'POST',
        'isEdit' => $isEdit,
        'reasonRequired' => $isQrEdit,
        'defaultDate' => now()->toDateString(),
        'openSections' => ['residence' => $hasResidenceValues],
        'residenceLabels' => collect($residenceCategories)->mapWithKeys(fn ($category) => [$category->value => $category->label($municipalityName)])->all(),
        'initial' => [
            'date' => $isEdit ? $arrival->arr_date->toDateString() : now()->toDateString(),
            'leadVisitorName' => $isEdit ? (string) $arrival->arr_visitor_name : '',
            'visitType' => $isEdit && $arrival->arr_visit_type ? $arrival->arr_visit_type : 'Daytour',
            'total' => $isEdit ? $countValue($arrival->arr_party_size) : '',
            'residence' => $initialResidence,
            'originProvince' => $isEdit && $arrival->arr_local_origin_scope === \App\Enums\ArrivalOriginScope::OutsideProvince ? (string) $arrival->arr_local_origin_place : '',
            'foreignCountry' => $isEdit ? (string) $arrival->arr_foreign_country : '',
        ],
    ];
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('establishment.settings')">
    <x-dashboard.page-header
        :title="$isEdit ? ($isQrEdit ? 'Edit on Behalf · '.$arrival->displayId() : 'Edit Arrival · '.$arrival->displayId()) : 'Record Arrival'"
        :description="$isEdit ? 'Correct this arrival record. Saving does not approve it.' : 'Record a visitor group that arrived at your establishment.'"
    >
        <x-slot:actions>
            <a href="{{ route('establishment.arrivals.index') }}" class="inline-flex items-center gap-2 rounded-sm border border-sand-300 px-4 py-2.5 text-sm font-semibold text-sand-700 hover:border-primary-300">
                <i class="ti ti-list" aria-hidden="true"></i>
                Arrival Records
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    {{-- Reactive via Alpine.js (arrivalForm() in resources/js/establishment.js);
         validated and saved by App\Http\Requests\SaveArrivalRequest and
         App\Services\ArrivalRecorder, the same rules as the public QR form
         (resources/views/lgu/establishmentQR.blade.php). Js::from(), not
         @json() — @json() doesn't HTML-attribute-escape its output. --}}
    <div class="mx-auto mt-6 max-w-7xl px-4 sm:px-6 lg:px-8" x-data="arrivalForm({{ \Illuminate\Support\Js::from($formConfig) }})">
        @if (! $isEdit && $pendingTodayCount > 0)
            <div class="mb-4 flex flex-col gap-2 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900 sm:flex-row sm:items-center sm:justify-between">
                <p>
                    <i class="ti ti-qrcode text-warning" aria-hidden="true"></i>
                    {{ $pendingTodayCount }} QR {{ str('check-in')->plural($pendingTodayCount) }} from today {{ $pendingTodayCount === 1 ? 'is' : 'are' }} waiting for verification. If this group already checked in by QR, approve that registration instead of recording it again.
                </p>
                <a href="{{ route('establishment.arrivals.index', ['status' => 'Pending']) }}" class="shrink-0 font-semibold text-primary-700 hover:text-primary-900">Review QR check-ins</a>
            </div>
        @endif

        @if ($isQrEdit)
            <div class="mb-4 rounded-md border border-primary-300 bg-primary-100/40 px-4 py-3 text-sm text-sand-800">
                You are correcting a tourist's QR Check-in on their behalf. The tourist's original values stay in the record history, together with your reason. The registration still needs to be approved separately{{ $arrival->arr_status === \App\Enums\ArrivalStatus::Approved ? ' — saving sends it back to Pending Verification' : '' }}.
            </div>
        @endif

        @if ($legacyLocalCount > 0)
            <div class="mb-4 rounded-md border border-warning bg-warning-bg px-4 py-3 text-sm text-sand-900">
                This older record listed {{ $legacyLocalCount }} Philippine {{ str('resident')->plural($legacyLocalCount) }} without a place-of-residence group. Enter them under the right group in "Where the visitors live" below, or they will be saved as Not Specified.
            </div>
        @endif

        {{-- items-stretch (the default) lets the right column's cell match the
             left column's height, so the sticky summary stays pinned. --}}
        <form @submit.prevent="submit" x-ref="form" novalidate class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div class="flex min-w-0 flex-col gap-6 lg:col-span-8">
                {{-- Total Visitors: the one number that must be entered (DOT: "Total number must be reported"). --}}
                <section class="rounded-md border-2 border-primary-700 bg-sand-0 p-5 shadow-sm" aria-labelledby="total-heading">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h2 id="total-heading" class="font-display text-base font-bold text-sand-900">Total Visitors <span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> (required)</span></h2>
                            <p id="total-help" class="mt-0.5 text-xs text-sand-500">Count everyone in the group, including the lead visitor. This is the only number you must enter.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="stepTotal(-1)" class="flex h-10 w-10 items-center justify-center rounded-sm border border-sand-300 text-sand-700 hover:border-primary-300 hover:text-primary-700" aria-label="Decrease total visitors">
                                <i class="ti ti-minus" aria-hidden="true"></i>
                            </button>
                            <label for="total-visitors" class="sr-only">Total visitors</label>
                            <input id="total-visitors" type="number" inputmode="numeric" min="1" max="999" step="1" x-model="total" required aria-describedby="total-help" @unless ($isEdit) autofocus @endunless class="h-10 w-24 rounded-sm border border-sand-300 text-center font-display text-lg font-bold text-sand-900 focus:border-primary-500 focus:outline-none">
                            <button type="button" @click="stepTotal(1)" class="flex h-10 w-10 items-center justify-center rounded-sm border border-sand-300 text-sand-700 hover:border-primary-300 hover:text-primary-700" aria-label="Increase total visitors">
                                <i class="ti ti-plus" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </section>

                {{-- Visit Details --}}
                <section class="rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm" aria-labelledby="visit-details-heading">
                    <h2 id="visit-details-heading" class="font-display text-sm font-bold text-sand-900">Visit Details</h2>

                    <dl class="mt-3 grid grid-cols-1 gap-3 rounded-sm bg-sand-50 p-3 text-sm sm:grid-cols-3">
                        <div class="min-w-0">
                            <dt class="text-xs text-sand-500">Establishment</dt>
                            <dd class="truncate font-semibold text-sand-900" title="{{ $establishmentName }}">{{ $establishmentName }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sand-500">City / Municipality</dt>
                            <dd class="font-semibold text-sand-900">{{ $establishmentMunicipality ?? 'Not set' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-sand-500">Establishment Type</dt>
                            <dd class="font-semibold text-sand-900">{{ $establishmentType ?? 'Not set' }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4">
                        <p class="mb-2 text-xs font-semibold text-sand-700">Visit Type</p>
                        <div class="inline-flex rounded-md border border-sand-300 p-1" role="radiogroup" aria-label="Visit type">
                            @foreach (['Daytour' => ['ti-sun', 'Daytour'], 'Overnight' => ['ti-moon', 'Overnight']] as $type => [$icon, $label])
                                <button
                                    type="button"
                                    role="radio"
                                    :aria-checked="visitType === '{{ $type }}'"
                                    @click="visitType = '{{ $type }}'"
                                    :class="visitType === '{{ $type }}' ? 'bg-primary-700 text-sand-0' : 'text-sand-600 hover:text-sand-900'"
                                    class="flex min-h-10 items-center gap-1.5 rounded-sm px-4 py-2 text-sm font-semibold transition-colors"
                                >
                                    <i class="ti {{ $icon }}" aria-hidden="true"></i>
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="arrival-date" class="mb-1 block text-xs font-semibold text-sand-700">Visit Date <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="arrival-date" type="date" x-model="date" :max="today" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                        </div>
                        <div>
                            <label for="lead-visitor-name" class="mb-1 block text-xs font-semibold text-sand-700">Lead Visitor Name <span class="font-normal text-sand-500">(optional)</span></label>
<<<<<<< HEAD
                            <input id="lead-visitor-name" type="text" x-model="leadVisitorName" placeholder="e.g. Juan Dela Cruz" maxlength="255" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
=======
                            <input id="lead-visitor-name" type="text" x-model="leadVisitorName" maxlength="255" placeholder="e.g. Juan Dela Cruz" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
>>>>>>> 3a57f5ab2ac4dea2b0c1b38d0ee452a6f0b2864c
                        </div>
                        <div>
                            <label for="visitor-contact" class="mb-1 block text-xs font-semibold text-sand-700">Contact Number <span class="font-normal text-sand-500">(optional)</span></label>
                            <input id="visitor-contact" type="text" x-model="visitorContact" placeholder="e.g. 0917 123 4567" maxlength="255" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                        </div>
                    </div>

                    <div class="mt-4">
                        <label for="arrival-remarks" class="mb-1 block text-xs font-semibold text-sand-700">Remarks <span class="font-normal text-sand-500">(optional)</span></label>
                        <textarea id="arrival-remarks" x-model="remarks" rows="2" maxlength="1000" placeholder="Anything worth noting about this group" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"></textarea>
                    </div>
                </section>

                @include('establishment.arrivals.partials.residence-fields')

<<<<<<< HEAD
                    <div class="mt-4 grid grid-cols-1 gap-5 xl:grid-cols-2">
                        @foreach ([
                            ['key' => 'local', 'icon' => 'ti-home', 'label' => 'Local / Domestic', 'total' => 'localTotal'],
                            ['key' => 'foreign', 'icon' => 'ti-world', 'label' => 'International / Foreign', 'total' => 'foreignTotal'],
                        ] as $group)
                            <div>
                                <div class="flex items-center justify-between">
                                    <p class="flex items-center gap-1.5 text-sm font-bold text-sand-900">
                                        <i class="ti {{ $group['icon'] }} text-base text-primary-700" aria-hidden="true"></i>
                                        {{ $group['label'] }}
                                    </p>
                                    <span class="rounded-sm bg-sand-100 px-2 py-0.5 text-xs font-bold text-sand-700" x-text="{{ $group['total'] }}"></span>
                                </div>

                                <div class="mt-2 overflow-hidden rounded-sm border border-sand-200">
                                    <div class="grid grid-cols-3 bg-sand-100 text-[10px] font-semibold tracking-wide text-sand-500 uppercase">
                                        <span class="px-3 py-2">Age Group</span>
                                        <span class="border-l border-sand-200 px-2 py-2 text-center">Male</span>
                                        <span class="border-l border-sand-200 px-2 py-2 text-center">Female</span>
                                    </div>

                                    <template x-for="row in ageRows" :key="row.key">
                                        <div class="grid grid-cols-3 items-center border-t border-sand-200">
                                            <div class="px-3 py-2">
                                                <p class="text-xs font-semibold text-sand-900" x-text="row.label"></p>
                                            </div>
                                            @foreach (['male', 'female'] as $gender)
                                                <div class="flex justify-center gap-1.5 border-l border-sand-200 py-2">
                                                    <button
                                                        type="button"
                                                        @click="dec('{{ $group['key'] }}', row.key, '{{ $gender }}')"
                                                        class="flex h-7 w-7 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sand-700 transition-colors hover:border-primary-300 hover:text-primary-700"
                                                        :aria-label="'Decrease {{ $gender }} ' + row.label + ' · {{ $group['label'] }}'"
                                                    >
                                                        <i class="ti ti-minus text-xs" aria-hidden="true"></i>
                                                    </button>
                                                    <span class="flex h-7 min-w-8 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sm font-bold text-sand-900" x-text="guests['{{ $group['key'] }}'][row.key].{{ $gender }}"></span>
                                                    <button
                                                        type="button"
                                                        @click="inc('{{ $group['key'] }}', row.key, '{{ $gender }}')"
                                                        class="flex h-7 w-7 items-center justify-center rounded-sm border border-sand-300 bg-sand-0 text-sand-700 transition-colors hover:border-primary-300 hover:text-primary-700"
                                                        :aria-label="'Increase {{ $gender }} ' + row.label + ' · {{ $group['label'] }}'"
                                                    >
                                                        <i class="ti ti-plus text-xs" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            @endforeach
                                        </div>
                                    </template>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Where the group is from — shown once the group has someone in it --}}
                <div class="rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm" x-show="totalPeople > 0" x-cloak>
                    <h2 class="font-display text-sm font-bold text-sand-900">Where is the group from? <span class="text-danger" aria-hidden="true">*</span></h2>

                    <div class="mt-3" x-show="localTotal > 0" x-cloak>
                        <p class="mb-1.5 text-xs font-semibold text-sand-700">Local / Domestic guests</p>
                        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Where local guests are from">
                            @foreach ([
                                ['value' => 'within_province', 'label' => 'Within Davao Oriental'],
                                ['value' => 'outside_province', 'label' => 'Outside Davao Oriental'],
                            ] as $scope)
                                <label class="cursor-pointer">
                                    <input type="radio" name="staff-local-origin-scope" value="{{ $scope['value'] }}" x-model="localOriginScope" class="peer sr-only">
                                    <span class="inline-block rounded-full border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-700 transition-colors peer-checked:border-primary-700 peer-checked:bg-primary-700 peer-checked:text-sand-0 peer-focus-visible:ring-2 peer-focus-visible:ring-primary-300">{{ $scope['label'] }}</span>
                                </label>
                            @endforeach
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div x-show="localOriginScope === 'within_province'" x-cloak>
                                <label for="local-origin-municipality" class="mb-1 block text-xs font-semibold text-sand-700">Municipality / City <span class="text-danger" aria-hidden="true">*</span></label>
                                <select id="local-origin-municipality" x-model="localOriginMunicipality" class="w-full rounded-sm border border-sand-300 bg-sand-0 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                                    <option value="">Select a municipality or city</option>
                                    @foreach ($municipalities as $municipality)
                                        <option value="{{ $municipality }}">{{ $municipality }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div x-show="localOriginScope === 'outside_province'" x-cloak>
                                <label for="local-origin-place" class="mb-1 block text-xs font-semibold text-sand-700">Home Province <span class="text-danger" aria-hidden="true">*</span></label>
                                <input id="local-origin-place" type="text" list="province-options" x-model="localOriginPlace" placeholder="e.g. Davao del Sur" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 sm:max-w-sm" x-show="foreignTotal > 0" x-cloak>
                        <label for="foreign-country" class="mb-1 block text-xs font-semibold text-sand-700">Foreign guests · Home Country <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="foreign-country" type="text" list="country-options" x-model="foreignCountry" placeholder="e.g. Japan" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
                    </div>
                </div>

                <datalist id="province-options">
                    @foreach ($provinces as $province)
                        <option value="{{ $province }}"></option>
                    @endforeach
                </datalist>
                <datalist id="country-options">
                    @foreach ($countries as $country)
                        <option value="{{ $country }}"></option>
                    @endforeach
                </datalist>
=======
                @if ($isEdit)
                    <section class="rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm">
                        <label for="correction-reason" class="block font-display text-sm font-bold text-sand-900">
                            Reason for Correction
                            @if ($isQrEdit)
                                <span class="text-danger" aria-hidden="true">*</span>
                            @else
                                <span class="font-normal text-sand-500">(optional)</span>
                            @endif
                        </label>
                        <textarea id="correction-reason" x-model="reason" rows="3" maxlength="1000" @if ($isQrEdit) required @endif placeholder="e.g. Tourist entered 3 instead of 4 — confirmed at the front desk." class="mt-2 w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"></textarea>
                    </section>
                @endif
>>>>>>> 3a57f5ab2ac4dea2b0c1b38d0ee452a6f0b2864c
            </div>

            {{-- Right column: sticky live summary + submit --}}
            <div class="lg:col-span-4">
                <div class="sticky top-6 flex flex-col gap-4 rounded-md border border-sand-200 bg-sand-0 p-5 shadow-sm">
                    <div>
                        <h2 class="font-display text-sm font-bold text-sand-900">Registration Summary</h2>
                        <p class="text-xs text-sand-500">Check this before saving. It updates as you fill in the form.</p>
                    </div>

                    <div class="rounded-md border-2 border-primary-700 bg-primary-100/40 px-4 py-3">
                        <p class="text-[10px] font-semibold tracking-wide text-primary-700 uppercase">Total Visitors</p>
                        <p class="mt-1 font-display text-3xl font-extrabold text-primary-900">
                            <span x-text="totalNumber ?? '—'"></span> <span class="text-sm font-semibold text-sand-500">People</span>
                        </p>
                    </div>

                    <dl class="flex flex-col gap-2.5 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-sand-500">Visit Type</dt>
                            <dd class="font-semibold text-sand-900" x-text="visitType"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-sand-500">Philippine residents (known)</dt>
                            <dd class="font-semibold text-sand-900" x-text="knownPhilippines ?? 'Not specified'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-sand-500">Foreign residents (known)</dt>
                            <dd class="font-semibold text-sand-900" x-text="knownForeign ?? 'Not specified'"></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-sand-500">Male / Female (known)</dt>
                            <dd class="font-semibold text-sand-900" x-text="sexSummary"></dd>
                        </div>
                    </dl>

                    <div class="flex flex-col gap-1.5 border-t border-sand-200 pt-3 text-xs">
                        <p class="font-semibold text-sand-700">Optional details</p>
                        <p class="text-sand-500">"Not specified" is fine: the total still counts.</p>
                        <template x-for="line in completeness" :key="line.label">
                            <p class="flex items-center justify-between gap-3">
                                <span class="text-sand-500" x-text="line.label"></span>
                                <span class="font-semibold" :class="line.tone" x-text="line.text"></span>
                            </p>
                        </template>
                    </div>

                    <ul x-show="problems.length" x-cloak class="flex flex-col gap-1 rounded-sm bg-danger-bg px-3 py-2 text-xs text-danger" role="alert">
                        <template x-for="problem in problems" :key="problem">
                            <li x-text="problem"></li>
                        </template>
                    </ul>

                    <button
                        type="submit"
                        :disabled="submitting || problems.length > 0"
                        class="flex min-h-12 items-center justify-center gap-2 rounded-md bg-primary-700 px-5 py-3 text-sm font-semibold text-sand-0 shadow-md transition-colors hover:bg-primary-900 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <i class="ti" :class="submitting ? 'ti-loader-2 animate-spin' : 'ti-clipboard-check'" aria-hidden="true"></i>
                        <span x-text="submitting ? 'Saving…' : '{{ $isEdit ? 'Save Changes' : 'Record Arrival' }}'"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-layouts.dashboard>
