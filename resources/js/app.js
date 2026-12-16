import { registerSW } from 'virtual:pwa-register';
import { initFindNearMe, requestCurrentPosition, requestNearbyPlaces } from './find_near_me';
import { initTouristFeedbackForm } from './tourist_feedback_form';
import { initOriWidget } from './ori_widget';
import { initOriFaq } from './ori_faq';
import { createOriHistory } from './ori_history';
import { initExploreOriClearance } from './explore_ori_clearance';
import { initWeatherChip } from './weather_chip';
import { initAdvisoryBanner } from './advisory_banner';
import { ensureMapbox, whenNearViewport } from './mapbox_loader';
import { MAP_STYLES, MapStyleToggleControl } from './map_styles';
import { initMunicipalityFares } from './municipality_fares';
import { initProvinceMapFares } from './province_map_fares';
import { ratingStarsHtml } from './rating_stars';
import { initConnectionStatus } from './connection_status';
import { initOfflineCheckinSync } from './offline_checkin_queue';
import { initOfflineSnapshot, startOfflineSnapshot } from './offline_snapshot';
import { fetchWithTimeout, isRequestTimeout } from './fetch_timeout';
import { initEventDetailsModal } from './event_details_modal';

// Registers /sw.js (vite.config.js, VitePWA) so iTOUR can be installed and
// can show offline.html when a page cannot be reached. It caches no iTOUR
// page. Does nothing under the Vite dev server. onNeedReload is deliberately empty: without it, a worker taking
// over (a rollback, for example) would reload a page someone is typing in.
// onRegisteredSW starts the offline directory copy (offline_snapshot.js).
// immediate: false registers only after the page has finished loading, so the
// worker's files and the directory copy never compete with the page itself on
// a slow phone connection. An installed worker still serves the offline
// check-in pages from the start of every visit.
registerSW({ immediate: false, onNeedReload: () => {}, onRegisteredSW: () => startOfflineSnapshot() });

document.addEventListener('DOMContentLoaded', () => {
    initConnectionStatus();
    initOfflineCheckinSync();

    // Signing out removes the cached Record Arrival page from this device
    // (saved, unsent arrivals stay and are sent after the next sign-in).
    document.querySelectorAll('form[action$="/logout"]').forEach((form) => {
        form.addEventListener('submit', () => {
            if ('caches' in window) caches.delete('itour-establishment-record');
        });
    });
    initOfflineSnapshot();
    initMobileMenu();
    initPasswordToggle();
    initPasswordChecklist();
    initLoginForm();
    initExploreMap();
    initProvinceMapFares();
    initListingDetailMap();
    initEventMap();
    initEventDetailsModal({ fnRenderMap: (mapContainer, event) => renderVenueMap(mapContainer, { name: event.title, venue: event.place, lat: event.lat, lng: event.lng }, '[event-details-map]') });
    initFindNearMe();
    initExploreNearMe();
    initNearbyMap();
    initListingDetailsModal();
    initChatbot();
    initOriWidget();
    initExploreOriClearance();
    initWeatherChip();
    initAdvisoryBanner();
    initHeroCarousel();
    initTouristFeedbackForm();
});

/**
 * Landing page hero background carousel: cross-fades between
 * [data-hero-slide] images every 6s (opacity-only, no layout shift —
 * transition-opacity/duration-1000 already set on each slide in the
 * Blade markup), updates [data-hero-indicator] pagination to match, and
 * pauses autoplay while the hero search input has focus so the background
 * doesn't change mid-type. No-ops entirely on pages without a
 * [data-hero-carousel] section.
 */
function initHeroCarousel() {
    const root = document.querySelector('[data-hero-carousel]');
    if (!root) return;

    const slides = Array.from(root.querySelectorAll('[data-hero-slide]'));
    const indicators = Array.from(root.querySelectorAll('[data-hero-indicator]'));
    const searchInput = document.getElementById('hero-search');
    const credits = Array.from(root.querySelectorAll('[data-hero-credit]'));

    if (!slides.length) return;

    const AUTOPLAY_MS = 6000;
    // The next slide is fetched this long after one appears, ahead of its turn.
    const PRELOAD_AFTER_MS = 3000;
    // A request slower than this is passed over for now; it keeps downloading.
    const SLOW_LOAD_MS = 15000;
    const RETRY_FAILED_MS = 30000;
    let current = 0;
    let timer = null;
    let preloadTimer = null;
    let isPlaying = false;
    let requestId = 0;
    const loads = new Map();

    const wrap = (index) => (index + slides.length) % slides.length;

    /**
     * Resolves true once the slide's image can be shown. Each slide is
     * requested once; a failed one gets its fallback image if it has one,
     * and otherwise loses its src and is hidden (no broken-image icon or
     * alt text) until a later retry.
     */
    function loadSlide(index) {
        if (loads.has(index)) {
            return loads.get(index);
        }

        const slide = slides[index];
        const pending = new Promise((resolve) => {
            let slowTimer = null;

            const finish = (isReady) => {
                clearTimeout(slowTimer);
                slide.removeEventListener('load', onLoad);
                slide.removeEventListener('error', onError);
                resolve(isReady);
            };
            const onLoad = () => {
                slide.classList.remove('invisible');
                finish(true);
            };
            const onError = () => {
                // The portrait crop (a <picture> source) may be what failed:
                // drop the sources so the img's own src or fallback is used.
                slide.parentElement?.querySelectorAll('source').forEach((source) => source.remove());

                if (slide.dataset.fallback && slide.getAttribute('src') !== slide.dataset.fallback) {
                    slide.src = slide.dataset.fallback;
                    return;
                }

                slide.removeAttribute('src');
                slide.classList.add('invisible');
                finish(false);
                setTimeout(() => loads.delete(index), RETRY_FAILED_MS);
            };

            slide.addEventListener('load', onLoad);
            slide.addEventListener('error', onError);

            if (!slide.getAttribute('src')) {
                // A deferred slide's portrait source is switched on with its src.
                slide.parentElement?.querySelectorAll('source[data-srcset]').forEach((source) => {
                    source.srcset = source.dataset.srcset;
                    source.removeAttribute('data-srcset');
                });
                slide.src = slide.dataset.src ?? slide.dataset.fallback;
            }

            if (slide.complete) {
                // Already settled (from cache, or before this script ran).
                if (slide.naturalWidth > 0) {
                    onLoad();
                } else {
                    onError();
                }
            }

            slowTimer = setTimeout(() => {
                loads.delete(index);
                finish(false);
            }, SLOW_LOAD_MS);
        });

        loads.set(index, pending);

        return pending;
    }

    function showSlide(index) {
        current = index;

        slides.forEach((slide, i) => {
            slide.classList.toggle('opacity-100', i === current);
            slide.classList.toggle('opacity-0', i !== current);
        });

        credits.forEach((credit) => {
            credit.hidden = Number(credit.dataset.heroCredit) !== current;
        });

        indicators.forEach((indicator, i) => {
            const active = i === current;
            indicator.setAttribute('aria-selected', String(active));
            indicator.classList.toggle('w-6', active);
            indicator.classList.toggle('bg-white', active);
            indicator.classList.toggle('w-2', !active);
            indicator.classList.toggle('bg-white/40', !active);
        });
    }

    /**
     * Shows the requested slide once it has loaded, keeping the current one
     * on screen until then. A slide that cannot load is skipped. A newer
     * request (or pausing) cancels this one.
     */
    async function goToSlide(index) {
        const request = ++requestId;
        clearTimers();

        for (let skipped = 0; skipped < slides.length; skipped++) {
            const target = wrap(index + skipped);
            const isReady = await loadSlide(target);

            if (request !== requestId) {
                return;
            }

            if (isReady) {
                showSlide(target);
                break;
            }
        }

        scheduleNext();
    }

    function clearTimers() {
        clearTimeout(timer);
        clearTimeout(preloadTimer);
    }

    // Timers start when a slide appears, so a late one still gets its full 6s.
    // There is only ever one advance timer.
    function scheduleNext() {
        clearTimers();

        if (!isPlaying) {
            return;
        }

        preloadTimer = setTimeout(() => loadSlide(wrap(current + 1)), PRELOAD_AFTER_MS);
        timer = setTimeout(() => goToSlide(current + 1), AUTOPLAY_MS);
    }

    function startAutoplay() {
        isPlaying = true;
        scheduleNext();
    }

    function stopAutoplay() {
        isPlaying = false;
        requestId++;
        clearTimers();
    }

    indicators.forEach((indicator, i) => {
        indicator.addEventListener('click', () => {
            // Manual navigation restarts the 6s window from here, rather
            // than changing slides again almost immediately.
            isPlaying = true;
            goToSlide(i);
        });
    });

    searchInput?.addEventListener('focus', stopAutoplay);
    searchInput?.addEventListener('blur', startAutoplay);

    // The first slide falls back to the original photo if its copy fails.
    loadSlide(0);
    startAutoplay();
}

function initMobileMenu() {
    const menuButton = document.getElementById('mobile-menu-button');
    const menu = document.getElementById('mobile-menu');
    const iconOpen = document.getElementById('mobile-menu-icon-open');
    const iconClose = document.getElementById('mobile-menu-icon-close');

    if (!menuButton || !menu) {
        return;
    }

    menuButton.addEventListener('click', () => {
        const isOpen = menu.classList.toggle('hidden') === false;

        menuButton.setAttribute('aria-expanded', String(isOpen));
        iconOpen?.classList.toggle('hidden', isOpen);
        iconClose?.classList.toggle('hidden', !isOpen);
    });
}

