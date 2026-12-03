{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: This listing's photos waiting for LGU verification (existing approval card and batch actions). Expects $photoReviewCard.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@if ($photoReviewCard !== null)
    <section id="photo-review" class="mt-6 scroll-mt-6">
        <h2 class="font-display text-base font-bold text-sand-900">Photos to verify</h2>
        <p class="mt-1 text-xs text-sand-500">Verifying sends a photo to the Provincial Tourism Office. It is not public until the PTO approves it.</p>
        <div class="mt-3">
            <x-dashboard.photo-approval-card :card="$photoReviewCard" approve-all-route-name="lgu.images.approveBatch" return-batch-route-name="lgu.images.returnBatch" approve-all-label="Verify all" />
        </div>
    </section>
@endif
