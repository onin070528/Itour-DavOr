/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests for the public event details modal
 * (resources/js/event_details_modal.js): only a plain click opens it, it
 * fills the fields as plain text (an "<img src=x onerror=alert(1)>" title
 * stays text), Escape, the close button, and the backdrop close it and
 * return focus to the card, and "Copy link" copies the event page URL.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/event_details_modal.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createEventDetailsModal, hasMapPosition, shouldOpenInModal } from '../../resources/js/event_details_modal.js';

/** A minimal element: records text, attributes, and focus; innerHTML throws. */
function makeElement(strName = 'el') {
    const objAttributes = new Map();
    const arrChildren = [];
    const objClasses = new Set();

    return {
        name: strName,
        textContent: '',
        hidden: false,
        focused: false,
        children: arrChildren,
        dataset: {},
        set innerHTML(_value) {
            throw new Error(`innerHTML must not be used (${strName})`);
        },
        setAttribute(strKey, strValue) {
            objAttributes.set(strKey, String(strValue));
        },
        getAttribute(strKey) {
            return objAttributes.has(strKey) ? objAttributes.get(strKey) : null;
        },
        removeAttribute(strKey) {
            objAttributes.delete(strKey);
        },
        appendChild(objChild) {
            arrChildren.push(objChild);
            return objChild;
        },
        remove() {},
        focus() {
            this.focused = true;
        },
        closest() {
            return null;
        },
        classList: {
            add: (strClass) => objClasses.add(strClass),
            remove: (strClass) => objClasses.delete(strClass),
            contains: (strClass) => objClasses.has(strClass),
        },
        listeners: {},
        addEventListener(strType, fnListener) {
            (this.listeners[strType] ??= []).push(fnListener);
        },
    };
}

/** A minimal <dialog>: showModal/close toggle `open`; close fires the close event. */
function makeDialog() {
    const objDialog = makeElement('dialog');
    objDialog.open = false;
    objDialog.showModal = () => {
        objDialog.open = true;
    };
    objDialog.close = () => {
        objDialog.open = false;
        (objDialog.listeners.close ?? []).forEach((fn) => fn({ type: 'close' }));
    };
    objDialog.fire = (strType, objEvent) => (objDialog.listeners[strType] ?? []).forEach((fn) => fn(objEvent));

    return objDialog;
}

function makeSetup(objOverrides = {}) {
    const objDialog = makeDialog();
    const objBody = makeElement('body');
    const objDocument = { body: objBody, createElement: (strTag) => makeElement(strTag) };
    const arrCopied = [];
    const objFields = {};

    ['image', 'placeholder', 'credit', 'title', 'dates', 'place', 'ongoing', 'description', 'contact', 'contactRow', 'mapSection', 'map', 'copyButton', 'closeButton', 'toastRoot']
        .forEach((strKey) => {
            objFields[strKey] = makeElement(strKey);
        });

    const objEvents = {
        'sambuokan-festival': {
            title: 'Sambuokan Festival',
            dates: 'Dec 12 – 15, 2026',
            place: 'City Plaza, City of Mati',
            description: 'Street dancing.\nTrade fair.',
            contact: 'City Tourism Office',
            imageUrl: '/storage/event-images/a.jpg',
            credit: null,
            isOngoing: false,
            lat: 6.95,
            lng: 126.21,
            url: 'https://itour.test/events/sambuokan-festival',
        },
        'xss-fiesta': {
            title: '<img src=x onerror=alert(1)> Fiesta',
            dates: 'Dec 20, 2026',
            place: 'Cateel',
            description: '<script>alert(1)</script>',
            contact: null,
            imageUrl: null,
            credit: null,
            isOngoing: true,
            lat: null,
            lng: null,
            url: 'https://itour.test/events/xss-fiesta',
        },
    };

    const objModal = createEventDetailsModal({
        objDialog,
        objFields,
        objEvents,
        objDocument,
        fnRenderMap: objOverrides.fnRenderMap ?? null,
        fnCopyText: async (strText) => {
            arrCopied.push(strText);
        },
    });

    return { objDialog, objBody, objFields, objModal, arrCopied };
}

test('only a plain primary click opens the modal; modifier and other-button clicks follow the link', () => {
    assert.equal(shouldOpenInModal({ button: 0 }), true);
    assert.equal(shouldOpenInModal({ button: 0, ctrlKey: true }), false);
    assert.equal(shouldOpenInModal({ button: 0, metaKey: true }), false);
    assert.equal(shouldOpenInModal({ button: 0, shiftKey: true }), false);
    assert.equal(shouldOpenInModal({ button: 1 }), false);
    assert.equal(shouldOpenInModal({ button: 0, defaultPrevented: true }), false);
});

