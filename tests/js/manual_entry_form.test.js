/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests for the calculated, read-only figures of the LGU Manual
 * Entry / Correct Report form (resources/js/manual_entry_form.js): each
 * place-of-residence group's Total, and the Grand Total by sex (Male,
 * Female, Total) derived from the four residence groups.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/manual_entry_form.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { effectiveGroupTotal, knownSum, syncGroupTotal, syncSexTotals, syncTotalForInput } from '../../resources/js/manual_entry_form.js';

const GROUPS = ['this_mun', 'other_mun', 'other_prov', 'foreign'];

/** A minimal stand-in for a number box. */
function makeInput(objProps) {
    return { value: '', readOnly: false, dataset: {}, closest: () => null, ...objProps };
}

/**
 * A minimal stand-in for the form: the four residence groups (Male /
 * Female / Total) and the Grand Total by sex (Male / Female / Total).
 * objValues: { this_mun: { male, female, total }, ..., partyMale, partyFemale }
 */
function makeForm(objValues = {}) {
    const form = { groups: {} };

    for (const strGroup of GROUPS) {
        const group = { inputs: {} };

        for (const strPart of ['male', 'female', 'total']) {
            group.inputs[strPart] = makeInput({
                value: objValues[strGroup]?.[strPart] ?? '',
                dataset: { part: strPart },
                closest: (strSelector) => (strSelector === '[data-residence-group]' ? group : null),
            });
        }

        group.querySelector = (strSelector) => {
            const arrMatch = strSelector.match(/data-part="(\w+)"/);

            return arrMatch ? group.inputs[arrMatch[1]] ?? null : null;
        };
        form.groups[strGroup] = group;
    }

    form.elements = {
        party_male: makeInput({ name: 'party_male', value: objValues.partyMale ?? '' }),
        party_female: makeInput({ name: 'party_female', value: objValues.partyFemale ?? '' }),
    };
    form.sexTotal = makeInput({});
    form.querySelector = (strSelector) => (strSelector === '[data-sex-total]' ? form.sexTotal : null);
    form.querySelectorAll = (strSelector) => (strSelector === '[data-residence-group]' ? Object.values(form.groups) : []);

    return form;
}

/** The form as the page opens it. */
function openForm(objValues) {
    const form = makeForm(objValues);

    Object.values(form.groups).forEach((group) => syncGroupTotal(group, true));
    syncSexTotals(form, true);

    return form;
}

/** Types a value into a residence box and fires the form's input handling. */
function typeInto(form, strGroup, strPart, strValue) {
    const input = form.groups[strGroup].inputs[strPart];

    input.value = strValue;
    syncTotalForInput(form, input);
}

/** The Grand Total by sex as shown: [Male, Female, Total]. */
function grand(form) {
    return [form.elements.party_male.value, form.elements.party_female.value, form.sexTotal.value];
}

function groupTotal(form, strGroup) {
    return form.groups[strGroup].inputs.total.value;
}

function assertAllReadOnly(form) {
    assert.equal(form.elements.party_male.readOnly, true);
    assert.equal(form.elements.party_female.readOnly, true);
    assert.equal(form.sexTotal.readOnly, true);
    GROUPS.forEach((strGroup) => assert.equal(form.groups[strGroup].inputs.total.readOnly, true));
}

test('knownSum: entered figures only (0 counts); null when all are blank', () => {
    assert.equal(knownSum([null, null, null, null]), null);
    assert.equal(knownSum([0, null, null, null]), 0);
    assert.equal(knownSum([0, 0, 0, 0]), 0);
    assert.equal(knownSum([10, null, 5, null]), 15);
    assert.equal(knownSum([1, 2, 3, 4]), 10);
});

test('effectiveGroupTotal: the one calculation of the Totals and the Breakdown Check', () => {
    assert.equal(effectiveGroupTotal(123, 43, null), 166);
    assert.equal(effectiveGroupTotal(100, 0, null), 100);
    assert.equal(effectiveGroupTotal(0, 0, null), 0);
    assert.equal(effectiveGroupTotal(25, null, null), 25);
    assert.equal(effectiveGroupTotal(null, 25, null), 25);
    assert.equal(effectiveGroupTotal(null, null, null), null);
});

// --- Grand Total by sex, derived from the four residence groups ---

test('all residence figures blank: the Grand Total by sex is blank, not 0', () => {
    const form = openForm();

    assert.deepEqual(grand(form), ['', '', '']);
    assertAllReadOnly(form);
});

test('fully populated: Male and Female are the sums of the four groups, Total is Male + Female', () => {
    const form = openForm();

    typeInto(form, 'this_mun', 'male', '1');
    typeInto(form, 'this_mun', 'female', '5');
    typeInto(form, 'other_mun', 'male', '2');
    typeInto(form, 'other_mun', 'female', '6');
    typeInto(form, 'other_prov', 'male', '3');
    typeInto(form, 'other_prov', 'female', '7');
    typeInto(form, 'foreign', 'male', '4');
    typeInto(form, 'foreign', 'female', '8');

    assert.deepEqual(grand(form), ['10', '26', '36']);
    assert.deepEqual(GROUPS.map((strGroup) => groupTotal(form, strGroup)), ['6', '8', '10', '12']);
    assertAllReadOnly(form);
});

