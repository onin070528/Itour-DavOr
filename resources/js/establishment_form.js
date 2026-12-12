/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Establishment photo fields
 * (resources/views/components/dashboard/photo-file-input.blade.php) — used
 * by LGU Add Establishment and the photo manager's Add Photo and Replace
 * dialogs. Shows a preview, name, and size for every chosen file, lets a
 * file be removed before saving, and checks type, size, total request
 * size, and dimensions in the browser first. A failed check stops the
 * submit without reloading the page, so the chosen files, the preview, and
 * everything typed stay in place. The server re-checks every file (real
 * content type, size, dimensions); this check only saves a round trip and
 * keeps a request under PHP's post_max_size, above which PHP would discard
 * the whole form.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const FORMAT_LABELS = { 'image/jpeg': 'JPG', 'image/png': 'PNG', 'image/webp': 'WebP' };

/** "850 KB" / "4.2 MB" */
function formatSize(intBytes) {
    if (intBytes >= 1048576) {
        return `${(intBytes / 1048576).toFixed(1)} MB`;
    }

    return `${Math.max(1, Math.round(intBytes / 1024))} KB`;
}

/** Reads a photo's pixel size; null when the browser cannot decode it. */
function readDimensions(objFile) {
    return new Promise((resolve) => {
        const strUrl = URL.createObjectURL(objFile);
        const objImage = new Image();

        objImage.onload = () => {
            URL.revokeObjectURL(strUrl);
            resolve({ width: objImage.naturalWidth, height: objImage.naturalHeight });
        };
        objImage.onerror = () => {
            URL.revokeObjectURL(strUrl);
            resolve(null);
        };
        objImage.src = strUrl;
    });
}

/**
 * Sorts a photo by its pixel size against the resolution policy
 * (config/establishment_images.php): below the mandatory minimum it is
 * refused ('too-small', the same words as App\Support\PhotoUploadLimits);
 * below the recommended size it is accepted with an informational note
 * ('below-recommended'); otherwise nothing is shown ('ok').
 */
export function classifyListingPhotoSize(intWidth, intHeight, objLimits) {
    if (intWidth < objLimits.minWidth || intHeight < objLimits.minHeight) {
        return { state: 'too-small', message: `This photo is ${intWidth} × ${intHeight} pixels, which is too small. Please use a photo at least ${objLimits.minWidth} × ${objLimits.minHeight} pixels.` };
    }

    if (intWidth < objLimits.recommendedWidth || intHeight < objLimits.recommendedHeight) {
        return { state: 'below-recommended', message: `This photo is ${intWidth} × ${intHeight} pixels, smaller than the recommended ${objLimits.recommendedWidth} × ${objLimits.recommendedHeight} pixels. You can still upload it, but it may look less sharp on large screens.` };
    }

    return { state: 'ok', message: '' };
}

/** The limits rendered by photo-file-input.blade.php. */
function readLimits(field) {
    const fnNumber = (strValue) => Number(strValue) || 0;

    return {
        maxFileBytes: fnNumber(field.dataset.maxFileBytes),
        maxTotalBytes: fnNumber(field.dataset.maxTotalBytes),
        minWidth: fnNumber(field.dataset.minWidth),
        minHeight: fnNumber(field.dataset.minHeight),
        recommendedWidth: fnNumber(field.dataset.recommendedWidth),
        recommendedHeight: fnNumber(field.dataset.recommendedHeight),
        maxPixels: fnNumber(field.dataset.maxPixels),
        maxFiles: fnNumber(field.dataset.maxFiles),
        accept: (field.dataset.accept || '').split(',').filter(Boolean),
    };
}

/**
 * Checks every chosen file. Returns per-file messages (by index), per-file
 * informational notes that never block the upload, and messages about the
 * selection as a whole.
 */
