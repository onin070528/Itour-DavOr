/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The guidance side panel of the event and travel tip forms on the
 * PTO and LGU dashboards: a live preview card that follows what is typed, a
 * "Make it engaging" checklist, the "already ended" warning on the publish
 * and submit buttons, the collapsible map location section, and the
 * collapsible "Preview" panel on tablets and phones.
 * Every user-entered value is written with textContent (never innerHTML),
 * and the preview is display only: the server validates and saves.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** The viewport width at which the panel sits beside the form (Tailwind xl, 1280px). */
const SIDE_PANEL_QUERY = '(min-width: 80rem)';

const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/**
 * Parses a "YYYY-MM-DD" date input value into its parts, or null when it
 * is empty or not a real calendar date.
 */
export function parseDateValue(strValue) {
    const arrMatch = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(strValue ?? ''));

    if (!arrMatch) {
        return null;
    }

    const intYear = Number(arrMatch[1]);
    const intMonth = Number(arrMatch[2]);
    const intDay = Number(arrMatch[3]);
    const objDate = new Date(Date.UTC(intYear, intMonth - 1, intDay));
    const blnIsRealDate = objDate.getUTCFullYear() === intYear && objDate.getUTCMonth() === intMonth - 1 && objDate.getUTCDate() === intDay;

    return blnIsRealDate ? { year: intYear, month: intMonth, day: intDay } : null;
}

/**
 * The card's date label, in the same format as
 * TourismEvent::dateRangeLabel(): "Dec 12, 2026", "Dec 12 – 15, 2026",
 * "Dec 30 – Jan 2, 2027" (same year), or "Dec 30, 2026 – Jan 2, 2027".
 * An end date before the start, or a missing date, shows the start only.
 */
export function formatEventDateRange(strStart, strEnd) {
    const objStart = parseDateValue(strStart);
    const objEnd = parseDateValue(strEnd);

    if (!objStart) {
        return '';
    }

    const strStartMonth = MONTH_NAMES[objStart.month - 1];
    const blnHasValidEnd = objEnd !== null && compareDates(objEnd, objStart) >= 0;

    if (!blnHasValidEnd || compareDates(objStart, objEnd) === 0) {
        return `${strStartMonth} ${objStart.day}, ${objStart.year}`;
    }

    const strEndMonth = MONTH_NAMES[objEnd.month - 1];

    if (objStart.year === objEnd.year && objStart.month === objEnd.month) {
        return `${strStartMonth} ${objStart.day} – ${objEnd.day}, ${objEnd.year}`;
    }

    if (objStart.year === objEnd.year) {
        return `${strStartMonth} ${objStart.day} – ${strEndMonth} ${objEnd.day}, ${objEnd.year}`;
    }

    return `${strStartMonth} ${objStart.day}, ${objStart.year} – ${strEndMonth} ${objEnd.day}, ${objEnd.year}`;
}

/**
 * Whether the event's end date ("YYYY-MM-DD") is before today
 * ("YYYY-MM-DD", the server's date in Asia/Manila). A missing end date is
 * never "ended".
 */
export function hasEventEnded(strEnd, strToday) {
    const objEnd = parseDateValue(strEnd);
    const objToday = parseDateValue(strToday);

    if (!objEnd || !objToday) {
        return false;
    }

    return compareDates(objEnd, objToday) < 0;
}

/**
 * The preview card's place line: "Venue, Municipality", or only the
 * municipality when the venue is empty (the venue is optional).
 */
export function formatPlaceLine(strVenue, strMunicipality) {
    return [String(strVenue ?? '').trim(), String(strMunicipality ?? '').trim()]
        .filter((strPart) => strPart !== '')
        .join(', ');
}

/**
 * Sorts a chosen event photo by its real size (shortest side), matching
 * the server's rule: under intMinPx it is refused ('too-small', the same
 * message as App\Rules\MinimumShortestSide); under intSoftPx it is
 * accepted with a calm note ('soft'); otherwise nothing is shown ('ok').
 */