/**
 * Password visibility toggle: `[data-password-toggle]` flips its nearest
 * preceding `input[type=password]` to `type=text` and swaps its icon.
 * Used on the login form.
 */
function initPasswordToggle() {
    document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
        const input = toggle.closest('[data-password-field]')?.querySelector('input');
        const showIcon = toggle.querySelector('[data-icon-show]');
        const hideIcon = toggle.querySelector('[data-icon-hide]');
        if (!input) return;

        toggle.addEventListener('click', () => {
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(isPassword));
            toggle.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            showIcon?.classList.toggle('hidden', isPassword);
            hideIcon?.classList.toggle('hidden', !isPassword);
        });
    });
}

/**
 * Live password checklist (<x-auth.password-requirements>): ticks each rule
 * as the user types in the input it describes. Mirrors Password::defaults()
 * in AppServiceProvider — min 12 characters plus a letter, a number and a
 * symbol, using the same Unicode classes as Laravel's Password rule. A
 * visual guide only; the server validation stays the final authority.
 */
const PASSWORD_RULES = {
    length: (value) => [...value].length >= 12,
    letter: (value) => /\p{L}/u.test(value),
    number: (value) => /\p{N}/u.test(value),
    symbol: (value) => /[\p{Z}\p{S}\p{P}]/u.test(value),
};

function initPasswordChecklist() {
    document.querySelectorAll('[data-password-checklist]').forEach((checklist) => {
        const input = document.getElementById(checklist.dataset.passwordChecklist);
        if (!input) return;

        const items = checklist.querySelectorAll('[data-rule]');

        const update = () => {
            items.forEach((item) => {
                const isMet = PASSWORD_RULES[item.dataset.rule]?.(input.value) ?? false;
                item.dataset.met = String(isMet);
                item.querySelector('[data-icon-met]')?.classList.toggle('hidden', !isMet);
                item.querySelector('[data-icon-unmet]')?.classList.toggle('hidden', isMet);

                const state = item.querySelector('[data-rule-state]');
                if (state) state.textContent = isMet ? '(met)' : '(not met yet)';
            });
        };

        input.addEventListener('input', update);
        update();
    });
}

/**
 * Login form (resources/views/auth/login.blade.php). The form has
 * `novalidate` so these messages replace the browser's own bubbles:
 * - empty or malformed fields show an inline message under that field;
 * - a Caps Lock warning shows under the password while it has focus;
 * - Cloudflare Turnstile is always visible. A submit made before its token
 *   is ready waits for it, then continues; if no token arrives in time the
 *   form is sent anyway and the server's own Turnstile check
 *   (App\Rules\Turnstile) answers. Tokens are single use: every page load
 *   (including the one after a failed sign-in) renders a fresh widget, and
 *   an expired token or a page restored from the back/forward cache resets
 *   it. If the widget errors or its script cannot load, a message asks the
 *   person to refresh;
 * - while the real POST to /login is in flight the button shows a spinner
 *   and "Signing in…".
 * Server errors (wrong credentials, verification, lockout) stay in the
 * #login-error alert rendered by the page.
 */
function initLoginForm() {
    const form = document.getElementById('login-form');
    if (!form) return;

    const TURNSTILE_WAIT_MS = 10000;
    const emailInput = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const errorEl = document.getElementById('login-error');
    const capsWarning = form.querySelector('[data-caps-warning]');
    const submitButton = document.getElementById('login-submit');
    const submitLabel = submitButton?.querySelector('[data-submit-label]');
    const submitSpinner = submitButton?.querySelector('[data-submit-spinner]');
    const turnstileWidget = form.querySelector('.cf-turnstile');
    const turnstileError = form.querySelector('[data-turnstile-error]');
    const turnstileScript = document.getElementById('turnstile-script');
    let isWaitingForTurnstile = false;
    let isTurnstileUnavailable = false;
    let turnstileTimer = null;

    function showFieldError(input, message) {
        const fieldError = document.getElementById(`${input.id}-error`);

        input.setAttribute('aria-invalid', 'true');
        if (fieldError) {
            fieldError.textContent = message;
            fieldError.hidden = false;
        }
    }

    function clearFieldError(input) {
        const fieldError = document.getElementById(`${input.id}-error`);

        input.setAttribute('aria-invalid', 'false');
        if (fieldError) {
            fieldError.textContent = '';
            fieldError.hidden = true;
        }
    }

    function setLoading(isLoading) {
        if (submitButton) {
            submitButton.disabled = isLoading;
            submitButton.toggleAttribute('aria-busy', isLoading);
        }
        if (submitLabel) submitLabel.textContent = isLoading ? 'Signing in…' : 'Sign in';
        submitSpinner?.classList.toggle('hidden', !isLoading);
    }

    function hasTurnstileToken() {
        const tokenInput = form.querySelector('[name="cf-turnstile-response"]');

        return Boolean(tokenInput?.value);
    }

    function stopWaitingForTurnstile() {
        isWaitingForTurnstile = false;
        window.clearTimeout(turnstileTimer);
    }

    // Issues a fresh single-use token (the old one is discarded).
    function resetTurnstile() {
        if (turnstileWidget && window.turnstile) {
            window.turnstile.reset(turnstileWidget);
        }
    }

    // Shows "We couldn't verify your connection…" above the Sign in button
    // and releases a submit that was waiting for a token.
    function showTurnstileError() {
        if (turnstileError) turnstileError.hidden = false;
        if (isWaitingForTurnstile) {
            stopWaitingForTurnstile();
            setLoading(false);
        }
    }

    // The script itself never loaded (blocked or offline): the widget can
    // never appear, so hide its empty space and show the message.
    function markTurnstileUnavailable() {
        if (isTurnstileUnavailable || window.turnstile) return;
        isTurnstileUnavailable = true;
        if (turnstileWidget) turnstileWidget.hidden = true;
        showTurnstileError();
    }

    if (turnstileWidget && turnstileScript) {
        turnstileScript.addEventListener('error', markTurnstileUnavailable);
        // The window load event waits for the async script to load or fail,
        // which also covers a failure that happened before this code ran.
        if (document.readyState === 'complete') {
            markTurnstileUnavailable();
        } else {
            window.addEventListener('load', markTurnstileUnavailable);
        }
    }

    [emailInput, passwordInput].forEach((input) => {
        input?.addEventListener('input', () => {
            clearFieldError(input);
            if (errorEl) errorEl.hidden = true;
        });
    });

    // Caps Lock warning: getModifierState reports the key's state on every
    // key event; the warning is hidden again when the field loses focus.
    const updateCapsWarning = (event) => {
        if (capsWarning && typeof event.getModifierState === 'function') {
            capsWarning.hidden = !event.getModifierState('CapsLock');
        }
    };
    passwordInput?.addEventListener('keydown', updateCapsWarning);
    passwordInput?.addEventListener('keyup', updateCapsWarning);
    passwordInput?.addEventListener('blur', () => {
        if (capsWarning) capsWarning.hidden = true;
    });

    // Turnstile callbacks, named in the widget's data-*-callback attributes.
    window.itourLoginTurnstileReady = () => {
        if (turnstileError) turnstileError.hidden = true;
        if (isWaitingForTurnstile) {
            stopWaitingForTurnstile();
            form.requestSubmit();
        }
    };
    window.itourLoginTurnstileExpired = () => {
        resetTurnstile();
    };
    // A visible challenge needs the person's time: stop the fallback timer
    // and let the Ready callback send the form once it is solved.
    window.itourLoginTurnstileInteractive = () => {
        window.clearTimeout(turnstileTimer);
    };
    window.itourLoginTurnstileFailed = () => {
        showTurnstileError();

        return true;
    };

    form.addEventListener('submit', (event) => {
        if (isWaitingForTurnstile) {
            event.preventDefault();

            return;
        }

        let firstInvalid = null;

        if (!emailInput.checkValidity()) {
            showFieldError(emailInput, emailInput.validity.valueMissing ? 'Enter your email address.' : 'Enter a valid email address, like name@example.com.');
            firstInvalid = emailInput;
        }
        if (!passwordInput.checkValidity()) {
            showFieldError(passwordInput, 'Enter your password.');
            firstInvalid = firstInvalid ?? passwordInput;
        }
        if (firstInvalid) {
            event.preventDefault();
            firstInvalid.focus();

            return;
        }

        // Turnstile cannot run here, so the server would reject the attempt.
        if (isTurnstileUnavailable) {
            event.preventDefault();
            showTurnstileError();

            return;
        }

        setLoading(true);

        // Token not issued yet: hold this submit until the widget's callback
        // fires (or the wait runs out), then send the form.
        if (turnstileWidget && !hasTurnstileToken()) {
            event.preventDefault();
            isWaitingForTurnstile = true;
            turnstileTimer = window.setTimeout(() => {
                stopWaitingForTurnstile();
                form.submit();
            }, TURNSTILE_WAIT_MS);
        }
    });

    // Back/forward cache: a page restored after navigating away must not keep
    // the disabled "Signing in…" button, and its token may already have been
    // used by the earlier submit.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            stopWaitingForTurnstile();
            setLoading(false);
            resetTurnstile();
        }
    });
}

/**
 * Marker colors per kind on the public maps — keep in step with
 * resources/views/components/map-legend.blade.php. Maps only display
 * places; every distance shown comes from the server (NearbySearchService).
 */
const MAP_MARKER_COLORS = {
    reference: '#b8442f',
    destination: '#125d5a',
    establishment: '#cb6e30',
};