test('opening fills every field as plain text, locks the page scroll, and moves focus into the modal', () => {
    const { objDialog, objBody, objFields, objModal } = makeSetup();
    const objCard = makeElement('card-link');

    assert.equal(objModal.open('sambuokan-festival', objCard), true);
    assert.equal(objDialog.open, true);
    assert.equal(objFields.title.textContent, 'Sambuokan Festival');
    assert.equal(objFields.place.textContent, 'City Plaza, City of Mati');
    assert.equal(objFields.description.textContent, 'Street dancing.\nTrade fair.');
    assert.equal(objFields.contactRow.hidden, false);
    assert.equal(objFields.mapSection.hidden, false);
    assert.equal(objFields.image.getAttribute('src'), '/storage/event-images/a.jpg');
    assert.equal(objFields.placeholder.hidden, true);
    assert.equal(objBody.classList.contains('overflow-hidden'), true);
    assert.equal(objFields.closeButton.focused, true);
});

test('an HTML title stays text, and missing contact, photo, and map are hidden', () => {
    const { objFields, objModal } = makeSetup();

    objModal.open('xss-fiesta', makeElement('card-link'));

    assert.equal(objFields.title.textContent, '<img src=x onerror=alert(1)> Fiesta');
    assert.equal(objFields.description.textContent, '<script>alert(1)</script>');
    assert.equal(objFields.title.children.length, 0);
    assert.equal(objFields.contactRow.hidden, true);
    assert.equal(objFields.mapSection.hidden, true);
    assert.equal(objFields.image.hidden, true);
    assert.equal(objFields.placeholder.hidden, false);
    assert.equal(objFields.ongoing.hidden, false);
});

test('an unknown slug (for example an unpublished event) does not open the modal, so the link is followed', () => {
    const { objDialog, objModal } = makeSetup();

    assert.equal(objModal.open('hidden-draft', makeElement('card-link')), false);
    assert.equal(objDialog.open, false);
});

test('Escape closes the modal, unlocks the scroll, and returns focus to the card link', () => {
    const { objDialog, objBody, objModal } = makeSetup();
    const objCard = makeElement('card-link');
    let blnPrevented = false;

    objModal.open('sambuokan-festival', objCard);
    objDialog.fire('keydown', { key: 'Escape', preventDefault: () => { blnPrevented = true; } });

    assert.equal(blnPrevented, true);
    assert.equal(objDialog.open, false);
    assert.equal(objBody.classList.contains('overflow-hidden'), false);
    assert.equal(objCard.focused, true);
    assert.equal(objModal.current, null);
});

test('a click on the backdrop or a close button closes the modal; a click inside the content does not', () => {
    const { objDialog, objModal } = makeSetup();

    objModal.open('sambuokan-festival', makeElement('card-link'));
    objDialog.fire('click', { target: makeElement('content') });
    assert.equal(objDialog.open, true);

    objDialog.fire('click', { target: objDialog });
    assert.equal(objDialog.open, false);

    objModal.open('sambuokan-festival', makeElement('card-link'));
    const objCloseButton = makeElement('close');
    objCloseButton.closest = (strSelector) => (strSelector === '[data-event-details-close]' ? objCloseButton : null);
    objDialog.fire('click', { target: objCloseButton });
    assert.equal(objDialog.open, false);
});

test('a plain click on a card link opens the modal and cancels the navigation; a Ctrl-click does not', () => {
    const { objDialog, objModal } = makeSetup();
    const objLink = makeElement('card-link');
    objLink.dataset.eventDetails = 'sambuokan-festival';
    const objTarget = makeElement('title-text');
    objTarget.closest = () => objLink;

    let blnPrevented = false;
    objModal.onDocumentClick({ target: objTarget, button: 0, preventDefault: () => { blnPrevented = true; } });
    assert.equal(blnPrevented, true);
    assert.equal(objDialog.open, true);

    objDialog.close();
    blnPrevented = false;
    objModal.onDocumentClick({ target: objTarget, button: 0, ctrlKey: true, preventDefault: () => { blnPrevented = true; } });
    assert.equal(blnPrevented, false);
    assert.equal(objDialog.open, false);
});

test('"Copy link" copies the event page URL and shows a plain-text "Link copied" toast', async () => {
    const { objFields, objModal, arrCopied } = makeSetup();

    objModal.open('sambuokan-festival', makeElement('card-link'));
    await objModal.copyLink();

    assert.deepEqual(arrCopied, ['https://itour.test/events/sambuokan-festival']);
    const objToast = objFields.toastRoot.children[0];
    assert.equal(objToast.children[1].textContent, 'Link copied');
});

test('the map is drawn only for events with coordinates and removed on close', async () => {
    let intDrawn = 0;
    let intRemoved = 0;
    const { objDialog, objModal } = makeSetup({
        fnRenderMap: async () => {
            intDrawn++;
            return { remove: () => { intRemoved++; } };
        },
    });

    assert.equal(hasMapPosition({ lat: 6.9, lng: 126.2 }), true);
    assert.equal(hasMapPosition({ lat: null, lng: 126.2 }), false);

    objModal.open('xss-fiesta', makeElement('card-link'));
    objDialog.close();
    objModal.open('sambuokan-festival', makeElement('card-link'));
    await new Promise((fnResolve) => setTimeout(fnResolve, 0));
    objDialog.close();

    assert.equal(intDrawn, 1);
    assert.equal(intRemoved, 1);
});