export function classifyPhotoSize(intWidth, intHeight, intMinPx, intSoftPx) {
    const intShortest = Math.min(intWidth, intHeight);

    if (intShortest < intMinPx) {
        return { state: 'too-small', message: `This photo is ${intWidth} × ${intHeight} px, which is too small. Its shortest side must be at least ${intMinPx} px.` };
    }

    if (intShortest < intSoftPx) {
        return { state: 'soft', message: `This photo is ${intWidth} × ${intHeight} px and may look soft on the event page. You can still use it.` };
    }

    return { state: 'ok', message: '' };
}

/** Negative, zero, or positive as date A is before, equal to, or after date B. */
function compareDates(objA, objB) {
    return (objA.year - objB.year) * 10000 + (objA.month - objB.month) * 100 + (objA.day - objB.day);
}

/**
 * The panel is a <details> element: always open beside the form on wide
 * screens (its summary is hidden there), and a collapsed "Preview" section
 * above the form on tablets and phones. It is rendered open, so without
 * JavaScript the preview simply stays visible.
 */
export function initPreviewPanels() {
    const arrPanels = document.querySelectorAll('[data-preview-panel]');

    if (arrPanels.length === 0) {
        return;
    }

    const objQuery = window.matchMedia(SIDE_PANEL_QUERY);
    const fnApply = () => arrPanels.forEach((objPanel) => {
        objPanel.open = objQuery.matches;
    });

    fnApply();
    objQuery.addEventListener('change', fnApply);
}

/**
 * "Add map location" shows the latitude/longitude fields and the map
 * picker. The section starts open when the event already has
 * coordinates (rendered by the server), so nothing is hidden that holds a
 * value.
 */
export function initMapSectionToggles() {
    document.querySelectorAll('[data-map-section-toggle]').forEach((objButton) => {
        const objSection = document.getElementById(objButton.getAttribute('aria-controls'));

        if (!objSection) {
            return;
        }

        objButton.addEventListener('click', () => {
            objSection.hidden = false;
            objButton.setAttribute('aria-expanded', 'true');
            objButton.hidden = true;
            objSection.querySelector('input')?.focus();
        });
    });
}

/**
 * Event form: live preview card, checklist, and the "already ended" guard
 * on the publish/submit buttons. The first click on such a button while the
 * end date is past shows the warning and waits; the next click sends the
 * form. Saving as a draft is never held.
 */
/**
 * The focus point (whole percentages 0–100) for a click or tap at
 * (numClientX, numClientY) on a photo whose box is objRect
 * ({ left, top, width, height }, as from getBoundingClientRect()).
 */
export function focusFromPoint(numClientX, numClientY, objRect) {
    const fnPercent = (numOffset, numSize) => (numSize > 0 ? Math.round(Math.min(100, Math.max(0, (numOffset / numSize) * 100))) : 50);

    return {
        x: fnPercent(numClientX - objRect.left, objRect.width),
        y: fnPercent(numClientY - objRect.top, objRect.height),
    };
}

/**
 * The focus point after an arrow key, moved by intStep percent and kept
 * inside 0–100; null for any other key.
 */
export function nudgeFocus(objFocus, strKey, intStep = 5) {
    const fnClamp = (intValue) => Math.min(100, Math.max(0, intValue));

    switch (strKey) {
        case 'ArrowLeft':
            return { x: fnClamp(objFocus.x - intStep), y: objFocus.y };
        case 'ArrowRight':
            return { x: fnClamp(objFocus.x + intStep), y: objFocus.y };
        case 'ArrowUp':
            return { x: objFocus.x, y: fnClamp(objFocus.y - intStep) };
        case 'ArrowDown':
            return { x: objFocus.x, y: fnClamp(objFocus.y + intStep) };
        default:
            return null;
    }
}