/**
 * Reveals the public "Map can't be displayed right now." message inside the
 * map's frame ([data-map-frame] > [data-map-fallback]).
 */
function showMapFallback(mapContainer) {
    const fallback = mapContainer.closest('[data-map-frame]')?.querySelector('[data-map-fallback]');

    hideMapLoading(mapContainer);

    if (fallback) {
        fallback.hidden = false;
    }
}

/**
 * Hides the "Loading map…" placeholder inside the map's frame
 * ([data-map-frame] > [data-map-loading]) once the map has loaded or the
 * fallback message has replaced it.
 */
function hideMapLoading(mapContainer) {
    const loading = mapContainer.closest('[data-map-frame]')?.querySelector('[data-map-loading]');

    if (loading) {
        loading.hidden = true;
    }
}

/**
 * Logs map errors; a failure before the map has loaded (for example a
 * rejected token or an unreachable style) also shows the fallback message.
 * Later tile errors are only logged, so a working map is never covered.
 * The loading placeholder is hidden when the map has loaded.
 */
function watchMapLoadFailure(map, mapContainer, logPrefix) {
    let isLoaded = false;

    map.on('load', () => {
        isLoaded = true;
        hideMapLoading(mapContainer);
    });
    map.on('error', (event) => {
        console.error(`${logPrefix} map error:`, event?.error ?? event);

        if (!isLoaded) {
            showMapFallback(mapContainer);
        }
    });
}

/**
 * One keyboard-accessible marker with a popup. Mapbox/GeoJSON order is
 * [longitude, latitude].
 */
function addPlaceMarker(map, place, color, popupHtml, options = {}) {
    const marker = new mapboxgl.Marker({ color, scale: options.scale ?? 1 })
        .setLngLat([place.lng, place.lat])
        .setPopup(new mapboxgl.Popup({ offset: 24, maxWidth: '260px' }).setHTML(popupHtml))
        .addTo(map);

    const element = marker.getElement();
    element.setAttribute('role', 'button');
    element.setAttribute('tabindex', '0');
    element.setAttribute('aria-label', options.label ?? place.name);
    element.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            marker.togglePopup();
        }
    });

    return marker;
}

/**
 * Highlights the list row ([data-map-item]) of the selected place, clearing
 * the others — the list/map link in both directions.
 */
function highlightMapItem(slug) {
    document.querySelectorAll('[data-map-item]').forEach((item) => {
        item.classList.toggle('bg-primary-100', item.dataset.mapItem === slug);
    });
}

/**
 * "Show on map" buttons ([data-map-focus]): bring the map into view, move to
 * the marker once (no looping animation), open its popup, and highlight the row.
 */
function wireMapFocusButtons(map, markersBySlug, mapContainer) {
    document.querySelectorAll('[data-map-focus]').forEach((button) => {
        button.addEventListener('click', () => {
            const marker = markersBySlug.get(button.dataset.mapFocus);

            if (!marker) {
                return;
            }

            mapContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
            map.easeTo({ center: marker.getLngLat(), zoom: Math.max(map.getZoom(), 14) });

            if (!marker.getPopup().isOpen()) {
                marker.togglePopup();
            }

            highlightMapItem(button.dataset.mapFocus);
        });
    });
}

/**
 * Without a working map, "Show on map" has nothing to show — hide those
 * buttons; the listings stay reachable through their normal links.
 */
function hideMapFocusButtons() {
    document.querySelectorAll('[data-map-focus]').forEach((button) => {
        button.hidden = true;
    });
}

/**
 * The /explore Map view (resources/views/explore.blade.php): plots the
 * current page's listings. The server has already searched, filtered, and
 * paginated them (App\Http\Controllers\ExploreController) — nothing is
 * filtered and no distance is calculated here, and the page's JSON carries
 * only public pin fields. Without Mapbox (no public token, no WebGL) it
 * draws the illustrative province map; if Mapbox fails to load it shows the
 * "Map can't be displayed" message. The list under the map always works.
 */
async function initExploreMap() {
    const dataEl = document.getElementById('explore-data');
    const mapCanvas = document.getElementById('explore-map-canvas');

    if (!dataEl || !mapCanvas) {
        return;
    }

    const { places, total, municipalities } = JSON.parse(dataEl.textContent);
    const caption = document.getElementById('explore-map-caption');
    const unplotted = total - places.length;
    const mapboxToken = mapCanvas.dataset.mapboxToken;
    const canUseMapbox = await ensureMapbox(mapboxToken);

    if (!canUseMapbox) {
        console.error('[explore-map] mapbox-gl unavailable, no public token, or no WebGL — using the illustrative map.');
        hideMapFocusButtons();
        hideMapLoading(mapCanvas);
        renderIllustrativeMap();
        return;
    }

    let mapboxMap;

    try {
        mapboxgl.accessToken = mapboxToken;
        mapboxMap = new mapboxgl.Map({
            container: mapCanvas,
            style: MAP_STYLES.satellite,
            center: [Number(mapCanvas.dataset.mapboxCenterLng), Number(mapCanvas.dataset.mapboxCenterLat)],
            zoom: 8.4,
        });
    } catch (error) {
        console.error('[explore-map] mapboxgl.Map() threw:', error);
        hideMapFocusButtons();
        showMapFallback(mapCanvas);
        return;
    }

    mapboxMap.addControl(new MapStyleToggleControl(), 'top-left');
    initMunicipalityFares(mapboxMap);
    mapboxMap.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
    watchMapLoadFailure(mapboxMap, mapCanvas, '[explore-map]');

    const markersBySlug = new Map();

    places.forEach((place) => {
        const marker = addPlaceMarker(
            mapboxMap,
            place,
            MAP_MARKER_COLORS[place.kind] ?? MAP_MARKER_COLORS.establishment,
            `
                <span class="relative mb-2 block h-24 w-full overflow-hidden rounded-sm">${listingPhotoMarkup(place, 'h-24 w-full rounded-sm object-cover')}</span>
                <p class="font-semibold text-sand-900">${escapeHtml(place.name)}</p>
                <p class="text-xs text-sand-600">${escapeHtml(place.categoryLabel)} · ${escapeHtml(place.barangay)}, ${escapeHtml(place.municipality)}</p>
                ${ratingStarsHtml(place.rating, place.ratingCount)}
                <a href="${escapeHtml(place.href)}" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">View Details<i class="ti ti-arrow-right"></i></a>
            `,
            { label: `${place.name} — ${place.categoryLabel}` },
        );
        marker.getElement().addEventListener('click', () => highlightMapItem(place.slug));
        markersBySlug.set(place.slug, marker);
    });

    wireMapFocusButtons(mapboxMap, markersBySlug, mapCanvas);

    if (caption) {
        caption.textContent = unplotted > 0
            ? `Pins mark ${places.length} of the ${total} listings on this page — ${unplotted} ${unplotted === 1 ? "doesn't" : "don't"} have a map location yet.`
            : 'Pins mark the listings on this page — select one for details.';
    }

    if (places.length === 1) {
        mapboxMap.jumpTo({ center: [places[0].lng, places[0].lat], zoom: 13 });
    } else if (places.length > 1) {
        const bounds = new mapboxgl.LngLatBounds();
        places.forEach((place) => bounds.extend([place.lng, place.lat]));
        mapboxMap.fitBounds(bounds, { padding: 60, maxZoom: 13, duration: 0 });
    }

    /**
     * Not-to-scale province sketch: municipality labels plus one pin per
     * listing on this page, placed at its municipality.
     */
    function renderIllustrativeMap() {
        const positionOf = (name) => municipalities.find((municipality) => municipality.name === name);
        const municipalityLabels = municipalities.map((municipality) => `
            <div class="absolute flex -translate-x-1/2 -translate-y-1/2 items-center gap-1 text-[10px] font-medium text-sand-500" style="top:${municipality.top}%; left:${municipality.left}%;">
                <span class="h-1.5 w-1.5 rounded-full bg-sand-400"></span>${escapeHtml(municipality.name)}
            </div>
        `).join('');

        const seenPerMunicipality = {};
        const pins = places.map((place) => {
            const position = positionOf(place.municipality);
            if (!position) return '';

            const seen = seenPerMunicipality[place.municipality] ?? 0;
            seenPerMunicipality[place.municipality] = seen + 1;
            const jitterTop = position.top + (seen % 3) * 2.2 - 2.2;
            const jitterLeft = position.left + Math.floor(seen / 3) * 2.5;

            return `
                <a href="${escapeHtml(place.href)}" class="absolute -translate-x-1/2 -translate-y-full drop-shadow" style="top:${jitterTop}%; left:${jitterLeft}%; color:${MAP_MARKER_COLORS[place.kind] ?? MAP_MARKER_COLORS.establishment};" title="${escapeHtml(place.name)} — ${escapeHtml(place.categoryLabel)}" aria-label="${escapeHtml(place.name)}">
                    <i class="ti ti-map-pin text-2xl" aria-hidden="true"></i>
                </a>
            `;
        }).join('');

        mapCanvas.innerHTML = municipalityLabels + pins;

        if (caption) {
            caption.textContent = 'Illustrative province map — not to scale. Pins mark the municipality of each listing on this page.';
        }
    }
}

/**
 * Listing detail Location map (resources/views/listing-detail.blade.php):
 * the destination or establishment at its own stored coordinates, labelled
 * by the server ("This destination" / "This establishment"), plus — for a
 * destination only — the nearby listings the server already found
 * (App\Services\NearbySearchService), each with its server-calculated
 * distance label. Rendered only when the listing has a valid location;
 * shows the "Map can't be displayed" message when Mapbox is unavailable or
 * fails. The address and any nearby list always work without it.
 */