async function checkFiles(arrFiles, objLimits) {
    const arrFileMessages = [];
    const arrFileNotes = [];
    const arrPreviewable = [];
    const arrGeneral = [];

    if (objLimits.maxFiles && arrFiles.length > objLimits.maxFiles) {
        arrGeneral.push(`Please choose up to ${objLimits.maxFiles} photos.`);
    }

    const intTotalBytes = arrFiles.reduce((intSum, objFile) => intSum + objFile.size, 0);
    if (objLimits.maxTotalBytes && intTotalBytes > objLimits.maxTotalBytes) {
        arrGeneral.push(`These photos add up to ${formatSize(intTotalBytes)}, more than can be sent at once (${formatSize(objLimits.maxTotalBytes)}). Remove some, or upload them in smaller groups.`);
    }

    for (const objFile of arrFiles) {
        let strMessage = '';
        let strNote = '';
        let blnCanPreview = false;
        const blnIsKnownType = objLimits.accept.length === 0 || objLimits.accept.includes(objFile.type);

        if (!blnIsKnownType) {
            strMessage = 'This is not a supported format. Please use a JPG, PNG, or WebP photo.';
        } else if (objLimits.maxFileBytes && objFile.size > objLimits.maxFileBytes) {
            strMessage = `This photo is too large (${formatSize(objFile.size)}). Please use a file under ${formatSize(objLimits.maxFileBytes)}.`;
            blnCanPreview = true;
        } else {
            const objSize = await readDimensions(objFile);
            blnCanPreview = objSize !== null;

            const objSizeResult = objSize === null ? null : classifyListingPhotoSize(objSize.width, objSize.height, objLimits);

            if (objSize === null) {
                strMessage = 'This file is not a readable photo. It may be damaged; please choose a different one.';
            } else if (objSizeResult.state === 'too-small') {
                strMessage = objSizeResult.message;
            } else if (objLimits.maxPixels && objSize.width * objSize.height > objLimits.maxPixels) {
                strMessage = `This photo's resolution is too high (${objSize.width} × ${objSize.height} pixels). Please resize it to ${Math.floor(objLimits.maxPixels / 1000000)} megapixels or less.`;
            } else if (objSizeResult.state === 'below-recommended') {
                strNote = objSizeResult.message;
            }
        }

        arrFileMessages.push(strMessage);
        arrFileNotes.push(strNote);
        arrPreviewable.push(blnCanPreview);
    } // end for each file

    return { fileMessages: arrFileMessages, fileNotes: arrFileNotes, previewable: arrPreviewable, general: arrGeneral };
}

function hasProblems(objResult) {
    return objResult.general.length > 0 || objResult.fileMessages.some(Boolean);
}

/** Every submit button of the form, including ones outside it (form="…"). */
function submitButtons(form) {
    return Array.from(form.elements).filter((element) => element.type === 'submit');
}

