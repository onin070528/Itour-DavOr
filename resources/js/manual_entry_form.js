/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: LGU Manual Entry and Correct Report forms
 * (`form[data-manual-entry-form]`): a live "breakdown versus total" check,
 * focus on the server's error summary, and protection against a double
 * submit, an accidental mouse-wheel change, and leaving unsaved figures;
 * and the read-only figures calculated from the place-of-residence Male and
 * Female — each group's Total and the Grand Total by sex. The server
 * (App\Support\ManualReportForm) is the one that validates and stores;
 * nothing here changes a rule. A blank box stays "not reported", never 0.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const TOTAL_FIELD = 'total_visitors';

/**
 * A box's value: null when blank (not reported), otherwise a whole number.
 */
function readCount(input) {
    if (!input || input.value.trim() === '') return null;

    const intValue = Number.parseInt(input.value, 10);

    return Number.isNaN(intValue) ? null : intValue;
}

/**
 * The group total the Breakdown Check counts and the server saves
 * (ArrivalResidence::effectiveTotal()): the Total box when filled, else
 * Male + Female when either is filled, else null (not reported). The one
 * calculation both the check and the Total box use.
 */
export function effectiveGroupTotal(intMale, intFemale, intGiven) {
    if (intGiven !== null) return intGiven;
    if (intMale === null && intFemale === null) return null;

    return (intMale ?? 0) + (intFemale ?? 0);
}

/**
 * Writes Male + Female (effectiveGroupTotal(): their sum, the one figure
 * entered, or blank when both are blank) into a read-only Total box.
 */
function writeTotal(total, intMale, intFemale) {
    const intTotal = effectiveGroupTotal(intMale, intFemale, null);

    total.value = intTotal === null ? '' : String(intTotal);
}

/**
 * A residence group's Total box: always read-only, always calculated from
 * the group's Male and Female. When the page opens (blnIsFirstLoad), a
 * saved Total that differs from that figure (recorded before the Total was
 * calculated, e.g. a group the paper report gave only as a total) is shown
 * as saved, so opening and saving a report never changes it silently;
 * editing the group's Male or Female recalculates it.
 */
export function syncGroupTotal(group, blnIsFirstLoad = false) {
    const total = group.querySelector('[data-part="total"]');
    if (!total) return;

    const intMale = readCount(group.querySelector('[data-part="male"]'));
    const intFemale = readCount(group.querySelector('[data-part="female"]'));
    const intSaved = readCount(total);
    const blnKeepsSaved = blnIsFirstLoad && intSaved !== null && intSaved !== effectiveGroupTotal(intMale, intFemale, null);

    total.readOnly = true;
    if (!blnKeepsSaved) writeTotal(total, intMale, intFemale);
}

/**
 * Sum of the entered figures (0 counts as entered); null when all of them
 * are blank, so "not reported" never shows as 0.
 */
export function knownSum(arrValues) {
    const arrKnown = arrValues.filter((intValue) => intValue !== null);

    return arrKnown.length === 0 ? null : arrKnown.reduce((intSum, intValue) => intSum + intValue, 0);
}

/**
 * The Grand Total by sex, derived from the place-of-residence groups: Male
 * is the sum of the groups' Male figures, Female of their Female figures
 * (knownSum()), and Total is Male + Female. All three are read-only. Male
 * and Female are submitted as party_male / party_female — the same figures
 * the server derives when they are blank — while Total has no name and is
 * display only. When the page opens (blnIsFirstLoad), a saved Male or
 * Female that differs from the residence groups (a report saved before
 * this section was derived, e.g. one with sex but no residence figures) is
 * shown as saved, so opening and saving a report never changes it
 * silently; editing any residence Male or Female recalculates it.
 */
export function syncSexTotals(form, blnIsFirstLoad = false) {
    const arrGroups = [...form.querySelectorAll('[data-residence-group]')];
    const arrDerived = [
        [form.elements.party_male, knownSum(arrGroups.map((group) => readCount(group.querySelector('[data-part="male"]'))))],
        [form.elements.party_female, knownSum(arrGroups.map((group) => readCount(group.querySelector('[data-part="female"]'))))],
    ];

    arrDerived.forEach(([box, intDerived]) => {
        if (!box) return;

        const intSaved = readCount(box);
        const blnKeepsSaved = blnIsFirstLoad && intSaved !== null && intSaved !== intDerived;

        box.readOnly = true;
        if (!blnKeepsSaved) box.value = intDerived === null ? '' : String(intDerived);
    });

    const total = form.querySelector('[data-sex-total]');
    if (!total) return;

    total.readOnly = true;
    writeTotal(total, readCount(form.elements.party_male), readCount(form.elements.party_female));
}

