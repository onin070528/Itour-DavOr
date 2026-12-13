/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the Group Breakdown calculations of the arrival forms
 * (resources/js/group_breakdown.js): automatic row totals, blank vs zero,
 * the total-only (unknown gender) mode, the live "assigned / Not Specified"
 * line including the non-blocking excess warning, per-group sums, the
 * request payload, the province / country search, and the steppers.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/group_breakdown.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    assignmentStatus, bucketSums, filterOptions, genderUnknownCount, originsPayload, rowTotal, sexSums, stepCount,
} from '../../resources/js/group_breakdown.js';

const split = (bucket, name, male, female) => ({ bucket, name, male, female, total: '', totalOnly: false });
const totalOnly = (bucket, name, total) => ({ bucket, name, male: '', female: '', total, totalOnly: true });

test('a split row totals Male + Female; blank stays not specified; 0 stays zero', () => {
    assert.equal(rowTotal(split('other_prov', 'Cebu', '2', '1')), 3);
    assert.equal(rowTotal(split('other_prov', 'Cebu', '2', '')), 2);
    assert.equal(rowTotal(split('other_prov', 'Cebu', '0', '')), 0);
    assert.equal(rowTotal(split('other_prov', 'Cebu', '', '')), null);
});

test('a total-only row uses its Total and ignores hidden Male / Female values', () => {
    const row = { ...totalOnly('foreign', 'Japan', '4'), male: '3', female: '1' };
    assert.equal(rowTotal(row), 4);
    assert.equal(genderUnknownCount([row, split('foreign', 'Korea', '1', '1')]), 4);
});

test('the live line covers none, partial, full and excess assignment', () => {
    assert.equal(assignmentStatus('5', []).text, '0 of 5 assigned (5 will be recorded as Not Specified)');

    const partial = assignmentStatus('5', [split('this_mun', null, '2', '1')]);
    assert.equal(partial.text, '3 of 5 assigned (2 Not Specified)');
    assert.equal(partial.notSpecified, 2);

    const full = assignmentStatus('5', [split('this_mun', null, '2', '1'), totalOnly('foreign', 'Japan', '2')]);
    assert.equal(full.text, '5 of 5 visitors assigned ✓');
    assert.equal(full.tone, 'success');

    // Excess: a warning, never a negative Not Specified, and nothing capped.
    const over = assignmentStatus('2', [split('other_prov', 'Cebu', '2', '2')]);
    assert.equal(over.over, true);
    assert.equal(over.notSpecified, 0);
    assert.equal(over.assigned, 4);
    assert.equal(over.tone, 'warning');
});

test('the line updates when a row is removed or switched to total only', () => {
    const rows = [split('other_prov', 'Cebu', '1', '1'), split('foreign', 'Japan', '1', '')];
    assert.equal(assignmentStatus('4', rows).assigned, 3);
    assert.equal(assignmentStatus('4', rows.slice(1)).assigned, 1);
    assert.equal(assignmentStatus('4', [{ ...rows[0], totalOnly: true, total: '3' }]).assigned, 3);
});

test('per-group sums match what the server stores (NULL when no row gave a part)', () => {
    const sums = bucketSums([
        split('other_prov', 'Davao City', '1', '1'),
        split('other_prov', 'Cebu', '2', ''),
        totalOnly('foreign', 'Japan', '1'),
    ]);
    assert.deepEqual(sums.other_prov, { male: 3, female: 1, total: 4 });
    assert.deepEqual(sums.foreign, { male: null, female: null, total: 1 });
    assert.deepEqual(sums.this_mun, { male: null, female: null, total: null });
    assert.deepEqual(sexSums([totalOnly('foreign', 'Japan', '1')]), { male: null, female: null });
});

test('the payload sends only the active mode and no name for the Davao Oriental groups', () => {
    const payload = originsPayload([
        { ...split('this_mun', 'ignored', '2', ''), id: 1 },
        { ...totalOnly('foreign', 'Japan', '3'), male: '9', female: '9', id: 2 },
    ]);
    assert.deepEqual(payload, [
        { bucket: 'this_mun', name: null, male: 2, female: null, total: null, totalOnly: false },
        { bucket: 'foreign', name: 'Japan', male: null, female: null, total: 3, totalOnly: true },
    ]);
});

test('the search pins the nearby places, ignores accents and case, and hides names already chosen', () => {
    const options = { pinned: ['Davao City', 'Davao del Sur'], all: ['Bohol', 'Cebu', 'Davao City', 'Davao del Sur', "Côte d'Ivoire"] };

    assert.deepEqual(filterOptions(options, ''), { pinned: ['Davao City', 'Davao del Sur'], others: ['Bohol', 'Cebu', "Côte d'Ivoire"] });
    assert.deepEqual(filterOptions(options, 'COTE'), { pinned: [], others: ["Côte d'Ivoire"] });
    assert.deepEqual(filterOptions(options, 'davao'), { pinned: [], others: ['Davao City', 'Davao del Sur'] });
    assert.deepEqual(filterOptions(options, '', ['Davao City', 'Cebu']), { pinned: ['Davao del Sur'], others: ['Bohol', "Côte d'Ivoire"] });
});

test('steppers never go negative or past 999, and minus on a blank box keeps it blank', () => {
    assert.equal(stepCount('', 1), '1');
    assert.equal(stepCount('', -1), '');
    assert.equal(stepCount('0', -1), '0');
    assert.equal(stepCount('3', -1), '2');
    assert.equal(stepCount('999', 1), '999');
});
