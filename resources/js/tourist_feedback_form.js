/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public tourist feedback form (Objective 4), the shared
 * x-feedback-form component on the standalone page and inline on a
 * listing's detail page:
 *  - a live character counter for the feedback text;
 *  - the inline "Share Your Experience" toggle: the button is a real link
 *    to the standalone page, so without this script the link still works;
 *    with it, the form opens in a modal on the same page (aria-expanded,
 *    focus handling, Esc and the Close button close it);
 *  - Cloudflare Turnstile for the inline form, loaded only when it opens,
 *    and reset after every failed try (a token is good for one request);
 *  - sending the form with fetch (fetchWithTimeout, 20 seconds) to the
 *    same route, with the thank-you message, field errors, and friendly
 *    connection / rate-limit messages shown in place, the input kept.
 * The server still validates everything and blocks duplicates.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { fetchWithTimeout, isRequestTimeout } from './fetch_timeout';

const TURNSTILE_SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

const MESSAGE_THANK_YOU = 'Thank you. Your feedback was sent to the tourism office.';
const MESSAGE_CONNECTION = "Couldn't send your feedback. Check your connection and try again.";
const MESSAGE_TIMEOUT = 'Sending your feedback took too long. Check your connection and try again.';
const MESSAGE_RATE_LIMIT = 'Too many feedback submissions from this connection. Please wait a while and try again.';
const MESSAGE_EXPIRED = 'This page has expired. Please reload the page and try again.';
const MESSAGE_TURNSTILE_UNAVAILABLE = "Couldn't load the security check. Check your connection and try again.";
const MESSAGE_SENDING = 'Sending…';

let turnstileLoading = null;

/**
 * Wires up every [data-feedback-form] and inline [data-feedback-toggle]
 * on the page; does nothing elsewhere.
 */
export function initTouristFeedbackForm() {
    document.querySelectorAll('[data-feedback-form]').forEach(initForm);
    document.querySelectorAll('[data-feedback-toggle]').forEach(initInlineToggle);
}

/**
 * Counter and script submission for one form.
 */
function initForm(form) {
    const textArea = form.querySelector('[data-feedback-text]');
    const counter = form.querySelector('[data-feedback-count]');

    if (textArea && counter) {
        const updateCount = () => {
            counter.textContent = String(textArea.value.length);
        };

        textArea.addEventListener('input', updateCount);
        updateCount();
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        submitForm(form);
    });
}

/**
 * The detail page's "Share Your Experience" link becomes a button that
 * opens the panel it controls — a modal <dialog> on the detail page. Esc
 * (native) and the Close button close it; a backdrop click does not, so
 * typed feedback is never lost by accident. A modified click (new tab)
 * still follows the link to the standalone page.
 */
function initInlineToggle(toggle) {
    const panel = document.getElementById(toggle.getAttribute('aria-controls') ?? '');

    if (!panel) {
        return;
    }

    const heading = panel.querySelector('[data-feedback-heading]');
    const closeButton = panel.querySelector('[data-feedback-close]');
    const form = panel.querySelector('[data-feedback-form]');

    const isDialog = panel instanceof HTMLDialogElement;
    const isPanelOpen = () => (isDialog ? panel.open : !panel.hidden);

    toggle.setAttribute('role', 'button');
    toggle.setAttribute('aria-expanded', 'false');

    const setOpen = (isOpen) => {
        if (isDialog) {
            if (isOpen && !panel.open) {
                panel.showModal();
                document.body.classList.add('overflow-hidden');
            } else if (!isOpen && panel.open) {
                // The 'close' event below restores the page.
                panel.close();
                return;
            }
        } else {
            panel.hidden = !isOpen;
        }

        toggle.setAttribute('aria-expanded', String(isOpen));

        if (isOpen) {
            if (form) {
                renderTurnstile(form);
            }

            heading?.focus();
        } else {
            toggle.focus();
        }
    };

    // Esc and close() both end here: unlock the page and return focus to the button.
    if (isDialog) {
        panel.addEventListener('close', () => {
            document.body.classList.remove('overflow-hidden');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.focus();
        });
    }

    toggle.addEventListener('click', (event) => {
        const isModifiedClick = event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey;

        if (isModifiedClick) {
            return;
        }

        event.preventDefault();
        setOpen(!isPanelOpen());
    });

    // A link only reacts to Enter; a button also reacts to Space.
    toggle.addEventListener('keydown', (event) => {
        if (event.key === ' ') {
            event.preventDefault();
            setOpen(!isPanelOpen());
        }
    });

    closeButton?.addEventListener('click', () => setOpen(false));
}

