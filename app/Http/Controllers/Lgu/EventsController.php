<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: LGU management of its own municipality's festivals and events —
 * the shared list/view/create/edit pages plus submit for PTO review and
 * withdraw to Draft. The LGU never publishes or archives.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Lgu;

use App\Http\Controllers\Concerns\ManagesTourismEvents;
use App\Models\TourismEvent;
use App\Services\TourismEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventsController extends LguController
{
    use ManagesTourismEvents;

    public function __construct(private readonly TourismEventService $objEventService) {}

    /**
     * Draft or For Correction → Pending PTO Review. Never publishes.
     */
    public function submit(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('submit', $event), 403);

        return $this->runEventStep($event, fn () => $this->objEventService->submit($objRequest->user(), $event), "{$event->evt_title} was sent to the Provincial Tourism Office for review. It is not public until the PTO publishes it.");
    }

    /**
     * Pending PTO Review or For Correction → Draft.
     */
    public function withdraw(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('withdraw', $event), 403);

        return $this->runEventStep($event, fn () => $this->objEventService->withdraw($objRequest->user(), $event), "{$event->evt_title} was withdrawn to Draft.");
    }

    /**
     * The LGU may not archive (decision E3). Like the LGU destination
     * archive route, this exists only so a direct LGU attempt is refused
     * by TourismEventPolicy::archive() — 403, recorded through
     * SecurityLogger::forbiddenResponse() at the 403.
     */
    public function archive(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('archive', $event), 403);

        return back();
    }

    protected function renderEventPage(Request $objRequest, string $strView, string $strPageTitle, array $arrData = []): View
    {
        return $this->renderLgu($objRequest, $strView, 'events', $strPageTitle, $arrData);
    }

    protected function eventRoutePrefix(): string
    {
        return 'lgu.events';
    }
}
