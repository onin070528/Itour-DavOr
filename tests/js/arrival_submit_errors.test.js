/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the friendly messages of a failed arrival submission
 * (resources/js/arrival_submit_errors.js): expired session (419), too many
 * requests (429), server errors (5xx) and connection failures never show
 * the server's raw text; validation errors (422) show the field message.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/arrival_submit_errors.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { arrivalConnectionMessage, arrivalErrorMessage } from '../../resources/js/arrival_submit_errors.js';

const STAFF = { isPublic: false, isEdit: false, fallback: "Couldn't save this arrival — please try again." };
const STAFF_EDIT = { isPublic: false, isEdit: true, fallback: "Couldn't save this arrival — please try again." };
const PUBLIC = { isPublic: true, isEdit: false, fallback: "Couldn't submit your registration. Please try again." };

test('an expired session (419) asks the user to reload, never shows "CSRF token mismatch"', () => {
    const strStaff = arrivalErrorMessage(419, { message: 'CSRF token mismatch.' }, STAFF);
    const strPublic = arrivalErrorMessage(419, { message: 'CSRF token mismatch.' }, PUBLIC);

    assert.match(strStaff, /session has expired/);
    assert.match(strStaff, /reload the page/);
    assert.match(strPublic, /session expired/);
    assert.doesNotMatch(`${strStaff} ${strPublic}`, /CSRF/);
});

test('a server error (5xx) shows iTOUR wording, never "Server Error"', () => {
    [500, 502, 503].forEach((intStatus) => {
        const strStaff = arrivalErrorMessage(intStatus, { message: 'Server Error' }, STAFF);
        const strPublic = arrivalErrorMessage(intStatus, {}, PUBLIC);

        assert.doesNotMatch(strStaff, /Server Error/);
        assert.match(strStaff, /only be saved once/);
        assert.match(strPublic, /your group will only be saved once/);
    });
    assert.match(arrivalErrorMessage(500, {}, STAFF_EDIT), /Reload the record/);
});

test('too many requests (429) asks the user to wait, for staff and the public', () => {
    assert.match(arrivalErrorMessage(429, { message: 'Too Many Attempts.' }, PUBLIC), /Too many submissions/);
    assert.match(arrivalErrorMessage(429, { message: 'Too Many Attempts.' }, STAFF), /wait a minute/);
});

test('a validation error (422) shows the first field message, then the server message, then the fallback', () => {
    const objValidation = { message: 'The given data was invalid.', errors: { totalVisitors: ['Enter Total Visitors.'], date: ['Pick a date.'] } };

    assert.equal(arrivalErrorMessage(422, objValidation, STAFF), 'Enter Total Visitors.');
    assert.equal(arrivalErrorMessage(422, { message: 'This month is locked.' }, STAFF), 'This month is locked.');
    assert.equal(arrivalErrorMessage(422, {}, STAFF), STAFF.fallback);
});

test('a 403 keeps a written reason but replaces the framework default', () => {
    assert.equal(arrivalErrorMessage(403, { message: 'Your account is not linked to an establishment yet.' }, STAFF), 'Your account is not linked to an establishment yet.');
    assert.match(arrivalErrorMessage(403, { message: 'This action is unauthorized.' }, STAFF), /don't have permission/);
});

test('a body that was not JSON (an HTML error page) falls back to the friendly sentence', () => {
    assert.equal(arrivalErrorMessage(404, {}, STAFF), STAFF.fallback);
    assert.equal(arrivalErrorMessage(404, null, PUBLIC), PUBLIC.fallback);
    assert.equal(arrivalErrorMessage(400, '<html>oops</html>', STAFF), STAFF.fallback);
});

test('connection failures and timeouts have their own messages', () => {
    assert.match(arrivalConnectionMessage(false, STAFF), /check your connection/);
    assert.match(arrivalConnectionMessage(false, PUBLIC), /check your connection/);
    assert.match(arrivalConnectionMessage(true, STAFF), /only be saved once/);
    assert.match(arrivalConnectionMessage(true, STAFF_EDIT), /Reload the record/);
    assert.match(arrivalConnectionMessage(true, PUBLIC), /your group will only be saved once/);
});
