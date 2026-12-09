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

    <div class="mt-3">
        <x-dashboard.page-header
            :title="$isNew ? 'Add Travel Tip' : 'Edit '.$tip->tip_title"
            description="A short card that opens to show its text. It can also link to an existing page, such as Emergency Hotlines."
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

    <form method="POST" action="{{ $isNew ? route('pto.travelTips.store') : route('pto.travelTips.update', $tip) }}" class="mt-6 flex max-w-3xl flex-col gap-6">
        @csrf
        @unless ($isNew)
            @method('PUT')
        @endunless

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
                <p class="form-hint">Plain text. Line breaks are kept. <span data-char-count-for="tip-content">0</span>/2000</p>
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
            <input type="hidden" name="tip_is_published" value="0">
            <label class="flex items-start gap-2">
                <input type="checkbox" name="tip_is_published" value="1" @checked(old('tip_is_published', $tip->tip_is_published)) class="mt-0.5 h-4 w-4 rounded border-sand-300 text-primary-700 focus:ring-primary-500">
                <span class="text-sm text-sand-800">Published <span class="block text-[11px] text-sand-500">Shown on the Explore page.</span></span>
            </label>
            <div class="max-w-40">
                <label for="tip-sort-order" class="form-label">Sort order</label>
                <input id="tip-sort-order" name="tip_sort_order" type="number" min="0" max="9999" step="1" value="{{ old('tip_sort_order', $tip->tip_sort_order ?? 0) }}" class="form-input">
                <p class="form-hint">Lower numbers come first.</p>
            </div>
        </section>

        <div class="flex items-center gap-2">
            <button type="submit" class="btn-primary">{{ $isNew ? 'Add Travel Tip' : 'Save Travel Tip' }}</button>
            <a href="{{ route('pto.travelTips.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.dashboard>
