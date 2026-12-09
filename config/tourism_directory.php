<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Single configuration source for the public Tourism Directory and
 * its nearby search — destination types, the Davao Oriental coordinate
 * guard, radius options, page sizes, and GPS rounding.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Destination Types
    |--------------------------------------------------------------------------
    |
    | The only allowed values of tbl_listings.lst_type for destination-only
    | records (lst_category 'destinations'). Establishment types stay in
    | config/establishment_categories.php — the two lists never mix.
    |
    */

    'destination_types' => [
        'Beach',
        'Waterfall',
        'Mountain',
        'Cave',
        'Museum',
        'Heritage Site',
        'Nature Park',
        'Other',
    ],

    /*
    |--------------------------------------------------------------------------
    | Davao Oriental Coordinate Guard
    |--------------------------------------------------------------------------
    |
    | Coarse bounding box (decimal degrees) every submitted listing
    | coordinate must fall inside — checked server-side by
    | App\Rules\WithinDavaoOrientalBounds. Provisional values; adjust here
    | only, never in code.
    |
    */

    'coordinate_bounds' => [
        'min_latitude' => 6.20,
        'max_latitude' => 8.10,
        'min_longitude' => 125.80,
        'max_longitude' => 126.70,
    ],

    /*
    |--------------------------------------------------------------------------
    | Results Per Page
    |--------------------------------------------------------------------------
    |
    | One page size for every public result list: the Explore directory and
    | the nearby lists (App\Services\NearbySearchService::paginate()).
    |
    */

    'results_per_page' => 20,

    /*
    |--------------------------------------------------------------------------
    | PTO Tourism Directory Page Size
    |--------------------------------------------------------------------------
    |
    | Rows per page of the PTO Tourism Directory list
    | (Pto\DirectoryController::index(), paginated on the server).
    |
    */

    'admin_results_per_page' => 10,

    /*
    |--------------------------------------------------------------------------
    | Nearby Search
    |--------------------------------------------------------------------------
    |
    | Read by App\Services\NearbySearchService. Distances are straight-line
    | (Haversine) kilometres. `coordinate_precision` is the number of decimal
    | places a tourist's Find Near Me coordinates are rounded to (about 11 m
    | at 4 places) before they are used — they are never stored.
    | `find_near_me_per_minute` is the Find Near Me rate limit per visitor IP
    | (App\Providers\AppServiceProvider, limiter "find-near-me").
    |
    */

    'nearby' => [
        'radius_options_km' => [1, 5, 10, 25, 50],
        'default_radius_km' => 10,
        'max_radius_km' => 50,
        'results_per_group' => 5,
        'coordinate_precision' => 4,
        'find_near_me_per_minute' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Offline Directory Snapshot
    |--------------------------------------------------------------------------
    |
    | Read by App\Http\Controllers\OfflineDirectoryController, served at
    | /offline-directory.json. `max_age_hours` is how long a browser may keep
    | a copy before deleting it. A snapshot over `max_bytes` is not served.
    | Setting OFFLINE_SNAPSHOT_ENABLED=false answers 410. Raise `version` when
    | the fields change. `requests_per_minute` is per visitor IP (limiter
    | "offline-directory").
    |
    */

    'offline_snapshot' => [
        'enabled' => (bool) env('OFFLINE_SNAPSHOT_ENABLED', true),
        'version' => 1,
        'max_age_hours' => 24,
        'max_bytes' => 1048576,
        'requests_per_minute' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Landing Page Weather
    |--------------------------------------------------------------------------
    |
    | Read by App\Services\WeatherService (Open-Meteo, no API key). All 11
    | places are fetched in ONE batch request and cached for `cache_minutes`;
    | the last good batch is kept for `stale_hours` as a backup, after which
    | the weather chip is hidden. `notes` holds the chip's suitability-note
    | rules. The coordinates are approximate municipal
    | centres (fixed public places, never visitor locations) and the browser
    | can only pick one of these keys. `failure_retry_minutes` is how long
    | the service waits after a failed call before trying again.
    | `requests_per_minute` is the visitor-IP rate limit (limiter "weather").
    |
    */

    'weather' => [
        'default_location' => 'mati',
        'cache_minutes' => 30,
        'stale_hours' => 3,
        'failure_retry_minutes' => 5,
        'timeout_seconds' => 4,
        'requests_per_minute' => 60,
        'timezone' => 'Asia/Manila',
        // Suitability note shown in the weather chip. The first rule that
        // matches wins, in this order: storm / heavy rain, strong wind, light
        // rain or drizzle, cloudy, fair and calm. Anything else shows no note.
        // Codes are WMO weather codes; wind speeds are km/h.
        // Replaces every note while an active advisory affects water activities.
        'water_advisory_note' => 'Water activities suspended',

        'notes' => [
            'storm_min_code' => 95,
            'heavy_rain_codes' => [65, 67, 82],
            'strong_wind_kmh' => 30,
            'light_rain_codes' => [51, 53, 55, 56, 57, 61, 63, 66, 80, 81],
            'cloudy_codes' => [3],
            'fair_codes' => [0, 1, 2],
            'calm_wind_kmh' => 20,
            'messages' => [
                'storm' => 'Not ideal for outdoor trips',
                'strong_wind' => 'Not ideal for island trips',
                'light_rain' => 'Better for indoor spots',
                'cloudy' => 'Good for sightseeing',
                'fair' => 'Good for beaches',
            ],
        ],
        'locations' => [
            'baganga' => ['name' => 'Baganga', 'latitude' => 7.5736, 'longitude' => 126.5594],
            'banaybanay' => ['name' => 'Banaybanay', 'latitude' => 6.9667, 'longitude' => 126.0167],
            'boston' => ['name' => 'Boston', 'latitude' => 7.8667, 'longitude' => 126.3667],
            'caraga' => ['name' => 'Caraga', 'latitude' => 7.3267, 'longitude' => 126.5653],
            'cateel' => ['name' => 'Cateel', 'latitude' => 7.7914, 'longitude' => 126.4533],
            'governor-generoso' => ['name' => 'Governor Generoso', 'latitude' => 6.6531, 'longitude' => 126.0714],
            'lupon' => ['name' => 'Lupon', 'latitude' => 6.8964, 'longitude' => 126.0167],
            'manay' => ['name' => 'Manay', 'latitude' => 7.2167, 'longitude' => 126.5333],
            'mati' => ['name' => 'City of Mati', 'latitude' => 6.9551, 'longitude' => 126.2166],
            'san-isidro' => ['name' => 'San Isidro', 'latitude' => 6.8364, 'longitude' => 126.0853],
            'tarragona' => ['name' => 'Tarragona', 'latitude' => 7.0333, 'longitude' => 126.4500],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | About Section Province Map
    |--------------------------------------------------------------------------
    |
    | Static SVG built once by scripts/build_province_map.mjs from official
    | boundaries (PSA and NAMRIA via OCHA/HDX, cod-ab-phl v03, CC BY-IGO).
    | Municipalities are matched by tbl_municipalities.mun_pcode. Landmark
    | pins use real latitude/longitude (OpenStreetMap lookups, checked
    | against the official boundaries) and are projected with the SVG's own
    | projection by App\Support\ProvinceMap. `label` places the pin's text
    | left or right of the pin; `label_gap` (map units) moves it further out,
    | with a thin leader line back to the pin. Pins are decorative, not links.
    |
    */

    'province_map' => [
        'svg_path' => 'resources/svg/davao_oriental_map.svg',
        'capital_pcode' => 'PH1102509',
        'attribution' => 'Map boundaries: PSA and NAMRIA, via OCHA/HDX (CC BY-IGO).',
        // Label nudges in map units (the map is 1000 units tall), by P-code, where a
        // name would overlap another or cross a border. `outside` puts the name
        // left of the shape (right-aligned at dx) with a leader line to it.
        'label_offsets' => [
            'PH1102502' => ['dx' => -18, 'dy' => 22],
            'PH1102507' => ['dx' => 12, 'dy' => -26],
            'PH1102506' => ['dx' => -45, 'dy' => 0, 'outside' => true],
        ],
        // Decorative sea name east of the province (aria-hidden).
        'ocean_label' => ['text' => 'Pacific Ocean', 'latitude' => 6.62, 'longitude' => 126.47],
        'landmarks' => [
            ['name' => 'Pusan Point', 'latitude' => 7.293923, 'longitude' => 126.602533, 'label' => 'left'],
            ['name' => 'Mt. Hamiguitan', 'latitude' => 6.740022, 'longitude' => 126.181881, 'label' => 'left', 'label_gap' => 70],
            ['name' => 'Pujada Bay', 'latitude' => 6.853713, 'longitude' => 126.241762, 'label' => 'right'],
            ['name' => 'Cape San Agustin', 'latitude' => 6.269319, 'longitude' => 126.192965, 'label' => 'right'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Explore Travel Tips ("Know before you go")
    |--------------------------------------------------------------------------
    |
    | The icons a PTO travel tip may use (Tabler icon class => form label),
    | and the existing public pages a tip card may link to (route name =>
    | form label). App\Http\Requests\SaveTravelTipRequest accepts only these
    | values, so a tip can never link outside the site or to a private page.
    |
    */

    'travel_tip_icons' => [
        'ti-route' => 'Route (Getting here)',
        'ti-calendar' => 'Calendar (Best time to visit)',
        'ti-leaf' => 'Leaf (Protected areas)',
        'ti-phone-call' => 'Phone (Emergency hotlines)',
        'ti-info-circle' => 'Information',
        'ti-cash' => 'Money',
        'ti-sun' => 'Weather',
        'ti-shield-check' => 'Safety',
        'ti-bus' => 'Transport',
        'ti-heart-handshake' => 'Local customs',
    ],

    'travel_tip_link_routes' => [
        'hotlines' => 'Emergency Hotlines page',
    ],

    /*
    |--------------------------------------------------------------------------
    | Event Photos
    |--------------------------------------------------------------------------
    |
    | Almost any event photo is accepted. The shortest side must be at least
    | the hard minimum (App\Rules\MinimumShortestSide), a sanity floor that
    | only blocks icons and thumbnails; portrait festival posters and
    | landscape photos are both fine. Below the "soft" size the form shows a
    | calm note that the photo may look soft, but never blocks it. Photos
    | are never upscaled. File type and size limits are the same as for
    | activity photos (App\Http\Requests\SaveTourismEventRequest).
    |
    */

    'event_image_min_shortest_side_px' => 200,

    'event_image_soft_shortest_side_px' => 800,

    /*
    |--------------------------------------------------------------------------
    | Explore Page Sections
    |--------------------------------------------------------------------------
    |
    | Sizes of the Explore page sections built by App\Services\ExploreShowcase:
    | how many upcoming events show (the full list is on /events), how many
    | listings a curated row holds, and the fewest listings a curated row
    | needs before it is shown (a thinner row is hidden).
    |
    */

    'explore' => [
        'events_limit' => 6,
        'row_size' => 8,
        'row_min_listings' => 3,
    ],

];