/**
 * Loads the Turnstile script once (explicit rendering), resolving with
 * window.turnstile. A failed load can be tried again later.
 */
function loadTurnstile() {
    if (window.turnstile) {
        return Promise.resolve(window.turnstile);
    }

    if (!turnstileLoading) {
        turnstileLoading = new Promise((resolve, reject) => {
            const script = document.createElement('script');

            script.src = TURNSTILE_SCRIPT_URL;
            script.async = true;
            script.addEventListener('load', () => (window.turnstile ? resolve(window.turnstile) : reject(new Error('Turnstile unavailable'))));
            script.addEventListener('error', () => {
                script.remove();
                turnstileLoading = null;
                reject(new Error('Turnstile unavailable'));
            });
            document.head.appendChild(script);
        });
    }

    return turnstileLoading;
}

/**
 * Renders the inline form's Turnstile widget once. The standalone page
 * renders its own widget through its script tag (class cf-turnstile).
 */
function renderTurnstile(form) {
    const container = form.querySelector('[data-turnstile]');

    if (!container || form.dataset.feedbackMode !== 'inline' || container.dataset.widgetId) {
        return;
    }

    loadTurnstile()
        .then((turnstile) => {
            if (!container.dataset.widgetId) {
                container.dataset.widgetId = turnstile.render(container, { sitekey: container.dataset.sitekey });
            }
        })
        .catch(() => showAlert(form, MESSAGE_TURNSTILE_UNAVAILABLE));
}

/**
 * Asks Turnstile for a fresh token after a failed try (each token works
 * for one request only). Renders the inline widget if it never loaded.
 */
function resetTurnstile(form) {
    const container = form.querySelector('[data-turnstile]');

    if (!container) {
        return;
    }

    if (form.dataset.feedbackMode === 'inline' && !container.dataset.widgetId) {
        renderTurnstile(form);
        return;
    }

    if (!window.turnstile) {
        return;
    }

    try {
        window.turnstile.reset(container.dataset.widgetId || container);
    } catch {
        try {
            // The page has one widget: a reset without a target resets it.
            window.turnstile.reset();
        } catch {
            // The widget is not ready yet; it will give a token on its own.
        }
    }
}

/**
 * Sends the form with fetch and shows the outcome in place.
 */
