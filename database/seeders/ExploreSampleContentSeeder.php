<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds clearly labelled SAMPLE festivals/events and travel tips so
 * the Explore page sections and the public events pages can be tested.
 * Not part of DatabaseSeeder; run only on request, never in production.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Models\Municipality;
use App\Models\TourismEvent;
use App\Models\TravelTip;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Run only after approval: php artisan db:seed --class=ExploreSampleContentSeeder
 *
 * Every title starts with "SAMPLE" and every text says it is placeholder
 * text, so nothing here passes for real tourism information. Records have
 * no creator (no real account is credited) and nothing is written to the
 * operation log. Event dates are relative to the day the seeder runs.
 * Idempotent: an event whose slug, or a tip whose title, already exists is
 * left untouched. Remove the records afterwards through the admin pages
 * (events: archive or, for drafts, delete; tips: delete).
 */
class ExploreSampleContentSeeder extends Seeder
{
    /** Prefix that marks every seeded title as sample content. */
    public const SAMPLE_PREFIX = 'SAMPLE';

    public function run(): void
    {
        $blnDemoAllowed = filter_var(env('ALLOW_DEMO_SEEDING', false), FILTER_VALIDATE_BOOLEAN);

        if (app()->environment('production') && ! $blnDemoAllowed) {
            throw new RuntimeException('ExploreSampleContentSeeder must not run in production unless ALLOW_DEMO_SEEDING=true.');
        }

        $intEvents = $this->_seedEvents();
        $intTips = $this->_seedTips();

        $this->command?->info("ExploreSampleContentSeeder: {$intEvents} sample event(s) and {$intTips} sample tip(s) added.");
    }

    /**
     * Three published sample events: one already under way, one soon, and
     * one next month (one with venue coordinates, for the venue map).
     * Skipped for a municipality that is not in tbl_municipalities.
     */
    private function _seedEvents(): int
    {
        $intAdded = 0;
        $arrEvents = [
            ['sample-ongoing-festival', 'SAMPLE Ongoing Festival', 'City of Mati', 'SAMPLE venue — City Plaza', 6.9551, 126.2166, -1, 2],
            ['sample-weekend-trade-fair', 'SAMPLE Weekend Trade Fair', 'Cateel', 'SAMPLE venue — Municipal Gymnasium', null, null, 5, 6],
            ['sample-coastal-cleanup-day', 'SAMPLE Coastal Clean-up Day', 'Governor Generoso', 'SAMPLE venue — Public Beach', null, null, 30, 30],
        ];

        foreach ($arrEvents as [$strSlug, $strTitle, $strMunicipality, $strVenue, $fltLat, $fltLng, $intStartDays, $intEndDays]) {
            $intMunicipalityId = Municipality::query()->where('mun_name', $strMunicipality)->value('mun_id');
            $blnCanAdd = $intMunicipalityId !== null && ! TourismEvent::query()->where('evt_slug', $strSlug)->exists();

            if (! $blnCanAdd) {
                continue;
            }

            $objEvent = new TourismEvent([
                'evt_title' => $strTitle,
                'evt_description' => "SAMPLE placeholder text for testing the Explore page.\nThis is not a real event.",
                'evt_venue' => $strVenue,
                'evt_lat' => $fltLat,
                'evt_lng' => $fltLng,
                'evt_start_date' => today()->addDays($intStartDays)->format('Y-m-d'),
                'evt_end_date' => today()->addDays($intEndDays)->format('Y-m-d'),
                'evt_contact_info' => 'SAMPLE contact — not a real number',
                'evt_photo_status' => 'own',
            ]);
            // Summary comment: workflow and ownership fields are set here, never mass assigned.
            $objEvent->evt_slug = $strSlug;
            $objEvent->mun_id = $intMunicipalityId;
            $objEvent->evt_status = TourismEvent::STATUS_PUBLISHED;
            $objEvent->save();
            $intAdded++;
        } // end foreach sample event

        return $intAdded;
    }

    /**
     * Four published sample tips; the hotlines tip links to the existing
     * Emergency Hotlines page through the configured allowlist.
     */
    private function _seedTips(): int
    {
        $intAdded = 0;
        $arrTips = [
            ['SAMPLE Getting here', 'ti-route', null],
            ['SAMPLE Best time to visit', 'ti-calendar', null],
            ['SAMPLE Protected area rules', 'ti-leaf', null],
            ['SAMPLE Emergency hotlines', 'ti-phone-call', 'hotlines'],
        ];
        $intSortOrder = 0;

        foreach ($arrTips as [$strTitle, $strIcon, $strLinkRoute]) {
            $intSortOrder += 10;

            if (TravelTip::query()->where('tip_title', $strTitle)->exists()) {
                continue;
            }

            $objTip = new TravelTip([
                'tip_title' => $strTitle,
                'tip_icon' => $strIcon,
                'tip_content' => 'SAMPLE placeholder text for testing the Explore page. Replace it with the Provincial Tourism Office\'s own guidance.',
                'tip_link_route' => $strLinkRoute,
                'tip_sort_order' => $intSortOrder,
            ]);
            $objTip->tip_is_published = true;
            $objTip->save();
            $intAdded++;
        } // end foreach sample tip

        return $intAdded;
    }
}