export function initEventFormPreview() {
    const objForm = document.querySelector('[data-event-form]');

    if (!objForm) {
        return;
    }

    const fnField = (strId) => document.getElementById(strId);
    const objTitle = fnField('event-title');
    const objStart = fnField('event-start-date');
    const objEnd = fnField('event-end-date');
    const objMunicipality = fnField('event-municipality');
    const objVenue = fnField('event-venue');
    const objContact = fnField('event-contact');
    const objLatitude = fnField('event-lat');
    const objLongitude = fnField('event-lng');
    const objImage = fnField('event-image');
    const objRemovePhoto = objForm.querySelector('[data-remove-photo]');
    const objPhotoControls = objForm.querySelector('[data-photo-controls]');
    const fnPhotoControl = (strName) => objPhotoControls?.querySelector(`[data-photo-${strName}]`);
    const objCard = document.querySelector('[data-event-preview]');
    const strToday = objForm.dataset.today ?? '';
    const blnHasStoredPhoto = objForm.dataset.hasPhoto === 'true';
    const intPhotoMinPx = Number(objForm.dataset.photoMinPx ?? 0);
    const intPhotoSoftPx = Number(objForm.dataset.photoSoftPx ?? 0);
    const objSizeError = objForm.querySelector('[data-photo-size-error]');
    const objSizeNote = objForm.querySelector('[data-photo-size-note]');
    const strStoredPhotoSrc = objCard?.querySelector('[data-preview-photo]')?.getAttribute('src') ?? '';
    const objFocusPicker = objForm.querySelector('[data-focus-picker]');
    const objFocusArea = objFocusPicker?.querySelector('[data-focus-area]');
    const objFocusImage = objFocusPicker?.querySelector('[data-focus-image]');
    const objFocusMarker = objFocusPicker?.querySelector('[data-focus-marker]');
    const objFocusStatus = objFocusPicker?.querySelector('[data-focus-status]');
    const objFocusX = objFocusPicker?.querySelector('[data-focus-x]');
    const objFocusY = objFocusPicker?.querySelector('[data-focus-y]');
    const objSavedFocus = { x: Number(objFocusX?.value ?? 50), y: Number(objFocusY?.value ?? 50) };
    let objFocus = { ...objSavedFocus };
    let strObjectUrl = null;
    let blnEndedWarningSeen = false;

    function municipalityName() {
        if (!objMunicipality) {
            return '';
        }

        if (objMunicipality.tagName === 'SELECT') {
            return objMunicipality.value !== '' ? objMunicipality.selectedOptions[0]?.textContent ?? '' : '';
        }

        return objMunicipality.value;
    }

    function setText(strSelector, strValue, strFallback) {
        const objTarget = objCard?.querySelector(strSelector);

        if (!objTarget) {
            return;
        }

        const blnIsEmpty = strValue === '';
        objTarget.textContent = blnIsEmpty ? strFallback : strValue;
        objTarget.classList.toggle('text-sand-400', blnIsEmpty);
    }

    function renderCard() {
        if (!objCard) {
            return;
        }

        const objStartDate = parseDateValue(objStart?.value);

        setText('[data-preview-title]', objTitle?.value.trim() ?? '', 'Event title');
        setText('[data-preview-dates]', formatEventDateRange(objStart?.value, objEnd?.value), 'Dates');
        setText('[data-preview-month]', objStartDate ? MONTH_NAMES[objStartDate.month - 1] : '', '—');
        setText('[data-preview-day]', objStartDate ? String(objStartDate.day) : '', '—');
        setText('[data-preview-place]', formatPlaceLine(objVenue?.value, municipalityName()), 'Municipality');
    }

    function showPhoto(strUrl) {
        const objPhoto = objCard?.querySelector('[data-preview-photo]');
        const objPlaceholder = objCard?.querySelector('[data-preview-placeholder]');

        if (!objPhoto || !objPlaceholder) {
            return;
        }

        if (strUrl) {
            objPhoto.src = strUrl;
        }

        objPhoto.hidden = !strUrl && !objPhoto.getAttribute('src');
        objPlaceholder.hidden = !objPhoto.hidden;
    }

    /** Moves the marker, the hidden fields, and the preview card's crop to objNewFocus. */
    function setFocus(objNewFocus) {
        objFocus = objNewFocus;

        if (objFocusX && objFocusY) {
            objFocusX.value = String(objFocus.x);
            objFocusY.value = String(objFocus.y);
        }

        if (objFocusMarker) {
            objFocusMarker.style.left = `${objFocus.x}%`;
            objFocusMarker.style.top = `${objFocus.y}%`;
        }

        if (objFocusStatus) {
            objFocusStatus.textContent = `Focus: ${objFocus.x}% across, ${objFocus.y}% down`;
        }

        const objPhoto = objCard?.querySelector('[data-preview-photo]');

        if (objPhoto) {
            objPhoto.style.objectPosition = `${objFocus.x}% ${objFocus.y}%`;
        }
    }

    /** Shows the focus picker over strUrl, or hides it when there is no photo. */
    function showFocusPicker(strUrl) {
        if (!objFocusPicker || !objFocusImage) {
            return;
        }

        if (strUrl) {
            objFocusImage.src = strUrl;
        }

        objFocusPicker.hidden = !strUrl;
    }

    function onImageChange() {
        const objFile = objImage?.files?.[0];

        if (strObjectUrl) {
            URL.revokeObjectURL(strObjectUrl);
            strObjectUrl = null;
        }

        showSizeMessage({ state: 'ok', message: '' });

        // Summary comment: a newly chosen photo replaces the saved one, so "Remove photo" is cleared.
        if (objFile && objRemovePhoto) {
            objRemovePhoto.checked = false;
        }

        // Summary comment: no file (dialog cancelled): show the saved photo, or the placeholder when it is marked for removal.
        if (!objFile) {
            onRemovePhotoChange();

            return;
        }

        // Summary comment: a local preview only; nothing is uploaded until the form is saved.
        if (objFile && objFile.type.startsWith('image/')) {
            const strUrl = URL.createObjectURL(objFile);
            strObjectUrl = strUrl;
            showPhoto(strUrl);
            showFocusPicker(strUrl);
            setFocus({ x: 50, y: 50 });
            checkPhotoSize(strUrl);
        }

        renderPhotoControls();
        renderChecklist();
    }

    /** Reads the chosen photo's real size; a photo under the hard minimum is cleared from the field. */
    function checkPhotoSize(strUrl) {
        const objProbe = new Image();

        objProbe.onload = () => {
            if (strObjectUrl !== strUrl) {
                return;
            }

            const objResult = classifyPhotoSize(objProbe.naturalWidth, objProbe.naturalHeight, intPhotoMinPx, intPhotoSoftPx);
            showSizeMessage(objResult);

            if (objResult.state === 'too-small') {
                objImage.value = '';
                URL.revokeObjectURL(strUrl);
                strObjectUrl = null;
                restoreStoredPhoto();
                renderPhotoControls();
                renderChecklist();
            }
        };
        objProbe.src = strUrl;
    }

    function showSizeMessage(objResult) {
        if (objSizeError) {
            objSizeError.textContent = objResult.state === 'too-small' ? objResult.message : '';
            objSizeError.hidden = objResult.state !== 'too-small';
        }

        if (objSizeNote) {
            const objNoteText = objSizeNote.querySelector('[data-photo-size-note-text]');

            if (objNoteText) {
                objNoteText.textContent = objResult.state === 'soft' ? objResult.message : '';
            }

            objSizeNote.hidden = objResult.state !== 'soft';
        }
    }

    /** Back to the saved photo (or the placeholder) after a refused file. */
    function restoreStoredPhoto() {
        const objPhoto = objCard?.querySelector('[data-preview-photo]');

        if (!objPhoto) {
            return;
        }

        if (strStoredPhotoSrc) {
            objPhoto.src = strStoredPhotoSrc;
        } else {
            objPhoto.removeAttribute('src');
        }

        showPhoto(null);
        showFocusPicker(strStoredPhotoSrc || null);
        setFocus({ ...objSavedFocus });
    }

    /** "Remove photo": the preview shows the placeholder; Undo brings the saved photo back. */
    function onRemovePhotoChange() {
        if (objRemovePhoto?.checked) {
            const objPhoto = objCard?.querySelector('[data-preview-photo]');

            objPhoto?.removeAttribute('src');
            showPhoto(null);
            showFocusPicker(null);
        } else {
            restoreStoredPhoto();
        }

        renderPhotoControls();
        renderChecklist();
    }

    /** Drops a chosen (not yet saved) photo from the file field. */
    function clearChosenPhoto() {
        if (objImage) {
            objImage.value = '';
        }

        if (strObjectUrl) {
            URL.revokeObjectURL(strObjectUrl);
            strObjectUrl = null;
        }

        showSizeMessage({ state: 'ok', message: '' });
    }

    /**
     * Choose / Change / Remove photo, the status line, and the "will be
     * removed when you save" note follow what the event will have once saved.
     */
    function renderPhotoControls() {
        if (!objPhotoControls) {
            return;
        }

        const objFile = objImage?.files?.[0] ?? null;
        const blnIsMarkedForRemoval = Boolean(objRemovePhoto?.checked);
        const blnKeepsStoredPhoto = blnHasStoredPhoto && !blnIsMarkedForRemoval;
        const blnHasMissingFile = Boolean(objRemovePhoto) && !blnHasStoredPhoto && !blnIsMarkedForRemoval;
        const blnShowsPhoto = objFile !== null || blnKeepsStoredPhoto;
        const objName = fnPhotoControl('filename');

        if (objName) {
            if (objFile) {
                objName.textContent = objFile.name;
            } else if (blnKeepsStoredPhoto) {
                objName.textContent = 'Current photo';
            } else if (blnHasMissingFile) {
                objName.textContent = 'Saved photo file is missing';
            } else {
                objName.textContent = 'No photo chosen';
            }
        }

        fnPhotoControl('choose')?.toggleAttribute('hidden', blnShowsPhoto);
        fnPhotoControl('change')?.toggleAttribute('hidden', !blnShowsPhoto);
        fnPhotoControl('remove')?.toggleAttribute('hidden', !blnShowsPhoto && !blnHasMissingFile);
        objForm.querySelector('[data-photo-removed-note]')?.toggleAttribute('hidden', !(blnIsMarkedForRemoval && objFile === null));
    }

    /** Remove photo: drops a chosen photo and, when the event has a saved one, marks it for removal on save. */
    function onRemovePhotoClick() {
        clearChosenPhoto();

        if (objRemovePhoto) {
            objRemovePhoto.checked = true;
            onRemovePhotoChange();
        } else {
            restoreStoredPhoto();
            renderPhotoControls();
            renderChecklist();
        }

        fnPhotoControl('choose')?.focus();
    }

    /** Undo: keeps the saved photo after all. */
    function onUndoRemoveClick() {
        if (objRemovePhoto) {
            objRemovePhoto.checked = false;
        }

        onRemovePhotoChange();
        fnPhotoControl('change')?.focus();
    }

    function setChecklistItem(strKey, blnIsDone) {
        document.querySelectorAll(`[data-engage-item="${strKey}"]`).forEach((objItem) => {
            const objIcon = objItem.querySelector('[data-engage-icon]');

            objItem.dataset.done = blnIsDone ? 'true' : 'false';
            objIcon?.classList.toggle('ti-circle-check', blnIsDone);
            objIcon?.classList.toggle('text-success', blnIsDone);
            objIcon?.classList.toggle('ti-circle', !blnIsDone);
            objIcon?.classList.toggle('text-sand-400', !blnIsDone);

            const objStatus = objItem.querySelector('[data-engage-status]');

            if (objStatus) {
                objStatus.textContent = blnIsDone ? 'Done' : 'Not yet';
            }
        });
    }

    function renderChecklist() {
        const blnKeepsStoredPhoto = blnHasStoredPhoto && !objRemovePhoto?.checked;
        const blnHasPhoto = blnKeepsStoredPhoto || (objImage?.files?.length ?? 0) > 0;
        const blnHasMap = (objLatitude?.value ?? '') !== '' && (objLongitude?.value ?? '') !== '';

        setChecklistItem('basics', (objTitle?.value.trim() ?? '') !== '' && (objStart?.value ?? '') !== '' && (objEnd?.value ?? '') !== '');
        setChecklistItem('municipality', municipalityName() !== '');
        setChecklistItem('photo', blnHasPhoto);
        setChecklistItem('contact', (objContact?.value.trim() ?? '') !== '');
        setChecklistItem('map', blnHasMap);
    }

    function isEnded() {
        return hasEventEnded(objEnd?.value, strToday);
    }

    function renderEndedWarning(blnShow) {
        document.querySelectorAll('[data-ended-warning]').forEach((objWarning) => {
            objWarning.hidden = !blnShow;
        });
    }

    function onDatesChange() {
        // Summary comment: a corrected end date clears the warning and the hold.
        if (!isEnded()) {
            blnEndedWarningSeen = false;
            renderEndedWarning(false);
        }
    }

    document.querySelectorAll('[data-requires-upcoming]').forEach((objButton) => {
        objButton.addEventListener('click', (objEvent) => {
            if (!isEnded() || blnEndedWarningSeen) {
                return;
            }

            objEvent.preventDefault();
            blnEndedWarningSeen = true;
            renderEndedWarning(true);
        });
    });

    objForm.addEventListener('input', () => {
        renderCard();
        renderChecklist();
    });
    objForm.addEventListener('change', () => {
        renderCard();
        renderChecklist();
    });
    objStart?.addEventListener('change', onDatesChange);
    objEnd?.addEventListener('change', onDatesChange);
    objImage?.addEventListener('change', onImageChange);
    objRemovePhoto?.addEventListener('change', onRemovePhotoChange);
    fnPhotoControl('choose')?.addEventListener('click', () => objImage?.click());
    fnPhotoControl('change')?.addEventListener('click', () => objImage?.click());
    fnPhotoControl('remove')?.addEventListener('click', onRemovePhotoClick);
    objForm.querySelector('[data-photo-undo-remove]')?.addEventListener('click', onUndoRemoveClick);

    // Summary comment: click or tap the photo to set the focus point; arrow keys move it.
    objFocusArea?.addEventListener('click', (objEvent) => {
        setFocus(focusFromPoint(objEvent.clientX, objEvent.clientY, (objFocusImage ?? objFocusArea).getBoundingClientRect()));
    });
    objFocusArea?.addEventListener('keydown', (objEvent) => {
        const objNewFocus = nudgeFocus(objFocus, objEvent.key, objEvent.shiftKey ? 1 : 5);

        if (objNewFocus) {
            objEvent.preventDefault();
            setFocus(objNewFocus);
        }
    });
    objFocusPicker?.querySelector('[data-focus-reset]')?.addEventListener('click', () => setFocus({ x: 50, y: 50 }));

    // Summary comment: the map picker fills the coordinates without input events.
    objLatitude?.addEventListener('change', renderChecklist);
    document.querySelector('[data-location-picker]')?.addEventListener('click', () => window.setTimeout(renderChecklist, 0));

    showPhoto(null);
    setFocus(objFocus);
    renderCard();
    renderChecklist();
    renderPhotoControls();

    // Summary comment: after a failed save the box may come back ticked (old input).
    if (objRemovePhoto?.checked) {
        onRemovePhotoChange();
    }
}