/**
 * After a residence Male or Female changes: recalculates its group's
 * Total and the Grand Total by sex.
 */
export function syncTotalForInput(form, target) {
    const strPart = target?.dataset?.part;
    if (strPart !== 'male' && strPart !== 'female') return;

    const group = target.closest('[data-residence-group]');
    if (!group) return;

    syncGroupTotal(group);
    syncSexTotals(form);
}

function formatCount(intValue) {
    return intValue.toLocaleString('en-US');
}

/**
 * Mirrors ManualReportForm::_residenceSummary(): a group's total is its
 * Total box, or Male + Female when Total is blank, or nothing when all
 * three are blank.
 */
function residenceSummary(form) {
    const summary = { sum: 0, male: 0, female: 0, has: false, groups: [] };

    form.querySelectorAll('[data-residence-group]').forEach((group) => {
        const intMale = readCount(group.querySelector('[data-part="male"]'));
        const intFemale = readCount(group.querySelector('[data-part="female"]'));
        const intGiven = readCount(group.querySelector('[data-part="total"]'));
        const intTotal = effectiveGroupTotal(intMale, intFemale, intGiven);

        summary.groups.push({ element: group, male: intMale, female: intFemale, given: intGiven });

        if (intTotal === null) return;

        summary.has = true;
        summary.sum += intTotal;
        summary.male += intMale ?? 0;
        summary.female += intFemale ?? 0;
    });

    return summary;
}

/**
 * One line of the check: tone "ok" (within the total) or "problem" (more
 * than the total — the server will refuse it), worded like the server.
 */
function checkLines(form) {
    const intTotal = readCount(form.elements[TOTAL_FIELD]);
    const residence = residenceSummary(form);
    const lines = [];

    // Per-group Male + Female against the group's own Total.
    residence.groups.forEach(({ element, male, female, given }) => {
        const message = element.querySelector('[data-group-message]');
        const intSexSum = (male ?? 0) + (female ?? 0);
        const blnIsOver = given !== null && intSexSum > given;

        if (message) {
            message.textContent = blnIsOver ? `Male + Female (${formatCount(intSexSum)}) is more than this group's Total (${formatCount(given)}).` : '';
            message.classList.toggle('hidden', !blnIsOver);
        }
    });

    if (intTotal === null) {
        return [{ tone: 'info', text: 'Enter the Total Visitors to check the breakdown against it.' }];
    }

    // Place of residence.
    if (!residence.has) {
        lines.push({ tone: 'info', text: 'Place of residence: not reported — all visitors will show as Not Specified.' });
    } else if (residence.sum > intTotal) {
        lines.push({ tone: 'problem', text: `Place of residence adds up to ${formatCount(residence.sum)}, more than the Total Visitors (${formatCount(intTotal)}).` });
    } else {
        lines.push({ tone: 'ok', text: `Place of residence: ${formatCount(residence.sum)} of ${formatCount(intTotal)} visitors${residence.sum < intTotal ? ` (${formatCount(intTotal - residence.sum)} Not Specified)` : ''}.` });
    }

    // Grand Total by sex: as given, else the residence groups' Male / Female.
    const intGivenMale = readCount(form.elements.party_male);
    const intGivenFemale = readCount(form.elements.party_female);
    const intMale = intGivenMale ?? residence.male;
    const intFemale = intGivenFemale ?? residence.female;

    if (intGivenMale !== null && intGivenMale < residence.male) {
        lines.push({ tone: 'problem', text: `Grand Total Male (${formatCount(intGivenMale)}) is less than the Male visitors entered by place of residence (${formatCount(residence.male)}).` });
    }
    if (intGivenFemale !== null && intGivenFemale < residence.female) {
        lines.push({ tone: 'problem', text: `Grand Total Female (${formatCount(intGivenFemale)}) is less than the Female visitors entered by place of residence (${formatCount(residence.female)}).` });
    }

    if (intMale + intFemale > intTotal) {
        lines.push({ tone: 'problem', text: `Male + Female (${formatCount(intMale + intFemale)}) is more than the Total Visitors (${formatCount(intTotal)}).` });
    } else if (intMale + intFemale > 0) {
        // Worded like the Grand Total by sex boxes: a blank (not reported) figure shows as "—", not 0.
        const strMale = intGivenMale === null ? '—' : formatCount(intGivenMale);
        const strFemale = intGivenFemale === null ? '—' : formatCount(intGivenFemale);

        lines.push({ tone: 'ok', text: `Sex: Male ${strMale} + Female ${strFemale} = ${formatCount(intMale + intFemale)} of ${formatCount(intTotal)}.` });
    }

    return lines;
}

