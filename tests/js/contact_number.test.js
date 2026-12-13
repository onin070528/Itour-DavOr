/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the contact number formatting of the arrival forms
 * (formatContactValue() in resources/js/contact_number.js): a Philippine
 * number keeps at most 11 digits, grouped; with international numbers
 * allowed, a leading + keeps at most 15 digits; other characters drop.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/contact_number.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatContactValue } from '../../resources/js/contact_number.js';

test('a Philippine number stops at 11 digits and is grouped', () => {
    assert.equal(formatContactValue('09171234567'), '0917 123 4567');
    assert.equal(formatContactValue('05615602205156156113'), '(056) 156 0220 5');
    assert.equal(formatContactValue('0917-123-4567 ext'), '0917 123 4567');
});

test('a + number is international only where allowed, up to 15 digits', () => {
    assert.equal(formatContactValue('+81 90 1234 5678', true), '+819012345678');
    assert.equal(formatContactValue('+1234567890123456789', true), '+123456789012345');
    assert.equal(formatContactValue('+', true), '+');
    // Without the option, + is dropped and the 11-digit limit applies.
    assert.equal(formatContactValue('+81 90 1234 5678'), '819 0123 4567');
});

test('blank stays blank', () => {
    assert.equal(formatContactValue('', true), '');
    assert.equal(formatContactValue(null, true), '');
});