function initPhotoField(field) {
    const input = field.querySelector('[data-photo-input]');
    const list = field.querySelector('[data-photo-preview-list]');
    const errorList = field.querySelector('[data-photo-client-errors]');
    const noteList = field.querySelector('[data-photo-client-notes]');
    const serverErrors = field.querySelector('[data-photo-server-errors]');
    const form = input?.form;
    if (!input || !list || !errorList || !form) return;

    const objLimits = readLimits(field);
    // Removing one file rebuilds the selection; older browsers just choose again.
    const blnCanRemove = typeof DataTransfer === 'function';
    let arrObjectUrls = [];
    let objResult = { fileMessages: [], fileNotes: [], previewable: [], general: [] };
    let objCheck = Promise.resolve(objResult);
    let blnIsChecked = true;

    function showErrors(arrMessages) {
        errorList.replaceChildren(...arrMessages.map((strMessage) => {
            const item = document.createElement('li');
            item.textContent = strMessage;
            return item;
        }));
        errorList.hidden = arrMessages.length === 0;
        input.setAttribute('aria-invalid', arrMessages.length > 0 ? 'true' : 'false');
    }

    /** Informational notes: shown as text, never block the submit. */
    function showNotes(arrNotes) {
        if (!noteList) return;
        noteList.replaceChildren(...arrNotes.map((strNote) => {
            const item = document.createElement('li');
            item.textContent = strNote;
            return item;
        }));
        noteList.hidden = arrNotes.length === 0;
    }

    function removeFile(intIndex) {
        const objTransfer = new DataTransfer();
        Array.from(input.files).forEach((objFile, intFileIndex) => {
            if (intFileIndex !== intIndex) objTransfer.items.add(objFile);
        });
        input.files = objTransfer.files;
        refresh();
    }

    function render(arrFiles) {
        arrObjectUrls.forEach((strUrl) => URL.revokeObjectURL(strUrl));
        arrObjectUrls = [];

        list.replaceChildren(...arrFiles.map((objFile, intIndex) => {
            const strMessage = objResult.fileMessages[intIndex] ?? '';
            const item = document.createElement('li');
            item.className = `overflow-hidden rounded-sm border bg-sand-50 ${strMessage ? 'border-danger' : 'border-sand-200'}`;

            const image = document.createElement('img');
            image.alt = '';
            image.className = 'h-24 w-full object-cover';
            if (objResult.previewable[intIndex]) {
                const strUrl = URL.createObjectURL(objFile);
                arrObjectUrls.push(strUrl);
                image.src = strUrl;
            }

            const caption = document.createElement('div');
            caption.className = 'flex items-center justify-between gap-2 px-2 py-1';

            const details = document.createElement('p');
            details.className = 'min-w-0 truncate text-xs text-sand-600';
            details.textContent = `${objFile.name} · ${formatSize(objFile.size)}`;
            details.title = objFile.name;
            caption.append(details);

            if (blnCanRemove) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'shrink-0 text-[11px] font-semibold text-danger hover:underline';
                button.textContent = 'Remove';
                button.setAttribute('aria-label', `Remove ${objFile.name}`);
                button.addEventListener('click', () => removeFile(intIndex));
                caption.append(button);
            }

            item.append(image, caption);
            return item;
        }));

        const arrFileErrors = arrFiles
            .map((objFile, intIndex) => (objResult.fileMessages[intIndex] ? `${objFile.name}: ${objResult.fileMessages[intIndex]}` : ''))
            .filter(Boolean);
        showErrors([...objResult.general, ...arrFileErrors]);

        const arrFileNotes = arrFiles
            .map((objFile, intIndex) => (objResult.fileNotes[intIndex] ? `${objFile.name}: ${objResult.fileNotes[intIndex]}` : ''))
            .filter(Boolean);
        showNotes(arrFileNotes);
    }

    function refresh() {
        const arrFiles = Array.from(input.files ?? []);

        // A new selection replaces the "choose again" notice from the server.
        if (serverErrors && arrFiles.length > 0) serverErrors.hidden = true;

        blnIsChecked = false;
        objCheck = checkFiles(arrFiles, objLimits).then((objNewResult) => {
            objResult = objNewResult;
            blnIsChecked = true;
            render(arrFiles);
            return objNewResult;
        });
    }

    input.addEventListener('change', refresh);

    form.addEventListener('submit', (event) => {
        if (!input.files || input.files.length === 0) return;

        // Dimensions are read asynchronously: wait, then submit again.
        if (!blnIsChecked) {
            event.preventDefault();
            objCheck.then((objCheckedResult) => {
                if (!hasProblems(objCheckedResult)) form.requestSubmit(event.submitter ?? undefined);
            });
            return;
        }

        if (hasProblems(objResult)) {
            event.preventDefault();
            errorList.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            return;
        }

        // Upload feedback. After the current event, so the clicked button still submits.
        window.setTimeout(() => {
            submitButtons(form).forEach((button) => {
                button.disabled = true;
                button.classList.add('cursor-wait', 'opacity-60');
                button.setAttribute('aria-busy', 'true');
            });
            if (event.submitter) {
                event.submitter.dataset.originalLabel = event.submitter.innerHTML;
                event.submitter.textContent = 'Uploading…';
            }
        }, 0);
    });

    // Returning with the browser's Back button must not leave the buttons busy.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        submitButtons(form).forEach((button) => {
            button.disabled = false;
            button.classList.remove('cursor-wait', 'opacity-60');
            button.removeAttribute('aria-busy');
            if (button.dataset.originalLabel) {
                button.innerHTML = button.dataset.originalLabel;
                delete button.dataset.originalLabel;
            }
        });
    });
}

export function initEstablishmentPhotoPreviews() {
    document.querySelectorAll('[data-photo-upload-preview]').forEach(initPhotoField);
}
