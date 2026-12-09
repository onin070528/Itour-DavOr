<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public festival and event pages — the list of upcoming and
 * ongoing published events (grouped by month, with a municipality filter)
 * and one published event by its slug. Reached from the Explore page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Models\TourismEvent;
use App\Support\TourismCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Throwable;

/**
 * Only published events ever leave the database here
 * (TourismEvent::scopePubliclyVisible()). A Draft, pending, returned, or
 * archived event is a 404 to the public, never a 403, so its existence is
 * not revealed. Only public fields are rendered.
 */
class EventsController extends Controller
{
    /** The most events the public list shows at once. */
    private const MAX_EVENTS = 200;

    /** The longest slug looked up. */
    private const MAX_SLUG_LENGTH = 255;

    /**
     * Upcoming and ongoing published events (end date today or later),
     * soonest first: "Happening now" first, then one group per start
     * month. `?municipality=` takes a municipality name from the same list
     * as the Explore filter; an unknown value is ignored. A failed query
     * shows the empty state instead of an error.
     */
    public function index(Request $objRequest): View
    {
        $strMunicipality = $this->_municipalityFilter($objRequest);

        try {
            $colEvents = TourismEvent::query()
                ->upcoming()
                ->with('municipality')
                ->when($strMunicipality !== '', fn (Builder $objQuery) => $objQuery->whereHas('municipality', fn (Builder $objMunicipality) => $objMunicipality->where('mun_name', $strMunicipality)))
                ->limit(self::MAX_EVENTS)
                ->get();
        } catch (Throwable $errQuery) {
            report($errQuery);
            $colEvents = new Collection;
        }

        return view('events.index', [
            'eventGroups' => $this->_groupByMonth($colEvents),
            'eventCount' => $colEvents->count(),
            'municipality' => $strMunicipality,
            'municipalities' => TourismCatalog::municipalities(),
        ]);
    }

    /**
     * One published event by its slug; anything else is a 404. A past
     * published event still opens (with an "ended" note) so shared links
     * keep working, but it is never listed as upcoming.
     */
    public function show(string $strSlug): View
    {
        $blnIsSlug = $strSlug !== '' && strlen($strSlug) <= self::MAX_SLUG_LENGTH;
        $objEvent = $blnIsSlug
            ? TourismEvent::query()->publiclyVisible()->with('municipality')->where('evt_slug', $strSlug)->first()
            : null;

        abort_if($objEvent === null, 404);

        return view('events.show', [
            'event' => $objEvent,
            'hasEnded' => $objEvent->evt_end_date->lt(today()),
            'isOngoing' => $objEvent->evt_start_date->lte(today()) && $objEvent->evt_end_date->gte(today()),
            // Summary comment: Mapbox order is [lng, lat]; only public fields.
            // 'venue' is the place line, so an event without a venue still
            // shows its municipality in the pin popup.
            'mapData' => $objEvent->hasCoordinates()
                ? ['name' => $objEvent->evt_title, 'venue' => $objEvent->placeLabel(), 'lat' => $objEvent->evt_lat, 'lng' => $objEvent->evt_lng]
                : null,
        ]);
    }

    /**
     * The `municipality` query value when it is one of the province's
     * municipalities (TourismCatalog::municipalities()), otherwise ''.
     */
    private function _municipalityFilter(Request $objRequest): string
    {
        $mixMunicipality = $objRequest->query('municipality');
        $arrNames = array_column(TourismCatalog::municipalities(), 'name');

        return in_array($mixMunicipality, $arrNames, true) ? $mixMunicipality : '';
    }

    /**
     * Ongoing events (already started) under "Happening now", then the
     * rest under their start month ("January 2027"), keeping the order.
     *
     * @param  Collection<int, TourismEvent>  $colEvents
     * @return array<string, array<int, TourismEvent>>
     */
    private function _groupByMonth(Collection $colEvents): array
    {
        $arrGroups = [];

        foreach ($colEvents as $objEvent) {
            $blnHasStarted = $objEvent->evt_start_date->lte(today());
            $strGroup = $blnHasStarted ? 'Happening now' : $objEvent->evt_start_date->format('F Y');
            $arrGroups[$strGroup][] = $objEvent;
        } // end foreach event

        return $arrGroups;
    }
}
