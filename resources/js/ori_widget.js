/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Frontend-only behavior of the Ori chatbot widget — drag the
 * launcher and the open chat window anywhere on screen, keep both inside the
 * viewport, and hide/restore Ori (remembered per browser session). It never
 * touches message sending or replies; those stay in initChatbot() (app.js).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** Gap kept between the widget and every screen edge, in pixels. */
const VIEWPORT_PADDING = 12;

/** Pointer movement needed before a press becomes a drag, in pixels. */
const DRAG_THRESHOLD = 5;

/** sessionStorage key remembering that the visitor hid Ori. */
const HIDDEN_STORAGE_KEY = 'itour_ori_hidden';

/**
 * Reads the hidden flag; a blocked sessionStorage just means "not hidden".
 */
function readHiddenFlag() {
    try {
        return window.sessionStorage.getItem(HIDDEN_STORAGE_KEY) === '1';
    } catch (objError) {
        return false;
    }
}

/**
 * Remembers (or clears) the hidden flag for this browser session.
 */
function writeHiddenFlag(blnHidden) {
    try {
        if (blnHidden) {
            window.sessionStorage.setItem(HIDDEN_STORAGE_KEY, '1');
        } else {
            window.sessionStorage.removeItem(HIDDEN_STORAGE_KEY);
        }
    } catch (objError) {
        // Storage blocked: Ori simply reappears on the next page.
    }
}

/**
 * Moves an element to the given left/top, clamped so it stays fully inside
 * the viewport with VIEWPORT_PADDING on every side. Uses left/top only (the
 * stylesheet's right/bottom anchors are released).
 */
function placeWithinViewport(objElement, intLeft, intTop) {
    const intWidth = objElement.offsetWidth;
    const intHeight = objElement.offsetHeight;
    const intMaxLeft = Math.max(VIEWPORT_PADDING, window.innerWidth - intWidth - VIEWPORT_PADDING);
    const intMaxTop = Math.max(VIEWPORT_PADDING, window.innerHeight - intHeight - VIEWPORT_PADDING);

    objElement.style.right = 'auto';
    objElement.style.bottom = 'auto';
    objElement.style.left = `${Math.min(Math.max(VIEWPORT_PADDING, intLeft), intMaxLeft)}px`;
    objElement.style.top = `${Math.min(Math.max(VIEWPORT_PADDING, intTop), intMaxTop)}px`;
}

/**
 * Re-clamps an element at its current on-screen position.
 */
function clampInPlace(objElement) {
    const objRect = objElement.getBoundingClientRect();

    placeWithinViewport(objElement, objRect.left, objRect.top);
}

/**
 * Makes objHandle drag objTarget with Pointer Events. A press only becomes a
 * drag after DRAG_THRESHOLD pixels of movement, so a plain tap still clicks.
 * After a real drag the next click is swallowed so it cannot toggle the chat.
 * Presses that start on an element matching strIgnoreSelector are left alone.
 */