function initListingDetailMap() {
    const mapContainer = document.getElementById('listing-map');
    const dataEl = document.getElementById('listing-map-data');

    if (!mapContainer || !dataEl) {
        return;
    }

    // The map is in the Location section, below the first screen: Mapbox is
    // loaded only when the visitor scrolls near it.
    whenNearViewport(mapContainer, () => renderListingDetailMap(mapContainer, dataEl));
}

/** Builds the listing detail map once initListingDetailMap() has let it start. */
async function renderListingDetailMap(mapContainer, dataEl) {
    const { reference, places } = JSON.parse(dataEl.textContent);
    const mapboxToken = mapContainer.dataset.mapboxToken;
    // The server says what this listing is; older cached pages fall back to the previous wording.
    const referenceLabel = reference.label ?? 'This destination';

    if (!(await ensureMapbox(mapboxToken))) {
        console.error('[listing-map] mapbox-gl unavailable, no public token, or no WebGL.');
        hideMapFocusButtons();
        showMapFallback(mapContainer);
        return;
    }

    let map;

    try {
        mapboxgl.accessToken = mapboxToken;
        map = new mapboxgl.Map({
            container: mapContainer,
            style: MAP_STYLES.satellite,
            center: [reference.lng, reference.lat],
            zoom: 13,
        });
    } catch (error) {
        console.error('[listing-map] mapboxgl.Map() threw:', error);
        hideMapFocusButtons();
        showMapFallback(mapContainer);
        return;
    }

    map.addControl(new MapStyleToggleControl(), 'top-left');
    map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
    watchMapLoadFailure(map, mapContainer, '[listing-map]');

    addPlaceMarker(
        map,
        reference,
        MAP_MARKER_COLORS.reference,
        `<p class="font-semibold text-sand-900">${escapeHtml(reference.name)}</p><p class="text-xs text-sand-600">${escapeHtml(referenceLabel)}</p>`,
        { scale: 1.2, label: `${reference.name} — ${referenceLabel.toLowerCase()}` },
    );

    const markersBySlug = new Map();

    places.forEach((place) => {
        const marker = addPlaceMarker(
            map,
            place,
            MAP_MARKER_COLORS[place.kind] ?? MAP_MARKER_COLORS.establishment,
            `
                <p class="font-semibold text-sand-900">${escapeHtml(place.name)}</p>
                <p class="text-xs text-sand-600">${escapeHtml(place.categoryLabel)} · ${escapeHtml(place.distanceLabel)}</p>
                ${ratingStarsHtml(place.rating, place.ratingCount)}
                <a href="${escapeHtml(place.href)}" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">View Details<i class="ti ti-arrow-right"></i></a>
            `,
            { label: `${place.name} — ${place.categoryLabel}, ${place.distanceLabel}` },
        );
        marker.getElement().addEventListener('click', () => highlightMapItem(place.slug));
        markersBySlug.set(place.slug, marker);
    });

    wireMapFocusButtons(map, markersBySlug, mapContainer);

    if (places.length > 0) {
        const bounds = new mapboxgl.LngLatBounds([reference.lng, reference.lat], [reference.lng, reference.lat]);
        places.forEach((place) => bounds.extend([place.lng, place.lat]));
        map.fitBounds(bounds, { padding: 50, maxZoom: 15, duration: 0 });
    }

    wireListingDetailRoute(map, reference, mapboxToken);
}

/**
 * Listing detail "Get Directions" (below the map): draws the driving route
 * from the visitor's location to this listing on the same Mapbox map. Same
 * approved exception as the details modal's "Show route from my location"
 * (CLAUDE.md section 5): only after the tap and the browser's permission,
 * the position, rounded to 4 decimals, goes straight from the browser to
 * the Mapbox Directions API for that one request — never to the iTOUR
 * server, and never stored, cached, or logged. Mapbox/GeoJSON order is
 * [lng, lat]. The button stays hidden unless the map loaded.
 */
