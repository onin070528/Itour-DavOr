/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: LGU Manual Entry and Correct Report forms
 * (`form[data-manual-entry-form]`): a live "breakdown versus total" check,
 * focus on the server's error summary, and protection against a double
 * submit, an accidental mouse-wheel change, and leaving unsaved figures. Display only — the server (App\Support\ManualReportForm) is the
 * one that validates and stores; nothing here changes a value, a field, or
 * a rule. A blank box stays "not reported", never 0.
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
        const intTotal = intGiven ?? (intMale === null && intFemale === null ? null : (intMale ?? 0) + (intFemale ?? 0));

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
        lines.push({ tone: 'ok', text: `Sex: Male ${formatCount(intMale)} + Female ${formatCount(intFemale)} = ${formatCount(intMale + intFemale)} of ${formatCount(intTotal)}.` });
    }

    // Age groups.
    const intAgeSum = ['party_adults', 'party_children', 'party_seniors']
        .reduce((intSum, strField) => intSum + (readCount(form.elements[strField]) ?? 0), 0);

    if (intAgeSum > intTotal) {
        lines.push({ tone: 'problem', text: `Adults + Children + Seniors (${formatCount(intAgeSum)}) is more than the Total Visitors (${formatCount(intTotal)}).` });
    } else if (intAgeSum > 0) {
        lines.push({ tone: 'ok', text: `Age groups: ${formatCount(intAgeSum)} of ${formatCount(intTotal)}.` });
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
        renderCheck(form);
        form.addEventListener('input', () => renderCheck(form));
        guardDoubleSubmit(form);
        guardWheel(form);
        guardUnsavedChanges(form);

        const summary = form.querySelector('[data-error-summary]');
        if (summary) summary.focus();
    });
}
