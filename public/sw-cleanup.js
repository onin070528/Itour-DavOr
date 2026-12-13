/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Imported by the generated service worker (vite.config.js). Deletes
 * the caches earlier versions of the worker defined (itour-form-icons held the
 * CDN icon font, now a build file). Touches no other cache.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const ARR_OLD_CACHE_NAMES = ['itour-hotlines-page', 'itour-storage-notice-assets', 'itour-form-icons'];

self.addEventListener('activate', (objEvent) => {
    objEvent.waitUntil(Promise.all(ARR_OLD_CACHE_NAMES.map((strName) => caches.delete(strName))));
});
