<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO management of festivals and events in every municipality —
 * the shared list/view/create/edit pages plus publish, return for
 * correction, archive, restore, and delete (Drafts only).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Http\Controllers\Concerns\ManagesTourismEvents;
use App\Models\TourismEvent;
use App\Services\TourismEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EventsController extends PtoController
{
    use ManagesTourismEvents;

    public function __construct(private readonly TourismEventService $objEventService) {}

    /**
     * Pending PTO Review → Published, or a PTO-created Draft → Published.
     */
    public function publish(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('publish', $event), 403);

        return $this->runEventStep($event, fn () => $this->objEventService->publish($objRequest->user(), $event), "{$event->evt_title} was published. It appears on the public site until it ends.");
    }

    /**
     * Pending PTO Review → For Correction, with required remarks.
     */
    public function returnForCorrection(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('returnForCorrection', $event), 403);

        $arrData = $objRequest->validate(
            ['remarks' => ['required', 'string', 'max:2000']],
            ['remarks.required' => 'Enter the remarks the LGU should address.'],
        );

        return $this->runEventStep($event, fn () => $this->objEventService->returnForCorrection($objRequest->user(), $event, trim($arrData['remarks'])), "{$event->evt_title} was returned to the LGU for correction.");
    }

    public function archive(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('archive', $event), 403);

        return $this->runEventStep($event, fn () => $this->objEventService->archive($objRequest->user(), $event), "{$event->evt_title} was archived. It is kept as a historical record and is no longer public.");
    }

    public function restore(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('restore', $event), 403);

        return $this->runEventStep($event, fn () => $this->objEventService->restore($objRequest->user(), $event), "{$event->evt_title} was restored to Draft. It must be published again before it is public.");
    }

    /**
     * Hard-deletes a Draft (decision E4); any other status is refused.
     */
    public function destroy(Request $objRequest, TourismEvent $event): RedirectResponse
    {
        abort_unless($objRequest->user()->can('delete', $event), 403);

        try {
            $this->objEventService->delete($objRequest->user(), $event);
        } catch (ValidationException $errDelete) {
            return back()->with('toast', $errDelete->validator->errors()->first())->with('toast_tone', 'danger');
        }

        return redirect()->route('pto.events.index')->with('toast', 'The draft event was deleted.');
    }

    protected function renderEventPage(Request $objRequest, string $strView, string $strPageTitle, array $arrData = []): View
    {
        return $this->renderPto($objRequest, $strView, 'events', $strPageTitle, $arrData);
    }

    protected function eventRoutePrefix(): string
    {
        return 'pto.events';
    }
}
