/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Loads Mapbox GL JS and its stylesheet only when a map is about to
 * be shown. The files are added to the page once, however many maps ask. A
 * failed load is cleared so a later attempt can try again. whenNearViewport()
 * lets a map further down a page wait until the visitor scrolls close to it.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const MAPBOX_BASE_URL = 'https://api.mapbox.com/mapbox-gl-js/v3.7.0/mapbox-gl';

/** How long to wait for the files before treating the load as failed. */
const MAPBOX_LOAD_TIMEOUT_MS = 20000;

/** How far outside the screen a waiting map starts loading, so it is usually ready when reached. */
const NEAR_VIEWPORT_MARGIN = '600px 0px';

let objPendingLoad = null;

/**
 * Calls fnStart once, as soon as objElement is on the screen or within
 * NEAR_VIEWPORT_MARGIN of it (at once when it already is). Mapbox GL is about
 * 1.4 MB of script, so a map below the first screen loads only when needed.
 * Without IntersectionObserver fnStart is called at once.
 */
export function whenNearViewport(objElement, fnStart) {
    if (!('IntersectionObserver' in window)) {
        fnStart();
        return;
    }

    // An entry already queued when disconnect() runs must not start it twice.
    let blnStarted = false;
    const objObserver = new IntersectionObserver((arrEntries) => {
        if (blnStarted || !arrEntries.some((objEntry) => objEntry.isIntersecting)) {
            return;
        }

        blnStarted = true;
        objObserver.disconnect();
        fnStart();
    }, { rootMargin: NEAR_VIEWPORT_MARGIN });

    objObserver.observe(objElement);
}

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
