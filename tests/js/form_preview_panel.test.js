/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests for the event form's live preview helpers
 * (resources/js/form_preview_panel.js): the card's date label matches
 * TourismEvent::dateRangeLabel(), the place line hides an empty venue, and
 * the "already ended" check compares with the server's date.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/form_preview_panel.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { classifyPhotoSize, focusFromPoint, formatEventDateRange, formatPlaceLine, hasEventEnded, nudgeFocus, parseDateValue } from '../../resources/js/form_preview_panel.js';

test('the date label uses the same formats as TourismEvent::dateRangeLabel()', () => {
    assert.equal(formatEventDateRange('2026-12-12', '2026-12-12'), 'Dec 12, 2026');
    assert.equal(formatEventDateRange('2026-12-12', '2026-12-15'), 'Dec 12 – 15, 2026');
    assert.equal(formatEventDateRange('2026-11-30', '2026-12-02'), 'Nov 30 – Dec 2, 2026');
    assert.equal(formatEventDateRange('2026-12-30', '2027-01-02'), 'Dec 30, 2026 – Jan 2, 2027');
});

test('a missing or backwards end date shows the start date only; no start shows nothing', () => {
    assert.equal(formatEventDateRange('2026-12-12', ''), 'Dec 12, 2026');
    assert.equal(formatEventDateRange('2026-12-12', '2026-12-01'), 'Dec 12, 2026');
    assert.equal(formatEventDateRange('', '2026-12-12'), '');
});

test('date values must be real calendar dates in YYYY-MM-DD form', () => {
    assert.deepEqual(parseDateValue('2028-02-29'), { year: 2028, month: 2, day: 29 });
    assert.equal(parseDateValue('2026-02-30'), null);
    assert.equal(parseDateValue('12/12/2026'), null);
    assert.equal(parseDateValue(undefined), null);
});

test('the place line hides an empty venue and keeps the municipality', () => {
    assert.equal(formatPlaceLine('City Plaza', 'City of Mati'), 'City Plaza, City of Mati');
    assert.equal(formatPlaceLine('   ', 'Cateel'), 'Cateel');
    assert.equal(formatPlaceLine('', ''), '');
});

test('an event has ended only when its end date is before today', () => {
    assert.equal(hasEventEnded('2026-12-08', '2026-12-09'), true);
    assert.equal(hasEventEnded('2026-12-09', '2026-12-09'), false);
    assert.equal(hasEventEnded('2027-01-01', '2026-12-09'), false);
    assert.equal(hasEventEnded('', '2026-12-09'), false);
});

test('a chosen photo is refused under 200 px, noted under 800 px, and silent from 800 px', () => {
    const objTooSmall = classifyPhotoSize(199, 1600, 200, 800);
    assert.equal(objTooSmall.state, 'too-small');
    assert.equal(objTooSmall.message, 'This photo is 199 × 1600 px, which is too small. Its shortest side must be at least 200 px.');

    assert.equal(classifyPhotoSize(200, 200, 200, 800).state, 'soft');
    const objSoft = classifyPhotoSize(1200, 799, 200, 800);
    assert.equal(objSoft.state, 'soft');
    assert.equal(objSoft.message, 'This photo is 1200 × 799 px and may look soft on the event page. You can still use it.');

    assert.deepEqual(classifyPhotoSize(800, 1200, 200, 800), { state: 'ok', message: '' });
});

test('a click on the photo becomes a focus point in whole percentages, kept inside 0–100', () => {
    const objRect = { left: 100, top: 50, width: 400, height: 200 };

    assert.deepEqual(focusFromPoint(300, 150, objRect), { x: 50, y: 50 });
    assert.deepEqual(focusFromPoint(101, 199, objRect), { x: 0, y: 75 });
    assert.deepEqual(focusFromPoint(900, 0, objRect), { x: 100, y: 0 });
    assert.deepEqual(focusFromPoint(10, 10, { left: 0, top: 0, width: 0, height: 0 }), { x: 50, y: 50 });
});

test('arrow keys move the focus point and stop at the edges; other keys do nothing', () => {
    assert.deepEqual(nudgeFocus({ x: 50, y: 50 }, 'ArrowLeft'), { x: 45, y: 50 });
    assert.deepEqual(nudgeFocus({ x: 50, y: 50 }, 'ArrowDown', 1), { x: 50, y: 51 });
    assert.deepEqual(nudgeFocus({ x: 98, y: 2 }, 'ArrowRight'), { x: 100, y: 2 });
    assert.deepEqual(nudgeFocus({ x: 98, y: 2 }, 'ArrowUp'), { x: 98, y: 0 });
    assert.equal(nudgeFocus({ x: 50, y: 50 }, 'Enter'), null);
});
