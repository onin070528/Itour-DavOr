{{-- Listings with photos waiting for this LGU's verification, linked to the filtered list of each view. --}}
<div class="mt-6 flex flex-col gap-3 rounded-md border border-warning/30 bg-warning-bg px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
    <p class="flex items-center gap-2 text-sm text-sand-800">
        <i class="ti ti-camera text-warning" aria-hidden="true"></i>
        <span><strong>Photos to verify:</strong> {{ $intPhotoReviewCount }} {{ Str::plural('listing', $intPhotoReviewCount) }} {{ $intPhotoReviewCount === 1 ? 'has' : 'have' }} new photos waiting for your verification.</span>
    </p>
    <div class="flex shrink-0 flex-wrap gap-2">
        @if ($intEstablishmentsToVerify > 0)
            <a href="{{ route('lgu.directory.establishments', ['photos' => 'pending']) }}" class="btn-small bg-sand-0">
                Show establishments ({{ $intEstablishmentsToVerify }})
                <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        @endif
        @if ($intAttractionsToVerify > 0)
            <a href="{{ route('lgu.directory.establishments', ['view' => 'attractions', 'photos' => 'pending']) }}" class="btn-small bg-sand-0">
                Show attractions ({{ $intAttractionsToVerify }})
                <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        @endif
    </div>
</div>