const LINE_TONES = {
    ok: ['text-success', 'ti-circle-check'],
    problem: ['text-danger', 'ti-alert-triangle'],
    info: ['text-sand-700', 'ti-info-circle'],
};

function renderCheck(form) {
    const panel = form.querySelector('[data-breakdown-check]');
    const list = panel?.querySelector('[data-breakdown-check-list]');
    if (!panel || !list) return;

    list.replaceChildren(...checkLines(form).map(({ tone, text }) => {
        const [strTextClass, strIcon] = LINE_TONES[tone];
        const item = document.createElement('li');
        const icon = document.createElement('i');

        item.className = `flex items-start gap-2 ${strTextClass}`;
        icon.className = `ti ${strIcon} mt-0.5`;
        icon.setAttribute('aria-hidden', 'true');
        item.append(icon, document.createTextNode(text));

        return item;
    }));
    panel.hidden = false;
}

/**
 * One submit only: the clicked button's name/value (e.g. intent=preview)
 * is kept in a hidden field, because a disabled button is not submitted.
 */
function guardDoubleSubmit(form) {
    form.addEventListener('submit', (e) => {
        if (form.dataset.submitting === 'true') {
            e.preventDefault();
            return;
        }

        const submitter = e.submitter;
        if (submitter?.name) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = submitter.name;
            hidden.value = submitter.value;
            hidden.dataset.submitterValue = '';
            form.append(hidden);
        }

        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        form.querySelectorAll('button[type="submit"]').forEach((button) => {
            button.disabled = true;
        });

        const label = submitter?.querySelector('[data-button-label]');
        if (label) {
            label.dataset.originalText = label.textContent;
            label.textContent = 'Saving…';
        }
    });

    // Coming back with the browser's Back button restores a usable form.
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;

        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');
        form.querySelectorAll('[data-submitter-value]').forEach((hidden) => hidden.remove());
        form.querySelectorAll('[data-button-label][data-original-text]').forEach((label) => {
            label.textContent = label.dataset.originalText;
        });
        form.querySelectorAll('button[type="submit"]').forEach((button) => {
            button.disabled = false;
        });
    });
}

/**
 * Scrolling over a focused number box would change its figure: leave the box
 * instead, so the wheel only scrolls the page.
 */
function guardWheel(form) {
    form.addEventListener('wheel', (e) => {
        if (e.target.type === 'number' && e.target === document.activeElement) e.target.blur();
    }, { passive: true });
}

/**
 * Warn before leaving with typed figures that were not saved. A form sent
 * back with errors counts as unsaved; sending the form does not warn.
 */
function guardUnsavedChanges(form) {
    let blnIsDirty = form.querySelector('[data-error-summary]') !== null;

    form.addEventListener('input', () => {
        blnIsDirty = true;
    });

    window.addEventListener('beforeunload', (e) => {
        if (!blnIsDirty || form.dataset.submitting === 'true') return;

        e.preventDefault();
        e.returnValue = '';
    });
}

export function initManualEntryForms() {
    document.querySelectorAll('form[data-manual-entry-form]').forEach((form) => {
        form.querySelectorAll('[data-residence-group]').forEach((group) => syncGroupTotal(group, true));
        syncSexTotals(form, true);
        renderCheck(form);
        form.addEventListener('input', (e) => {
            syncTotalForInput(form, e.target);
            renderCheck(form);
        });
        guardDoubleSubmit(form);
        guardWheel(form);
        guardUnsavedChanges(form);

        const summary = form.querySelector('[data-error-summary]');
        if (summary) summary.focus();
    });
}
