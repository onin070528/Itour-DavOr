{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO create/edit form for an Explore "Know before you go" travel tip.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <a href="{{ route('pto.travelTips.index') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
        <i class="ti ti-arrow-left" aria-hidden="true"></i> All travel tips
    </a>

    @php
        $strFormId = 'travel-tip-form';
        $strCancelHref = route('pto.travelTips.index');
        $blnIsPublished = ! $isNew && $tip->tip_is_published;
        $arrActions = [
            ['name' => 'tip_is_published', 'value' => '1', 'label' => 'Save and publish', 'primary' => true],
            ['name' => 'tip_is_published', 'value' => '0', 'label' => 'Save as draft', 'primary' => false],
        ];
    @endphp

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add travel tip' : 'Edit '.$tip->tip_title"
            description="A short card on Explore that opens to show its text. It can also link to an existing page, such as Emergency Hotlines. Save and publish to show it on Explore, or save it as a draft."
        />
    </div>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        {{-- Enter in a text field "clicks" the first submit button; this one keeps the current status. --}}
        <button type="submit" form="{{ $strFormId }}" name="tip_is_published" value="{{ $blnIsPublished ? '1' : '0' }}" class="sr-only" tabindex="-1" aria-hidden="true">Save</button>

        {{-- Guidance panel: beside the form (sticky) from 1280px, a collapsible "Preview" above it below. --}}
        <details open data-preview-panel class="group rounded-md border border-sand-200 bg-sand-0 xl:sticky xl:top-0 xl:order-2 xl:max-h-[calc(100dvh-7rem)] xl:overflow-y-auto xl:border-0 xl:bg-transparent">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 font-display text-base font-bold text-sand-900 xl:hidden [&::-webkit-details-marker]:hidden">
                <span class="flex items-center gap-2"><i class="ti ti-eye text-primary-700" aria-hidden="true"></i> Preview</span>
                <i class="ti ti-chevron-down text-sand-500 transition-transform group-open:rotate-180" aria-hidden="true"></i>
            </summary>

            <div class="flex flex-col gap-4 px-4 pb-4 xl:p-0">
                <section class="dashboard-panel flex flex-col gap-3" aria-labelledby="tip-preview-title">
                    <h2 id="tip-preview-title" class="dashboard-panel-title">Live preview</h2>
                    <p class="text-xs text-sand-500">How the card looks on Explore when it is opened.</p>
                    <x-explore.travel-tip-card :tip="$tip" preview />
                </section>

                <section class="dashboard-panel flex flex-col gap-3" aria-labelledby="tip-status-title">
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="tip-status-title" class="dashboard-panel-title">Status</h2>
                        <x-dashboard.status-badge :tone="$blnIsPublished ? 'success' : 'neutral'">{{ $blnIsPublished ? 'Published' : 'Draft' }}</x-dashboard.status-badge>
                    </div>
                    <p class="text-xs text-sand-500">
                        {{ $blnIsPublished ? 'Shown on Explore. Save as draft to take it off Explore.' : 'Not on Explore yet. Save and publish to show it there.' }}
                    </p>
                </section>

                <div class="hidden xl:block">
                    <x-dashboard.form-save-actions :actions="$arrActions" :form-id="$strFormId" :cancel-href="$strCancelHref" stacked />
                </div>
            </div>
        </details>

        <form id="{{ $strFormId }}" method="POST" action="{{ $isNew ? route('pto.travelTips.store') : route('pto.travelTips.update', $tip) }}" data-travel-tip-form class="flex min-w-0 flex-col gap-6 xl:order-1">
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
                <h2 class="dashboard-panel-title">Tip</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="tip-title" class="form-label">Title <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="tip-title" name="tip_title" type="text" required maxlength="100" value="{{ old('tip_title', $tip->tip_title) }}" placeholder="e.g. Getting here" class="form-input">
                        <p class="form-hint"><span data-char-count-for="tip-title">0</span>/100</p>
                    </div>
                    <div>
                        <label for="tip-icon" class="form-label">Icon <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="tip-icon" name="tip_icon" required class="form-input">
                            @foreach ($iconOptions as $strIcon => $strLabel)
                                <option value="{{ $strIcon }}" @selected(old('tip_icon', $tip->tip_icon) === $strIcon)>{{ $strLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label for="tip-content" class="form-label">Content <span class="text-danger" aria-hidden="true">*</span></label>
                    <textarea id="tip-content" name="tip_content" rows="6" required maxlength="2000" class="form-input">{{ old('tip_content', $tip->tip_content) }}</textarea>
                    <p class="form-hint">Plain text; line breaks are kept. <span data-char-count-for="tip-content">0</span>/2000</p>
                </div>
                <div>
                    <label for="tip-link" class="form-label">Links to</label>
                    <select id="tip-link" name="tip_link_route" class="form-input">
                        <option value="">No link</option>
                        @foreach ($linkOptions as $strRoute => $strLabel)
                            <option value="{{ $strRoute }}" @selected(old('tip_link_route', $tip->tip_link_route) === $strRoute)>{{ $strLabel }}</option>
                        @endforeach
                    </select>
                    <p class="form-hint">Optional. The card links to this existing page instead of repeating its information.</p>
                </div>
            </section>

            <section class="dashboard-panel flex flex-col gap-4">
                <h2 class="dashboard-panel-title">Display</h2>
                <div class="max-w-40">
                    <label for="tip-sort-order" class="form-label">Sort order</label>
                    <input id="tip-sort-order" name="tip_sort_order" type="number" min="0" max="9999" step="1" value="{{ old('tip_sort_order', $tip->tip_sort_order ?? 0) }}" class="form-input">
                    <p class="form-hint">Lower numbers come first.</p>
                </div>
            </section>

            <x-dashboard.form-save-actions :actions="$arrActions" :form-id="$strFormId" :cancel-href="$strCancelHref" />
        </form>
    </div>
</x-layouts.dashboard>
