/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Turns a failed arrival submission (staff Record Arrival / edit,
 * and the public QR check-in) into a friendly message. A validation error
 * (422) shows the server's own field message; an expired session (419),
 * too many requests (429) and server errors (5xx) always show iTOUR's own
 * wording, never the server's raw text ("CSRF token mismatch.", "Server
 * Error") or an HTML error page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** Laravel's default 403 text, replaced by a plainer sentence. */
const DEFAULT_FORBIDDEN_MESSAGE = 'This action is unauthorized.';

/**
 * The message to show for a failed response.
 * intStatus: the HTTP status. objBody: the parsed JSON body, or {} when
 * the body was not JSON (an HTML error page is never shown).
 * objContext: { isPublic, isEdit, fallback } — fallback is the form's
 * general "couldn't save" sentence.
 */
export function arrivalErrorMessage(intStatus, objBody, objContext = {}) {
    const blnIsPublic = Boolean(objContext.isPublic);
    const blnIsEdit = Boolean(objContext.isEdit);
    const strFallback = objContext.fallback || 'Something went wrong. Please try again.';
    const objSafeBody = objBody && typeof objBody === 'object' ? objBody : {};
    const strServerMessage = typeof objSafeBody.message === 'string' ? objSafeBody.message : '';
    let strMessage = strFallback;

    switch (true) {
        case intStatus === 419:
            strMessage = blnIsPublic
                ? 'This page was open for a long time, so your session expired. Please reload the page and submit your registration again.'
                : 'Your session has expired. Please reload the page (sign in again if asked), then save the arrival again.';
            break;
        case intStatus === 429:
            strMessage = blnIsPublic
                ? 'Too many submissions in a short time. Please wait a minute and try again.'
                : 'Too many requests in a short time. Please wait a minute and try again.';
            break;
        case intStatus >= 500:
            strMessage = _serverErrorMessage(blnIsPublic, blnIsEdit);
            break;
        case intStatus === 422:
            strMessage = _firstValidationError(objSafeBody) || strServerMessage || strFallback;
            break;
        case intStatus === 403:
            strMessage = strServerMessage && strServerMessage !== DEFAULT_FORBIDDEN_MESSAGE
                ? strServerMessage
                : "You don't have permission to do this. Please reload the page.";
            break;
        default:
            strMessage = _firstValidationError(objSafeBody) || strFallback;
            break;
    } // end switch status

    return strMessage;
}

/**
 * The message for a request that never got an answer: the time limit was
 * reached (blnIsTimeout) or the connection failed.
 */
export function arrivalConnectionMessage(blnIsTimeout, objContext = {}) {
    const blnIsPublic = Boolean(objContext.isPublic);
    const blnIsEdit = Boolean(objContext.isEdit);

    if (!blnIsTimeout) {
        return blnIsPublic
            ? "Couldn't submit your registration — please check your connection and try again."
            : "Couldn't reach iTOUR — please check your connection and try again.";
    }

    if (blnIsPublic) {
        return "Your connection seems slow, so we couldn't confirm your registration. Please try again — your group will only be saved once.";
    }

    return blnIsEdit
        ? "The connection is slow, so this change couldn't be confirmed. Reload the record to check it before trying again."
        : "The connection is slow, so this arrival couldn't be confirmed. Please try again — it will only be saved once.";
}

/**
 * The first field message of a Laravel validation response, if any.
 */
function _firstValidationError(objBody) {
    const objErrors = objBody.errors && typeof objBody.errors === 'object' ? objBody.errors : null;
    const mixFirst = objErrors ? Object.values(objErrors)[0] : null;
    const strFirst = Array.isArray(mixFirst) ? mixFirst[0] : mixFirst;

    return typeof strFirst === 'string' ? strFirst : '';
}

/**
 * The 5xx message. New arrivals carry a submission key, so a retry saves
 * once; an edit has none, so staff check the record first.
 */
function _serverErrorMessage(blnIsPublic, blnIsEdit) {
    if (blnIsPublic) {
        return 'Something went wrong on our side, so your registration may not have been saved. Please try again in a moment — your group will only be saved once.';
    }

    return blnIsEdit
        ? 'Something went wrong on the server, so this change may not have been saved. Reload the record to check it before trying again.'
        : 'Something went wrong on the server, so this arrival may not have been saved. Please try again in a moment — it will only be saved once.';
}
