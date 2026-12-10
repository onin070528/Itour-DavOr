/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Keeps an arrival form on the device when there is no signal
 * — the public QR Check-in (visitor's phone) and the establishment's Record
 * Arrival — and sends it automatically once the connection returns (mobile
 * data or Wi-Fi). Each saved item keeps its submissionKey, so a repeated
 * send is stored by the server only once. An establishment's saved arrival
 * is bound to its account (owner token) and is only ever sent while that
 * same account is signed in. An item leaves the queue as soon as the server
 * accepts or permanently refuses it.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const DB_NAME = 'itour-offline';
const STORE_NAME = 'checkin_queue';
const SEND_TIMEOUT_MS = 30000;
/** A saved check-in older than this is dropped instead of being sent. */
const MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000;

let blnSyncing = false;
let blnSignInNoticeShown = false;

function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(STORE_NAME, { keyPath: 'submissionKey' });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function runStore(mode, action) {
    const db = await openDatabase();

    return new Promise((resolve, reject) => {
        const tx = db.transaction(STORE_NAME, mode);
        const result = action(tx.objectStore(STORE_NAME));
        tx.oncomplete = () => {
            db.close();
            resolve(result.result);
        };
        tx.onerror = () => {
            db.close();
            reject(tx.error);
        };
    });
}

function todayLocal() {
    const now = new Date();
    const pad = (value) => String(value).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/** Whether this browser can keep a check-in locally. */
export function canQueueCheckin() {
    return typeof indexedDB !== 'undefined';
}

/** The signed-in establishment's opaque owner token (dashboard pages only). */
function currentOwner() {
    return document.querySelector('meta[name="itour-queue-owner"]')?.content ?? null;
}

/**
 * Saves a form on the device. Resolves true when stored.
 * options.staff: true for an establishment's Record Arrival (bound to the
 * signed-in account; its own date is kept); false for the public check-in.
 */
export async function queueCheckin(actionUrl, payload, options = {}) {
    if (!canQueueCheckin()) return false;

    const blnStaff = options.staff === true;
    const strOwner = blnStaff ? currentOwner() : null;

    // A staff form with no account marker could be sent by the wrong account.
    if (blnStaff && !strOwner) return false;

    try {
        await runStore('readwrite', (store) => store.put({
            submissionKey: payload.submissionKey,
            actionUrl,
            tokenUrl: options.tokenUrl ?? actionUrl,
            owner: strOwner,
            // A public check-in keeps the day it was filled in, not the day it is sent.
            payload: blnStaff ? payload : { ...payload, visitedDate: todayLocal() },
            savedAt: Date.now(),
        }));

        return true;
    } catch {
        return false;
    }
}

export async function countQueuedCheckins() {
    try {
        return (await runStore('readonly', (store) => store.count())) ?? 0;
    } catch {
        return 0;
    }
}

async function freshCsrfToken(tokenUrl) {
    // A page of the same form (the QR check-in page, or Record Arrival) carries a token.
    const response = await fetch(tokenUrl, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
    const html = await response.text();

    return html.match(/<meta name="csrf-token" content="([^"]+)"/)?.[1] ?? null;
}

async function send(item, csrfToken) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), SEND_TIMEOUT_MS);

    try {
        return await fetch(item.actionUrl, {
            method: 'POST',
            credentials: 'same-origin',
            signal: controller.signal,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken ?? '',
            },
            body: JSON.stringify(item.payload),
        });
    } finally {
        clearTimeout(timer);
    }
}

/**
 * Sends every saved check-in. Returns how many reached the server.
 * Network errors, 429 and 5xx keep the item for the next try; any other
 * answer (saved, duplicate, or refused with 4xx) removes it.
 */
export async function syncQueuedCheckins() {
    if (blnSyncing || !canQueueCheckin() || !navigator.onLine) return 0;

    blnSyncing = true;
    let intSent = 0;

    try {
        const items = (await runStore('readonly', (store) => store.getAll())) ?? [];

        const strOwner = currentOwner();
        let blnSignInNeeded = false;

        for (const item of items) {
            if (Date.now() - item.savedAt > MAX_AGE_MS) {
                await runStore('readwrite', (store) => store.delete(item.submissionKey));
                continue;
            }

            // An establishment's arrival is sent only by the account that saved it.
            if (item.owner && item.owner !== strOwner) {
                blnSignInNeeded = blnSignInNeeded || strOwner === null;
                continue;
            }

            try {
                let token = document.querySelector('meta[name="csrf-token"]')?.content ?? null;
                let response = await send(item, token);

                // Expired session or token: get a fresh one and try once more.
                if (response.status === 419) {
                    token = await freshCsrfToken(item.tokenUrl ?? item.actionUrl);
                    response = await send(item, token);
                }

                // 401: the session ended; the saved arrival waits for a new sign-in.
                const blnRetryLater = [401, 419, 429].includes(response.status) || response.status >= 500;

                if (response.status === 401) blnSignInNeeded = true;

                if (blnRetryLater) continue;

                await runStore('readwrite', (store) => store.delete(item.submissionKey));
                if (response.ok) intSent++;
            } catch {
                // Still offline or a slow link: stop and wait for the next trigger.
                break;
            }
        }
        if (blnSignInNeeded && !blnSignInNoticeShown) {
            blnSignInNoticeShown = true;
            window.dispatchEvent(new CustomEvent('itour:toast', {
                detail: { message: 'Saved arrivals are waiting. Sign in to send them.', tone: 'neutral' },
            }));
        }
    } catch {
        // IndexedDB unavailable: nothing to send.
    } finally {
        blnSyncing = false;
    }

    if (intSent > 0) {
        window.dispatchEvent(new CustomEvent('itour:toast', {
            detail: { message: intSent === 1 ? 'Your saved entry was sent.' : `${intSent} saved entries were sent.`, tone: 'success' },
        }));
    }

    return intSent;
}

/** Sends saved check-ins now, when the connection returns, and when the tab is shown again. */
export function initOfflineCheckinSync() {
    if (!canQueueCheckin()) return;

    window.addEventListener('online', () => setTimeout(syncQueuedCheckins, 1500));
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') syncQueuedCheckins();
    });
    // Phones can report "online" while a weak link still fails: keep trying.
    setInterval(syncQueuedCheckins, 60000);
    syncQueuedCheckins();
}
