{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The optional place-of-residence breakdown shared by the two
    arrival forms — the establishment's Record Arrival / Edit form and the
    public QR Check-in form: the "Optional details" note, then the
    collapsible "Where the visitors live, by sex" section (Male / Female /
    Total per DOT DTA-1 residence group; a group's Total is counted from
    Male + Female when left blank; a blank box is "not specified", never
    zero), Home Province / Country of Residence, and their datalists. Bound
    to the Alpine arrivalForm() component (resources/js/establishment.js).
    Needs $residenceCategories (App\Enums\ArrivalResidence cases) and
    $municipalityName. $hideOptionalNote (Record Arrival) leaves out the note.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{-- Optional details: collapsible; a blank box is "not specified", never zero. --}}
@unless ($hideOptionalNote ?? false)
    <div class="rounded-md border border-dashed border-sand-300 bg-sand-50 px-4 py-3 text-xs text-sand-700">
        <p class="font-semibold text-sand-900">Optional details</p>
        <p class="mt-0.5">Add these only if you know them. Leave a box blank when you don't know — a blank box is recorded as <span class="font-semibold">not specified</span>, never as zero. Type 0 only when you know there were none.</p>
    </div>
@endunless

{{-- Place of residence by sex (optional; the DOT tourist arrival report's columns) --}}
<section class="rounded-md border border-sand-200 bg-sand-0 shadow-sm" aria-labelledby="residence-heading">
    <h2 id="residence-heading" class="font-display text-sm font-bold text-sand-900">
        <button type="button" @click="toggleSection('residence')" :aria-expanded="isOpen('residence').toString()" aria-controls="residence-panel" class="flex w-full items-center justify-between gap-3 p-5 text-left">
            <span>
                <span class="block">Where the visitors live, by sex <span class="font-normal text-sand-500">(optional)</span></span>
                <span class="mt-0.5 block text-xs font-normal text-sand-500">Place of residence, with Male and Female if known.</span>
            </span>
            <span class="flex shrink-0 items-center gap-2">
                <span class="text-xs font-semibold" :class="completenessLine('Residence').tone" x-text="completenessLine('Residence').text"></span>
                <i class="ti ti-chevron-down text-sand-500 transition-transform" :class="isOpen('residence') && 'rotate-180'" aria-hidden="true"></i>
            </span>
        </button>
    </h2>

    <div id="residence-panel" x-show="isOpen('residence')" x-cloak class="border-t border-sand-100 px-5 pb-5">
        <p class="mt-3 text-xs text-sand-500">Fill in only what you know. If you leave a group's Total blank, it is counted from its Male + Female.</p>

        <div class="mt-4 hidden grid-cols-[minmax(0,1fr)_repeat(3,5.5rem)] gap-2 text-[10px] font-semibold tracking-wide text-sand-500 uppercase sm:grid">
            <span>Residence</span>
            <span class="text-center">Male</span>
            <span class="text-center">Female</span>
            <span class="text-center">Total</span>
        </div>

        <div class="mt-2 flex flex-col divide-y divide-sand-100">
            @foreach ($residenceCategories as $category)
                <div role="group" aria-label="{{ $category->label($municipalityName) }}" class="grid grid-cols-3 items-center gap-2 py-2.5 sm:grid-cols-[minmax(0,1fr)_repeat(3,5.5rem)]">
                    <p class="col-span-3 text-sm font-semibold text-sand-900 sm:col-span-1">
                        @if ($category === \App\Enums\ArrivalResidence::ThisMunicipality)
                            <span class="text-xs font-normal text-sand-500">Philippines ·</span>
                        @endif
                        {{ $category->label($municipalityName) }}
                    </p>
                    @foreach (['male' => 'Male', 'female' => 'Female', 'total' => 'Total'] as $part => $partLabel)
                        <label class="flex flex-col gap-0.5">
                            <span class="text-[10px] font-semibold text-sand-500 uppercase sm:sr-only">{{ $partLabel }}<span class="sr-only"> · {{ $category->label($municipalityName) }}</span></span>
                            <input
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="999"
                                step="1"
                                x-model="residence['{{ $category->value }}'].{{ $part }}"
                                @if ($part === 'total') :placeholder="residencePlaceholder('{{ $category->value }}')" @endif
                                :class="hasCategoryError('{{ $category->value }}') && '{{ $part }}' === 'total' ? 'border-danger' : 'border-sand-300'"
                                class="h-10 w-full rounded-sm border px-2 text-center text-sm focus:border-primary-500 focus:outline-none"
                            >
                        </label>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div x-show="categoryTotal('other_prov') > 0" x-cloak>
                <label for="origin-province" class="mb-1 block text-xs font-semibold text-sand-700">Home Province <span class="font-normal text-sand-500">(optional)</span></label>
                <input id="origin-province" type="text" list="province-options" x-model="originProvince" maxlength="100" placeholder="e.g. Davao del Sur" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
            </div>
            <div x-show="categoryTotal('foreign') > 0" x-cloak>
                <label for="foreign-country" class="mb-1 block text-xs font-semibold text-sand-700">Country of Residence <span class="font-normal text-sand-500">(optional)</span></label>
                <input id="foreign-country" type="text" list="country-options" x-model="foreignCountry" maxlength="100" placeholder="e.g. Japan" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none">
            </div>
        </div>
    </div>
</section>

<datalist id="province-options">
    @foreach (config('ph_provinces') as $province)
        <option value="{{ $province }}"></option>
    @endforeach
</datalist>
<datalist id="country-options">
    @foreach (config('countries') as $country)
        <option value="{{ $country }}"></option>
    @endforeach
</datalist>
