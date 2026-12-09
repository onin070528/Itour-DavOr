/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the dashboard toast element (resources/js/dashboard.js
 * showToast()). The message is always set as text (textContent), never as
 * HTML, so a name or title someone typed — for example
 * "<img src=x onerror=alert(1)>" in an event title shown in a PTO
 * session — is displayed as those characters and never runs. No toast
 * uses HTML formatting.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/**
 * Returns a new toast element: a tone icon followed by the message as
 * plain text. `objDocument` is the page's document (passed in so the
 * function can be tested without a browser).
 */
export function buildToastElement(objDocument, strMessage, strTone = 'success') {
    const blnIsDanger = strTone === 'danger';
    const objToast = objDocument.createElement('div');
    const objIcon = objDocument.createElement('i');
    const objText = objDocument.createElement('span');

    objToast.className = `flex items-center gap-2 rounded-sm border px-4 py-2.5 text-sm font-semibold shadow-md ${blnIsDanger ? 'bg-danger-bg text-danger border-danger/20' : 'bg-success-bg text-success border-success/20'}`;
    objIcon.className = `ti ${blnIsDanger ? 'ti-alert-triangle' : 'ti-circle-check'}`;
    objIcon.setAttribute('aria-hidden', 'true');
    objText.textContent = String(strMessage ?? '');

    objToast.appendChild(objIcon);
    objToast.appendChild(objText);

    return objToast;
}