function makeDraggable(objHandle, objTarget, strIgnoreSelector, fnOnDragEnd) {
    let blnPressed = false;
    let blnDragging = false;
    let blnSwallowClick = false;
    let intStartX = 0;
    let intStartY = 0;
    let intOriginLeft = 0;
    let intOriginTop = 0;

    objHandle.addEventListener('pointerdown', (objEvent) => {
        const blnPrimary = objEvent.pointerType !== 'mouse' || objEvent.button === 0;
        const blnOnIgnored = objEvent.target.closest(strIgnoreSelector) !== null;

        if (!blnPrimary || blnOnIgnored) {
            return;
        }

        const objRect = objTarget.getBoundingClientRect();

        blnPressed = true;
        blnDragging = false;
        intStartX = objEvent.clientX;
        intStartY = objEvent.clientY;
        intOriginLeft = objRect.left;
        intOriginTop = objRect.top;
        // The pointer is captured only once a real drag starts (see pointermove);
        // capturing on press would redirect the click away from the launcher button.
    });

    objHandle.addEventListener('pointermove', (objEvent) => {
        if (!blnPressed) {
            return;
        }

        const intDeltaX = objEvent.clientX - intStartX;
        const intDeltaY = objEvent.clientY - intStartY;

        if (!blnDragging && Math.hypot(intDeltaX, intDeltaY) < DRAG_THRESHOLD) {
            return;
        }

        if (!blnDragging) {
            objHandle.setPointerCapture(objEvent.pointerId);
        }

        blnDragging = true;
        placeWithinViewport(objTarget, intOriginLeft + intDeltaX, intOriginTop + intDeltaY);
    });

    const finishPress = (objEvent) => {
        if (!blnPressed) {
            return;
        }

        blnPressed = false;

        if (objHandle.hasPointerCapture(objEvent.pointerId)) {
            objHandle.releasePointerCapture(objEvent.pointerId);
        }

        if (blnDragging) {
            blnSwallowClick = true;
            fnOnDragEnd?.();
            // A drag that ends off the handle fires no click; never leave the flag armed.
            window.setTimeout(() => {
                blnSwallowClick = false;
            }, 0);
        }

        blnDragging = false;
    };

    objHandle.addEventListener('pointerup', finishPress);
    objHandle.addEventListener('pointercancel', finishPress);

    // Capture phase, so it runs before the chat's own click handler.
    objHandle.addEventListener('click', (objEvent) => {
        if (blnSwallowClick) {
            blnSwallowClick = false;
            objEvent.stopImmediatePropagation();
            objEvent.preventDefault();
        }
    }, true);
}

/**
 * Wires the Ori widget: drag, viewport clamping and hide/restore.
 */
export function initOriWidget() {
    const objLauncher = document.getElementById('ori-launcher-wrap');
    const objPanel = document.getElementById('chatbot-panel');
    const objPanelHeader = document.getElementById('chatbot-header');
    const objEdgeTab = document.getElementById('ori-edge-tab');
    const objLauncherHide = document.getElementById('ori-launcher-hide');
    const objPanelHide = document.getElementById('chatbot-hide');
    const objClose = document.getElementById('chatbot-close');

    if (!objLauncher || !objPanel || !objPanelHeader || !objEdgeTab) {
        return;
    }

    // Set once the visitor drags the chat window; until then it opens
    // anchored to the launcher.
    let blnPanelMoved = false;

    const isPanelOpen = () => !objPanel.classList.contains('hidden');

    // Opens the chat window above the launcher, right edges aligned.
    const anchorPanelToLauncher = () => {
        const objLauncherRect = objLauncher.getBoundingClientRect();

        placeWithinViewport(
            objPanel,
            objLauncherRect.right - objPanel.offsetWidth,
            objLauncherRect.top - objPanel.offsetHeight - 8,
        );
    };

    const clampVisible = () => {
        if (!objLauncher.hidden) {
            clampInPlace(objLauncher);
        }

        if (isPanelOpen()) {
            clampInPlace(objPanel);
        }
    };

    const setHidden = (blnHidden) => {
        if (blnHidden && isPanelOpen()) {
            // Reuses the chat's own close handler (state and aria stay correct).
            objClose?.click();
        }

        objLauncher.hidden = blnHidden;
        objEdgeTab.hidden = !blnHidden;
        writeHiddenFlag(blnHidden);

        if (!blnHidden) {
            window.requestAnimationFrame(() => clampInPlace(objLauncher));
        }
    };

    makeDraggable(objLauncher, objLauncher, '#ori-launcher-hide');
    makeDraggable(objPanelHeader, objPanel, 'button, a, input', () => {
        blnPanelMoved = true;
    });

    objLauncherHide?.addEventListener('click', (objEvent) => {
        objEvent.stopPropagation();
        setHidden(true);
    });
    objPanelHide?.addEventListener('click', () => setHidden(true));
    objEdgeTab.addEventListener('click', () => setHidden(false));

    // The chat toggles its panel by flipping the `hidden` class; watching it
    // re-positions and re-clamps the window on every open and close.
    new MutationObserver(() => {
        if (isPanelOpen()) {
            if (blnPanelMoved) {
                clampInPlace(objPanel);
            } else {
                anchorPanelToLauncher();
            }
        }

        clampVisible();
    }).observe(objPanel, { attributes: true, attributeFilter: ['class'] });

    window.addEventListener('resize', clampVisible);

    setHidden(readHiddenFlag());
}
