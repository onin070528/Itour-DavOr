/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Rollback service worker. Built to public/sw.js when
 * ITOUR_REMOVE_SERVICE_WORKER=true (vite.config.js). A browser that has the
 * iTOUR worker fetches this on its next visit; it takes over at once, deletes
 * iTOUR's caches and unregisters itself. It never reloads an open page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (objEvent) => {
    objEvent.waitUntil(
        caches.keys()
            .then((arrNames) => Promise.all(
                arrNames
                    .filter((strName) => strName.startsWith('workbox-') || strName.startsWith('itour-'))
                    .map((strName) => caches.delete(strName)),
            ))
            .then(() => self.registration.unregister()),
    );
});
