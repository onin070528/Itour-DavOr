/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Contact number inputs (hotlines, establishments): digits only, at
 * most 11, grouped while typing. Same rules as App\Support\ContactNumber.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

export const MAX_DIGITS = 11;

/** Most digits of an international number (+ in front), as App\Support\ContactNumber. */
export const MAX_INTERNATIONAL_DIGITS = 15;

// Only these characters are treated as a contact number; anything else (an
// older free-text value) is left as it is for the server to reject.
const ALLOWED = /^[0-9\s()-]*$/;

function group(strDigits, arrSizes) {
    const arrGroups = [];
    let intAt = 0;
    for (const intSize of arrSizes) {
        if (intAt >= strDigits.length) break;
        arrGroups.push(strDigits.slice(intAt, intAt + intSize));
        intAt += intSize;
    }
    if (intAt < strDigits.length) arrGroups.push(strDigits.slice(intAt));

    return arrGroups.join(' ');
}

/**
 * 09xx -> 0998 598 7121; 02 -> (02) 8123 4567; 0 + area code -> (087) 388 3611;
 * up to 5 digits as typed; other local numbers -> 388 3611.
 */
export function formatContactNumber(strDigits) {
    if (strDigits.startsWith('09')) return group(strDigits, [4, 3, 4]);
    if (strDigits.startsWith('02') && strDigits.length > 2) return `(02) ${group(strDigits.slice(2), [4, 4])}`;
    if (strDigits.startsWith('0') && strDigits.length > 3) return `(${strDigits.slice(0, 3)}) ${group(strDigits.slice(3), [3, 4])}`;
    if (strDigits.length <= 5) return strDigits;

    return group(strDigits, strDigits.length === 8 ? [4, 4] : [3, 4]);
}

/**
 * A contact number as typed into an Alpine-bound field (the arrival forms):
 * a Philippine number keeps at most 11 digits, grouped as above; with
 * blnAllowInternational, a number starting with + keeps "+" and at most 15
 * digits. Any other character is dropped.
 */
export function formatContactValue(strValue, blnAllowInternational = false) {
    const strText = String(strValue ?? '');
    if (blnAllowInternational && strText.trimStart().startsWith('+')) {
        return `+${strText.replace(/\D/g, '').slice(0, MAX_INTERNATIONAL_DIGITS)}`;
    }

    return formatContactNumber(strText.replace(/\D/g, '').slice(0, MAX_DIGITS));
}

const countDigits = (strValue) => (strValue.match(/\d/g) || []).length;

/**
 * Index in the formatted value just after its nth digit.
 */
function caretAfterDigits(strFormatted, intDigits) {
    if (intDigits <= 0) return strFormatted.startsWith('(') ? 1 : 0;
    let intSeen = 0;
    for (let intI = 0; intI < strFormatted.length; intI++) {
        if (/\d/.test(strFormatted[intI]) && ++intSeen === intDigits) return intI + 1;
    }

    return strFormatted.length;
}

/**
 * Rewrites the input from its digits, keeping the caret after the same digit.
 */
function reformat(objInput, intDigitsBeforeCaret = null) {
    const strDigits = objInput.value.replace(/\D/g, '').slice(0, MAX_DIGITS);
    const strFormatted = formatContactNumber(strDigits);
    if (objInput.value !== strFormatted) objInput.value = strFormatted;
    if (intDigitsBeforeCaret !== null && document.activeElement === objInput) {
        const intCaret = caretAfterDigits(strFormatted, Math.min(intDigitsBeforeCaret, strDigits.length));
        objInput.setSelectionRange(intCaret, intCaret);
    }
}

export function initContactNumberInputs(objRoot = document) {
    objRoot.querySelectorAll('[data-contact-number]').forEach((objInput) => {
        objInput.addEventListener('beforeinput', (objEvent) => {
            const intStart = objInput.selectionStart ?? objInput.value.length;
            const intEnd = objInput.selectionEnd ?? intStart;
            const strValue = objInput.value;

            // Typing: digits only, and never past 11 digits.
            if (objEvent.inputType === 'insertText' && objEvent.data !== null) {
                const intNewDigits = countDigits(objEvent.data);
                const intKept = countDigits(strValue.slice(0, intStart)) + countDigits(strValue.slice(intEnd));
                if (intNewDigits === 0 || intKept + intNewDigits > MAX_DIGITS) objEvent.preventDefault();

                return;
            }

            // Backspace/Delete next to a space or bracket removes the digit beyond it.
            const blnIsBack = objEvent.inputType === 'deleteContentBackward';
            const blnIsForward = objEvent.inputType === 'deleteContentForward';
            if ((!blnIsBack && !blnIsForward) || intStart !== intEnd) return;

            let intI = blnIsBack ? intStart - 1 : intStart;
            while (intI >= 0 && intI < strValue.length && /\D/.test(strValue[intI])) intI += blnIsBack ? -1 : 1;
            if (intI === (blnIsBack ? intStart - 1 : intStart) || intI < 0 || intI >= strValue.length) return;

            objEvent.preventDefault();
            const intDigitsBefore = countDigits(strValue.slice(0, intI));
            objInput.value = strValue.slice(0, intI) + strValue.slice(intI + 1);
            reformat(objInput, intDigitsBefore);
        });

        // Typing, pasting, cutting, and deleting all end here: re-group from the digits.
        objInput.addEventListener('input', () => {
            const intCaret = objInput.selectionStart ?? objInput.value.length;
            reformat(objInput, countDigits(objInput.value.slice(0, intCaret)));
        });

        // Values filled in by script (edit modals) or already saved.
        const fnFormatSaved = () => {
            if (ALLOWED.test(objInput.value)) reformat(objInput);
        };
        objInput.addEventListener('change', fnFormatSaved);
        fnFormatSaved();
    });
}
