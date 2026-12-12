/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests that a [data-submit-once] form (resources/js/submit_once.js)
 * blocks a second submit, and that a request which never leaves the page
 * (stopped, failed, a download) does not leave the form disabled.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/submit_once.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { initSubmitOnce, markSubmitted, resetSubmitted, SUBMIT_ONCE_RESET_MS } from '../../resources/js/submit_once.js';

let arrTimers = [];
let arrWindowListeners = {};

/**
 * A fake window whose timers run only when the test says so.
 */
function installWindow() {
    arrTimers = [];
    arrWindowListeners = {};
    globalThis.window = {
        setTimeout(fnCallback, intDelay) {
            arrTimers.push({ fnCallback, intDelay, blnCleared: false });
            return arrTimers.length;
        },
        clearTimeout(intId) {
            if (arrTimers[intId - 1]) arrTimers[intId - 1].blnCleared = true;
        },
        addEventListener(strType, fnListener) {
            (arrWindowListeners[strType] ??= []).push(fnListener);
        },
    };
}

/** Runs every pending timer with a delay up to intUpToMs. */
function runTimers(intUpToMs) {
    arrTimers.forEach((objTimer) => {
        if (!objTimer.blnCleared && !objTimer.blnRan && objTimer.intDelay <= intUpToMs) {
            objTimer.blnRan = true;
            objTimer.fnCallback();
        }
    });
}

function makeButton() {
    const arrClasses = new Set();

    return {
        disabled: false,
        classList: {
            add: (...arrNames) => arrNames.forEach((strName) => arrClasses.add(strName)),
            remove: (...arrNames) => arrNames.forEach((strName) => arrClasses.delete(strName)),
            contains: (strName) => arrClasses.has(strName),
        },
    };
}

function makeForm() {
    const arrButtons = [makeButton(), makeButton()];
    const arrListeners = {};

    return {
        dataset: {},
        buttons: arrButtons,
        querySelectorAll: () => arrButtons,
        addEventListener(strType, fnListener) {
            (arrListeners[strType] ??= []).push(fnListener);
        },
        dispatchSubmit() {
            const objEvent = { blnPrevented: false, preventDefault() { this.blnPrevented = true; } };
            (arrListeners.submit ?? []).forEach((fnListener) => fnListener(objEvent));
            return objEvent;
        },
    };
}

beforeEach(installWindow);

test('a second submit of a sent form is blocked and its buttons are disabled', () => {
    const objForm = makeForm();
    initSubmitOnce({ querySelectorAll: () => [objForm] });

    assert.equal(objForm.dispatchSubmit().blnPrevented, false);
    runTimers(0);
    assert.ok(objForm.buttons.every((objButton) => objButton.disabled));

    assert.equal(objForm.dispatchSubmit().blnPrevented, true);
});

test('a form whose request never left the page works again after the safety delay', () => {
    const objForm = makeForm();
    markSubmitted(objForm);
    runTimers(0);
    assert.ok(objForm.buttons.every((objButton) => objButton.disabled));

    runTimers(SUBMIT_ONCE_RESET_MS);

    assert.equal(objForm.dataset.submitted, undefined);
    assert.ok(objForm.buttons.every((objButton) => !objButton.disabled && !objButton.classList.contains('opacity-60')));
});

test('returning with the Back button re-enables a sent form', () => {
    const objForm = makeForm();
    initSubmitOnce({ querySelectorAll: () => [objForm] });
    objForm.dispatchSubmit();
    runTimers(0);

    arrWindowListeners.pageshow.forEach((fnListener) => fnListener({ persisted: true }));

    assert.equal(objForm.dataset.submitted, undefined);
    assert.ok(objForm.buttons.every((objButton) => !objButton.disabled));
});

test('resetting clears the pending safety timer', () => {
    const objForm = makeForm();
    markSubmitted(objForm);
    const intTimerId = Number(objForm.dataset.submitOnceTimer);

    resetSubmitted(objForm);

    assert.equal(arrTimers[intTimerId - 1].blnCleared, true);
    assert.equal(objForm.dataset.submitOnceTimer, undefined);
});
