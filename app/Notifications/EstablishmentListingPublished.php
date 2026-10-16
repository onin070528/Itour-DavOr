<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: In-app notification telling an establishment its listing is now live.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Notifications;

use App\Models\Listing;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class EstablishmentListingPublished extends Notification
{
    use Queueable;

    /**
     * $blnIsChangeRequest: the PTO approved changes to an already published
     * listing (an establishment change request), not a first publication.
     */
    public function __construct(
        private readonly Listing $objListing,
        private readonly bool $blnIsChangeRequest = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $objNotifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $objNotifiable): array
    {
        return [
            'listing_id' => $this->objListing->lst_id,
            'listing_name' => $this->objListing->lst_name,
            'message' => $this->blnIsChangeRequest
                ? "Your changes to \"{$this->objListing->lst_name}\" were approved and are now live."
                : "Your listing \"{$this->objListing->lst_name}\" is now live.",
        ];
    }
}
