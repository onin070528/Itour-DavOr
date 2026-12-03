<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public tourist feedback submission for a destination or establishment.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class FeedbackController extends Controller
{
    /**
     * The formal feedback form reached by scanning a listing's own feedback
     * QR code. {listing} is the listing's lst_uuid — each destination or
     * establishment has its own feedback QR, separate from its check-in QR.
     * An open listing's scan goes on to the public feedback form
     * (TouristFeedbackController), which stores into the feedback analytics
     * pipeline the LGU, PTO and establishment feedback pages read — so the
     * QR codes already printed keep working. A closed listing still gets the
     * "not accepting feedback" notice.
     */
    public function show(string $listing): View|RedirectResponse
    {
        $objListing = Listing::query()->where('lst_uuid', $listing)->firstOrFail();

        if ($objListing->isFeedbackQrEnabled()) {
            return redirect()->route('feedback.create', ['listing' => $objListing->lst_slug]);
        }

        return view('feedback.form', [
            'listing' => $objListing,
            'isOpen' => $objListing->isFeedbackQrEnabled(),
        ]);
    }

    /**
     * Old submission addresses: nothing is saved here any more. The tourist
     * is sent to the one feedback form (TouristFeedbackController).
     */
    public function submit(string $listing): RedirectResponse
    {
        $objListing = Listing::query()->where('lst_uuid', $listing)->firstOrFail();
        abort_unless($objListing->isFeedbackQrEnabled(), 404);

        return redirect()->route('feedback.create', ['listing' => $objListing->lst_slug]);
    }

    public function store(Listing $listing): RedirectResponse
    {
        abort_unless($listing->isPubliclyVisible(), 404);

        return redirect()->route('feedback.create', ['listing' => $listing->lst_slug]);
    }
}
