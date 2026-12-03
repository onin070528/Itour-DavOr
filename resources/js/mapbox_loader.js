/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Loads Mapbox GL JS and its stylesheet only when a map is about to
 * be shown. The files are added to the page once, however many maps ask. A
 * failed load is cleared so a later attempt can try again.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const MAPBOX_BASE_URL = 'https://api.mapbox.com/mapbox-gl-js/v3.7.0/mapbox-gl';

/** How long to wait for the files before treating the load as failed. */
const MAPBOX_LOAD_TIMEOUT_MS = 20000;

let objPendingLoad = null;

/**
 * Whether a map can be built: loads Mapbox GL when needed, then checks the
 * browser supports it. Never throws; without a public token nothing is
 * requested.
 */
export async function ensureMapbox(token) {
    if (!token) {
        return false;
    }

    try {
        await loadMapbox();

        return window.mapboxgl.supported();
    } catch (error) {
        console.error('[mapbox-loader] Mapbox GL could not be loaded:', error);

        return false;
    }
}

function loadMapbox() {
    if (window.mapboxgl) {
        return Promise.resolve();
    }

    objPendingLoad ??= new Promise((resolve, reject) => {
        const stylesheet = document.createElement('link');
        const script = document.createElement('script');
        let intLoaded = 0;

        const fail = () => {
            clearTimeout(intTimer);
            stylesheet.remove();
            script.remove();
            objPendingLoad = null;
            reject(new Error('Mapbox GL files did not load'));
        };

        // Summary comment: a map needs both files, so wait for the pair.
        const succeed = () => {
            intLoaded += 1;

            if (intLoaded < 2) {
                return;
            }

            if (!window.mapboxgl) {
                fail();
                return;
            }

            clearTimeout(intTimer);
            resolve();
        };

        const intTimer = setTimeout(fail, MAPBOX_LOAD_TIMEOUT_MS);

        stylesheet.rel = 'stylesheet';
        stylesheet.href = `${MAPBOX_BASE_URL}.css`;
        stylesheet.onload = succeed;
        stylesheet.onerror = fail;

        script.src = `${MAPBOX_BASE_URL}.js`;
        script.onload = succeed;
        script.onerror = fail;

        document.head.append(stylesheet, script);
    });

    return objPendingLoad;
}
