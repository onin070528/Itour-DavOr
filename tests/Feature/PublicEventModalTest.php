<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the public event details modal on Explore's "Upcoming
 * festivals and events" and on /events: every card stays a real link to
 * /events/{slug}, only published events and only public fields are
 * embedded, event text cannot break out as HTML, and /events/{slug} still
 * works as the page for shared links.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Municipality;
use App\Models\TourismEvent;
use Illuminate\Support\Str;

/**
 * An event saved directly with the given status and fields.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function modalEvent(string $strTitle, string $strStatus = TourismEvent::STATUS_PUBLISHED, array $arrOverrides = []): TourismEvent
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_name' => $arrOverrides['municipality'] ?? 'City of Mati'], ['mun_code' => strtoupper(Str::random(6))]);
    $objEvent = new TourismEvent([
        'evt_title' => $strTitle,
        'evt_description' => $arrOverrides['evt_description'] ?? 'A sample description.',
        'evt_venue' => array_key_exists('evt_venue', $arrOverrides) ? $arrOverrides['evt_venue'] : 'City Plaza',
        'evt_lat' => $arrOverrides['evt_lat'] ?? null,
        'evt_lng' => $arrOverrides['evt_lng'] ?? null,
        'evt_start_date' => $arrOverrides['evt_start_date'] ?? today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => $arrOverrides['evt_end_date'] ?? today()->addDays(7)->format('Y-m-d'),
        'evt_contact_info' => $arrOverrides['evt_contact_info'] ?? null,
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($strTitle).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = $objMunicipality->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->evt_review_remarks = 'Internal remark that must stay private';
    $objEvent->save();

    return $objEvent->refresh();
}

/**
 * The event data embedded for the modal on a page, decoded.
 *
 * @return array<string, array<string, mixed>>
 */
function modalPayload(string $strHtml): array
{
    preg_match('#<script type="application/json" id="event-details-data">(.*?)</script>#s', $strHtml, $arrMatch);

    expect($arrMatch)->not->toBeEmpty();

    return json_decode($arrMatch[1], true);
}

test('every event card stays a real link to /events/{slug} and opts in to the modal, on /events and on Explore', function () {
    $objEvent = modalEvent('Sambuokan Festival');
    $strHref = 'href="'.route('events.show', $objEvent->evt_slug).'" data-event-details="'.$objEvent->evt_slug.'"';

    foreach ([route('events.index'), route('explore')] as $strUrl) {
        $this->get($strUrl)
            ->assertOk()
            ->assertSee($strHref, false)
            ->assertSee('id="event-details-modal"', false);
    }

    $this->get(route('events.show', $objEvent->evt_slug))->assertOk()->assertSee('Sambuokan Festival');
});

test('only published events are embedded, never draft, for-review, for-correction, or archived ones', function () {
    $objPublished = modalEvent('Published Fiesta');
    $arrHidden = [
        modalEvent('Draft Fiesta', TourismEvent::STATUS_DRAFT),
        modalEvent('Review Fiesta', TourismEvent::STATUS_FOR_PTO_REVIEW),
        modalEvent('Correction Fiesta', TourismEvent::STATUS_FOR_CORRECTION),
        modalEvent('Archived Fiesta', TourismEvent::STATUS_ARCHIVED),
    ];

    foreach ([route('events.index'), route('explore')] as $strUrl) {
        $strHtml = $this->get($strUrl)->assertOk()->getContent();
        $arrPayload = modalPayload($strHtml);

        expect(array_keys($arrPayload))->toBe([$objPublished->evt_slug]);

        foreach ($arrHidden as $objHidden) {
            expect($strHtml)->not->toContain($objHidden->evt_slug)->not->toContain($objHidden->evt_title);
        }
    }
});

test('the embedded data holds only public fields', function () {
    $objEvent = modalEvent('Sambuokan Festival', TourismEvent::STATUS_PUBLISHED, [
        'evt_description' => "Street dancing.\nTrade fair.",
        'evt_contact_info' => 'City Tourism Office',
        'evt_lat' => 6.9551,
        'evt_lng' => 126.2166,
    ]);

    $strHtml = $this->get(route('events.index'))->assertOk()->getContent();
    $arrDetails = modalPayload($strHtml)[$objEvent->evt_slug];

    expect(array_keys($arrDetails))->toBe(['title', 'dates', 'place', 'description', 'contact', 'imageUrl', 'credit', 'isOngoing', 'lat', 'lng', 'url'])
        ->and($arrDetails['title'])->toBe('Sambuokan Festival')
        ->and($arrDetails['place'])->toBe('City Plaza, City of Mati')
        ->and($arrDetails['description'])->toBe("Street dancing.\nTrade fair.")
        ->and($arrDetails['contact'])->toBe('City Tourism Office')
        ->and($arrDetails['lat'])->toBe(6.9551)
        ->and($arrDetails['lng'])->toBe(126.2166)
        ->and($arrDetails['url'])->toBe(route('events.show', $objEvent->evt_slug));
    expect($strHtml)->not->toContain('Internal remark that must stay private')
        ->not->toContain('evt_status')
        ->not->toContain('evt_created_by');
});

test('an event without a venue shows only its municipality in the modal data, and no map without coordinates', function () {
    $objEvent = modalEvent('Town-wide Fiesta', TourismEvent::STATUS_PUBLISHED, ['evt_venue' => null, 'municipality' => 'Cateel']);

    $arrDetails = modalPayload($this->get(route('events.index'))->getContent())[$objEvent->evt_slug];

    expect($arrDetails['place'])->toBe('Cateel')
        ->and($arrDetails['lat'])->toBeNull()
        ->and($arrDetails['lng'])->toBeNull()
        ->and($arrDetails['contact'])->toBeNull();
});

test('an HTML title is embedded as escaped JSON text and never as markup', function () {
    $objEvent = modalEvent('<img src=x onerror=alert(1)>', TourismEvent::STATUS_PUBLISHED, ['evt_description' => '</script><script>alert(1)</script>']);

    foreach ([route('events.index'), route('explore')] as $strUrl) {
        $strHtml = $this->get($strUrl)->assertOk()->getContent();

        expect($strHtml)->not->toContain('<img src=x onerror=alert(1)>')
            ->not->toContain('</script><script>alert(1)</script>');
        expect(modalPayload($strHtml)[$objEvent->evt_slug]['title'])->toBe('<img src=x onerror=alert(1)>');
    }
});

test('the modal has its close controls, the copy link button, and the shared map fallback', function () {
    modalEvent('Sambuokan Festival', TourismEvent::STATUS_PUBLISHED, ['evt_lat' => 6.9551, 'evt_lng' => 126.2166]);

    $this->get(route('events.index'))
        ->assertOk()
        ->assertSee('aria-labelledby="event-details-title"', false)
        ->assertSee('data-event-details-close', false)
        ->assertSee('Copy link')
        ->assertSee('id="event-details-map"', false)
        ->assertSee('data-map-fallback', false);
});

test('pages with no upcoming events render no modal, and /events/{slug} keeps its ended note', function () {
    $this->get(route('events.index'))->assertOk()->assertDontSee('id="event-details-modal"', false);

    $objPast = modalEvent('Old Fiesta', TourismEvent::STATUS_PUBLISHED, [
        'evt_start_date' => today()->subDays(10)->format('Y-m-d'),
        'evt_end_date' => today()->subDays(8)->format('Y-m-d'),
    ]);

    $this->get(route('events.show', $objPast->evt_slug))
        ->assertOk()
        ->assertSee('id="event-ended"', false)
        ->assertSee('This event has ended.');
});