function wireListingDetailRoute(map, reference, mapboxToken) {
    const routeButton = document.querySelector('[data-listing-route]');
    const routeStatus = document.querySelector('[data-listing-route-status]');

    if (!routeButton || !routeStatus) {
        return;
    }

    const destination = [reference.lng, reference.lat];
    let routeGeometry = null;
    let originMarker = null;

    function setStatus(message) {
        routeStatus.hidden = !message;
        routeStatus.textContent = message;
    }

    function drawRoute() {
        if (!routeGeometry) return;
        const data = { type: 'Feature', properties: {}, geometry: routeGeometry };
        if (map.getSource('visitor-route')) {
            map.getSource('visitor-route').setData(data);
            return;
        }
        map.addSource('visitor-route', { type: 'geojson', data });
        map.addLayer({
            id: 'visitor-route-line',
            type: 'line',
            source: 'visitor-route',
            layout: { 'line-join': 'round', 'line-cap': 'round' },
            paint: { 'line-color': '#0f766e', 'line-width': 5, 'line-opacity': 0.9 },
        });
    }

    // A map-style switch (Satellite/Streets/3D) wipes custom layers, so the route is redrawn after it.
    map.on('style.load', drawRoute);

    routeButton.addEventListener('click', () => {
        if (!navigator.geolocation) {
            setStatus("Your browser can't share your location, so the route can't be shown. The place is still on the map.");
            return;
        }

        routeButton.disabled = true;
        setStatus('Finding your location…');

        navigator.geolocation.getCurrentPosition(async (position) => {
            const origin = [Number(position.coords.longitude.toFixed(4)), Number(position.coords.latitude.toFixed(4))];

            try {
                const url = 'https://api.mapbox.com/directions/v5/mapbox/driving/'
                    + `${origin.join(',')};${destination.join(',')}`
                    + `?geometries=geojson&overview=full&access_token=${encodeURIComponent(mapboxToken)}`;
                const response = await fetchWithTimeout(url, { credentials: 'omit', cache: 'no-store' });
                const result = await response.json();
                const route = result?.routes?.[0];
                if (!response.ok || !route) throw new Error('no route');

                routeGeometry = route.geometry;
                originMarker?.remove();
                originMarker = new mapboxgl.Marker({ color: '#2563eb' }).setLngLat(origin).setPopup(new mapboxgl.Popup({ offset: 24 }).setText('Your location')).addTo(map);
                if (map.isStyleLoaded()) drawRoute(); else map.once('idle', drawRoute);

                const bounds = route.geometry.coordinates.reduce((box, point) => box.extend(point), new mapboxgl.LngLatBounds(origin, origin));
                map.fitBounds(bounds, { padding: 50, duration: 600 });

                const km = (route.distance / 1000).toFixed(1);
                const minutes = Math.max(1, Math.round(route.duration / 60));
                setStatus(`By road: about ${km} km · ${minutes >= 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${minutes} min`} (estimate, usual driving conditions).`);
            } catch (error) {
                setStatus(isRequestTimeout(error)
                    ? 'Getting the route is taking too long — your connection may be slow. The place is still on the map.'
                    : "Couldn't find a driving route from your location. The place is still on the map.");
            } finally {
                routeButton.disabled = false;
            }
        }, () => {
            routeButton.disabled = false;
            setStatus('Location permission was not given, so no route is shown. The place is still on the map.');
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 });
    });

    // Shown only once the map has loaded, so a failed map never offers a route.
    map.once('load', () => {
        routeButton.hidden = false;
        document.querySelectorAll('[data-listing-route-note]').forEach((note) => { note.hidden = false; });
    });
}

/**
 * Explore header "Near me" button (resources/views/components/explore/
 * header-strip.blade.php): opens the existing Find Near Me panel, scrolls
 * it into view, and moves focus to its "Allow Location" button. It does not
 * ask for the location itself — the visitor reads the privacy notice and
 * taps "Allow Location" (resources/js/find_near_me.js). Without JavaScript
 * the button is a plain link to the panel.
 */
function initExploreNearMe() {
    const panel = document.getElementById('explore-near-me');

    if (!panel) {
        return;
    }

    document.querySelectorAll('[data-explore-near-me]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            panel.open = true;
            panel.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
            panel.querySelector('[data-find-near-me-allow]')?.focus({ preventScroll: true });
        });
    });
}

/**
 * Public event page map (resources/views/events/show.blade.php): one pin at
 * the venue's stored coordinates. The page renders the map only when the
 * event has coordinates; shows the "Map can't be displayed" message when
 * Mapbox is unavailable or fails. Mapbox order is [lng, lat].
 */
function initEventMap() {
    const mapContainer = document.getElementById('event-map');
    const dataEl = document.getElementById('event-map-data');

    if (!mapContainer || !dataEl) {
        return;
    }

    // Loads Mapbox only when the map is on or near the screen (at once when it already is).
    whenNearViewport(mapContainer, () => renderVenueMap(mapContainer, JSON.parse(dataEl.textContent), '[event-map]'));
}

/**
 * One event venue map with a pin, shared by the event page and the event
 * details modal (resources/js/event_details_modal.js). `venue` holds only
 * public fields: { name, venue (the place line), lat, lng }. The frame's
 * loading placeholder is shown again and its fallback hidden first, so the
 * modal can draw a new map each time it opens. Returns the map (the modal
 * removes it on close), or null after showing the "Map can't be displayed"
 * message. Mapbox order is [lng, lat].
 */
async function renderVenueMap(mapContainer, venue, logPrefix) {
    const frame = mapContainer.closest('[data-map-frame]');
    const mapboxToken = mapContainer.dataset.mapboxToken;

    frame?.querySelector('[data-map-loading]')?.removeAttribute('hidden');
    frame?.querySelector('[data-map-fallback]')?.setAttribute('hidden', '');

    if (!(await ensureMapbox(mapboxToken))) {
        console.error(`${logPrefix} mapbox-gl unavailable, no public token, or no WebGL.`);
        showMapFallback(mapContainer);
        return null;
    }

    let map;

    try {
        mapboxgl.accessToken = mapboxToken;
        map = new mapboxgl.Map({
            container: mapContainer,
            style: MAP_STYLES.satellite,
            center: [venue.lng, venue.lat],
            zoom: 14,
        });
    } catch (error) {
        console.error(`${logPrefix} mapboxgl.Map() threw:`, error);
        showMapFallback(mapContainer);
        return null;
    }

    map.addControl(new MapStyleToggleControl(), 'top-left');
    map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
    watchMapLoadFailure(map, mapContainer, logPrefix);

    addPlaceMarker(
        map,
        venue,
        MAP_MARKER_COLORS.reference,
        `<p class="font-semibold text-sand-900">${escapeHtml(venue.name)}</p><p class="text-xs text-sand-600">${escapeHtml(venue.venue)}</p>`,
        { scale: 1.2, label: `${venue.name} — ${venue.venue}` },
    );

    return map;
}

/**
 * The public Nearby page (resources/views/nearby.blade.php): a Mapbox map and
 * a list of the province's public places. Which places are nearest, and how
 * far they are, comes only from the server (POST /find-near-me ->
 * NearbySearchService, reached through requestNearbyPlaces()); this page
 * calculates no distance. Without a chosen location it shows every public
 * place, filtered by category for display only. The chosen location (device
 * position or a searched place) lives in this function's memory only — it is
 * never stored — and "Clear location" drops it. Mapbox order is [lng, lat].
 */
function initNearbyMap() {
    const page = document.getElementById('nearby-page');
    const container = document.getElementById('nearby-map');
    const dataEl = document.getElementById('nearby-map-data');

    if (!page || !container || !dataEl) {
        return;
    }

    const places = JSON.parse(dataEl.textContent);
    const placesBySlug = new Map(places.map((place) => [place.slug, place]));
    const endpoint = page.dataset.endpoint;
    const mapboxToken = container.dataset.mapboxToken;

    const searchForm = document.getElementById('nearby-search-form');
    const searchInput = document.getElementById('nearby-search');
    const searchSubmit = document.getElementById('nearby-search-submit');
    const useLocationButton = document.getElementById('nearby-use-location');
    const useLocationLabel = document.getElementById('nearby-use-location-label');
    const clearButton = document.getElementById('nearby-clear-location');
    const radiusSelect = document.getElementById('nearby-radius');
    const statusEl = document.getElementById('nearby-status');
    const noticeEl = document.getElementById('nearby-notice');
    const listEl = document.getElementById('nearby-list');
    const distanceNote = document.getElementById('nearby-distance-note');
    const categoryButtons = Array.from(page.querySelectorAll('[data-nearby-category]'));
    const viewButtons = Array.from(page.querySelectorAll('[data-nearby-view]'));
    const panels = Array.from(page.querySelectorAll('[data-nearby-panel]'));

    const state = {
        origin: null, // { lat, lng, label } — in memory only
        category: '',
        results: [],
        total: 0,
        page: 1,
        lastPage: 1,
        error: null,
        isLoading: false,
        selected: null,
        requestId: 0,
    };

    const attr = (value) => escapeHtml(value).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    const isDesktop = () => window.matchMedia('(min-width: 1024px)').matches;

    // ---- Map -------------------------------------------------------------

    let map = null;
    const markers = new Map();
    let originMarker = null;

    // The list, filters and search work while Mapbox is still loading; the
    // markers are drawn again once the map exists.
    async function createMap() {
        if (!(await ensureMapbox(mapboxToken))) {
            console.error('[nearby-map] mapbox-gl unavailable, no public Mapbox token, or no WebGL.');
            showMapFallback(container);
            return;
        }

        try {
            mapboxgl.accessToken = mapboxToken;
            map = new mapboxgl.Map({
                container,
                style: MAP_STYLES.satellite,
                center: [Number(container.dataset.mapboxCenterLng), Number(container.dataset.mapboxCenterLat)],
                zoom: 8.4,
            });
            map.addControl(new MapStyleToggleControl(), 'top-left');
            map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
            watchMapLoadFailure(map, container, '[nearby-map]');
            map.on('load', () => map.resize());
        } catch (error) {
            console.error('[nearby-map] mapboxgl.Map() threw:', error);
            map = null;
            showMapFallback(container);
            return;
        }

        renderMarkers(state.error ? [] : currentItems());
    }

    // ---- What is shown ---------------------------------------------------

    /**
     * The list items for the current state: the server's nearest results
     * (enriched with the page's public fields) once a location is chosen,
     * otherwise every public place in the chosen category.
     */
    function currentItems() {
        if (state.origin) {
            return state.results.map((result) => {
                const base = placesBySlug.get(result.slug);

                return {
                    slug: result.slug,
                    name: result.name,
                    kind: result.type,
                    categoryLabel: result.subtype || result.category,
                    address: [result.barangay, result.municipality].filter(Boolean).join(', '),
                    lat: result.latitude,
                    lng: result.longitude,
                    hours: base?.hours ?? null,
                    href: result.url,
                    distanceLabel: result.distanceLabel,
                    rating: result.rating,
                    ratingCount: result.ratingCount,
                };
            });
        }

        return places
            .filter((place) => state.category === '' || place.category === state.category)
            .sort((first, second) => first.name.localeCompare(second.name))
            .map((place) => ({
                slug: place.slug,
                name: place.name,
                kind: place.kind,
                categoryLabel: place.categoryLabel,
                address: [place.barangay, place.municipality].filter(Boolean).join(', '),
                lat: place.lat,
                lng: place.lng,
                hours: place.hours,
                href: place.href,
                distanceLabel: null,
                rating: place.rating,
                ratingCount: place.ratingCount,
            }));
    }

    function render() {
        const items = state.error ? [] : currentItems();

        renderList(items);
        renderMarkers(items);
        renderStatus(items);

        clearButton.hidden = !state.origin;
        distanceNote.hidden = !state.origin || items.length === 0;
    }

    function renderList(items) {
        if (state.isLoading && state.results.length === 0) {
            listEl.innerHTML = Array.from({ length: 4 }, () => `
                <li class="animate-pulse rounded-md border border-sand-200 bg-sand-0 p-4" aria-hidden="true">
                    <div class="h-4 w-2/3 rounded-sm bg-sand-200"></div>
                    <div class="mt-2 h-3 w-1/3 rounded-sm bg-sand-100"></div>
                    <div class="mt-4 h-3 w-5/6 rounded-sm bg-sand-100"></div>
                    <div class="mt-4 flex gap-2"><div class="h-8 w-24 rounded-sm bg-sand-200"></div><div class="h-8 w-24 rounded-sm bg-sand-100"></div></div>
                </li>
            `).join('');
            listEl.setAttribute('aria-busy', 'true');
            return;
        }

        listEl.removeAttribute('aria-busy');

        if (state.error) {
            listEl.innerHTML = `
                <li class="rounded-md border border-sand-200 bg-sand-0 p-6 text-center">
                    <i class="ti ti-cloud-off text-3xl text-sand-400" aria-hidden="true"></i>
                    <p class="mt-2 text-sm font-semibold text-sand-900">${escapeHtml(state.error)}</p>
                    <button type="button" data-nearby-retry class="mt-3 inline-flex items-center rounded-sm border border-sand-300 bg-sand-0 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">Try again</button>
                </li>
            `;
            return;
        }

        if (items.length === 0) {
            const hasWiderRadius = Boolean(state.origin && radiusSelect.options[radiusSelect.selectedIndex + 1]);

            listEl.innerHTML = `
                <li class="rounded-md border border-sand-200 bg-sand-0 p-6 text-center">
                    <i class="ti ti-map-search text-3xl text-sand-400" aria-hidden="true"></i>
                    <p class="mt-2 text-sm font-semibold text-sand-900">${state.origin ? 'No places found near this location' : 'No places found in this category'}</p>
                    <p class="mt-1 text-xs text-sand-600">Try ${state.origin ? 'a wider distance, ' : ''}another category, or browse the full directory.</p>
                    <div class="mt-3 flex flex-wrap justify-center gap-2">
                        ${hasWiderRadius ? '<button type="button" data-nearby-wider class="inline-flex items-center rounded-sm border border-sand-300 bg-sand-0 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">Search a wider area</button>' : ''}
                        <a href="${attr(page.dataset.directoryUrl ?? '/explore')}" class="inline-flex items-center rounded-sm border border-sand-300 bg-sand-0 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">Browse the full directory</a>
                    </div>
                </li>
            `;
            return;
        }

        listEl.innerHTML = items.map((item) => `
            <li data-map-item="${attr(item.slug)}" data-nearby-card class="cursor-pointer rounded-md border border-sand-200 bg-sand-0 p-4 shadow-sm transition-colors hover:border-primary-300">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-display text-sm font-bold text-sand-900">${escapeHtml(item.name)}</h2>
                        <p class="mt-0.5 text-xs font-semibold text-primary-700">${escapeHtml(item.categoryLabel)}</p>
                    </div>
                    ${item.distanceLabel ? `<p class="shrink-0 rounded-sm bg-sand-100 px-2 py-1 text-xs font-semibold text-sand-700">${escapeHtml(item.distanceLabel)}</p>` : ''}
                </div>
                ${item.address ? `<p class="mt-2 flex items-start gap-1.5 text-xs text-sand-600"><i class="ti ti-map-pin mt-0.5 shrink-0" aria-hidden="true"></i>${escapeHtml(item.address)}</p>` : ''}
                ${item.hours ? `<p class="mt-1 flex items-start gap-1.5 text-xs text-sand-600"><i class="ti ti-clock mt-0.5 shrink-0" aria-hidden="true"></i>${escapeHtml(item.hours)}</p>` : ''}
                <div class="mt-3 flex flex-wrap gap-2">
                    ${placesBySlug.has(item.slug)
                        ? `<button type="button" data-listing-details="${attr(item.slug)}" class="inline-flex items-center gap-1 rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">View Details</button>`
                        : `<a href="${attr(item.href)}" class="inline-flex items-center gap-1 rounded-sm bg-primary-700 px-3 py-1.5 text-xs font-semibold text-sand-0 hover:bg-primary-900">View Details</a>`}
                    ${placesBySlug.has(item.slug) ? `<button type="button" data-listing-details="${attr(item.slug)}" data-open-map class="inline-flex items-center gap-1 rounded-sm border border-sand-300 bg-sand-0 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300"><i class="ti ti-directions" aria-hidden="true"></i>Directions</button>` : ''}
                </div>
            </li>
        `).join('') + (state.origin && state.page < state.lastPage
            ? `<li class="text-center"><button type="button" data-nearby-more class="inline-flex items-center rounded-sm border border-sand-300 bg-sand-0 px-4 py-2 text-sm font-semibold text-sand-800 hover:border-primary-300 disabled:opacity-70">Show more places</button></li>`
            : '');

        paintSelection();
    }

    function renderStatus(items) {
        if (state.isLoading) {
            statusEl.textContent = state.origin ? 'Looking for places near this location…' : 'Loading places…';
            return;
        }

        if (state.error) {
            statusEl.textContent = '';
            return;
        }

        if (!state.origin) {
            statusEl.textContent = `Showing ${items.length} ${items.length === 1 ? 'place' : 'places'} across Davao Oriental. Search a location or use yours to see the closest.`;
            return;
        }

        if (items.length === 0) {
            statusEl.textContent = '';
            return;
        }

        const shown = items.length < state.total
            ? `Showing the nearest ${items.length} of ${state.total}`
            : `${state.total} ${state.total === 1 ? 'place' : 'places'}`;
        statusEl.textContent = `${shown} within ${radiusSelect.value} km of ${state.origin.label}, nearest first.`;
    }

    function renderMarkers(items) {
        if (!map) {
            return;
        }

        markers.forEach((marker) => marker.remove());
        markers.clear();
        originMarker?.remove();
        originMarker = null;

        items.forEach((item) => {
            const marker = addPlaceMarker(
                map,
                item,
                MAP_MARKER_COLORS[item.kind] ?? MAP_MARKER_COLORS.establishment,
                `
                    <p class="font-semibold text-sand-900">${escapeHtml(item.name)}</p>
                    <p class="text-xs text-sand-600">${escapeHtml(item.categoryLabel)}${item.distanceLabel ? ` · ${escapeHtml(item.distanceLabel)}` : ''}</p>
                    ${ratingStarsHtml(item.rating, item.ratingCount)}
                `,
                { label: `${item.name} — ${item.categoryLabel}${item.distanceLabel ? `, ${item.distanceLabel}` : ''}` },
            );
            marker.getElement().addEventListener('click', () => selectPlace(item.slug, { fromMap: true }));
            markers.set(item.slug, marker);
        });

        if (state.origin) {
            originMarker = addPlaceMarker(
                map,
                { name: state.origin.label, lat: state.origin.lat, lng: state.origin.lng },
                MAP_MARKER_COLORS.reference,
                `<p class="font-semibold text-sand-900">${escapeHtml(state.origin.label)}</p>`,
                { scale: 1.1, label: `Search location: ${state.origin.label}` },
            );
        }

        const bounds = new mapboxgl.LngLatBounds();
        let hasPoints = false;

        if (state.origin) {
            bounds.extend([state.origin.lng, state.origin.lat]);
            hasPoints = true;
        }

        items.forEach((item) => {
            bounds.extend([item.lng, item.lat]);
            hasPoints = true;
        });

        if (hasPoints) {
            map.fitBounds(bounds, { padding: 50, maxZoom: state.origin ? 14 : 12, duration: 0 });
        }
    }

    // ---- Selection: marker <-> card --------------------------------------

    function paintSelection() {
        listEl.querySelectorAll('[data-nearby-card]').forEach((card) => {
            const isSelected = card.dataset.mapItem === state.selected;

            card.classList.toggle('bg-primary-100', isSelected);
            card.classList.toggle('border-primary-700', isSelected);
            card.classList.toggle('ring-1', isSelected);
            card.classList.toggle('ring-primary-700', isSelected);
        });
    }

    /**
     * Highlights the card of a place. From the map it scrolls the card into
     * view; from the list it moves the map to the marker and opens its popup.
     */
    function selectPlace(slug, { fromMap = false } = {}) {
        state.selected = slug;
        paintSelection();

        const card = Array.from(listEl.querySelectorAll('[data-nearby-card]')).find((element) => element.dataset.mapItem === slug);

        if (fromMap) {
            card?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }

        const marker = markers.get(slug);

        if (!map || !marker) {
            return;
        }

        if (!isDesktop()) {
            setView('map');
        }

        map.easeTo({ center: marker.getLngLat(), zoom: Math.max(map.getZoom(), 14) });

        if (!marker.getPopup().isOpen()) {
            marker.togglePopup();
        }
    }

    function setView(view) {
        viewButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.nearbyView === view)));
        panels.forEach((panel) => panel.classList.toggle('hidden', panel.dataset.nearbyPanel !== view));

        if (view === 'map') {
            map?.resize();
        }
    }

    // ---- Location and server search --------------------------------------

    function showNotice(message) {
        noticeEl.textContent = message ?? '';
        noticeEl.hidden = !message;
    }

    function setBusy(isBusy, label = 'Use my location') {
        useLocationButton.disabled = isBusy;
        searchSubmit.disabled = isBusy;
        useLocationLabel.textContent = label;
    }

    /**
     * Sets the search location and asks the server for its nearest places.
     */
    function chooseLocation(lat, lng, label) {
        state.origin = { lat, lng, label };
        showNotice('');
        fetchResults(1);
    }

    async function fetchResults(pageNumber) {
        const requestId = ++state.requestId;
        const isAppend = pageNumber > 1;

        state.isLoading = !isAppend;
        state.error = null;

        if (!isAppend) {
            state.results = [];
        }

        render();

        try {
            const data = await requestNearbyPlaces(endpoint, {
                latitude: state.origin.lat,
                longitude: state.origin.lng,
                radius: Number(radiusSelect.value),
                category: state.category || null,
                page: pageNumber,
            });

            if (requestId !== state.requestId) return;

            state.results = isAppend ? [...state.results, ...data.results] : data.results;
            state.total = data.total;
            state.page = data.page;
            state.lastPage = data.lastPage;
        } catch (error) {
            if (requestId !== state.requestId) return;

            state.error = error.message;
        }

        state.isLoading = false;
        render();
    }

    async function useDeviceLocation() {
        showNotice('');
        setBusy(true, 'Locating…');

        try {
            const { latitude, longitude } = await requestCurrentPosition();

            // Rounded for display only, like the Find Near Me panel; the server rounds the search itself.
            chooseLocation(Number(latitude.toFixed(4)), Number(longitude.toFixed(4)), 'your location');
        } catch (error) {
            showNotice(error.message);
        }

        setBusy(false);
    }

    /**
     * Looks a typed place up through the Mapbox Geocoding API, limited to
     * Davao Oriental. Only the typed text goes to Mapbox — never a visitor
     * position.
     */
    async function searchPlace(query) {
        if (!mapboxToken) {
            showNotice("Place search isn't available right now. You can still use your location or pick a category.");
            return;
        }

        showNotice('');
        setBusy(true, 'Use my location');

        try {
            const params = new URLSearchParams({
                q: query,
                bbox: page.dataset.geocodeBounds,
                country: 'ph',
                limit: '1',
                access_token: mapboxToken,
            });
            const response = await fetchWithTimeout(`https://api.mapbox.com/search/geocode/v6/forward?${params}`);

            if (!response.ok) {
                throw new Error('geocoding failed');
            }

            const feature = (await response.json()).features?.[0];

            if (!feature) {
                showNotice(`We couldn't find "${query}" in Davao Oriental. Try a town, barangay, or landmark name.`);
            } else {
                const [lng, lat] = feature.geometry.coordinates;

                chooseLocation(lat, lng, feature.properties?.name ?? query);
            }
        } catch (error) {
            console.error('[nearby-map] place search failed:', error);
            showNotice(isRequestTimeout(error)
                ? 'Place search is taking too long — your connection may be slow. Please try again, or use your location.'
                : "Place search isn't available right now. Please try again, or use your location.");
        }

        setBusy(false);
    }

    // ---- Wiring ----------------------------------------------------------

    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();

        const query = searchInput.value.trim();

        if (query === '') {
            showNotice('Type a town, barangay, or landmark to search.');
            return;
        }

        searchPlace(query);
    });

    useLocationButton.addEventListener('click', useDeviceLocation);

    clearButton.addEventListener('click', () => {
        state.requestId++;
        state.origin = null;
        state.results = [];
        state.error = null;
        state.isLoading = false;
        state.selected = null;
        searchInput.value = '';
        showNotice('');
        render();
    });

    categoryButtons.forEach((button) => {
        button.addEventListener('click', () => {
            state.category = button.dataset.nearbyCategory;
            categoryButtons.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            state.selected = null;

            if (state.origin) {
                fetchResults(1);
            } else {
                render();
            }
        });
    });

    radiusSelect.addEventListener('change', () => {
        if (state.origin) {
            fetchResults(1);
        }
    });

    viewButtons.forEach((button) => button.addEventListener('click', () => setView(button.dataset.nearbyView)));

    listEl.addEventListener('click', (event) => {
        if (event.target.closest('[data-nearby-retry]')) {
            fetchResults(1);
            return;
        }

        if (event.target.closest('[data-nearby-wider]')) {
            radiusSelect.selectedIndex += 1;
            fetchResults(1);
            return;
        }

        const moreButton = event.target.closest('[data-nearby-more]');

        if (moreButton) {
            moreButton.disabled = true;
            fetchResults(state.page + 1);
            return;
        }

        // Buttons and links inside a card do their own thing; the rest of the card selects its place.
        const card = event.target.closest('[data-nearby-card]');

        if (card && !event.target.closest('a, button')) {
            selectPlace(card.dataset.mapItem);
        }
    });

    setView('map');
    render();
    createMap();
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';
    return div.innerHTML;
}

/**
 * Shared cover-photo markup for every JS-rendered card (explore grid/table/
 * map popup): the cover photo when the listing has one, otherwise a
 * neutral category icon — never a stock/DOT placeholder photo (7E). Mirrors
 * resources/views/components/listing-photo.blade.php for server-rendered
 * cards.
 */
function listingPhotoMarkup(item, imgClass) {
    if (item.displayImageUrl) {
        return `<img src="${escapeHtml(item.displayImageUrl)}" alt="${escapeHtml(item.name)}" loading="lazy" class="${imgClass}">`;
    }

    return `<div class="${imgClass} flex items-center justify-center bg-sand-200"><i class="ti ${escapeHtml(item.categoryIcon)} text-3xl text-sand-400" aria-hidden="true"></i></div>`;
}

/**
 * Floating AI assistant widget (bottom-right on the public site). Handles
 * opening/closing the panel and appending messages to the thread.
 *
 * Replies come from POST /chatbot (App\Services\ChatbotAnswerService), which
 * answers only from the local knowledge base and the published directory.
 */
function initChatbot() {
    const toggle = document.getElementById('chatbot-toggle');
    const panel = document.getElementById('chatbot-panel');
    const closeButton = document.getElementById('chatbot-close');
    const toggleAvatar = document.getElementById('chatbot-toggle-avatar');
    const iconClose = document.getElementById('chatbot-toggle-icon-close');
    const form = document.getElementById('chatbot-form');
    const input = document.getElementById('chatbot-input');
    const messages = document.getElementById('chatbot-messages');

    if (!toggle || !panel || !form || !input || !messages) {
        return;
    }

    // Last exchanges, kept in this page's memory only (never storage) and
    // sent with a typed question only when the AI fallback is on. Cleared
    // when Ori is closed or hidden, and lost on reload. A reply that comes
    // back after Ori was closed is not remembered (resources/js/ori_history.js).
    const isAiEnabled = form.dataset.aiEnabled === 'true';
    const history = createOriHistory({
        isEnabled: isAiEnabled,
        maxItems: Number(form.dataset.historyItems) || 6,
        maxTextLength: Number(form.dataset.historyTextLength) || 600,
    });

    const setOpen = (open) => {
        if (!open) history.clear();
        panel.classList.toggle('hidden', !open);
        panel.classList.toggle('flex', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Close chat with Ori' : 'Chat with Ori, your iTOUR tourism assistant');
        toggleAvatar?.classList.toggle('hidden', open);
        iconClose?.classList.toggle('hidden', !open);
        if (open) input.focus();
    };

    toggle.addEventListener('click', () => setOpen(panel.classList.contains('hidden')));
    closeButton?.addEventListener('click', () => setOpen(false));

    let isWaiting = false;

    // Posts the message, or a fixed FAQ question's id, to the knowledge-base
    // endpoint (POST /chatbot). The reply is plain text rendered with
    // textContent; links come from the server. Resolves to false only when
    // another request is still waiting (nothing was sent).
    const sendMessage = async (text, faqId = null) => {
        if (isWaiting) return false;

        isWaiting = true;
        appendMessage(text, 'user');
        const historyTicket = history.ticket();
        const earlierExchanges = history.items();

        try {
            const response = await fetchWithTimeout(form.dataset.endpoint || '/chatbot', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify(faqId
                    ? { faq_id: faqId }
                    : { message: text, ...(isAiEnabled && earlierExchanges.length > 0 ? { history: earlierExchanges } : {}) }),
            });

            if (response.status === 429) {
                appendMessage("You're sending messages too quickly. Please wait a moment and try again.", 'bot');
                return true;
            }

            const data = await response.json().catch(() => null);

            if (!response.ok || !data?.reply) {
                throw new Error('chatbot request failed');
            }

            appendMessage(data.reply, 'bot', data.links ?? []);
            history.remember(historyTicket, text, data.reply, response.headers.get('X-Ori-Context'));
        } catch (error) {
            appendMessage(isRequestTimeout(error)
                ? 'This is taking longer than usual — your connection may be slow. Please try again in a moment.'
                : "Sorry, I couldn't answer that right now. Please try again, or use Explore to browse destinations.", 'bot');
        } finally {
            isWaiting = false;
        }

        return true;
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const text = input.value.trim();
        if (!text) return;

        input.value = '';
        sendMessage(text);
    });

    // Fixed FAQ topics and questions (resources/js/ori_faq.js).
    initOriFaq({ messages, appendMessage, sendFaq: sendMessage });

    function appendMessage(text, from, links = []) {
        const wrapper = document.createElement('div');
        const bubble = document.createElement('div');
        bubble.className = 'whitespace-pre-line';
        bubble.textContent = text;

        // Server-built links only (same-origin listing and page URLs).
        links.forEach((link) => {
            if (typeof link.url !== 'string' || !link.url.startsWith(window.location.origin)) return;

            const anchor = document.createElement('a');
            anchor.href = link.url;
            anchor.textContent = link.label;
            anchor.className = 'mt-2 block text-xs font-medium text-primary-700 underline';
            bubble.appendChild(anchor);
        });

        if (from === 'user') {
            wrapper.className = 'flex justify-end';
            bubble.className = 'max-w-[85%] rounded-md rounded-tr-none bg-primary-700 px-3 py-2 text-sm leading-relaxed text-sand-0';
            wrapper.appendChild(bubble);
        } else {
            wrapper.className = 'flex items-start gap-2';
            wrapper.innerHTML = '<span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-full border border-primary-100"><img src="/storage/itour-images/ori-chatbot-ai-128.webp" alt="Ori" class="h-full w-full object-cover"></span>';
            bubble.className = 'max-w-[85%] rounded-md rounded-tl-none bg-sand-100 px-3 py-2 text-sm leading-relaxed text-sand-800';
            wrapper.appendChild(bubble);
        }

        bubble.classList.add('whitespace-pre-line');
        messages.appendChild(wrapper);
        messages.scrollTop = messages.scrollHeight;
    }
}

