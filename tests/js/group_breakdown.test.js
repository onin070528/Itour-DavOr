/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the Group Breakdown calculations of the arrival forms
 * (resources/js/group_breakdown.js): automatic row totals, blank vs zero,
 * the only place chosen carrying the whole group, the older total-only
 * mode, the live "assigned / Not Specified" line including the
 * non-blocking excess warning, the one-tap "are they all male?" offer,
 * per-group sums, the request payload, the province / country search, and
 * the steppers.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/group_breakdown.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    assignmentStatus, bucketSums, effectiveRowTotal, filterOptions, genderUnknownCount, originsPayload, remainderSuggestion,
    rowTotal, sexSums, stepCount,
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
    assert.equal(assignmentStatus('', []).text, 'Enter Total Visitors above first');
    // No place chosen: no line (the heading already explains Not Specified).
    assert.equal(assignmentStatus('5', []).text, '');
    assert.equal(assignmentStatus('5', [split('this_mun', null, '', ''), split('foreign', 'Japan', '', '')]).text, '0 of 5 assigned (5 Not Specified)');

    const partial = assignmentStatus('5', [split('this_mun', null, '2', '1'), split('foreign', 'Japan', '', '')]);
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

test('the line updates when a row is removed or an older row is total only', () => {
    const rows = [split('other_prov', 'Cebu', '1', '1'), split('foreign', 'Japan', '1', '')];
    assert.equal(assignmentStatus('4', rows).assigned, 3);
    // Left with one place: the whole group is from there.
    assert.equal(assignmentStatus('4', rows.slice(1)).assigned, 4);
    // An older total-only row keeps its saved count.
    assert.equal(assignmentStatus('4', [{ ...rows[0], totalOnly: true, total: '3' }]).assigned, 3);
});

test('one place chosen counts the whole group; Male / Female stay optional and never guessed', () => {
    const lone = split('other_prov', 'Davao City', '', '');
    const status = assignmentStatus('10', [lone], (row) => row.name);
    assert.equal(status.text, 'All 10 visitors are from Davao City ✓');
    assert.equal(status.tone, 'success');
    assert.equal(effectiveRowTotal(lone, [lone], '10'), 10);
    assert.equal(genderUnknownCount([lone], '10'), 10);

    const partly = split('other_prov', 'Davao City', '', '5');
    assert.equal(genderUnknownCount([partly], '10'), 5);
    assert.deepEqual(sexSums([partly]), { male: null, female: 5 });
    assert.deepEqual(bucketSums([partly], '10').other_prov, { male: null, female: 5, total: 10 });
    assert.deepEqual(originsPayload([partly], 10), [
        { bucket: 'other_prov', name: 'Davao City', male: null, female: 5, total: 10, totalOnly: false },
    ]);

    // Male + Female above the total: counted as entered, a warning only.
    const over = assignmentStatus('3', [split('this_mun', null, '2', '2')]);
    assert.equal(over.over, true);
    assert.equal(over.assigned, 4);

    // No Total Visitors yet: the card counts only what it has.
    assert.equal(effectiveRowTotal(lone, [lone], ''), null);
});

test('the one-tap offer fills only the blank side, only with the visitors left', () => {
    const female = split('other_prov', 'Davao City', '', '5');
    assert.deepEqual(remainderSuggestion('10', [female], female), { part: 'male', label: 'Male', count: 5 });

    const male = split('this_mun', null, '3', '');
    assert.deepEqual(remainderSuggestion('10', [male], male), { part: 'female', label: 'Female', count: 7 });

    // Mixed groups: the other places' visitors are not "left".
    const other = split('foreign', 'Japan', '2', '2');
    assert.deepEqual(remainderSuggestion('10', [female, other], female), { part: 'male', label: 'Male', count: 1 });

    // No offer: both blank, both filled, nothing left, no Total, older total-only row.
    assert.equal(remainderSuggestion('10', [split('this_mun', null, '', '')], split('this_mun', null, '', '')), null);
    const both = split('this_mun', null, '4', '5');
    assert.equal(remainderSuggestion('10', [both], both), null);
    const full = split('this_mun', null, '', '10');
    assert.equal(remainderSuggestion('10', [full], full), null);
    assert.equal(remainderSuggestion('', [female], female), null);
    const older = totalOnly('foreign', 'Japan', '4');
    assert.equal(remainderSuggestion('10', [older], older), null);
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
