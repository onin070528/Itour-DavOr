{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The "Group Breakdown (Helps Local Tourism)" section shared by
    the two arrival forms — the establishment's Record Arrival / Edit form
    and the public QR Check-in form. The visitor picks where the group is
    from (the four DOT DTA-1 residence groups; Other Province and Foreign
    Country open a searchable province / country list). Total Visitors is
    asked once, at the top of the form: one place chosen means the whole
    group is from there; a card asks only Male and Female (optional). When
    only one of them is filled, a one-tap offer can fill the other with the
    visitors left — nothing is guessed unless tapped. One live line shows
    the result; anything left blank is recorded as Not Specified. Older
    records may open a total-only card with its saved count.
    Nothing here is required. Bound to the Alpine arrivalForm() component
    (resources/js/establishment.js, maths in resources/js/group_breakdown.js).
    Needs $residenceCategories (App\Enums\ArrivalResidence cases) and
    $municipalityName; the form config carries residenceLabels and
    originOptions.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $bucketHints = [
        'this_mun' => 'Visitors who live here',
        'other_mun' => 'Another town in the province',
        'other_prov' => 'Choose the province',
        'foreign' => 'Choose the country',
    ];
@endphp
<section class="rounded-md border border-sand-200 bg-sand-0 shadow-sm" aria-labelledby="residence-heading">
    <h2 id="residence-heading" class="font-display text-sm font-bold text-sand-900">
        <button type="button" @click="toggleSection('residence')" :aria-expanded="isOpen('residence').toString()" aria-controls="residence-panel" class="flex w-full items-center justify-between gap-3 p-5 text-left">
            <span>
                <span class="block">Group Breakdown (Helps Local Tourism)</span>
                <span class="mt-0.5 block text-xs font-normal text-sand-500">Where is your group from? Anything left blank is automatically recorded as Not Specified.</span>
            </span>
            <i class="ti ti-chevron-down shrink-0 text-sand-500 transition-transform" :class="isOpen('residence') && 'rotate-180'" aria-hidden="true"></i>
        </button>
    </h2>

    <div id="residence-panel" x-show="isOpen('residence')" class="border-t border-sand-100 px-4 pb-5 sm:px-5">
        {{-- Live assignment line: never blocks; an excess is a warning only. --}}
        <div
            x-show="assignment.text"
            role="status"
            aria-live="polite"
            class="mt-4 rounded-sm px-3 py-2.5 text-sm"
            :class="{
                'bg-sand-50 text-sand-800': assignment.tone === 'neutral',
                'bg-success-bg text-success': assignment.tone === 'success',
                'border border-warning bg-warning-bg text-sand-900': assignment.tone === 'warning',
            }"
        >
            <p class="font-semibold" x-text="assignment.text"></p>
            <p x-show="assignment.over" x-cloak class="mt-0.5 text-xs">
                <i class="ti ti-alert-triangle text-warning" aria-hidden="true"></i>
                Assigned breakdown exceeds Total Visitors. You can still submit — please double-check the counts or the total.
            </p>
        </div>

        {{-- One card per origin --}}
        <ul class="mt-3 flex flex-col gap-3" x-show="origins.length" x-cloak>
            <template x-for="row in origins" :key="row.id">
                <li class="rounded-md border border-sand-200 p-3" :aria-label="rowLabel(row)">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-sand-900" x-text="rowLabel(row)"></p>
                            <p x-show="isNamedBucket(row.bucket)" class="text-xs text-sand-500" x-text="bucketLabel(row.bucket)"></p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <button type="button" @click="removeRow(row.id)" class="flex h-9 w-9 items-center justify-center rounded-sm text-sand-500 hover:bg-sand-100 hover:text-danger" :aria-label="'Remove ' + rowLabel(row)">
                                <i class="ti ti-x" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <p x-show="row.legacyName" x-cloak class="mt-2 rounded-sm bg-warning-bg px-2 py-1.5 text-xs text-sand-900">
                        The earlier record said "<span x-text="row.legacyName"></span>", which is not on the list. Remove this row and add the right place, or keep it as not specified.
                    </p>
                    <p x-show="row.legacyNote" x-cloak class="mt-2 rounded-sm bg-warning-bg px-2 py-1.5 text-xs text-sand-900" x-text="row.legacyNote"></p>

                    <div class="mt-3 grid grid-cols-1 gap-3" :class="row.totalOnly ? '' : 'min-[380px]:grid-cols-2'">
                        @foreach (['male' => 'Male', 'female' => 'Female', 'total' => 'Visitors from here'] as $part => $partLabel)
                            <div x-show="{{ $part === 'total' ? 'row.totalOnly' : '! row.totalOnly' }}">
                                <label :for="`origin-row-${row.id}-{{ $part }}`" class="mb-1 block text-xs font-semibold text-sand-700">{{ $partLabel }}<span class="sr-only" x-text="' · ' + rowLabel(row)"></span></label>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" @click="stepRow(row, '{{ $part }}', -1)" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm border border-sand-300 text-sand-700 hover:border-primary-300 hover:text-primary-700" :aria-label="'Decrease {{ strtolower($partLabel) }} · ' + rowLabel(row)">
                                        <i class="ti ti-minus" aria-hidden="true"></i>
                                    </button>
                                    <input
                                        :id="`origin-row-${row.id}-{{ $part }}`"
                                        type="number"
                                        inputmode="numeric"
                                        min="0"
                                        max="999"
                                        step="1"
                                        placeholder="0"
                                        x-model="row.{{ $part }}"
                                        class="h-10 w-full min-w-0 rounded-sm border border-sand-300 px-2 text-center text-sm focus:border-primary-500 focus:outline-none"
                                    >
                                    <button type="button" @click="stepRow(row, '{{ $part }}', 1)" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm border border-sand-300 text-sand-700 hover:border-primary-300 hover:text-primary-700" :aria-label="'Increase {{ strtolower($partLabel) }} · ' + rowLabel(row)">
                                        <i class="ti ti-plus" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- One-tap offer: fills the blank side only when tapped. --}}
                    <p x-show="suggestion(row)" x-cloak class="mt-2 flex flex-wrap items-center gap-x-2 text-xs text-sand-700">
                        <span x-text="suggestion(row) ? `${suggestion(row).count} left — are they all ${suggestion(row).label.toLowerCase()}?` : ''"></span>
                        <button type="button" @click="applySuggestion(row)" class="min-h-9 font-semibold text-primary-700 hover:text-primary-900" x-text="suggestion(row) ? `Set ${suggestion(row).label} to ${suggestion(row).count}` : ''"></button>
                    </p>

                    {{-- Older records only: a card saved with a count but no male/female. --}}
                    <button type="button" x-show="row.olderTotalOnly" x-cloak @click="toggleTotalOnly(row)" class="mt-2 min-h-9 text-left text-xs font-semibold text-primary-700 hover:text-primary-900">
                        <span x-show="row.totalOnly">Enter male and female instead</span>
                        <span x-show="! row.totalOnly">Use the saved count instead</span>
                    </button>
                </li>
            </template>
        </ul>

        {{-- Where from: shown until a first origin is added, then on request. --}}
        <div x-show="origins.length === 0 || picker.open" class="mt-4">
            <div x-show="! picker.bucket">
                <p class="text-sm font-semibold text-sand-900">Where is your group visiting from?</p>
                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach ($residenceCategories as $category)
                        <button
                            type="button"
                            @click="chooseBucket('{{ $category->value }}')"
                            :disabled="isBucketTaken('{{ $category->value }}')"
                            class="flex min-h-12 items-center justify-between gap-2 rounded-md border-2 border-sand-200 px-3 py-2.5 text-left transition-colors hover:border-primary-300 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span class="min-w-0 leading-tight">
                                <span class="block text-sm font-semibold text-sand-900">{{ $category->label($municipalityName) }}</span>
                                <span class="block text-[11px] text-sand-500" x-text="isBucketTaken('{{ $category->value }}') ? 'Already added' : '{{ $bucketHints[$category->value] }}'"></span>
                            </span>
                            <i class="ti {{ in_array($category->value, ['other_prov', 'foreign'], true) ? 'ti-search' : 'ti-plus' }} shrink-0 text-primary-700" aria-hidden="true"></i>
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Searchable province / country list --}}
            <div x-show="picker.bucket" x-cloak>
                <div class="flex items-center justify-between gap-2">
                    <label for="origin-search" class="text-sm font-semibold text-sand-900" x-text="picker.bucket === 'foreign' ? 'Which country?' : 'Which province?'"></label>
                    <button type="button" @click="picker.bucket = null" class="min-h-9 text-xs font-semibold text-primary-700 hover:text-primary-900">
                        <i class="ti ti-arrow-left" aria-hidden="true"></i> Back
                    </button>
                </div>
                <input
                    id="origin-search"
                    type="search"
                    x-model="picker.query"
                    @keydown.enter.prevent="(pickerOptions.pinned[0] ?? pickerOptions.others[0]) && chooseName(pickerOptions.pinned[0] ?? pickerOptions.others[0])"
                    :placeholder="picker.bucket === 'foreign' ? 'Search countries, e.g. Japan' : 'Search provinces, e.g. Cebu'"
                    autocomplete="off"
                    maxlength="100"
                    class="mt-2 h-11 w-full rounded-sm border border-sand-300 px-3 text-sm focus:border-primary-500 focus:outline-none"
                >
                <p x-show="pickerHomeProvinceHint" x-cloak class="mt-2 rounded-sm bg-sand-50 px-3 py-2 text-xs text-sand-700">
                    Davao Oriental isn't an Other Province. Go back and choose This City/Municipality or Other City/Municipality in Davao Oriental.
                </p>
                <div class="mt-2 max-h-64 overflow-y-auto rounded-sm border border-sand-200">
                    <template x-if="pickerOptions.pinned.length">
                        <p class="sticky top-0 bg-sand-50 px-3 py-1.5 text-[10px] font-semibold tracking-wide text-sand-500 uppercase" x-text="picker.bucket === 'foreign' ? 'Common visitor countries' : 'Nearby (Davao Region)'"></p>
                    </template>
                    <template x-for="name in pickerOptions.pinned" :key="'pinned-' + name">
                        <button type="button" @click="chooseName(name)" class="block w-full border-b border-sand-100 px-3 py-2.5 text-left text-sm text-sand-900 hover:bg-primary-100/40" x-text="name"></button>
                    </template>
                    <template x-if="pickerOptions.pinned.length && pickerOptions.others.length">
                        <p class="sticky top-0 bg-sand-50 px-3 py-1.5 text-[10px] font-semibold tracking-wide text-sand-500 uppercase" x-text="picker.bucket === 'foreign' ? 'All countries' : 'All provinces'"></p>
                    </template>
                    <template x-for="name in pickerOptions.others" :key="'all-' + name">
                        <button type="button" @click="chooseName(name)" class="block w-full border-b border-sand-100 px-3 py-2.5 text-left text-sm text-sand-900 hover:bg-primary-100/40" x-text="name"></button>
                    </template>
                    <p x-show="! pickerOptions.pinned.length && ! pickerOptions.others.length" class="px-3 py-3 text-sm text-sand-500">No match. Check the spelling.</p>
                </div>
            </div>

            <button type="button" x-show="origins.length > 0" x-cloak @click="closePicker()" class="mt-3 min-h-9 text-xs font-semibold text-sand-600 hover:text-sand-900">Cancel</button>
        </div>

        <button
            type="button"
            x-show="origins.length > 0 && ! picker.open"
            x-cloak
            @click="openPicker()"
            class="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-md border-2 border-dashed border-primary-300 px-4 py-2.5 text-sm font-semibold text-primary-700 hover:border-primary-500 hover:bg-primary-100/30"
        >
            <i class="ti ti-plus" aria-hidden="true"></i>
            Add another residence (for mixed groups)
        </button>
    </div>
</section>