/**
 * Landing page "View Details" modal (resources/views/components/
 * listing-details-modal.blade.php): any [data-listing-details="<id>"]
 * button opens one shared <dialog> filled from the embedded listings JSON.
 * Esc closes it natively; clicking the backdrop or a close button does too.
 */
function initListingDetailsModal() {
    const modal = document.getElementById('listing-details-modal');
    const dataEl = document.getElementById('listing-details-data');

    if (!modal || !dataEl) {
        return;
    }

    const listings = JSON.parse(dataEl.textContent);
    const field = (id) => document.getElementById(`listing-details-${id}`);

    // Shows the <img> when the listing has a cover photo, otherwise the
    // neutral category-icon placeholder — independent of showPhoto()/
    // showDirections() below, which toggle the whole photo-vs-map group.
    function applyPhotoVisibility(listing) {
        const hasPhoto = Boolean(listing?.displayImageUrl);
        field('image').hidden = !hasPhoto;
        field('placeholder').hidden = hasPhoto;
    }

    function open(listing) {
        if (listing.displayImageUrl) {
            field('image').src = listing.displayImageUrl;
            field('image').alt = `${listing.name}, ${listing.municipality}`;
        }
        field('placeholder-icon').className = `ti ${listing.categoryIcon} text-6xl text-sand-400`;
        applyPhotoVisibility(listing);
        field('full-page').href = listing.href;
        field('category').textContent = listing.categoryLabel;
        field('name').textContent = listing.name;
        field('rating').textContent = listing.rating !== null ? listing.rating.toFixed(1) : 'No ratings yet';
        field('location').textContent = `${listing.barangay}, ${listing.municipality}`;
        field('description').textContent = listing.description ?? '';

        field('tags').innerHTML = (listing.tags ?? []).map((tag) => `
            <span class="rounded-sm bg-sand-100 px-2 py-1 text-xs font-medium text-sand-700">${escapeHtml(tag)}</span>
        `).join('');

        modal.querySelectorAll('[data-listing-details-row]').forEach((row) => {
            const key = row.dataset.listingDetailsRow;
            const value = listing[key];
            const valueEl = row.querySelector('[data-listing-details-value]');

            row.hidden = !value;
            if (!value) return;

            if (key === 'contactPhone') {
                valueEl.innerHTML = `<a href="tel:${escapeHtml(value.replace(/[^\d+]/g, ''))}" class="hover:text-primary-700">${escapeHtml(value)}</a>`;
            } else if (key === 'email') {
                valueEl.innerHTML = `<a href="mailto:${escapeHtml(value)}" class="hover:text-primary-700">${escapeHtml(value)}</a>`;
            } else if (key === 'website') {
                const url = /^https?:\/\//i.test(value) ? value : `https://${value}`;
                valueEl.innerHTML = `<a href="${escapeHtml(url)}" target="_blank" rel="noopener" class="text-primary-700 hover:text-primary-900">${escapeHtml(value)}</a>`;
            } else {
                valueEl.textContent = value;
            }
        });

        currentListing = listing;
        mapToggle.hidden = listing.lat === null || listing.lng === null;
        directionsMapButton.hidden = mapToggle.hidden;
        routeButton.hidden = mapToggle.hidden;
        clearRoute();
        showPhoto();

        modal.showModal();
        document.body.classList.add('overflow-hidden');
    }

    // Location (Objective 3, Phase 6): "View on map" swaps the hero photo
    // for a Mapbox map of the destination. "Get directions" stays on that map;
    // the visitor's route is drawn only on request (see showRoute() below).
    const mapToggle = field('map-toggle');
    const mapToggleLabel = mapToggle.querySelector('[data-map-toggle-label]');
    const directionsMapButton = field('directions-map');
    const mapStatus = field('map-status');
    const mapWrapper = document.getElementById('listing-details-map-wrapper');
    const mapContainer = document.getElementById('listing-details-map');
    const mapboxToken = mapContainer?.dataset.mapboxToken;

    let currentListing = null;
    let locationMap = null;
    let locationMarker = null;
    // Raised whenever the map is no longer wanted, so a late Mapbox load is ignored.
    let mapRequestId = 0;

    function setMapStatus(message) {
        mapStatus.hidden = !message;
        mapStatus.textContent = message;
    }

    function showPhoto() {
        mapRequestId++;
        mapWrapper.hidden = true;
        modal.querySelectorAll('[data-listing-details-photo]').forEach((el) => { el.hidden = false; });
        // Re-applies which of image/placeholder belongs to this listing —
        // the blanket unhide above would otherwise show both.
        applyPhotoVisibility(currentListing);
        mapToggleLabel.textContent = 'View on map';
        setMapStatus('');
    }

    async function showLocation(listing) {
        const requestId = ++mapRequestId;
        const isFirstLoad = !window.mapboxgl;

        if (isFirstLoad) {
            setMapStatus('Loading map…');
        }

        const isReady = await ensureMapbox(mapboxToken);

        if (requestId !== mapRequestId) {
            return false;
        }

        if (!isReady) {
            setMapStatus("Map can't be displayed right now.");
            return false;
        }

        if (isFirstLoad) {
            setMapStatus('');
        }

        // Mapbox/GeoJSON order is [longitude, latitude].
        const destination = [listing.lng, listing.lat];

        modal.querySelectorAll('[data-listing-details-photo]').forEach((el) => { el.hidden = true; });
        mapWrapper.hidden = false;
        mapToggleLabel.textContent = 'Show photo';

        if (!locationMap) {
            try {
                mapboxgl.accessToken = mapboxToken;
                locationMap = new mapboxgl.Map({
                    container: mapContainer,
                    style: MAP_STYLES.satellite,
                    center: destination,
                    zoom: 15,
                });
            } catch (error) {
                console.error('[listing-details-map] mapboxgl.Map() threw:', error);
                locationMap = null;
                showPhoto();
                setMapStatus("Map can't be displayed right now.");
                return false;
            }

            locationMap.addControl(new MapStyleToggleControl(), 'top-left');
            locationMap.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'bottom-right');
            // A map-style switch wipes custom layers, so the route is redrawn after it.
            locationMap.on('style.load', drawRoute);
            locationMap.on('error', (event) => console.error('[listing-details-map] map error:', event?.error ?? event));
        } else {
            locationMap.resize();
            locationMap.jumpTo({ center: destination, zoom: 15 });
        }

        locationMarker?.remove();
        locationMarker = new mapboxgl.Marker({ color: MAP_MARKER_COLORS.destination })
            .setLngLat(destination)
            .setPopup(new mapboxgl.Popup({ offset: 24 }).setText(listing.name))
            .addTo(locationMap);
        locationMarker.togglePopup();

        return true;
    }

    // Optional route (approved exception to the "no visitor location" rule): only when the visitor
    // taps "Show route from my location" and allows geolocation, the position is sent straight from
    // the browser to the Mapbox Directions API for that one request. It is rounded to 4 decimals and
    // never sent to the iTOUR server, stored, cached, or logged. Mapbox/GeoJSON order is [lng, lat].
    const routeButton = field('route-button');
    let routeGeometry = null;
    let originMarker = null;

    function drawRoute() {
        if (!locationMap || !routeGeometry) return;
        const data = { type: 'Feature', properties: {}, geometry: routeGeometry };
        if (locationMap.getSource('visitor-route')) {
            locationMap.getSource('visitor-route').setData(data);
            return;
        }
        locationMap.addSource('visitor-route', { type: 'geojson', data });
        locationMap.addLayer({
            id: 'visitor-route-line',
            type: 'line',
            source: 'visitor-route',
            layout: { 'line-join': 'round', 'line-cap': 'round' },
            paint: { 'line-color': '#0f766e', 'line-width': 5, 'line-opacity': 0.9 },
        });
    }

    function clearRoute() {
        routeGeometry = null;
        originMarker?.remove();
        originMarker = null;
        if (locationMap?.getLayer('visitor-route-line')) locationMap.removeLayer('visitor-route-line');
        if (locationMap?.getSource('visitor-route')) locationMap.removeSource('visitor-route');
    }

    async function showRoute(listing) {
        if (!navigator.geolocation) {
            setMapStatus("Your browser can't share your location, so the route can't be shown. The destination is still on the map.");
            return;
        }

        if (!(await showLocation(listing))) return;
        setMapStatus('Finding your location…');

        navigator.geolocation.getCurrentPosition(async (position) => {
            const origin = [Number(position.coords.longitude.toFixed(4)), Number(position.coords.latitude.toFixed(4))];
            const destination = [listing.lng, listing.lat];

            try {
                const url = 'https://api.mapbox.com/directions/v5/mapbox/driving/'
                    + `${origin.join(',')};${destination.join(',')}`
                    + `?geometries=geojson&overview=full&access_token=${encodeURIComponent(mapboxToken)}`;
                const response = await fetchWithTimeout(url, { credentials: 'omit', cache: 'no-store' });
                const result = await response.json();
                const route = result?.routes?.[0];
                if (!response.ok || !route) throw new Error('no route');

                clearRoute();
                routeGeometry = route.geometry;
                originMarker = new mapboxgl.Marker({ color: '#2563eb' }).setLngLat(origin).setPopup(new mapboxgl.Popup({ offset: 24 }).setText('Your location')).addTo(locationMap);
                if (locationMap.isStyleLoaded()) drawRoute(); else locationMap.once('idle', drawRoute);

                const bounds = route.geometry.coordinates.reduce((box, point) => box.extend(point), new mapboxgl.LngLatBounds(origin, origin));
                locationMap.fitBounds(bounds, { padding: 60, duration: 600 });

                const km = (route.distance / 1000).toFixed(1);
                const minutes = Math.max(1, Math.round(route.duration / 60));
                setMapStatus(`By road: about ${km} km · ${minutes >= 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${minutes} min`} (estimate, usual driving conditions).`);
            } catch (error) {
                setMapStatus(isRequestTimeout(error)
                    ? 'Getting the route is taking too long — your connection may be slow. The destination is still on the map.'
                    : "Couldn't find a driving route from your location. The destination is still on the map.");
            }
        }, () => {
            setMapStatus('Location permission was not given, so no route is shown. The destination is still on the map.');
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 });
    }

    routeButton.addEventListener('click', () => {
        if (currentListing) showRoute(currentListing);
    });

    // "Get directions" stays inside iTOUR: the destination on the Mapbox map.
    directionsMapButton.addEventListener('click', () => {
        if (currentListing) showLocation(currentListing);
    });

    mapToggle.addEventListener('click', () => {
        if (!currentListing) return;

        if (mapWrapper.hidden) {
            showLocation(currentListing);
        } else {
            showPhoto();
        }
    });

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-listing-details]');
        if (!trigger) return;

        const listing = listings[trigger.dataset.listingDetails];
        if (listing) {
            open(listing);
            if (trigger.dataset.openMap !== undefined && listing.lat !== null && listing.lng !== null) showLocation(listing);
        }
    });

    modal.querySelectorAll('[data-listing-details-close]').forEach((button) => {
        button.addEventListener('click', () => modal.close());
    });

    // A click landing on the <dialog> element itself (not its content) is a
    // click on the backdrop.
    modal.addEventListener('click', (event) => {
        if (event.target === modal) modal.close();
    });

    modal.addEventListener('close', () => {
        mapRequestId++;
        document.body.classList.remove('overflow-hidden');
    });
}
