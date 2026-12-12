/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Builds the dashboard toast element (resources/js/dashboard.js
 * showToast()). The message is always set as text (textContent), never as
 * HTML, so a name or title someone typed — for example
 * "<img src=x onerror=alert(1)>" in an event title shown in a PTO
 * session — is displayed as those characters and never runs. No toast
 * uses HTML formatting. Four tones: success, danger (error), warning and
 * info (neutral); errors stay on screen longest and are announced at once
 * by screen readers (role="alert"), the others politely (role="status").
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/**
 * Look of each tone. Text colours meet WCAG AA on their background
 * (warning and danger use the darker "-strong" shades).
 */
const TOAST_STYLES = {
    success: {
        classes: 'bg-success-bg text-success border-success/20',
        icon: 'ti-circle-check',
        role: 'status',
        duration: 4000,
    },
    danger: {
        classes: 'bg-danger-bg text-danger-strong border-danger/30',
        icon: 'ti-alert-triangle',
        role: 'alert',
        duration: 8000,
    },
    warning: {
        classes: 'bg-warning-bg text-warning-strong border-warning/30',
        icon: 'ti-alert-circle',
        role: 'status',
        duration: 7000,
    },
    info: {
        classes: 'bg-primary-100 text-primary-900 border-primary-300',
        icon: 'ti-info-circle',
        role: 'status',
        duration: 5000,
    },
};

/** Other names the server and scripts use for the same tones. */
const TONE_ALIASES = {
    error: 'danger',
    neutral: 'info',
};

/**
 * The tone actually used: aliases are mapped, and an unknown or missing
 * tone falls back to success (the behaviour before tones were added).
 */
export function resolveToastTone(strTone) {
    const strName = TONE_ALIASES[strTone] ?? strTone;

    return Object.hasOwn(TOAST_STYLES, strName) ? strName : 'success';
}

/**
 * How long, in milliseconds, a toast of this tone stays on screen.
 */
export function toastDuration(strTone) {
    return TOAST_STYLES[resolveToastTone(strTone)].duration;
}

/**
 * Returns a new toast element: a tone icon, the message as plain text,
 * and a dismiss button (`data-toast-close`; dashboard.js wires the click).
 * `objDocument` is the page's document (passed in so the function can be
 * tested without a browser).
 */
export function buildToastElement(objDocument, strMessage, strTone = 'success') {
    const strName = resolveToastTone(strTone);
    const objStyle = TOAST_STYLES[strName];
    const objToast = objDocument.createElement('div');
    const objIcon = objDocument.createElement('i');
    const objText = objDocument.createElement('span');
    const objClose = objDocument.createElement('button');
    const objCloseIcon = objDocument.createElement('i');

    objToast.className = `flex max-w-sm items-start gap-2 rounded-sm border px-4 py-2.5 text-sm font-semibold shadow-md ${objStyle.classes}`;
    objToast.setAttribute('role', objStyle.role);
    objToast.setAttribute('data-toast-tone', strName);
    objIcon.className = `ti ${objStyle.icon}`;
    objIcon.setAttribute('aria-hidden', 'true');
    objText.className = 'flex-1';
    objText.textContent = String(strMessage ?? '');
    objClose.className = 'ml-1 rounded-sm opacity-70 hover:opacity-100 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-current focus-visible:outline-none';
    objClose.setAttribute('type', 'button');
    objClose.setAttribute('aria-label', 'Dismiss message');
    objClose.setAttribute('data-toast-close', '');
    objCloseIcon.className = 'ti ti-x';
    objCloseIcon.setAttribute('aria-hidden', 'true');

    objClose.appendChild(objCloseIcon);
    objToast.appendChild(objIcon);
    objToast.appendChild(objText);
    objToast.appendChild(objClose);

    return objToast;
}
