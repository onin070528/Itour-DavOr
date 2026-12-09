/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The public event details modal (resources/views/components/
 * event-details-modal.blade.php) on Explore's "Upcoming festivals and
 * events" and on /events. Each event card stays a real link to
 * /events/{slug}: a plain click opens the modal instead; Ctrl/Cmd/Shift/Alt
 * clicks, middle clicks, "open in new tab", and no-JavaScript visits still
 * go to the page. The modal is filled from the published events' public
 * fields embedded in the page (no JSON route), always with textContent,
 * never innerHTML. Escape, the close buttons, and a click on the backdrop
 * close it; focus returns to the card link and the page scroll is restored.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { buildToastElement } from './toast.js';

/** How long the "Link copied" toast stays, in milliseconds. */
const TOAST_MS = 2500;

/**
 * Whether a click on a card link should open the modal: a plain primary
 * click only. Anything else (a modifier key, another button, or a click
 * already handled) keeps the browser's own link behavior.
 */
export function shouldOpenInModal(objClick) {
    const blnHasModifier = Boolean(objClick.ctrlKey || objClick.metaKey || objClick.shiftKey || objClick.altKey);

    return objClick.button === 0 && !blnHasModifier && !objClick.defaultPrevented;
}

/**
 * Whether an event has a usable map position (both coordinates are
 * finite numbers). Mapbox order is [lng, lat].
 */
export function hasMapPosition(objEvent) {
    return Number.isFinite(objEvent?.lat) && Number.isFinite(objEvent?.lng);
}

/**
 * Builds the modal controller around its elements. Everything it touches
 * is passed in, so it can be tested without a browser:
 * - objDialog: the <dialog>; objFields: its text targets and sections;
 * - objEvents: public fields of the published events, keyed by slug;
 * - objDocument: the page's document (scroll lock, toasts, focus);
 * - fnRenderMap(objContainer, objEvent): draws the venue map, returns a
 *   map with remove(), or null when the map cannot load;
 * - fnCopyText(strText): copies text, returns a promise.
 */
export function createEventDetailsModal({ objDialog, objFields, objEvents, objDocument, fnRenderMap = null, fnCopyText = null }) {
    let objOpener = null;
    let objCurrent = null;
    let objMap = null;

    function setText(objTarget, strValue) {
        if (objTarget) {
            objTarget.textContent = String(strValue ?? '');
        }
    }

    function setHidden(objTarget, blnIsHidden) {
        if (objTarget) {
            objTarget.hidden = blnIsHidden;
        }
    }

    function fillPhoto(objEvent) {
        const blnHasImage = typeof objEvent.imageUrl === 'string' && objEvent.imageUrl !== '';

        if (objFields.image) {
            if (blnHasImage) {
                objFields.image.setAttribute('src', objEvent.imageUrl);
            } else {
                objFields.image.removeAttribute('src');
            }

            objFields.image.setAttribute('alt', String(objEvent.title ?? ''));
        }

        setHidden(objFields.image, !blnHasImage);
        setHidden(objFields.placeholder, blnHasImage);
        setText(objFields.credit, objEvent.credit ?? '');
        setHidden(objFields.credit, !objEvent.credit);
    }

    function fill(objEvent) {
        fillPhoto(objEvent);
        setText(objFields.title, objEvent.title);
        setText(objFields.dates, objEvent.dates);
        setText(objFields.place, objEvent.place);
        setText(objFields.description, objEvent.description);
        setText(objFields.contact, objEvent.contact ?? '');
        setHidden(objFields.contactRow, !objEvent.contact);
        setHidden(objFields.ongoing, !objEvent.isOngoing);
        setHidden(objFields.mapSection, !hasMapPosition(objEvent));
    }

    function showMap(objEvent) {
        if (!hasMapPosition(objEvent) || !fnRenderMap || !objFields.map) {
            return;
        }

        // Summary comment: a failed map never breaks the modal; fnRenderMap shows the fallback itself.
        Promise.resolve(fnRenderMap(objFields.map, objEvent))
            .then((objNewMap) => {
                if (objCurrent === objEvent) {
                    objMap = objNewMap ?? null;
                } else {
                    objNewMap?.remove?.();
                }
            })
            .catch(() => {});
    }

    function removeMap() {
        objMap?.remove?.();
        objMap = null;
    }

    /**
     * Opens the modal for one published event. Returns false (so the link
     * is followed instead) when the slug is not in the embedded data.
     */
    function open(strSlug, objFrom = null) {
        const objEvent = objEvents?.[strSlug];

        if (!objEvent) {
            return false;
        }

        removeMap();
        objCurrent = objEvent;
        objOpener = objFrom;
        fill(objEvent);

        if (!objDialog.open) {
            objDialog.showModal();
        }

        objDocument.body.classList.add('overflow-hidden');
        objFields.closeButton?.focus?.();
        showMap(objEvent);

        return true;
    }

    /** Closes the dialog; cleanup runs in onClosed() (the dialog's close event). */
    function close() {
        if (objDialog.open) {
            objDialog.close();
        }
    }

    /** Restores the page after any kind of close (button, Escape, backdrop). */
    function onClosed() {
        removeMap();
        objCurrent = null;
        objDocument.body.classList.remove('overflow-hidden');

        const objReturnTo = objOpener;
        objOpener = null;
        objReturnTo?.focus?.();
    }

    function showToast(strMessage, strTone) {
        const objRoot = objFields.toastRoot;

        if (!objRoot) {
            return;
        }

        const objToast = buildToastElement(objDocument, strMessage, strTone);
        objRoot.appendChild(objToast);
        setTimeout(() => objToast.remove?.(), TOAST_MS);
    }

    async function copyLink() {
        if (!objCurrent || !fnCopyText) {
            return;
        }

        try {
            await fnCopyText(objCurrent.url);
            showToast('Link copied', 'success');
        } catch {
            showToast('The link could not be copied. Copy it from the event page instead.', 'danger');
        }
    }

    /** Document click handler: opens the modal for a plain click on a card link. */
    function onDocumentClick(objClick) {
        const objLink = objClick.target?.closest?.('[data-event-details]');

        if (!objLink || !shouldOpenInModal(objClick)) {
            return;
        }

        if (open(objLink.dataset.eventDetails, objLink)) {
            objClick.preventDefault();
        }
    }

    function onDialogClick(objClick) {
        // Summary comment: a click on the backdrop lands on the <dialog> itself.
        const blnIsBackdrop = objClick.target === objDialog;
        const blnIsCloseButton = Boolean(objClick.target?.closest?.('[data-event-details-close]'));

        if (blnIsBackdrop || blnIsCloseButton) {
            close();
        }
    }

    function onDialogKeydown(objKey) {
        if (objKey.key === 'Escape') {
            objKey.preventDefault();
            close();
        }
    }

    objDialog.addEventListener('click', onDialogClick);
    objDialog.addEventListener('keydown', onDialogKeydown);
    objDialog.addEventListener('close', onClosed);
    objFields.copyButton?.addEventListener('click', copyLink);

    return { open, close, copyLink, onDocumentClick, get current() { return objCurrent; } };
}

