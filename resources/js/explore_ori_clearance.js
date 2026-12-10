/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Explore page only — on narrow screens, fade the floating Ask Ori
 * launcher out while it would cover the Explore header content (title,
 * listing count, search form, Find Near Me panel) and bring it back as soon
 * as the header scrolls away. It never moves Ori, never changes Ori on other
 * pages, and stops yielding once the visitor drags Ori somewhere themselves.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** Only phones yield; tablets and desktops have room beside the header. */
const NARROW_SCREEN_QUERY = '(max-width: 767px)';

/** The header content Ori must not cover. */
const HEADER_CONTENT_SELECTOR = '#explore-title, #explore-count, form[role="search"], #explore-near-me';

/** Class that fades the launcher out (resources/css/ori_launcher.css). */
const YIELD_CLASS = 'ori-launcher-wrap--yield';

/**
 * Whether two DOMRects overlap.
 */
function isOverlapping(objFirst, objSecond) {
    return objFirst.left < objSecond.right
        && objSecond.left < objFirst.right
        && objFirst.top < objSecond.bottom
        && objSecond.top < objFirst.bottom;
}

/**
 * Starts the clearance check on the Explore page; does nothing elsewhere.
 */
export function initExploreOriClearance() {
    const objHeader = document.querySelector('[data-explore-header]');
    const objLauncher = document.getElementById('ori-launcher-wrap');
    const objPanel = document.getElementById('chatbot-panel');

    if (!objHeader || !objLauncher) {
        return;
    }

    const arrContent = [...objHeader.querySelectorAll(HEADER_CONTENT_SELECTOR)];
    const objNarrowScreen = window.matchMedia(NARROW_SCREEN_QUERY);
    let blnUserPlaced = false;
    let blnQueued = false;
    let objPressRect = null;

    // Summary comment: visibility:hidden keeps the launcher's box in place,
    // so its on-screen rectangle can still be measured while it is faded.
    const update = () => {
        blnQueued = false;

        const blnPanelOpen = objPanel !== null && !objPanel.classList.contains('hidden');
        const blnCanYield = objNarrowScreen.matches && !blnUserPlaced && !blnPanelOpen && !objLauncher.hidden;
        let blnCovers = false;

        if (blnCanYield) {
            const objLauncherRect = objLauncher.getBoundingClientRect();

            blnCovers = arrContent.some((objElement) => {
                const objRect = objElement.getBoundingClientRect();

                return objRect.height > 0 && isOverlapping(objLauncherRect, objRect);
            });
        }

        objLauncher.classList.toggle(YIELD_CLASS, blnCovers);
    };

    const queue = () => {
        if (!blnQueued) {
            blnQueued = true;
            window.requestAnimationFrame(update);
        }
    };

    // A real drag (the launcher ends up elsewhere) is the visitor's choice:
    // from then on Ori stays wherever they put it, header or not.
    objLauncher.addEventListener('pointerdown', () => {
        objPressRect = objLauncher.getBoundingClientRect();
    });
    objLauncher.addEventListener('pointerup', () => {
        const objRect = objLauncher.getBoundingClientRect();

        if (objPressRect && (Math.abs(objRect.left - objPressRect.left) > 4 || Math.abs(objRect.top - objPressRect.top) > 4)) {
            blnUserPlaced = true;
        }

        objPressRect = null;
        queue();
    });

    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
    objNarrowScreen.addEventListener('change', queue);

    // Opening the Find Near Me panel or the chat window changes what Ori
    // could cover, as does the launcher being hidden or shown.
    new ResizeObserver(queue).observe(objHeader);
    new MutationObserver(queue).observe(objLauncher, { attributes: true, attributeFilter: ['hidden', 'style'] });

    if (objPanel) {
        new MutationObserver(queue).observe(objPanel, { attributes: true, attributeFilter: ['class'] });
    }

    queue();
}
