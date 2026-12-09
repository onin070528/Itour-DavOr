<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: In-app notification telling the LGU the PTO returned one of its
 * festivals or events for correction, with the PTO's remarks.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Notifications;

use App\Models\TourismEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TourismEventReturned extends Notification
{
    use Queueable;

    public function __construct(
        private readonly TourismEvent $objEvent,
        private readonly string $strRemarks,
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
            'event_id' => $this->objEvent->evt_id,
            'event_title' => $this->objEvent->evt_title,
            'reason' => $this->strRemarks,
            'message' => "PTO returned the event \"{$this->objEvent->evt_title}\": {$this->strRemarks}",
            // Relative, so the bell only ever redirects within iTOUR.
            'url' => route('lgu.events.show', $this->objEvent, false),
        ];
    }
}