/**
 * Copies text to the clipboard, falling back to a hidden text field when
 * the async clipboard API is missing (plain http) or refuses.
 */
async function copyText(strText) {
    if (navigator.clipboard?.writeText && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(strText);
            return;
        } catch {
            // Summary comment: permission refused; try the text field below.
        }
    }

    const objField = document.createElement('textarea');
    objField.value = strText;
    objField.setAttribute('readonly', '');
    objField.className = 'fixed -left-[9999px] opacity-0';
    document.getElementById('event-details-modal')?.appendChild(objField);
    objField.select();
    const blnCopied = document.execCommand('copy');
    objField.remove();

    if (!blnCopied) {
        throw new Error('copy failed');
    }
}

/**
 * Wires the modal on pages that render x-event-details-modal.
 * fnRenderMap comes from resources/js/app.js (the shared Mapbox venue map).
 */
export function initEventDetailsModal({ fnRenderMap = null } = {}) {
    const objDialog = document.getElementById('event-details-modal');
    const objData = document.getElementById('event-details-data');

    if (!objDialog || !objData || typeof objDialog.showModal !== 'function') {
        return null;
    }

    let objEvents = {};

    try {
        objEvents = JSON.parse(objData.textContent) ?? {};
    } catch (errParse) {
        console.error('[event-details] invalid event data:', errParse);
        return null;
    }

    const fnField = (strSelector) => objDialog.querySelector(strSelector);
    const objModal = createEventDetailsModal({
        objDialog,
        objEvents,
        objDocument: document,
        fnRenderMap,
        fnCopyText: copyText,
        objFields: {
            image: fnField('[data-event-details-image]'),
            placeholder: fnField('[data-event-details-placeholder]'),
            credit: fnField('[data-event-details-credit]'),
            title: fnField('[data-event-details-title]'),
            dates: fnField('[data-event-details-dates]'),
            place: fnField('[data-event-details-place]'),
            ongoing: fnField('[data-event-details-ongoing]'),
            description: fnField('[data-event-details-description]'),
            contact: fnField('[data-event-details-contact]'),
            contactRow: fnField('[data-event-details-contact-row]'),
            mapSection: fnField('[data-event-details-map-section]'),
            map: fnField('#event-details-map'),
            copyButton: fnField('[data-event-details-copy]'),
            closeButton: fnField('[data-event-details-close]'),
            toastRoot: fnField('[data-event-details-toasts]'),
        },
    });

    document.addEventListener('click', (objClick) => objModal.onDocumentClick(objClick));

    return objModal;
}
