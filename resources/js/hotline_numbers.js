/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The "Other contact numbers" rows of the PTO hotline form: add and
 * remove rows (up to data-max), fill them from the Edit button's
 * data-hotline-numbers list, and clear them for "Add Hotline". Field names
 * are numbers[i][label] and numbers[i][number]; the server validates them.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { initContactNumberInputs } from './contact_number';

export function initHotlineNumbers() {
    const objField = document.querySelector('[data-hotline-numbers-field]');

    if (!objField) {
        return;
    }

    const objRows = objField.querySelector('[data-hotline-number-rows]');
    const objTemplate = objField.querySelector('[data-hotline-number-template]');
    const objAddButton = objField.querySelector('[data-hotline-number-add]');
    const intMax = Number(objField.dataset.max ?? 0);
    const objModal = objField.closest('[data-modal]') ?? document;

    /** Gives every row its numbers[i][...] names, in display order, and shows Add only below the limit. */
    function renumber() {
        objRows.querySelectorAll('[data-hotline-number-row]').forEach((objRow, intIndex) => {
            objRow.querySelectorAll('[data-number-field]').forEach((objInput) => {
                objInput.name = `numbers[${intIndex}][${objInput.dataset.numberField}]`;
            });
        });

        objAddButton.hidden = objRows.children.length >= intMax;
    }

    function addRow(objValues = {}) {
        if (objRows.children.length >= intMax) {
            return null;
        }

        const objRow = objTemplate.content.firstElementChild.cloneNode(true);
        objRow.querySelector('[data-number-field="label"]').value = objValues.label ?? '';
        objRow.querySelector('[data-number-field="number"]').value = objValues.number ?? '';
        objRow.querySelector('[data-hotline-number-remove]').addEventListener('click', () => {
            objRow.remove();
            renumber();
        });

        objRows.appendChild(objRow);
        initContactNumberInputs(objRow);
        renumber();

        return objRow;
    }

    function setRows(arrNumbers) {
        objRows.replaceChildren();
        arrNumbers.forEach((objNumber) => addRow(objNumber));
        renumber();
    }

    objAddButton.addEventListener('click', () => {
        addRow()?.querySelector('[data-number-field="number"]')?.focus();
    });

    // Summary comment: "Edit" fills the rows from that hotline; "Add Hotline" starts with none.
    const strModalId = objModal.id ?? '';
    document.querySelectorAll(`[data-edit-trigger="${strModalId}"]`).forEach((objTrigger) => {
        objTrigger.addEventListener('click', () => {
            let arrNumbers = [];

            try {
                arrNumbers = JSON.parse(objTrigger.dataset.hotlineNumbers || '[]');
            } catch {
                arrNumbers = [];
            }

            setRows(Array.isArray(arrNumbers) ? arrNumbers : []);
        });
    });
    document.querySelectorAll(`[data-modal-open="${strModalId}"]:not([data-edit-trigger])`).forEach((objTrigger) => {
        objTrigger.addEventListener('click', () => setRows([]));
    });

    renumber();
}
