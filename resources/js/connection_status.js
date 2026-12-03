/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: A small online/offline notice driven by the browser's connection
 * events. It stays while the connection is lost, confirms briefly when it
 * returns, and never blocks clicks or changes the page underneath.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** A connection that drops and returns within this time is not announced. */
const SETTLE_MS = 1000;

/** How long the "restored" confirmation stays. */
const RESTORED_MS = 4000;

const PILL_CLASSES = 'flex max-w-full items-center gap-2 rounded-lg border px-4 py-2 text-xs font-semibold text-sand-900 shadow-md sm:text-sm';

export function initConnectionStatus() {
    // The live region exists before any message, so screen readers announce it.
    const region = document.createElement('div');
    region.id = 'connection-status';
    region.setAttribute('role', 'status');
    region.setAttribute('aria-live', 'polite');
    // Below the public and dashboard headers, so it never hides their navigation.
    region.className = 'pointer-events-none fixed inset-x-0 top-28 z-[65] flex justify-center px-3 print:hidden';
    document.body.appendChild(region);

    let isShownOffline = false;
    let settleTimer = null;
    let hideTimer = null;

    function show(message, toneClasses, dotClass) {
        const pill = document.createElement('p');
        pill.className = `${PILL_CLASSES} ${toneClasses}`;

        const dot = document.createElement('span');
        dot.className = `h-2 w-2 shrink-0 rounded-full ${dotClass}`;
        dot.setAttribute('aria-hidden', 'true');

        pill.append(dot, document.createTextNode(message));
        region.replaceChildren(pill);
    }

    function update() {
        const isOffline = !navigator.onLine;

        if (isOffline === isShownOffline) {
            return;
        }

        isShownOffline = isOffline;
        clearTimeout(hideTimer);

        if (isOffline) {
            show("No internet connection. Anything you send now won't reach iTOUR.", 'border-warning bg-warning-bg', 'bg-warning');
            return;
        }

        show('Connection restored.', 'border-success bg-success-bg', 'bg-success');
        hideTimer = setTimeout(() => region.replaceChildren(), RESTORED_MS);
    }

    function updateAfterSettling() {
        clearTimeout(settleTimer);
        settleTimer = setTimeout(update, SETTLE_MS);
    }

    window.addEventListener('online', updateAfterSettling);
    window.addEventListener('offline', updateAfterSettling);
    update();
}
