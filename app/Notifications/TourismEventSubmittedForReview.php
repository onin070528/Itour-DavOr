<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: In-app notification telling PTO users an LGU sent a festival or
 * event for review (same database channel as the listing notifications).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Notifications;

use App\Models\TourismEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TourismEventSubmittedForReview extends Notification
{
    use Queueable;

    public function __construct(private readonly TourismEvent $objEvent) {}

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
        $strMunicipality = $this->objEvent->municipality?->mun_name;
        $strSender = $strMunicipality !== null ? "{$strMunicipality} LGU" : 'an LGU';

        return [
            'event_id' => $this->objEvent->evt_id,
            'event_title' => $this->objEvent->evt_title,
            'municipality_id' => $this->objEvent->mun_id,
            'message' => "Event for Review: {$this->objEvent->evt_title} submitted by {$strSender}",
            // Relative, so the bell only ever redirects within iTOUR.
            'url' => route('pto.events.show', $this->objEvent, false),
        ];
    }
}
