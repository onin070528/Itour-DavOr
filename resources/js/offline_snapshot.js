/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Keeps one copy of the public directory snapshot
 * (/offline-directory.json, App\Http\Controllers\OfflineDirectoryController)
 * in Cache Storage: fetched without cookies, replaced as a whole, deleted
 * after 24 hours or when the server switches the feature off. Nothing else is
 * stored here, and nothing displays the copy yet.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** The "itour-" prefix lets the rollback worker (resources/pwa/sw_remove.js) delete it. */
const CACHE_PREFIX = 'itour-offline-directory';
const CACHE_NAME = `${CACHE_PREFIX}-v1`;
const STORED_AT_HEADER = 'X-Itour-Stored-At';

const SNAPSHOT_VERSION = 1;
const LISTING_FIELDS = ['slug', 'name', 'category', 'type', 'municipality', 'barangay', 'description'];

/** Hard limits; the server's values can only make them stricter. */
const MAX_AGE_MS = 24 * 60 * 60 * 1000;
const MAX_BYTES = 1048576;

/** A copy younger than this is not fetched again. */
const REFRESH_AFTER_MS = 15 * 60 * 1000;
const TIMEOUT_MS = 15000;

/** Longest wait for an idle moment before the first refresh starts anyway. */
const IDLE_TIMEOUT_MS = 5000;

let strSnapshotUrl = null;
let isStarted = false;

/**
 * Runs on every page that loads app.js: removes an expired copy, and checks
 * again whenever the tab is shown or the connection returns.
 */
export function initOfflineSnapshot() {
    const recheck = () => {
        if (document.visibilityState === 'visible') {
            synchronize();
        }
    };

    window.addEventListener('online', recheck);
    document.addEventListener('visibilitychange', recheck);
    synchronize();
}

/**
 * Starts refreshing. Called only once the service worker has registered, so
 * nothing is stored under the Vite dev server or after a worker rollback, and
 * only on public pages (they carry data-offline-snapshot-url).
 */
export function startOfflineSnapshot() {
    strSnapshotUrl = document.body?.dataset.offlineSnapshotUrl ?? null;
    runWhenIdle(() => {
        isStarted = true;
        synchronize();
    });
}

/**
 * Runs fnTask when the browser is next idle (at most IDLE_TIMEOUT_MS later),
 * so the directory download waits until the page's own work is done.
 */
function runWhenIdle(fnTask) {
    if ('requestIdleCallback' in window) {
        window.requestIdleCallback(fnTask, { timeout: IDLE_TIMEOUT_MS });
    } else {
        setTimeout(fnTask, 1);
    }
}

/** One tab at a time, so a slow older response cannot undo a newer one. */
async function synchronize() {
    // Read now, not when the lock is granted: otherwise the page-load check
    // and the start of refreshing would both fetch.
    const mayRefresh = isStarted;

    if (!('caches' in window)) {
        return;
    }

    try {
        if (navigator.locks) {
            await navigator.locks.request(CACHE_PREFIX, () => purgeThenRefresh(mayRefresh));
        } else {
            await purgeThenRefresh(mayRefresh);
        }
    } catch (error) {
        console.warn('[offline-snapshot] not updated:', error);
    }
}

async function purgeThenRefresh(mayRefresh) {
    const intAge = await purgeExpired();

    if (!mayRefresh || !strSnapshotUrl || (intAge !== null && intAge < REFRESH_AFTER_MS)) {
        return;
    }

    if (!(await navigator.serviceWorker?.getRegistration())) {
        return;
    }

    await refresh();
}

/**
 * Deletes a copy that is too old, undated, or dated in the future (the device
 * clock moved). Returns the age of the copy that remains, or null.
 */
async function purgeExpired() {
    if (!(await caches.has(CACHE_NAME))) {
        return null;
    }

    const objCache = await caches.open(CACHE_NAME);
    const [objKey] = await objCache.keys();
    const objCopy = objKey ? await objCache.match(objKey) : undefined;

    if (objCopy) {
        const intAge = Date.now() - Number(objCopy.headers.get(STORED_AT_HEADER));
        let intMaxAge = MAX_AGE_MS;

        try {
            const fltHours = (await objCopy.json()).maxAgeHours;
            intMaxAge = Math.min(MAX_AGE_MS, fltHours * 60 * 60 * 1000);
        } catch {
            intMaxAge = 0;
        }

        if (intAge >= 0 && intAge < intMaxAge) {
            return intAge;
        }
    }

    await deleteSnapshot();

    return null;
}

/**
 * Fetches a new copy. A network problem or a temporary server error leaves the
 * stored copy and its date as they are, so it still expires on time. A "gone"
 * answer or an unacceptable body deletes it.
 */
async function refresh() {
    let objResponse;
    let objBody;

    try {
        objResponse = await fetch(strSnapshotUrl, {
            credentials: 'omit',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(TIMEOUT_MS),
        });

        if (objResponse.status === 410 || objResponse.status === 404) {
            await deleteSnapshot();
            return;
        }

        // A sign-in page of a public Wi-Fi network answers 200 with HTML.
        const isJson = (objResponse.headers.get('Content-Type') ?? '').includes('application/json');

        if (!objResponse.ok || objResponse.redirected || !isJson) {
            return;
        }

        objBody = await objResponse.arrayBuffer();
    } catch {
        return;
    }

    if (objBody.byteLength > MAX_BYTES || !isAcceptable(objBody)) {
        await deleteSnapshot();
        return;
    }

    try {
        const objCache = await caches.open(CACHE_NAME);

        // One fixed key: put() replaces the whole copy in a single step.
        await objCache.put(strSnapshotUrl, new Response(objBody, {
            headers: {
                'Content-Type': 'application/json',
                [STORED_AT_HEADER]: String(Date.now()),
            },
        }));
    } catch (error) {
        // Storage full or blocked: do not keep showing the older copy instead.
        await deleteSnapshot();
        throw error;
    }
}

/** The expected version and exactly the approved fields, nothing more. */
function isAcceptable(objBody) {
    try {
        const objSnapshot = JSON.parse(new TextDecoder().decode(objBody));

        return objSnapshot.version === SNAPSHOT_VERSION
            && objSnapshot.maxAgeHours > 0
            && Array.isArray(objSnapshot.listings)
            && objSnapshot.listings.every((objListing) => typeof objListing?.slug === 'string'
                && typeof objListing.name === 'string'
                && Object.keys(objListing).every((strKey) => LISTING_FIELDS.includes(strKey)));
    } catch {
        return false;
    }
}

/** Removes every version of the copy. */
async function deleteSnapshot() {
    const arrNames = await caches.keys();

    await Promise.all(arrNames.filter((strName) => strName.startsWith(CACHE_PREFIX)).map((strName) => caches.delete(strName)));
}
