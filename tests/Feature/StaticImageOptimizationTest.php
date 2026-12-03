<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Verifies the optimized static images are referenced and only the first hero slide loads up front.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */
test('the optimized copies exist, are small WebP files and the originals are kept', function (string $strCopy, string $strOriginal, int $intWidth) {
    $strDirectory = storage_path('app/public/itour-images/');
    [$intCopyWidth, , $intType] = getimagesize($strDirectory.$strCopy);

    expect($intType)->toBe(IMAGETYPE_WEBP);
    expect($intCopyWidth)->toBe($intWidth);
    expect(filesize($strDirectory.$strCopy))->toBeLessThan(filesize($strDirectory.$strOriginal));
})->with([
    ['hero-dahican-sunrise-1920.webp', 'hero-dahican-sunrise.jpg', 1920],
    ['slide1-1920.webp', 'slide1.jpg', 1920],
    ['slide3-1920.webp', 'slide3.jpg', 1920],
    ['slide4-1920.webp', 'slide4.jpg', 1920],
    ['slide5-1920.webp', 'slide5.jpg', 1920],
    ['davor-tourism-128.webp', 'davor-tourism.jpg', 128],
    ['ori-chatbot-ai-128.webp', 'ori-chatbot-ai.png', 128],
]);

test('only the first hero slide has a source and the chatbot avatar is lazy', function () {
    $strHtml = $this->get('/')->assertOk()->getContent();
    preg_match_all('#<img\s+data-hero-slide="\d".*?>#s', $strHtml, $arrSlides);

    expect($arrSlides[0])->toHaveCount(5);
    expect($arrSlides[0][0])->toContain(' src=')->toContain('fetchpriority="high"')->toContain('data-fallback=');

    foreach (array_slice($arrSlides[0], 1) as $strSlide) {
        expect($strSlide)->toContain('data-src=')->not->toMatch('/\ssrc=/');
    }

    preg_match_all('#<img[^>]*ori-chatbot-ai-128\.webp[^>]*>#s', $strHtml, $arrAvatars);

    expect($arrAvatars[0])->toHaveCount(2);

    foreach ($arrAvatars[0] as $strAvatar) {
        expect($strAvatar)->toContain('loading="lazy"');
    }
});
