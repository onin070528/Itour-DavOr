{{--
    Destination listing on the details page (R7/R8): its review state, the PTO's remarks
    when returned, and the LGU actions — "Request to feature as tourist destination" /
    "Resubmit to PTO" (Lgu\DirectoryController::submitToPto) and "Return to Establishment".
    Requesting never publishes; only the PTO can. The establishment, its reports, account,
    and QR stay fully manageable whatever this state is. Expects $listing.
--}}
@php
    $blnIsFirstRequest = in_array($listing->lst_status, ['DRAFT', 'UNPUBLISHED', 'FOR_LGU_REVIEW'], true);
    // A PTO-managed attraction is moved into review by the PTO, not the LGU (Objective 3, D10).
    $blnIsManagedByPto = $listing->isManagedByPto();
    $blnCanSubmitToPto = ! $blnIsManagedByPto && ($blnIsFirstRequest || $listing->isForCorrection());
    $blnIsAttraction = $listing->isDestinationOnly();
    // A destination-only record has no establishment to return it to.
    $blnCanReturn = ! $blnIsAttraction && in_array($listing->lst_status, ['DRAFT', 'FOR_LGU_REVIEW', 'FOR_PTO_REVIEW', \App\Models\Listing::STATUS_FOR_CORRECTION], true);
    $strSubmitUrl = $blnIsAttraction ? route('lgu.directory.attractions.submit', $listing) : route('lgu.directory.establishments.submit', $listing);
    $strEditUrl = $blnIsAttraction ? route('lgu.directory.attractions.edit', $listing) : route('lgu.directory.establishments.edit', $listing);
    $strRemarks = ($listing->isForCorrection() || $listing->hasReturnedPendingChanges()) ? $listing->lst_review_remarks : null;
    // An establishment's change request to its published profile (QA D2): the LGU verifies or returns it, never edits it (P4).
    $blnIsEstablishmentRequestWithLgu = $listing->isEstablishmentRequestWithLgu();
    $intPhotosToVerify = $blnIsEstablishmentRequestWithLgu
        ? \App\Models\EstablishmentImage::query()->awaitingLguDecision(auth()->user())->where('lst_id', $listing->lst_id)->count()
        : 0;
@endphp

