<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Minimum local transport fare notice shown when hovering a
 * municipality on the maps. Keys are the Explore municipality names
 * (TourismCatalog::municipalities()). Update this file when an LGU publishes
 * a new fare notice; nothing here is stored in the database.
 *
 * basis:
 *   'reported' = an ordinance/notice was found in public sources, but it is
 *                indexed or reported secondhand, so confirm with the LGU.
 *   'dated'    = only an old source was found; the fare may have changed.
 *   'partial'  = no fare notice found; the figure is a rough estimate.
 *
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */
$arrPartial = [
    'mode' => 'Tricycle / habal-habal (municipal)',
    'minimum_fare' => '₱10–₱20 (estimate)',
    'basis' => 'partial',
    'notice' => 'No published fare notice found. Partial pricing only; confirm the fare with the driver or the LGU before riding.',
    'source' => 'No official source found',
];

return [
    'checked_on' => '2026-12-12',

    'municipalities' => [
        'City of Mati' => [
            'mode' => 'Tricycle (city)',
            'minimum_fare' => '₱9–₱15 (follows fuel price)',
            'basis' => 'reported',
            'notice' => 'City Ordinance No. 527 (s. 2022) ties the minimum tricycle fare to pump prices. Confirm the current rate with the City Tourism Office.',
            'source' => 'City Ordinance No. 527 (s. 2022), as reported by PIA Davao',
        ],
        'Baganga' => [
            'mode' => 'Tricycle (municipal)',
            'minimum_fare' => '₱7 (older figure)',
            'basis' => 'dated',
            'notice' => 'Ordinance No. 37 (s. 2014) sets fares and a 20% discount for seniors, PWDs and students. The ₱7 minimum is from about 2016 and may have changed.',
            'source' => 'Baganga Ordinance No. 37 (s. 2014); travel blog, 2016',
        ],
        'Banaybanay' => $arrPartial,
        'Boston' => $arrPartial,
        'Caraga' => $arrPartial,
        'Cateel' => $arrPartial,
        'Governor Generoso' => $arrPartial,
        'Lupon' => $arrPartial,
        'Manay' => $arrPartial,
        'San Isidro' => $arrPartial,
        'Tarragona' => $arrPartial,
    ],
];
