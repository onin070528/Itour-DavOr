/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: fetch() with a time limit, so a request on a slow or stalled
 * connection ends with a friendly message instead of waiting for minutes.
 * Uses AbortController (not AbortSignal.timeout) so it also works on older
 * Safari versions. The limit covers the wait for the server's response;
 * the small JSON bodies iTOUR reads afterwards are not timed.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** Default limit for one request, in milliseconds. */
export const REQUEST_TIMEOUT_MS = 20000;

/** Thrown by fetchWithTimeout() when the time limit is reached. */
export class RequestTimeoutError extends Error {
    constructor() {
        super('The request took too long.');
        this.name = 'RequestTimeoutError';
    }
}

/**
 * fetch(strUrl, objOptions), aborted after intTimeoutMs. Rejects with a
 * RequestTimeoutError on timeout; any other failure (offline, DNS) rejects
 * as fetch() itself does.
 */
export async function fetchWithTimeout(strUrl, objOptions = {}, intTimeoutMs = REQUEST_TIMEOUT_MS) {
    const objController = new AbortController();
    const intTimer = setTimeout(() => objController.abort(), intTimeoutMs);

    try {
        return await fetch(strUrl, { ...objOptions, signal: objController.signal });
    } catch (objError) {
        if (objController.signal.aborted) {
            throw new RequestTimeoutError();
        }

        throw objError;
    } finally {
        clearTimeout(intTimer);
    }
}

/**
 * Whether objError is the time limit of fetchWithTimeout().
 */
export function isRequestTimeout(objError) {
    return objError instanceof RequestTimeoutError;
}