test('the example: 123 + 43 in one group gives Grand Total 123 / 43 / 166', () => {
    const form = openForm();

    typeInto(form, 'this_mun', 'male', '123');
    typeInto(form, 'this_mun', 'female', '43');

    assert.deepEqual(grand(form), ['123', '43', '166']);
    assert.equal(groupTotal(form, 'this_mun'), '166');
});

test('explicit zeros count: all groups 0 / 0 give 0 / 0 / 0', () => {
    const form = openForm();

    GROUPS.forEach((strGroup) => {
        typeInto(form, strGroup, 'male', '0');
        typeInto(form, strGroup, 'female', '0');
    });

    assert.deepEqual(grand(form), ['0', '0', '0']);
});

test('one explicit 0 among blanks: Male 0, Female blank, Total 0', () => {
    const form = openForm();

    typeInto(form, 'other_prov', 'male', '0');

    assert.deepEqual(grand(form), ['0', '', '0']);
});

test('partial: only Male figures entered — Female stays blank, Total is the Male sum', () => {
    const form = openForm();

    typeInto(form, 'this_mun', 'male', '10');
    typeInto(form, 'foreign', 'male', '4');

    assert.deepEqual(grand(form), ['14', '', '14']);
});

test('partial: Male in one group, Female in another — blanks add nothing', () => {
    const form = openForm();

    typeInto(form, 'this_mun', 'male', '10');
    typeInto(form, 'other_mun', 'female', '5');
    typeInto(form, 'other_prov', 'female', '0');

    assert.deepEqual(grand(form), ['10', '5', '15']);
    assert.deepEqual(GROUPS.map((strGroup) => groupTotal(form, strGroup)), ['10', '5', '0', '']);
});

test('changing, then clearing, residence figures recalculates at once, back to blank', () => {
    const form = openForm();

    typeInto(form, 'this_mun', 'male', '10');
    typeInto(form, 'this_mun', 'female', '5');
    assert.deepEqual(grand(form), ['10', '5', '15']);

    typeInto(form, 'this_mun', 'male', '30');
    assert.deepEqual(grand(form), ['30', '5', '35']);

    typeInto(form, 'other_mun', 'female', '12');
    assert.deepEqual(grand(form), ['30', '17', '47']);

    typeInto(form, 'this_mun', 'female', '');
    assert.deepEqual(grand(form), ['30', '12', '42']);

    typeInto(form, 'this_mun', 'male', '');
    typeInto(form, 'other_mun', 'female', '');
    assert.deepEqual(grand(form), ['', '', '']);
    assertAllReadOnly(form);
});

test('a residence Total box change (not possible by typing) does not feed the Grand Total by sex', () => {
    const form = openForm();
    const total = form.groups.this_mun.inputs.total;

    total.value = '50';
    syncTotalForInput(form, total);

    assert.deepEqual(grand(form), ['', '', '']);
});

// --- Place of Residence Totals (unchanged) ---

test('residence Totals: blank, one figure, both figures and zeros', () => {
    const form = openForm();

    assert.equal(groupTotal(form, 'this_mun'), '');

    typeInto(form, 'this_mun', 'male', '25');
    assert.equal(groupTotal(form, 'this_mun'), '25');

    typeInto(form, 'this_mun', 'female', '30');
    assert.equal(groupTotal(form, 'this_mun'), '55');

    typeInto(form, 'other_mun', 'male', '0');
    typeInto(form, 'other_mun', 'female', '0');
    assert.equal(groupTotal(form, 'other_mun'), '0');
    assertAllReadOnly(form);
});

test('each residence Total matches what the Breakdown Check counts for every blank / 0 / figure combination', () => {
    const arrValues = ['', '0', '7'];

    for (const strMale of arrValues) {
        for (const strFemale of arrValues) {
            const form = openForm();

            typeInto(form, 'this_mun', 'male', strMale);
            typeInto(form, 'this_mun', 'female', strFemale);

            const intMale = strMale === '' ? null : Number(strMale);
            const intFemale = strFemale === '' ? null : Number(strFemale);
            const intCounted = effectiveGroupTotal(intMale, intFemale, null);

            assert.equal(groupTotal(form, 'this_mun'), intCounted === null ? '' : String(intCounted), `Male "${strMale}", Female "${strFemale}"`);
        }
    }
});

// --- Opening saved reports ---

test('opening a report derives its Grand Total by sex from the saved residence figures', () => {
    const form = openForm({ this_mun: { male: '20', female: '25', total: '45' }, other_prov: { male: '10', total: '10' }, partyMale: '30', partyFemale: '25' });

    assert.deepEqual(grand(form), ['30', '25', '55']);
});

test('opening an older report keeps a saved Grand Total by sex that differs from the residence figures until a residence figure is edited', () => {
    // Saved before the residence groups: sex figures, no residence.
    const form = openForm({ partyMale: '8', partyFemale: '7' });

    assert.deepEqual(grand(form), ['8', '7', '15']);
    assertAllReadOnly(form);

    typeInto(form, 'this_mun', 'male', '6');
    assert.deepEqual(grand(form), ['6', '', '6']);
});

test('opening a saved report keeps a saved residence Total that differs from Male + Female until Male or Female is edited', () => {
    const form = openForm({ this_mun: { male: '20', female: '25', total: '50' } });

    assert.equal(groupTotal(form, 'this_mun'), '50');

    typeInto(form, 'this_mun', 'male', '21');
    assert.equal(groupTotal(form, 'this_mun'), '46');
});
