/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Advisory banner — opens the full text and remembers a dismissal.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

// Same prefix as the inline check in components/advisory-banner.blade.php.
const DISMISS_PREFIX = 'itour-advisory-dismissed:';

/**
 * "Read advisory" shows the first advisory, "+N more" shows them all; a
 * second click on the same button closes the panel. Dismissing hides the
 * banner and, when storage works, remembers it (session or local).
 */
export function initAdvisoryBanner() {
    const banner = document.querySelector('[data-advisory-banner]');

    if (!banner) return;

    const panel = banner.querySelector('[data-advisory-panel]');
    const toggles = Array.from(banner.querySelectorAll('[data-advisory-toggle]'));
    let openMode = null;

    toggles.forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const mode = toggle.dataset.advisoryToggle;
            openMode = openMode === mode ? null : mode;
            panel.hidden = openMode === null;
            panel.querySelectorAll('[data-advisory-extra]').forEach((extra) => {
                extra.hidden = openMode !== 'all';
            });
            toggles.forEach((other) => other.setAttribute('aria-expanded', String(other.dataset.advisoryToggle === openMode)));
        });
    });

    banner.querySelector('[data-advisory-dismiss]')?.addEventListener('click', () => {
        banner.hidden = true;

        try {
            const store = banner.dataset.advisoryStorage === 'session' ? window.sessionStorage : window.localStorage;
            store.setItem(DISMISS_PREFIX + banner.dataset.advisoryKey, '1');
        } catch {
            // Storage blocked: the banner comes back on the next page.
        }
    });
}
