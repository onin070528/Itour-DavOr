{{--
    System     : iTOUR - Integrated Tourism Information and Monitoring System
    Purpose    : PTO destination listing review screen — name, description, photos, location, municipality, and tourism
                 details, the proposed changes for a Published listing, and Approve & Publish / Return for Correction.
    Programmer : <name(s)>
    Copyright  : 2026 University of Mindanao. All rights reserved.
--}}
@php
    $blnIsChangeRequest = $listing->hasPendingChanges();
    // An establishment's own change request (QA D2), verified by its LGU, versus LGU-held edits.
    $strChangeSource = $listing->hasEstablishmentChangeRequest()
        ? 'The establishment requested changes to this published listing and the '.$listing->lst_municipality.' LGU verified them.'
        : 'The '.$listing->lst_municipality.' LGU changed this published listing.';
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')">
    <x-dashboard.page-header
        :title="'Review '.$listing->lst_name"
        :description="$blnIsChangeRequest
            ? $strChangeSource.' The published version stays live until you approve the changes.'
            : 'Request to feature this establishment as a tourist destination, submitted by the '.$listing->lst_municipality.' LGU.'"
    >
        <x-slot:actions>
            <a href="{{ route('pto.destinationReviews.index') }}" class="btn-secondary">
                <i class="ti ti-arrow-left" aria-hidden="true"></i>
                All reviews
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6 flex flex-wrap items-center gap-3 rounded-md border border-sand-200 bg-sand-0 px-4 py-3 text-sm">
        <span class="font-semibold text-sand-900">{{ $listing->destinationListingLabel() }}</span>
        @if ($lastSubmission)
            <span class="text-xs text-sand-500">Last submitted by {{ $lastSubmission->user->usr_name ?? '—' }} · {{ $lastSubmission->opl_created_at->format('M j, Y g:i A') }}</span>
        @endif
    </div>

    @if ($listing->lst_review_remarks && ! $blnIsAwaitingDecision)
        <div class="mt-4 rounded-md border border-warning/30 bg-warning-bg px-4 py-3 text-sm text-warning">
            <span class="font-semibold">Your remarks:</span> {{ $listing->lst_review_remarks }}
        </div>
    @endif

    @if ($changeRows->isNotEmpty())
        <section class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
            <h2 class="border-b border-sand-200 px-5 py-4 font-display text-base font-bold text-sand-900">Proposed changes</h2>
            <table class="w-full min-w-[640px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Field</th>
                        <th class="px-4 py-3">Live now</th>
                        <th class="px-4 py-3">Proposed</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($changeRows as $arrRow)
                        <tr>
                            <td class="px-4 py-3 font-medium text-sand-900">{{ $arrRow['label'] }}</td>
                            <td class="px-4 py-3 whitespace-pre-line text-sand-600">{{ $arrRow['current'] }}</td>
                            <td class="px-4 py-3 whitespace-pre-line font-semibold text-sand-900">{{ $arrRow['proposed'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-5 lg:grid-cols-[1fr_320px]">
        <section class="dashboard-panel">
            <h2 class="dashboard-panel-title">{{ $blnIsChangeRequest ? 'Published listing' : 'Listing details' }}</h2>
            <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <dt class="detail-term">Name</dt>
                    <dd class="detail-value">{{ $listing->lst_name }}</dd>
                </div>
                <div>
                    <dt class="detail-term">Category / Type</dt>
                    <dd class="detail-value">{{ $listing->categoryName() }}{{ $listing->lst_type ? ' · '.$listing->lst_type : '' }}</dd>
                </div>
                <div>
                    <dt class="detail-term">Municipality</dt>
                    <dd class="detail-value">{{ $listing->lst_municipality }}</dd>
                </div>
                <div>
                    <dt class="detail-term">Barangay / Address</dt>
                    <dd class="detail-value">{{ $listing->lst_barangay ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="detail-term">Map location</dt>
                    <dd class="detail-value">{{ $listing->lst_lat !== null && $listing->lst_lng !== null ? $listing->lst_lat.', '.$listing->lst_lng : 'Not set' }}</dd>
                </div>
                <div>
                    <dt class="detail-term">Operating hours</dt>
                    <dd class="detail-value">{{ $listing->lst_hours ?: '—' }}</dd>
                </div>
                @if ($listing->isDestinationOnly())
                    <div>
                        <dt class="detail-term">Entrance fee</dt>
                        <dd class="detail-value">{{ $listing->lst_entrance_fee ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="detail-term">Managed by</dt>
                        <dd class="detail-value">{{ $listing->managingLevel()->label() }}{{ $listing->lst_contact_office ? ' · '.$listing->lst_contact_office : '' }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="detail-term">Contact</dt>
                    <dd class="detail-value">{{ collect([$listing->lst_contact_phone, $listing->lst_email])->filter()->implode(' · ') ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="detail-term">Website / Social media</dt>
                    <dd class="detail-value">{{ $listing->lst_website ?: '—' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="detail-term">Description</dt>
                    <dd class="detail-value whitespace-pre-line">{{ $listing->lst_description ?: '—' }}</dd>
                </div>
                @if ($listing->isDestinationOnly())
                    <div class="sm:col-span-2">
                        <dt class="detail-term">Visitor information</dt>
                        <dd class="detail-value whitespace-pre-line">{{ $listing->lst_visitor_information ?: '—' }}</dd>
                    </div>
                    @foreach ([
    ['lst_how_to_get_there', 'How to get there'],
    ['lst_what_to_bring', 'What to bring'],
    ['lst_safety_rules', 'Rules and safety'],
    ['lst_best_time', 'Best time to visit'],
] as [$strGuideColumn, $strGuideLabel])
                        <div class="sm:col-span-2">
                            <dt class="detail-term">{{ $strGuideLabel }}</dt>
                            <dd class="detail-value whitespace-pre-line">{{ $listing->{$strGuideColumn} ?: '—' }}</dd>
                        </div>
                    @endforeach
                @endif
            </dl>
        </section>

        <aside class="flex flex-col gap-5">
            @if ($blnIsAwaitingDecision)
                <section class="dashboard-panel">
                    <h2 class="dashboard-panel-title">Decision</h2>
                    <div class="mt-4 flex flex-col gap-2">
                        <form data-submit-once method="POST" action="{{ route('pto.directory.publish', $listing) }}">
                            @csrf
                            @method('PATCH')
                            <button
                                type="button"
                                data-confirm-trigger
                                data-confirm-title="{{ $blnIsChangeRequest ? 'Approve the changes to '.$listing->lst_name.'?' : 'Approve & publish '.$listing->lst_name.'?' }}"
                                data-confirm-message="{{ $blnIsChangeRequest ? 'The proposed changes replace the live content on the public site immediately.' : 'This makes the listing publicly visible as a tourist destination immediately.' }}"
                                data-confirm-label="Approve &amp; Publish"
                                data-confirm-tone="success"
                                class="btn-primary w-full justify-center"
                            >
                                <i class="ti ti-circle-check" aria-hidden="true"></i>
                                Approve &amp; Publish
                            </button>
                        </form>
                        <button type="button" data-modal-open="return-for-correction-modal" class="btn-warning w-full px-4 py-2.5 text-sm">
                            <i class="ti ti-arrow-back-up" aria-hidden="true"></i>
                            Return for Correction
                        </button>
                    </div>
                </section>
            @endif

            <section class="dashboard-panel">
                <h2 class="dashboard-panel-title">Photos</h2>
                @if ($publishedImages->isEmpty())
                    <p class="mt-3 text-sm text-sand-500">No approved photos yet.</p>
                @else
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach ($publishedImages as $objImage)
                            <img src="{{ route('establishmentImages.file', [$objImage->img_id, 'thumbnail']) }}" alt="{{ $objImage->img_alt_text ?? '' }}" loading="lazy" class="h-24 w-full rounded-sm object-cover">
                        @endforeach
                    </div>
                @endif
                {{-- Establishment photos the LGU verified are published together with Approve & Publish (QA P2). --}}
                @if ($verifiedImages->isNotEmpty())
                    <p class="mt-4 text-xs font-semibold tracking-wide text-sand-500 uppercase">Verified by the LGU — published when you approve</p>
                    <div class="mt-2 grid grid-cols-2 gap-2" data-verified-photos>
                        @foreach ($verifiedImages as $objImage)
                            <figure>
                                <img src="{{ route('establishmentImages.file', [$objImage->img_id, 'thumbnail']) }}" alt="{{ $objImage->img_alt_text ?? '' }}" loading="lazy" class="h-24 w-full rounded-sm object-cover">
                                @if ($objImage->img_replaces_id)
                                    <figcaption class="mt-0.5 text-[11px] text-sand-500">Replaces a published photo</figcaption>
                                @endif
                            </figure>
                        @endforeach
                    </div>
                @endif
                @php($intOtherPendingImages = $pendingImageCount - $verifiedImages->count())
                @if ($intOtherPendingImages > 0)
                    <p class="mt-3 text-xs text-sand-500">{{ $intOtherPendingImages }} more {{ \Illuminate\Support\Str::plural('photo', $intOtherPendingImages) }} waiting for photo approval.</p>
                @endif
                @if ($intPhotosToApprove > 0)
                    <a href="{{ route('pto.images.manage', $listing) }}#photo-review" class="mt-3 block text-xs font-semibold text-warning-strong hover:underline">Decide on {{ $intPhotosToApprove }} {{ \Illuminate\Support\Str::plural('photo', $intPhotosToApprove) }} individually</a>
                @endif
                <a href="{{ route('pto.images.manage', $listing) }}" class="mt-3 inline-flex text-xs font-semibold text-primary-700 hover:text-primary-900">Manage photos</a>
            </section>

            @if ($history->isNotEmpty())
                <section class="dashboard-panel">
                    <h2 class="dashboard-panel-title">History</h2>
                    <ul class="mt-3 flex flex-col gap-2 text-xs text-sand-600">
                        @foreach ($history as $objEntry)
                            <li>
                                <span class="font-semibold text-sand-800">{{ ucfirst($objEntry->opl_action) }}</span>
                                · {{ $objEntry->user->usr_name ?? '—' }} · {{ $objEntry->opl_created_at->format('M j, Y g:i A') }}
                                @if ($objEntry->opl_reason)
                                    <span class="block text-sand-500">{{ $objEntry->opl_reason }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>

    @if ($blnIsAwaitingDecision)
        <x-dashboard.modal id="return-for-correction-modal" title="Return for Correction" :open="$errors->has('reason')">
            <form data-submit-once id="return-for-correction-form" method="POST" action="{{ route('pto.directory.returnToLgu', $listing) }}" class="flex flex-col gap-3">
                @csrf
                @method('PATCH')
                <p class="text-sm text-sand-700">The {{ $listing->lst_municipality }} LGU sees these remarks, corrects the listing, and resubmits it.{{ $blnIsChangeRequest ? ' The published version stays live meanwhile.' : '' }}</p>
                <label for="return-remarks" class="form-label">Remarks <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea id="return-remarks" name="reason" rows="4" required maxlength="500" placeholder="What needs to be corrected?" class="form-input">{{ old('reason') }}</textarea>
                @error('reason') <p class="form-error">{{ $message }}</p> @enderror
            </form>
            <x-slot:footer>
                <button type="button" data-modal-close class="btn-secondary">Cancel</button>
                <button type="submit" form="return-for-correction-form" class="btn-warning bg-warning-bg px-4 py-2.5 text-sm">Return for Correction</button>
            </x-slot:footer>
        </x-dashboard.modal>
    @endif
</x-layouts.dashboard>