/**
 * Travel tip form: the preview tip card follows the title, icon, and text.
 */
export function initTravelTipPreview() {
    const objForm = document.querySelector('[data-travel-tip-form]');
    const objCard = document.querySelector('[data-travel-tip-preview]');

    if (!objForm || !objCard) {
        return;
    }

    const objTitle = document.getElementById('tip-title');
    const objIcon = document.getElementById('tip-icon');
    const objContent = document.getElementById('tip-content');
    const objIconTarget = objCard.querySelector('[data-preview-icon]');
    let strIconClass = objIcon?.value ?? '';

    function setText(strSelector, strValue, strFallback) {
        const objTarget = objCard.querySelector(strSelector);

        if (!objTarget) {
            return;
        }

        const blnIsEmpty = strValue.trim() === '';
        objTarget.textContent = blnIsEmpty ? strFallback : strValue;
        objTarget.classList.toggle('text-sand-400', blnIsEmpty);
    }

    function render() {
        setText('[data-preview-title]', objTitle?.value ?? '', 'Tip title');
        setText('[data-preview-content]', objContent?.value ?? '', 'The tip text appears here when the card is opened.');

        // Summary comment: the icon value comes from the allowlisted <select> only.
        const strNextIcon = objIcon?.value ?? '';

        if (objIconTarget && /^ti-[a-z0-9-]+$/.test(strNextIcon) && strNextIcon !== strIconClass) {
            if (strIconClass) {
                objIconTarget.classList.remove(strIconClass);
            }

            objIconTarget.classList.add(strNextIcon);
            strIconClass = strNextIcon;
        }
    }

    objForm.addEventListener('input', render);
    objForm.addEventListener('change', render);
    render();
}
