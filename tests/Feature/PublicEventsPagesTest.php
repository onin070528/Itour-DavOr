<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — public festival and event pages (/events and
 * /events/{slug}): only published, not-yet-ended events are listed,
 * grouped by month, with a municipality filter and a friendly empty state;
 * every unpublished or archived event is a 404 (never a 403); the venue
 * map appears only when coordinates exist and uses the on-demand Mapbox
 * loader; Events stay out of the main public navigation.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Municipality;
use App\Models\TourismEvent;
use Illuminate\Support\Str;

function publicEventMunicipality(string $strName): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_name' => $strName], ['mun_code' => strtoupper(Str::random(6))]);
}

/**
 * An event saved directly with the given status, dates, and fields.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function publicEvent(string $strTitle, string $strStatus = TourismEvent::STATUS_PUBLISHED, array $arrOverrides = []): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => $strTitle,
        'evt_description' => $arrOverrides['evt_description'] ?? 'A sample description.',
        'evt_venue' => array_key_exists('evt_venue', $arrOverrides) ? $arrOverrides['evt_venue'] : 'Municipal Plaza',
        'evt_lat' => $arrOverrides['evt_lat'] ?? null,
        'evt_lng' => $arrOverrides['evt_lng'] ?? null,
        'evt_start_date' => $arrOverrides['evt_start_date'] ?? today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => $arrOverrides['evt_end_date'] ?? today()->addDays(7)->format('Y-m-d'),
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($strTitle).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = publicEventMunicipality($arrOverrides['municipality'] ?? 'City of Mati')->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->save();

    return $objEvent->refresh();
}

test('the events index lists published events only, never draft, pending, returned, or archived ones', function () {
    publicEvent('Published Fiesta');
    publicEvent('Draft Fiesta', TourismEvent::STATUS_DRAFT);
    publicEvent('Pending Fiesta', TourismEvent::STATUS_FOR_PTO_REVIEW);
    publicEvent('Returned Fiesta', TourismEvent::STATUS_FOR_CORRECTION);
    publicEvent('Archived Fiesta', TourismEvent::STATUS_ARCHIVED);

    $this->get(route('events.index'))
        ->assertOk()
        ->assertSee('Published Fiesta')
        ->assertDontSee('Draft Fiesta')
        ->assertDontSee('Pending Fiesta')
        ->assertDontSee('Returned Fiesta')
        ->assertDontSee('Archived Fiesta');
});

test('past events are excluded while ongoing and same-day-ending events stay listed', function () {
    publicEvent('Last Month Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->subDays(30)->format('Y-m-d'), 'evt_end_date' => today()->subDays(28)->format('Y-m-d')]);
    publicEvent('Ended Yesterday Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->subDays(3)->format('Y-m-d'), 'evt_end_date' => today()->subDay()->format('Y-m-d')]);
    publicEvent('Ends Today Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->subDays(2)->format('Y-m-d'), 'evt_end_date' => today()->format('Y-m-d')]);

    $this->get(route('events.index'))
        ->assertOk()
        ->assertDontSee('Last Month Fiesta')
        ->assertDontSee('Ended Yesterday Fiesta')
        ->assertSee('Ends Today Fiesta')
        ->assertSee('Happening now');
});

test('events are grouped by month, soonest first, after the ongoing ones', function () {
    $dtNextMonth = today()->addMonthNoOverflow()->startOfMonth()->addDays(9);
    $dtMonthAfter = today()->addMonthsNoOverflow(2)->startOfMonth()->addDays(4);

    publicEvent('Later Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => $dtMonthAfter->format('Y-m-d'), 'evt_end_date' => $dtMonthAfter->format('Y-m-d')]);
    publicEvent('Sooner Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => $dtNextMonth->format('Y-m-d'), 'evt_end_date' => $dtNextMonth->format('Y-m-d')]);
    publicEvent('Ongoing Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->subDay()->format('Y-m-d'), 'evt_end_date' => today()->addDay()->format('Y-m-d')]);

    $this->get(route('events.index'))
        ->assertOk()
        ->assertSeeInOrder([
            'Happening now', 'Ongoing Fiesta',
            $dtNextMonth->format('F Y'), 'Sooner Fiesta',
            $dtMonthAfter->format('F Y'), 'Later Fiesta',
        ]);
});

test('the municipality filter shows only that municipality and ignores unknown values', function () {
    publicEvent('Mati Fiesta', TourismEvent::STATUS_PUBLISHED, ['municipality' => 'City of Mati']);
    publicEvent('Cateel Fiesta', TourismEvent::STATUS_PUBLISHED, ['municipality' => 'Cateel']);

    $this->get(route('events.index', ['municipality' => 'Cateel']))
        ->assertOk()
        ->assertSee('Cateel Fiesta')
        ->assertDontSee('Mati Fiesta');

    // An unknown name (or a crafted value) is ignored, not trusted.
    $this->get(route('events.index', ['municipality' => "Nowhere' OR 1=1"]))
        ->assertOk()
        ->assertSee('Cateel Fiesta')
        ->assertSee('Mati Fiesta');

    $this->get(route('events.index', ['municipality' => ['City of Mati']]))
        ->assertOk()
        ->assertSee('Cateel Fiesta')
        ->assertSee('Mati Fiesta');
});

test('the index shows a friendly empty state, including for an empty municipality', function () {
    $this->get(route('events.index'))
        ->assertOk()
        ->assertSee('id="events-empty"', false)
        ->assertSee('No upcoming events right now');

    publicEvent('Mati Fiesta', TourismEvent::STATUS_PUBLISHED, ['municipality' => 'City of Mati']);

    $this->get(route('events.index', ['municipality' => 'Boston']))
        ->assertOk()
        ->assertSee('No upcoming events in Boston yet')
        ->assertDontSee('Mati Fiesta');
});

test('the event page shows a published event by its slug', function () {
    $objEvent = publicEvent('Sambuokan Festival', TourismEvent::STATUS_PUBLISHED, ['evt_venue' => 'City Plaza', 'evt_description' => "Street dancing.\nTrade fair."]);

    $this->get(route('events.show', $objEvent->evt_slug))
        ->assertOk()
        ->assertSee('Sambuokan Festival')
        ->assertSee('City Plaza, City of Mati')
        ->assertSee($objEvent->dateRangeLabel())
        ->assertDontSee('id="event-ended"', false);
});

test('an event without a venue hides the venue line and still shows its municipality (R1)', function () {
    $objEvent = publicEvent('Town-wide Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_venue' => null, 'municipality' => 'Cateel', 'evt_lat' => 7.79, 'evt_lng' => 126.45]);

    expect($objEvent->placeLabel())->toBe('Cateel');

    foreach ([route('events.index'), route('events.show', $objEvent->evt_slug)] as $strUrl) {
        $this->get($strUrl)
            ->assertOk()
            ->assertSee('Cateel')
            ->assertDontSee(', Cateel')
            ->assertDontSee('N/A');
    }

    // Summary comment: the map pin popup also gets the municipality as its place line.
    $this->get(route('events.show', $objEvent->evt_slug))
        ->assertSee('"venue":"Cateel"', false);

    // Summary comment: the Explore card uses the same component.
    $this->get(route('explore'))
        ->assertOk()
        ->assertSee('Town-wide Fiesta')
        ->assertDontSee(', Cateel');
});

test('unpublished and archived events return 404 to the public, not 403', function (string $strStatus) {
    $objEvent = publicEvent('Hidden Fiesta', $strStatus);

    $this->get(route('events.show', $objEvent->evt_slug))->assertNotFound();
})->with([
    'draft' => TourismEvent::STATUS_DRAFT,
    'pending review' => TourismEvent::STATUS_FOR_PTO_REVIEW,
    'for correction' => TourismEvent::STATUS_FOR_CORRECTION,
    'archived' => TourismEvent::STATUS_ARCHIVED,
]);

test('an unknown slug returns 404', function () {
    $this->get('/events/no-such-event')->assertNotFound();
});

test('a past published event still opens with an ended note but is not listed', function () {
    $objEvent = publicEvent('Old Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->subDays(10)->format('Y-m-d'), 'evt_end_date' => today()->subDays(8)->format('Y-m-d')]);

    $this->get(route('events.show', $objEvent->evt_slug))
        ->assertOk()
        ->assertSee('id="event-ended"', false);

    $this->get(route('events.index'))->assertDontSee('Old Fiesta');
});

test('the venue map appears only when the event has coordinates, through the on-demand loader', function () {
    $objMapped = publicEvent('Mapped Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_lat' => 6.95, 'evt_lng' => 126.21]);
    $objUnmapped = publicEvent('Unmapped Fiesta');

    $this->get(route('events.show', $objMapped->evt_slug))
        ->assertOk()
        ->assertSee('id="event-map"', false)
        ->assertSee('id="event-map-data"', false)
        ->assertSee('data-map-frame', false)
        ->assertDontSee('mapbox-gl-js', false);

    $this->get(route('events.show', $objUnmapped->evt_slug))
        ->assertOk()
        ->assertDontSee('id="event-map"', false)
        ->assertDontSee('id="event-map-data"', false);
});

test('event text is escaped on the index and the event page', function () {
    $objEvent = publicEvent('<img src=x onerror=alert(1)> Fiesta');

    $this->get(route('events.index'))
        ->assertOk()
        ->assertDontSee('<img src=x onerror=alert(1)>', false)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt; Fiesta', false);

    $this->get(route('events.show', $objEvent->evt_slug))
        ->assertOk()
        ->assertDontSee('<img src=x onerror=alert(1)>', false);
});

test('the public pages show no internal fields', function () {
    $objEvent = publicEvent('Plain Fiesta');

    $this->get(route('events.show', $objEvent->evt_slug))
        ->assertOk()
        ->assertDontSee('evt_status', false)
        ->assertDontSee('PUBLISHED', false)
        ->assertDontSee('evt_created_by', false);
});

test('Events are not in the main public navigation', function () {
    $strNavbar = file_get_contents(resource_path('views/components/navbar.blade.php'));

    expect($strNavbar)->not->toContain('events.index')->not->toContain('/events');

    $this->get('/')->assertOk()->assertDontSee(route('events.index'), false);
});
