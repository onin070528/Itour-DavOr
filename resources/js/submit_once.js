/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: [data-submit-once] forms — a second click or Enter never sends a
 * report or workflow decision twice, and a request that never leaves the
 * page (stopped, failed, or a download) never leaves the form disabled.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/**
 * How long a sent form stays disabled while the page has not moved on.
 * A normal submit replaces the page well before this; if the page is still
 * here afterwards the request was stopped, failed without navigating, or
 * was a download, so the buttons work again.
 */
export const SUBMIT_ONCE_RESET_MS = 15000;

const BUSY_CLASSES = ['cursor-wait', 'opacity-60'];

/**
 * Re-enables a sent form's buttons so it can be sent again.
 */
export function resetSubmitted(form) {
    if (form.dataset.submitOnceTimer) {
        window.clearTimeout(Number(form.dataset.submitOnceTimer));
        delete form.dataset.submitOnceTimer;
    }
    delete form.dataset.submitted;
    form.querySelectorAll('button').forEach((button) => {
        button.disabled = false;
        button.classList.remove(...BUSY_CLASSES);
    });
}

/**
 * Marks a [data-submit-once] form as sent and disables its buttons, with
 * the safety reset above.
 */
export function markSubmitted(form, intResetMs = SUBMIT_ONCE_RESET_MS) {
    form.dataset.submitted = 'true';
    // After the current event, so the clicked button still submits.
    window.setTimeout(() => {
        form.querySelectorAll('button').forEach((button) => {
            button.disabled = true;
            button.classList.add(...BUSY_CLASSES);
        });
    }, 0);
    form.dataset.submitOnceTimer = String(window.setTimeout(() => resetSubmitted(form), intResetMs));
}

/**
 * Wires every form[data-submit-once] on the page.
 */
export function initSubmitOnce(root = document) {
    const forms = root.querySelectorAll('form[data-submit-once]');

    forms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitted) {
                event.preventDefault();
                return;
            }
            markSubmitted(form);
        });
    });
    // Returning with the browser's Back button must not leave them disabled.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        forms.forEach((form) => {
            if (form.dataset.submitted) resetSubmitted(form);
        });
    });
}
