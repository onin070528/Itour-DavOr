<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Photo credit settings for the public pages, including the hero slide credits.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */
$arrDot = [
    'credit' => 'Department of Tourism (tourism.gov.ph)',
    'credit_short' => 'DOT',
    'source_url' => 'https://www.tourism.gov.ph/destination/davao-region/davao-oriental/',
    'status' => 'sourced',
];

return [

    // The phrase turned into a link inside the footer attribution text.
    'link_phrase' => $arrDot['credit'],
    'link_url' => $arrDot['source_url'],

    // Hero slide credits, keyed by photo name: the file name without a size
    // suffix or extension (slide1.jpg and slide1-1920.webp are both "slide1").
    // A slide not listed is our own.
    'hero_slides' => [
        'slide1' => $arrDot,
        'slide3' => $arrDot,
        'slide4' => $arrDot,
        'slide5' => $arrDot,
    ],

];