async function submitForm(form) {
    if (form.dataset.sending === 'true') {
        return;
    }

    clearErrors(form);
    hideAlert(form);
    setSending(form, true);

    let response;

    try {
        response = await fetchWithTimeout(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
    } catch (error) {
        setSending(form, false);
        showAlert(form, isRequestTimeout(error) ? MESSAGE_TIMEOUT : MESSAGE_CONNECTION);
        resetTurnstile(form);
        return;
    }

    const body = await response.json().catch(() => ({}));

    setSending(form, false);

    if (response.ok) {
        showSuccess(form, typeof body.message === 'string' ? body.message : MESSAGE_THANK_YOU);
        return;
    }

    resetTurnstile(form);

    if (response.status === 422 && body.errors) {
        showErrors(form, body.errors);
    } else if (response.status === 429) {
        showAlert(form, MESSAGE_RATE_LIMIT);
    } else if (response.status === 419) {
        showAlert(form, MESSAGE_EXPIRED);
    } else {
        showAlert(form, MESSAGE_CONNECTION);
    }
}

/**
 * Disables the submit button and shows "Sending…" while waiting.
 */
function setSending(form, isSending) {
    const button = form.querySelector('[data-feedback-submit]');
    const label = form.querySelector('[data-feedback-submit-label]');

    form.dataset.sending = String(isSending);
    form.setAttribute('aria-busy', String(isSending));

    if (button) {
        button.disabled = isSending;
    }

    if (label) {
        label.dataset.idleText ??= label.textContent;
        label.textContent = isSending ? MESSAGE_SENDING : label.dataset.idleText;
    }
}

/**
 * Replaces the form with the thank-you message (a polite live region)
 * and moves focus to it.
 */
function showSuccess(form, message) {
    const root = form.closest('[data-feedback-root]');
    const success = root?.querySelector('[data-feedback-success]');

    if (!success) {
        window.location.assign('/feedback/thank-you');
        return;
    }

    form.hidden = true;
    success.hidden = false;
    success.querySelector('[data-feedback-success-message]').textContent = message;
    success.focus();
}

function showAlert(form, message) {
    const alert = form.querySelector('[data-feedback-alert]');

    if (alert) {
        alert.textContent = message;
        alert.hidden = false;
    }
}

function hideAlert(form) {
    const alert = form.querySelector('[data-feedback-alert]');

    if (alert) {
        alert.hidden = true;
        alert.textContent = '';
    }
}

function clearErrors(form) {
    form.querySelectorAll('[data-error-for]').forEach((slot) => {
        slot.hidden = true;
        slot.textContent = '';
    });
    form.querySelectorAll('[aria-invalid]').forEach((control) => control.removeAttribute('aria-invalid'));
}

/**
 * Shows each server validation message under its field (aspects.* share
 * one slot), opens a collapsed group that holds one, and focuses the
 * first invalid field in page order.
 *
 * @param {Record<string, string[]>} errors
 */
function showErrors(form, errors) {
    const unplacedMessages = [];

    Object.entries(errors).forEach(([field, messages]) => {
        const slotName = field.startsWith('aspects') ? 'aspects' : field;
        const slot = form.querySelector(`[data-error-for="${slotName}"]`);

        if (!slot) {
            unplacedMessages.push(messages[0]);
            return;
        }

        if (slot.hidden) {
            slot.textContent = messages[0];
            slot.hidden = false;
        }

        controlsFor(form, field).forEach((control) => control.setAttribute('aria-invalid', 'true'));
    });

    if (unplacedMessages.length > 0) {
        showAlert(form, unplacedMessages.join(' '));
    }

    const firstSlot = [...form.querySelectorAll('[data-error-for]')].find((slot) => !slot.hidden);

    if (!firstSlot) {
        return;
    }

    const group = firstSlot.closest('details');

    if (group) {
        group.open = true;
    }

    const fieldName = firstSlot.dataset.errorFor;
    const firstErrorField = Object.keys(errors).find((field) => (field.startsWith('aspects') ? 'aspects' : field) === fieldName) ?? fieldName;
    const focusTarget = controlsFor(form, firstErrorField).find((control) => control.type !== 'hidden') ?? firstSlot;

    focusTarget.focus();
}

/**
 * The visible controls for a validation key: 'aspects.service' is the
 * control named aspects[service]; 'aspects' is every aspect control.
 */
function controlsFor(form, field) {
    let selector = `[name="${CSS.escape(field)}"]`;

    if (field === 'aspects') {
        selector = '[name^="aspects["]';
    } else if (field.includes('.')) {
        const [base, ...keys] = field.split('.');

        selector = `[name="${CSS.escape(base + keys.map((key) => `[${key}]`).join(''))}"]`;
    }

    return [...form.querySelectorAll(selector)].filter((control) => control.type !== 'hidden');
}
