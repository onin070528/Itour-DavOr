{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO Tourism Directory — category-driven list and map.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $statusTone = fn ($status) => match ($status) {
        'Active', 'PUBLISHED' => 'success',
        'FOR_LGU_REVIEW' => 'info',
        'Pending Review', 'DRAFT', 'FOR_PTO_REVIEW', 'FOR_CORRECTION', 'UNPUBLISHED' => 'warning',
        'Suspended', 'Inactive' => 'danger',
        default => 'neutral',
    };
    $statusLabel = fn ($status) => match ($status) {
        'DRAFT' => 'Draft',
        'FOR_LGU_REVIEW' => 'Waiting for LGU Review',
        'FOR_PTO_REVIEW' => 'For PTO Review',
        'FOR_CORRECTION' => 'Returned to LGU',
        'PUBLISHED' => 'Published',
        'UNPUBLISHED' => 'Unpublished',
        default => $status,
    };

    // The list is filtered and paginated on the server (Pto\DirectoryController::index());
    // every link keeps the active filters and the open tab, and starts again at page 1.
    $strActiveTab = request('tab') === 'map' ? 'map' : 'list';
    $fnDirectoryUrl = fn (array $arrChanges = []) => route('pto.directory.index', array_filter(
        [...$filters, 'tab' => $strActiveTab === 'map' ? 'map' : null, ...$arrChanges],
        fn ($mixValue) => $mixValue !== null && $mixValue !== ''
    ));
    $intUnplottedCount = $mapListings['unplotted'];
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')">
    <x-dashboard.page-header
        title="Tourism Directory"
        description="Every destination, establishment, and Travel & Tours guide registered across the province."
    >
        <x-slot:actions>
            <button type="button" data-modal-open="listing-form-modal" data-modal-mode="add" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                <i class="ti ti-plus" aria-hidden="true"></i>
                Add Listing
            </button>
        </x-slot:actions>
    </x-dashboard.page-header>

    @if ($intReviewCount > 0)
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-md border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning">
            <p class="flex items-center gap-2 font-semibold"><i class="ti ti-clipboard-list" aria-hidden="true"></i> {{ $intReviewCount }} destination {{ \Illuminate\Support\Str::plural('listing', $intReviewCount) }} waiting for your review.</p>
            <a href="{{ route('pto.destinationReviews.index') }}" class="rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">Review listings</a>
        </div>
    @endif

    @if ($arrPendingPhotoCounts !== [])
        @php
            $intPendingPhotos = array_sum($arrPendingPhotoCounts);
            $intPendingPhotoListings = count($arrPendingPhotoCounts);
        @endphp
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-md border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning" data-pending-photo-total="{{ $intPendingPhotos }}">
            <p class="flex items-center gap-2 font-semibold"><i class="ti ti-camera" aria-hidden="true"></i> {{ $intPendingPhotos }} {{ Str::plural('photo', $intPendingPhotos) }} on {{ $intPendingPhotoListings }} {{ Str::plural('listing', $intPendingPhotoListings) }} awaiting your approval.</p>
            <a href="{{ route('pto.directory.index', ['photos' => 'pending']) }}" class="rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">Show these listings</a>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-[240px_1fr]" data-tab-sync-scope="tab">
        {{-- Categories panel: data-driven from tblcategories — adding/renaming a
             category here needs no template or JS change. --}}
        <nav class="flex flex-col gap-1 rounded-md border border-sand-200 bg-sand-0 p-3" aria-label="Categories">
            <p class="px-2 pb-1 text-xs font-bold tracking-widest text-sand-500 uppercase">Categories</p>
            <a href="{{ $fnDirectoryUrl(['category' => null]) }}" @if ($filters['category'] === null) aria-current="true" @endif @class(['flex items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm font-semibold', 'bg-primary-50 text-primary-700' => $filters['category'] === null, 'text-sand-700 hover:bg-sand-50' => $filters['category'] !== null])>
                <span>All</span>
                <span class="text-xs text-sand-500">{{ $intAllListingsCount }}</span>
            </a>
            @foreach ($categories as $category)
                <a href="{{ $fnDirectoryUrl(['category' => $category->cat_id]) }}" @if ($filters['category'] === $category->cat_id) aria-current="true" @endif @class(['flex items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm font-semibold', 'bg-primary-50 text-primary-700' => $filters['category'] === $category->cat_id, 'text-sand-700 hover:bg-sand-50' => $filters['category'] !== $category->cat_id])>
                    <span>{{ $category->cat_name }}</span>
                    <span class="text-xs text-sand-500">{{ $categoryCounts[$category->cat_id] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        {{-- min-w-0: the wide table scrolls inside its own box instead of widening the page. --}}
        <div class="min-w-0">
            <div data-tabs data-tab-sync="tab" class="flex items-center gap-1 border-b border-sand-200">
                @foreach (['list' => ['ti-list', 'List'], 'map' => ['ti-map', 'Map']] as $strTab => [$strIcon, $strTabLabel])
                    <button type="button" data-tab-target="{{ $strTab }}" aria-selected="{{ $strActiveTab === $strTab ? 'true' : 'false' }}" @class(['border-b-2 px-3 py-2.5 text-sm font-semibold', 'border-primary-700 text-primary-700' => $strActiveTab === $strTab, 'border-transparent text-sand-500' => $strActiveTab !== $strTab])>
                        <i class="ti {{ $strIcon }}" aria-hidden="true"></i> {{ $strTabLabel }}
                    </button>
                @endforeach
            </div>

            {{-- Filters: a plain GET form, so the list is filtered and paged on the server and
                 every filter lives in the URL (refresh, Back, and returning from an action keep it).
                 Changing a filter starts again at page 1. --}}
            <form method="GET" action="{{ route('pto.directory.index') }}" role="search" aria-label="Filter the directory" class="mt-4 flex flex-col gap-3 rounded-md border border-sand-200 bg-sand-0 p-4 lg:flex-row lg:flex-wrap lg:items-center">
                <input type="hidden" name="tab" value="{{ $strActiveTab }}" data-active-tab-input="tab">
                @if ($filters['category'] !== null)
                    <input type="hidden" name="category" value="{{ $filters['category'] }}">
                @endif
                <div class="flex flex-1 items-center gap-2 rounded-sm border border-sand-300 bg-sand-50 px-3 py-2 lg:min-w-64">
                    <i class="ti ti-search text-sand-500" aria-hidden="true"></i>
                    <label for="directory-search" class="sr-only">Search by name, municipality, or owner</label>
                    <input id="directory-search" name="q" type="search" value="{{ $filters['q'] }}" maxlength="100" placeholder="Search by name, municipality, or owner..." class="w-full border-0 bg-transparent text-sm text-sand-900 placeholder:text-sand-500 focus:outline-none">
                </div>
                <label for="directory-municipality" class="sr-only">Municipality</label>
                <select id="directory-municipality" name="municipality" data-auto-submit class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-700">
                    <option value="">All Municipalities</option>
                    @foreach ($municipalities as $m)
                        <option value="{{ $m->mun_id }}" @selected($filters['municipality'] === $m->mun_id)>{{ $m->mun_name }}</option>
                    @endforeach
                </select>
                <label for="directory-status" class="sr-only">Status</label>
                <select id="directory-status" name="status" data-auto-submit class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-700">
                    <option value="">All Statuses</option>
                    @foreach ($statusFilters as $strStatusValue => $strStatusText)
                        <option value="{{ $strStatusValue }}" @selected($filters['status'] === $strStatusValue)>{{ $strStatusText }}</option>
                    @endforeach
                </select>
                <label for="directory-photos" class="sr-only">Photos</label>
                <select id="directory-photos" name="photos" data-auto-submit class="rounded-sm border border-sand-300 bg-sand-50 px-3 py-2.5 text-sm text-sand-700">
                    <option value="">Any photo state</option>
                    <option value="pending" @selected($filters['photos'] === 'pending')>Photos awaiting approval</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="btn-primary justify-center">
                        <i class="ti ti-search" aria-hidden="true"></i>
                        Search
                    </button>
                    <a href="{{ route('pto.directory.index', $strActiveTab === 'map' ? ['tab' => 'map'] : []) }}" class="rounded-sm border border-sand-300 px-3 py-2.5 text-sm font-semibold text-sand-700 hover:border-primary-300">
                        Reset
                    </a>
                </div>
            </form>

            <div data-tab-panel="list" @class(['mt-4', 'hidden' => $strActiveTab !== 'list'])>
                <p class="text-xs text-sand-500" role="status">
                    {{ number_format($listings->total()) }} {{ $blnIsFiltered ? 'matching' : '' }} {{ \Illuminate\Support\Str::plural('listing', $listings->total()) }}@if ($blnIsFiltered) of {{ number_format($intAllListingsCount) }}@endif
                </p>

                <div class="mt-3 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
                    <table class="w-full min-w-[860px] border-collapse text-sm">
                        <thead>
                            <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                                <th class="px-4 py-3">Name</th>
                                <th class="px-4 py-3">Category</th>
                                <th class="px-4 py-3">Owner / License No.</th>
                                <th class="px-4 py-3">Municipality</th>
                                <th class="px-4 py-3">Contact</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">QR</th>
                                <th class="px-4 py-3">Photo Last Updated</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sand-100">
                            @foreach ($listings as $listing)
                                @php
                                    $isGuide = $listing->isTourGuide();
                                    $isDestination = $listing->isDestinationOnly();
                                    $editValues = [
                                        'name' => $listing->lst_name,
                                        'cat_id' => $listing->cat_id,
                                        // A destination's lst_type is its destination type, kept off the establishment Type select.
                                        'type' => $isDestination ? '' : $listing->lst_type,
                                        'destination_type' => $isDestination ? $listing->lst_type : '',
                                        'managing_level' => $isDestination ? $listing->managingLevel()->value : '',
                                        'visitor_information' => $isDestination ? $listing->lst_visitor_information : '',
                                        'entrance_fee' => $isDestination ? $listing->lst_entrance_fee : '',
                                        'how_to_get_there' => $listing->lst_how_to_get_there,
                                        'what_to_bring' => $listing->lst_what_to_bring,
                                        'safety_rules' => $listing->lst_safety_rules,
                                        'best_time' => $listing->lst_best_time,
                                        'owner_name' => $listing->lst_owner_name,
                                        'municipality' => $listing->lst_municipality,
                                        'barangay' => $listing->lst_barangay,
                                        'lat' => $listing->lst_lat,
                                        'lng' => $listing->lst_lng,
                                        'description' => $listing->lst_description,
                                        'contact_office' => $listing->lst_contact_office,
                                        'contact_phone' => $listing->lst_contact_phone,
                                        'email' => $listing->lst_email,
                                        'website' => $listing->lst_website,
                                        // lst_hours is saved as "8:00 AM - 5:00 PM"; older free-text values leave the time inputs empty.
                                        'opening_time' => preg_match('/^(\d{1,2}:\d{2} [AP]M) - (\d{1,2}:\d{2} [AP]M)$/', (string) $listing->lst_hours, $arrHoursMatch) ? date('H:i', strtotime($arrHoursMatch[1])) : '',
                                        'closing_time' => isset($arrHoursMatch[2]) ? date('H:i', strtotime($arrHoursMatch[2])) : '',
                                        'license_number' => $listing->lst_license_number,
                                        'category_note' => $listing->lst_category_note,
                                    ];
                                @endphp
                                <tr data-status="{{ $listing->lst_status }}" class="hover:bg-sand-50">
                                    <td class="px-4 py-3 font-medium text-sand-900">
                                        {{ $listing->lst_name }}
                                        @if ($intPhotoCount = $arrPendingPhotoCounts[$listing->lst_id] ?? 0)
                                            <a href="{{ route('pto.images.manage', $listing) }}#photo-review" class="mt-1 flex w-fit items-center gap-1 rounded-sm bg-warning-bg px-1.5 py-0.5 text-[11px] font-semibold text-warning-strong" data-pending-photos="{{ $intPhotoCount }}">
                                                <i class="ti ti-camera" aria-hidden="true"></i>
                                                {{ $intPhotoCount }} {{ Str::plural('photo', $intPhotoCount) }} to approve
                                            </a>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sand-700">
                                        {{ $listing->categoryRecord?->cat_name }}
                                        @if ($listing->lst_type)
                                            <span class="ml-1 rounded-sm bg-sand-100 px-1.5 py-0.5 text-[11px] text-sand-600">{{ $listing->lst_type }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sand-700">{{ $isGuide ? $listing->lst_license_number : $listing->lst_owner_name }}</td>
                                    <td class="px-4 py-3 text-sand-700">{{ $listing->lst_municipality }}</td>
                                    <td class="px-4 py-3 text-sand-700">{{ $listing->lst_contact_phone }}</td>
                                    <td class="px-4 py-3"><x-dashboard.status-badge :tone="$statusTone($listing->lst_status)">{{ $listing->lst_status }}</x-dashboard.status-badge></td>
                                    <td class="px-4 py-3">
                                        <x-dashboard.qr-cell :listing="$listing" />
                                    </td>
                                    <td class="px-4 py-3 text-sand-700">{{ $listing->publishedPhotoLastUpdatedAt()?->format('M j, Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="relative inline-block">
                                            <button type="button" data-dropdown-toggle class="text-sand-500 hover:text-sand-800" aria-label="Actions for {{ $listing->lst_name }}">
                                                <i class="ti ti-dots-vertical" aria-hidden="true"></i>
                                            </button>
                                            <div data-dropdown-menu class="absolute right-0 z-10 mt-1 hidden w-44 rounded-md border border-sand-200 bg-sand-0 py-1 shadow-md">
                                                <button type="button" data-modal-open="listing-view-{{ $listing->lst_id }}" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50">
                                                    <i class="ti ti-eye" aria-hidden="true"></i> View Details
                                                </button>
                                                <a href="{{ route('pto.images.manage', $listing) }}" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50">
                                                    <i class="ti ti-photo" aria-hidden="true"></i> Manage Photos
                                                </a>
                                                @unless ($listing->lst_category === 'destinations')
                                                    <a href="{{ route('listings.show', $listing) }}" target="_blank" rel="noopener" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50">
                                                        <i class="ti ti-external-link" aria-hidden="true"></i> Preview as Public
                                                    </a>
                                                    @if ($listing->isAwaitingPtoDecision())
                                                        <a href="{{ route('pto.destinationReviews.show', $listing) }}" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs font-semibold text-primary-700 hover:bg-sand-50">
                                                            <i class="ti ti-clipboard-check" aria-hidden="true"></i> Review Listing
                                                        </a>
                                                    @endif
                                                    @if ($listing->lst_status === 'FOR_PTO_REVIEW')
                                                        <form data-submit-once method="POST" action="{{ route('pto.directory.publish', $listing) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button
                                                                type="button"
                                                                data-confirm-trigger
                                                                data-confirm-title="Publish {{ $listing->lst_name }}?"
                                                                data-confirm-message="This makes the listing publicly visible immediately."
                                                                data-confirm-label="Publish"
                                                                data-confirm-tone="success"
                                                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50"
                                                            >
                                                                <i class="ti ti-circle-check" aria-hidden="true"></i> Publish
                                                            </button>
                                                        </form>
                                                        <button type="button" data-modal-open="return-to-lgu-{{ $listing->lst_id }}" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-warning-strong hover:bg-warning-bg">
                                                            <i class="ti ti-arrow-back-up" aria-hidden="true"></i> Return to LGU
                                                        </button>
                                                    @elseif ($listing->lst_status === 'PUBLISHED')
                                                        <button type="button" data-modal-open="unpublish-{{ $listing->lst_id }}" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-danger hover:bg-danger-bg">
                                                            <i class="ti ti-eye-off" aria-hidden="true"></i> Unpublish
                                                        </button>
                                                    @endif
                                                @else
                                                    {{-- Destination-only records (Objective 3, D3/D10): reviewed on the review screen; a PTO-managed Draft is moved into review by the PTO. --}}
                                                    @if ($listing->isAwaitingPtoDecision())
                                                        <a href="{{ route('pto.destinationReviews.show', $listing) }}" class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs font-semibold text-primary-700 hover:bg-sand-50">
                                                            <i class="ti ti-clipboard-check" aria-hidden="true"></i> Review Listing
                                                        </a>
                                                    @endif
                                                    @if ($listing->isManagedByPto() && in_array($listing->lst_status, ['DRAFT', \App\Models\Listing::STATUS_FOR_CORRECTION], true))
                                                        <form data-submit-once method="POST" action="{{ route('pto.directory.submit', $listing) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button
                                                                type="button"
                                                                data-confirm-trigger
                                                                data-confirm-title="Submit {{ $listing->lst_name }} for review?"
                                                                data-confirm-message="It moves to Pending Review. It is not public until you Approve &amp; Publish it on the review screen."
                                                                data-confirm-label="Submit for review"
                                                                data-confirm-tone="success"
                                                                class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50"
                                                            >
                                                                <i class="ti ti-send" aria-hidden="true"></i> Submit for Review
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endunless
                                                <button
                                                    type="button"
                                                    data-modal-open="listing-form-modal"
                                                    data-edit-trigger="listing-form-modal"
                                                    data-edit-values="{{ json_encode($editValues) }}"
                                                    data-edit-action="{{ route('pto.directory.update', $listing) }}"
                                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50"
                                                >
                                                    <i class="ti ti-pencil" aria-hidden="true"></i> Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    data-modal-open="status-form-modal"
                                                    data-edit-trigger="status-form-modal"
                                                    data-edit-values="{{ json_encode(['status' => $listing->lst_status]) }}"
                                                    data-edit-action="{{ route('pto.directory.updateStatus', $listing) }}"
                                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-sand-700 hover:bg-sand-50"
                                                >
                                                    <i class="ti ti-toggle-right" aria-hidden="true"></i> Change Status
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @foreach ($listings as $listing)
                    <x-dashboard.modal id="listing-view-{{ $listing->lst_id }}" :title="$listing->lst_name">
                        <dl class="flex flex-col gap-3 text-sm">
                            <div><dt class="text-xs font-semibold text-sand-500 uppercase">Category</dt><dd class="text-sand-800">{{ $listing->categoryRecord?->cat_name }} @if ($listing->lst_type) · {{ $listing->lst_type }} @endif</dd></div>
                            @if ($listing->lst_category_note)
                                <div><dt class="text-xs font-semibold text-sand-500 uppercase">Category Note</dt><dd class="text-sand-800">{{ $listing->lst_category_note }}</dd></div>
                            @endif
                            @if ($listing->isTourGuide())
                                <div><dt class="text-xs font-semibold text-sand-500 uppercase">License No.</dt><dd class="text-sand-800">{{ $listing->lst_license_number }}</dd></div>
                                <div><dt class="text-xs font-semibold text-sand-500 uppercase">Accreditation Status</dt><dd class="text-sand-800">{{ $listing->lst_accreditation_status }}</dd></div>
                            @else
                                <div><dt class="text-xs font-semibold text-sand-500 uppercase">Owner</dt><dd class="text-sand-800">{{ $listing->lst_owner_name }}</dd></div>
                                <div><dt class="text-xs font-semibold text-sand-500 uppercase">Location</dt><dd class="text-sand-800">{{ $listing->lst_barangay }}, {{ $listing->lst_municipality }}</dd></div>
                                @if ($listing->isDestinationOnly() && $listing->lst_accreditation_status)
                                    <div><dt class="text-xs font-semibold text-sand-500 uppercase">Accreditation Status</dt><dd class="text-sand-800">{{ $listing->lst_accreditation_status }}</dd></div>
                                @endif
                            @endif
                            <div><dt class="text-xs font-semibold text-sand-500 uppercase">Contact</dt><dd class="text-sand-800">{{ $listing->lst_contact_office }} · {{ $listing->lst_contact_phone }}</dd></div>
                            <div><dt class="text-xs font-semibold text-sand-500 uppercase">Status</dt><dd><x-dashboard.status-badge :tone="$statusTone($listing->lst_status)">{{ $statusLabel($listing->lst_status) }}</x-dashboard.status-badge></dd></div>
                            <div><dt class="text-xs font-semibold text-sand-500 uppercase">Photo Last Updated</dt><dd class="text-sand-800">{{ $listing->publishedPhotoLastUpdatedAt()?->format('M j, Y') ?? '—' }}</dd></div>
                            <div><dt class="text-xs font-semibold text-sand-500 uppercase">Description</dt><dd class="text-sand-800">{{ $listing->lst_description }}</dd></div>
                        </dl>
                    </x-dashboard.modal>

                    @if ($listing->lst_category !== 'destinations' && $listing->lst_status === 'FOR_PTO_REVIEW')
                        <x-dashboard.modal id="return-to-lgu-{{ $listing->lst_id }}" title="Return to LGU">
                            <form data-submit-once id="return-to-lgu-form-{{ $listing->lst_id }}" method="POST" action="{{ route('pto.directory.returnToLgu', $listing) }}" class="flex flex-col gap-3">
                                @csrf
                                @method('PATCH')
                                <label for="return-to-lgu-reason-{{ $listing->lst_id }}" class="text-xs font-semibold text-sand-700">Reason <span class="text-danger" aria-hidden="true">*</span></label>
                                <textarea id="return-to-lgu-reason-{{ $listing->lst_id }}" name="reason" rows="3" required placeholder="What does the LGU need to fix?" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
                            </form>
                            <x-slot:footer>
                                <button type="button" data-modal-close class="btn-secondary">Cancel</button>
                                <button type="submit" form="return-to-lgu-form-{{ $listing->lst_id }}" class="btn-warning bg-warning-bg px-4 py-2 text-sm">Return to LGU</button>
                            </x-slot:footer>
                        </x-dashboard.modal>
                    @endif

                    @if ($listing->lst_category !== 'destinations' && $listing->lst_status === 'PUBLISHED')
                        <x-dashboard.modal id="unpublish-{{ $listing->lst_id }}" title="Unpublish Listing">
                            <form data-submit-once id="unpublish-form-{{ $listing->lst_id }}" method="POST" action="{{ route('pto.directory.unpublish', $listing) }}" class="flex flex-col gap-3">
                                @csrf
                                @method('PATCH')
                                <p class="text-sm text-sand-700">This takes the listing off the public site immediately. It stays unpublished until resubmitted and published again.</p>
                                <label for="unpublish-reason-{{ $listing->lst_id }}" class="text-xs font-semibold text-sand-700">Reason <span class="text-danger" aria-hidden="true">*</span></label>
                                <textarea id="unpublish-reason-{{ $listing->lst_id }}" name="reason" rows="3" required placeholder="Why is this being unpublished?" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
                            </form>
                            <x-slot:footer>
                                <button type="button" data-modal-close class="btn-secondary">Cancel</button>
                                <button type="submit" form="unpublish-form-{{ $listing->lst_id }}" class="rounded-sm bg-danger px-4 py-2 text-sm font-semibold text-sand-0 hover:opacity-90">Unpublish</button>
                            </x-slot:footer>
                        </x-dashboard.modal>
                    @endif

                    {{-- PTO is read-only for QR codes: view, print, download — no on/off switch. --}}
                    <x-dashboard.qr-modal :listing="$listing" />
                @endforeach

                @if ($listings->isEmpty())
                    <x-dashboard.empty-state
                        class="mt-3"
                        icon="ti-list-details"
                        :title="$blnIsFiltered ? 'No listings match your filters' : 'No listings yet'"
                        :description="$blnIsFiltered ? 'Try a different search, category, municipality, or status.' : 'Add a listing to start the directory.'"
                    />
                    @if ($blnIsFiltered)
                        <p class="mt-3 text-center"><a href="{{ route('pto.directory.index') }}" class="text-sm font-semibold text-primary-700 hover:text-primary-900">Clear all filters</a></p>
                    @endif
                @endif

                <x-public-pagination :paginator="$listings" />
            </div>

            <div data-tab-panel="map" @class(['mt-4', 'hidden' => $strActiveTab !== 'map'])>
                <div class="relative h-[560px] overflow-hidden rounded-md border border-sand-200 bg-sand-100">
                    <div class="absolute inset-0">
                        <div
                            id="tourism-map"
                            class="h-full w-full"
                            data-mapbox-token="{{ \App\Support\MapboxToken::browserToken() }}"
                            data-mapbox-center-lat="7.0"
                            data-mapbox-center-lng="126.3"
                        ></div>
                    </div>

                    <div class="absolute top-3 left-3 z-10 flex flex-wrap gap-2">
                        <div class="inline-flex overflow-hidden rounded-sm border border-sand-300 bg-sand-0 text-xs font-semibold shadow-sm" role="group" aria-label="Map view">
                            <button type="button" data-tourism-map-style="satellite" aria-pressed="true" class="cursor-pointer px-3 py-2 text-sand-700 transition-colors aria-pressed:bg-primary-700 aria-pressed:text-sand-0">
                                <i class="ti ti-satellite" aria-hidden="true"></i> Satellite
                            </button>
                            <button type="button" data-tourism-map-style="streets" aria-pressed="false" class="cursor-pointer border-l border-sand-300 px-3 py-2 text-sand-700 transition-colors aria-pressed:bg-primary-700 aria-pressed:text-sand-0">
                                <i class="ti ti-map" aria-hidden="true"></i> Streets
                            </button>
                            <button type="button" data-tourism-map-style="3d" aria-pressed="false" class="cursor-pointer border-l border-sand-300 px-3 py-2 text-sand-700 transition-colors aria-pressed:bg-primary-700 aria-pressed:text-sand-0">
                                <i class="ti ti-building-skyscraper" aria-hidden="true"></i> 3D
                            </button>
                        </div>
                    </div>

                    <p id="tourism-map-status" class="absolute inset-x-0 bottom-0 z-10 bg-sand-0/90 px-4 py-2 text-xs text-sand-600" hidden></p>

                    <script type="application/json" id="tourism-map-data">@json($mapListings['pins'])</script>
                    <x-municipality-fare-data />
                </div>
                <p class="mt-2 text-xs text-sand-500">
                    <i class="ti ti-map-pin text-primary-700" aria-hidden="true"></i>
                    The map shows {{ $blnIsFiltered ? 'every listing matching the current filters' : 'every listing' }} ({{ number_format($mapListings['pins']->count()) }} {{ Str::plural('pin', $mapListings['pins']->count()) }}), on all pages of the list.
                </p>
                @if ($intUnplottedCount > 0)
                    <p class="mt-1 text-xs text-sand-500">
                        <i class="ti ti-info-circle text-primary-700" aria-hidden="true"></i>
                        {{ $intUnplottedCount }} {{ Str::plural('listing', $intUnplottedCount) }} without coordinates — including every Tour Guide, which is list-only — {{ $intUnplottedCount === 1 ? 'is' : 'are' }} not shown on the map.
                    </p>
                @endif
            </div>
        </div>
    </div>

    {{-- Shared Add / Edit modal --}}
    <x-dashboard.modal id="listing-form-modal" title="Directory Listing" max-width="max-w-2xl">
        <form
            id="listing-form"
            method="POST"
            action="{{ route('pto.directory.store') }}"
            data-default-action="{{ route('pto.directory.store') }}"
            data-default-method="POST"
            class="flex flex-col gap-4"
        >
            @csrf
            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Name <span class="text-danger" aria-hidden="true">*</span></label>
                <input name="name" type="text" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Category <span class="text-danger" aria-hidden="true">*</span></label>
                    <select name="cat_id" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                        @foreach ($categories as $category)
                            <option value="{{ $category->cat_id }}" data-category-name="{{ $category->cat_name }}">{{ $category->cat_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-show-when="establishment" class="hidden">
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Type <span class="text-danger" aria-hidden="true">*</span></label>
                    <x-dashboard.establishment-type-select :categories="$categories" />
                </div>
            </div>

            {{-- Destination-only fields (Objective 3): shown only for Tourist Destinations and ignored by the server otherwise. --}}
            <div data-show-when="destination" class="hidden flex flex-col gap-3">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-sand-700">Destination Type</label>
                        <select name="destination_type" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                            <option value="">Not set</option>
                            @foreach (config('tourism_directory.destination_types') as $strDestinationType)
                                <option value="{{ $strDestinationType }}">{{ $strDestinationType }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-sand-700">Managed By</label>
                        <select name="managing_level" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                            @foreach (\App\Enums\ManagingLevel::cases() as $objManagingLevel)
                                <option value="{{ $objManagingLevel->value }}">{{ $objManagingLevel->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="text-xs text-sand-500">The LGU of the municipality edits and submits an LGU-managed destination; a PTO-managed one is edited and submitted by the PTO. The Contact Office below is shown as the destination's managing office.</p>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Visitor Information</label>
                    <textarea name="visitor_information" rows="3" maxlength="5000" placeholder="Permits, what to bring, safety reminders" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Entrance Fee</label>
                    <input name="entrance_fee" type="text" maxlength="255" placeholder="e.g. PHP 50 adults, PHP 20 children" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
            </div>

            {{-- Visitor Guide: required for a destination, optional for an establishment (server-enforced); not for a tour guide. --}}
            <div data-hide-when="guide" class="flex flex-col gap-3">
                <p class="text-xs text-sand-500">Visitor guide: required for tourist destinations, optional for establishments.</p>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">How to Get There</label>
                    <textarea name="how_to_get_there" rows="3" maxlength="2000" placeholder="Routes, transport, travel time from the town center" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">What to Bring</label>
                    <textarea name="what_to_bring" rows="2" maxlength="2000" placeholder="Water, sunscreen, extra clothes" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Rules and Safety</label>
                    <textarea name="safety_rules" rows="2" maxlength="2000" placeholder="Rules, restricted areas, safety reminders" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Best Time to Visit</label>
                    <input name="best_time" type="text" maxlength="255" placeholder="e.g. March to May, early morning" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div data-show-when="others" class="hidden">
                <label class="mb-1 block text-xs font-semibold text-sand-700">Category Note <span class="text-danger" aria-hidden="true">*</span></label>
                <input name="category_note" type="text" placeholder="Describe this category" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
            </div>

            <div data-show-when="guide-or-destination" class="hidden grid grid-cols-2 gap-3">
                <div data-show-when="guide" class="hidden">
                    <label class="mb-1 block text-xs font-semibold text-sand-700">License No. <span class="text-danger" aria-hidden="true">*</span></label>
                    <input name="license_number" type="text" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div data-hide-when="guide" class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Owner / Manager <span class="text-danger" aria-hidden="true">*</span></label>
                    <input name="owner_name" type="text" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Barangay <span class="text-danger" aria-hidden="true">*</span></label>
                    {{-- Options are filled from the chosen municipality (see initBarangayDropdown in dashboard.js). --}}
                    <select name="barangay" data-barangay-options="{{ json_encode($barangaysByMunicipality) }}" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                        <option value="">Select barangay</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Municipality <span class="text-danger" aria-hidden="true">*</span></label>
                <select name="municipality" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                    @foreach ($municipalities as $m)
                        <option value="{{ $m->mun_name }}">{{ $m->mun_name }}</option>
                    @endforeach
                </select>
            </div>

            <div data-hide-when="guide" class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Latitude <span class="text-xs font-normal text-sand-500">(optional)</span></label>
                    <input id="listing-form-lat" name="lat" type="text" inputmode="decimal" placeholder="e.g. 6.9578" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Longitude <span class="text-xs font-normal text-sand-500">(optional)</span></label>
                    <input id="listing-form-lng" name="lng" type="text" inputmode="decimal" placeholder="e.g. 126.2478" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
            </div>

            <x-dashboard.location-picker data-hide-when="guide" latitude-input="listing-form-lat" longitude-input="listing-form-lng" />

            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Description <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea name="description" rows="3" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Contact Office <span class="text-danger" aria-hidden="true">*</span></label>
                    <input name="contact_office" type="text" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Contact Phone <span class="text-danger" aria-hidden="true">*</span></label>
                    <input name="contact_phone" type="text" inputmode="numeric" autocomplete="tel" maxlength="16" data-contact-number placeholder="e.g. 0998 598 7121" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div data-hide-when="guide" class="grid grid-cols-3 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Email <span class="text-danger" aria-hidden="true">*</span></label>
                    <input name="email" type="email" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Website <span class="text-xs font-normal text-sand-500">(optional)</span></label>
                    <input name="website" type="text" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Opening Hours <span class="text-danger" aria-hidden="true">*</span></label>
                    <div class="flex items-center gap-1">
                        <input name="opening_time" type="time" aria-label="Opening time" class="w-full rounded-sm border border-sand-300 px-2 py-2 text-sm">
                        <span class="text-xs text-sand-500">to</span>
                        <input name="closing_time" type="time" aria-label="Closing time" class="w-full rounded-sm border border-sand-300 px-2 py-2 text-sm">
                    </div>
                </div>
            </div>
        </form>

        <x-slot:footer>
            <button type="button" data-modal-close class="btn-secondary">Cancel</button>
            <button type="submit" form="listing-form" class="btn-primary">Save Listing</button>
        </x-slot:footer>
    </x-dashboard.modal>

    {{-- Shared Change Status modal: always requires a reason, which OperationLogger writes to the audit trail.
         Which changes are allowed depends on the record's current status (Listing::statusChangeOptions()) and
         is enforced on the server; nothing here publishes a record (Objective 3, D3). --}}
    <x-dashboard.modal id="status-form-modal" title="Change Status">
        <form data-submit-once id="status-form" method="POST" class="flex flex-col gap-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Status <span class="text-danger" aria-hidden="true">*</span></label>
                <select name="status" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                    <option value="Suspended">Suspended</option>
                    <option value="Archived">Archived</option>
                    <option value="DRAFT">Return to Draft (restore archived record / reinstate suspended destination)</option>
                </select>
                <p class="mt-1 text-xs text-sand-500">A record returned to Draft must be submitted and approved again before it is public. Archived destinations and establishments can only return to Draft; other establishments can be suspended or archived. A restored establishment keeps its QR code, but QR check-in stays off until its LGU or establishment account switches it on.</p>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Reason <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea name="reason" rows="3" required placeholder="Why is this status changing?" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
            </div>
        </form>

        <x-slot:footer>
            <button type="button" data-modal-close class="btn-secondary">Cancel</button>
            <button type="submit" form="status-form" class="btn-primary">Save Status</button>
        </x-slot:footer>
    </x-dashboard.modal>
</x-layouts.dashboard>
