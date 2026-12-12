/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Star rating markup for map popups. The stars are drawn from the
 * average the server computed from the tourists' ratings
 * (Listing::publicRating()); nothing is calculated from raw ratings here.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const MAX_STARS = 5;

/**
 * A row of five stars (full, half or empty, to the nearest half star) with
 * the average and the number of ratings, or "No ratings yet" when nobody has
 * rated the place. Only numbers are put into the markup, so it is safe to
 * insert as HTML.
 */
export function ratingStarsHtml(rating, ratingCount) {
    const fltRating = Number(rating);
    const intCount = Number(ratingCount) || 0;

    if (rating === null || rating === undefined || !Number.isFinite(fltRating) || fltRating <= 0) {
        return '<p class="mt-1 text-xs text-sand-500">No ratings yet</p>';
    }

    const fltHalfSteps = Math.round(Math.min(fltRating, MAX_STARS) * 2) / 2;
    let strStars = '';

    for (let intStar = 1; intStar <= MAX_STARS; intStar += 1) {
        if (fltHalfSteps >= intStar) {
            strStars += '<i class="ti ti-star-filled"></i>';
        } else if (fltHalfSteps >= intStar - 0.5) {
            strStars += '<i class="ti ti-star-half-filled"></i>';
        } else {
            strStars += '<i class="ti ti-star text-sand-300"></i>';
        }
    }

    const strLabel = `${fltRating.toFixed(1)} out of 5 from ${intCount} ${intCount === 1 ? 'rating' : 'ratings'}`;

    return `<p class="mt-1 flex items-center gap-1 text-xs text-sand-700" aria-label="${strLabel}"><span class="inline-flex text-accent-500" aria-hidden="true">${strStars}</span><span class="font-semibold">${fltRating.toFixed(1)}</span><span class="text-sand-500">(${intCount})</span></p>`;
}