<section class="dashboard-panel">
    <h2 class="dashboard-panel-title">Destination listing</h2>

    <dl class="mt-4">
        <dt class="detail-term">Status</dt>
        <dd class="detail-value">{{ $listing->destinationListingLabel() }}</dd>
    </dl>
    <p class="form-hint">{{ $blnIsAttraction ? 'The attraction' : 'The establishment' }} appears on the public site as a tourist destination only after the Provincial Tourism Office approves it.</p>

    @if ($strRemarks)
        <div class="mt-3 rounded-sm border border-warning/30 bg-warning-bg px-3 py-2.5 text-xs text-warning-strong">
            <p class="font-semibold">PTO remarks</p>
            <p class="mt-0.5">{{ $strRemarks }}</p>
        </div>
    @endif

    <div class="mt-4 flex flex-col gap-2">
        @if ($blnIsManagedByPto)
            <p class="text-xs text-sand-500">This attraction is managed by the Provincial Tourism Office. Its details, photos, and review are handled by the PTO.</p>
        @elseif ($blnIsEstablishmentRequestWithLgu)
            <div class="rounded-sm border border-sand-200 bg-sand-50 p-3 text-xs text-sand-700" data-establishment-change-request>
                <p class="font-semibold text-sand-900">Changes from the establishment</p>
                @php($objChangeRows = $listing->pendingChangeRows())
                @if ($objChangeRows->isEmpty())
                    <p class="mt-1">No field changes — photo changes only.</p>
                @else
                    <ul class="mt-1 flex flex-col gap-1">
                        @foreach ($objChangeRows as $arrRow)
                            <li><span class="font-semibold">{{ $arrRow['label'] }}:</span> {{ $arrRow['current'] }} → {{ $arrRow['proposed'] }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($intPhotosToVerify > 0)
                    <p class="mt-2">{{ $intPhotosToVerify }} new {{ \Illuminate\Support\Str::plural('photo', $intPhotosToVerify) }} to verify in <a href="#photo-review" class="font-semibold text-primary-700 hover:text-primary-900">Photos to verify</a>. A photo is published only after you verify it and the PTO approves it.</p>
                @endif
                <p class="mt-2 text-sand-500">The published profile stays as it is until the PTO approves these changes.</p>
            </div>
            <form data-submit-once method="POST" action="{{ route('lgu.directory.establishments.forwardChanges', $listing) }}">
                @csrf
                @method('PATCH')
                <button
                    type="button"
                    data-confirm-trigger
                    data-confirm-title="Verify these changes and send them to the PTO?"
                    data-confirm-message="The Provincial Tourism Office approves them before they go live. The published profile stays as it is until then."
                    data-confirm-label="Verify & send"
                    class="btn-primary w-full justify-center"
                >
                    <i class="ti ti-send" aria-hidden="true"></i>
                    Verify &amp; send to PTO
                </button>
            </form>
            <button type="button" data-modal-open="return-changes-{{ $listing->lst_id }}" class="btn-warning w-full px-4 py-2.5 text-sm">
                Return changes to establishment
            </button>
        @elseif ($listing->isPubliclyVisible() && $listing->lst_pending_stage === \App\Models\Listing::PENDING_STAGE_ESTABLISHMENT)
            <p class="text-xs text-sand-500">The establishment is preparing changes to its published profile. They come to you once it submits them.</p>
        @elseif ($listing->isPubliclyVisible() && $listing->lst_pending_stage === \App\Models\Listing::PENDING_STAGE_PTO)
            <p class="text-xs text-sand-500">The establishment's changes you verified are with the PTO. The published version stays live until they are approved.</p>
        @elseif ($blnCanSubmitToPto)
            <form data-submit-once method="POST" action="{{ $strSubmitUrl }}">
                @csrf
                @method('PATCH')
                <button
                    type="button"
                    data-confirm-trigger
                    data-confirm-title="{{ $blnIsFirstRequest ? 'Request to feature '.$listing->lst_name.'?' : 'Resubmit '.$listing->lst_name.' to PTO?' }}"
                    data-confirm-message="The Provincial Tourism Office will review it. This does not publish it — it goes live only if the PTO approves."
                    data-confirm-label="{{ $blnIsFirstRequest ? 'Send request' : 'Resubmit' }}"
                    data-confirm-tone="success"
                    class="btn-primary w-full justify-center"
                >
                    <i class="ti ti-send" aria-hidden="true"></i>
                    {{ $blnIsFirstRequest ? ($blnIsAttraction ? 'Submit to PTO for review' : 'Request to feature as tourist destination') : 'Resubmit to PTO' }}
                </button>
            </form>
            @if ($listing->isForCorrection())
                <a href="{{ $strEditUrl }}" class="btn-secondary w-full justify-center">
                    <i class="ti ti-pencil" aria-hidden="true"></i>
                    Correct details
                </a>
            @endif
        @elseif ($listing->isForPtoReview())
            <p class="text-xs text-sand-500">Waiting for the Provincial Tourism Office's decision.</p>
        @elseif ($listing->hasReturnedPendingChanges())
            <a href="{{ $strEditUrl }}" class="btn-primary w-full justify-center">
                <i class="ti ti-pencil" aria-hidden="true"></i>
                Correct and resubmit changes
            </a>
            <p class="text-xs text-sand-500">The published version stays live meanwhile.</p>
        @elseif ($listing->hasPendingChanges())
            <p class="text-xs text-sand-500">Your changes to the public listing are with the PTO. The published version stays live until they are approved.</p>
        @endif

        @if ($blnCanReturn)
            <button type="button" data-modal-open="return-establishment-{{ $listing->lst_id }}" class="btn-warning w-full px-4 py-2.5 text-sm">
                Return to Establishment
            </button>
        @endif
    </div>
</section>

@if ($blnIsEstablishmentRequestWithLgu)
    <x-dashboard.modal id="return-changes-{{ $listing->lst_id }}" title="Return Changes to Establishment">
        <form data-submit-once id="return-changes-form-{{ $listing->lst_id }}" method="POST" action="{{ route('lgu.directory.establishments.returnChanges', $listing) }}" class="flex flex-col gap-3">
            @csrf
            @method('PATCH')
            <p class="text-sm text-sand-700">The establishment sees your reason, corrects its changes, and sends them again. The published profile is not affected.</p>
            <label for="return-changes-reason-{{ $listing->lst_id }}" class="form-label">Reason <span class="text-danger" aria-hidden="true">*</span></label>
            <textarea id="return-changes-reason-{{ $listing->lst_id }}" name="reason" rows="3" required maxlength="500" placeholder="What does the establishment need to correct?" class="form-input"></textarea>
        </form>
        <x-slot:footer>
            <button type="button" data-modal-close class="btn-secondary">Cancel</button>
            <button type="submit" form="return-changes-form-{{ $listing->lst_id }}" class="btn-warning bg-warning-bg px-4 py-2.5 text-sm">Return Changes</button>
        </x-slot:footer>
    </x-dashboard.modal>
@endif

@if ($blnCanReturn)
    <x-dashboard.modal id="return-establishment-{{ $listing->lst_id }}" title="Return to Establishment">
        <form data-submit-once id="return-establishment-form-{{ $listing->lst_id }}" method="POST" action="{{ route('lgu.directory.establishments.return', $listing) }}" class="flex flex-col gap-3">
            @csrf
            @method('PATCH')
            <label for="return-reason-{{ $listing->lst_id }}" class="form-label">Reason <span class="text-danger" aria-hidden="true">*</span></label>
            <textarea id="return-reason-{{ $listing->lst_id }}" name="reason" rows="3" required maxlength="500" placeholder="What does the establishment need to fix?" class="form-input"></textarea>
        </form>
        <x-slot:footer>
            <button type="button" data-modal-close class="btn-secondary">Cancel</button>
            <button type="submit" form="return-establishment-form-{{ $listing->lst_id }}" class="btn-warning bg-warning-bg px-4 py-2.5 text-sm">Return to Establishment</button>
        </x-slot:footer>
    </x-dashboard.modal>
@endif
