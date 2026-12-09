
/**
 * Shared frontend interactions for authenticated dashboards (PTO, LGU, and
 * later Establishment): sidebar submenus, filterable data tables, tabs,
 * modals, dropdowns, confirm dialogs, toasts, and a small SVG line chart
 * renderer. Everything here is generic and driven by data-* markers so
 * individual pages only need to add markup, not JS.
 */
import { initContactNumberInputs } from './contact_number';
import { initEstablishmentPhotoPreviews } from './establishment_form';
import { initEstablishmentTypeSelects, isTourGuideTypeSelected, syncEstablishmentTypeOptions } from './establishment_type_select';
import { initLocationPickers } from './location_picker';
import { buildToastElement } from './toast';
import { initManualEntryForms } from './manual_entry_form';
import { initAutoSubmitSelects } from './report_filters';
import { ensureMapbox } from './mapbox_loader';
import { fetchWithTimeout } from './fetch_timeout';
import { initEventFormPreview, initMapSectionToggles, initPreviewPanels, initTravelTipPreview } from './form_preview_panel';

document.addEventListener('DOMContentLoaded', () => {
    initSidebarSubmenus();
    initSidebarDrawer();
    initFilterableTables();
    initTabs();
    initModals();
    initEditTriggers();
    initDetailsTriggers();
    initDropdowns();
    initTrendCharts();
    initConfirmActions();
    initSubmitOnce();
    initToastTriggers();
    initReportGenerator();
    initFlashToast();
    initTourismMap();
    initEstablishmentTypeSelects();
    initDirectoryFormToggles();
    initEstablishmentPhotoPreviews();
    initPhotoReorder();
    initAutoSubmitSelects();
    initLocationPickers();
    initManualEntryForms();
    initContactNumberInputs();
    initWalkthrough();
    initPreviewPanels();
    initMapSectionToggles();
    initEventFormPreview();
    initTravelTipPreview();
});

/**
 * PTO Tourism Map (resources/views/pto/directory/map.blade.php): a Mapbox GL
 * map of every geocoded listing. Satellite (real aerial imagery) and Streets
 * base styles, an independent 3D terrain toggle, and legend checkboxes that
 * show/hide destinations vs establishments.
 */
function initTourismMap() {
    const container = document.getElementById('tourism-map');
    const dataEl = document.getElementById('tourism-map-data');
    const statusEl = document.getElementById('tourism-map-status');

    if (!container || !dataEl) {
        return;
    }

    const setStatus = (message) => {
        statusEl.hidden = !message;
        statusEl.textContent = message ?? '';
    };

    const token = container.dataset.mapboxToken;
    const unavailableMessage = 'The map is currently unavailable — Mapbox failed to load or no token is configured.';

    if (!token) {
        setStatus(unavailableMessage);
        return;
    }

    // Mapbox is loaded, and the map built, the first time the Map tab is
    // opened: the hidden container gets a size, even when it is still below
    // the fold on a small screen. After a failed load, reopening the tab
    // tries again.
    let isStarting = false;

    const visibility = new ResizeObserver(async () => {
        if (isStarting || container.offsetWidth === 0) {
            return;
        }

        isStarting = true;
        setStatus('Loading map…');

        if (!(await ensureMapbox(token))) {
            setStatus(window.mapboxgl ? "Your browser doesn't support this map (WebGL required)." : unavailableMessage);
            isStarting = false;
            return;
        }

        visibility.disconnect();
        setStatus('');

        try {
            buildTourismMap(container, dataEl, token, setStatus);
        } catch (error) {
            console.error('[tourism-map] the map could not be created:', error);
            setStatus(unavailableMessage);
        }
    });
    visibility.observe(container);
}

/**
 * Builds the PTO Tourism Map in its now-visible container.
 */
function buildTourismMap(container, dataEl, token, setStatus) {
    const styles = {
        satellite: 'mapbox://styles/mapbox/satellite-streets-v12',
        streets: 'mapbox://styles/mapbox/streets-v12',
    };
    const listings = JSON.parse(dataEl.textContent);
    const styleButtons = Array.from(document.querySelectorAll('[data-tourism-map-style]'));
    const terrainButton = document.getElementById('tourism-map-3d');
    const filters = Array.from(document.querySelectorAll('[data-tourism-map-filter]'));
    let terrainEnabled = false;

    mapboxgl.accessToken = token;

    const map = new mapboxgl.Map({
        container,
        style: styles.satellite,
        center: [Number(container.dataset.mapboxCenterLng), Number(container.dataset.mapboxCenterLat)],
        zoom: 8.3,
    });

    map.addControl(new mapboxgl.NavigationControl({ visualizePitch: true }), 'top-right');
    map.addControl(new mapboxgl.FullscreenControl(), 'top-right');
    map.addControl(new mapboxgl.ScaleControl(), 'bottom-right');
    map.on('error', (event) => console.error('[tourism-map] map error:', event?.error ?? event));

    // The tab can be hidden (0 x 0) and shown again, so the map is resized
    // whenever its container's size changes instead of keeping a stale size.
    new ResizeObserver(() => map.resize()).observe(container);

    // Custom sources/terrain are dropped whenever the style changes, so
    // re-apply 3D terrain after every style load.
    map.on('style.load', () => {
        if (!map.getSource('mapbox-dem')) {
            map.addSource('mapbox-dem', { type: 'raster-dem', url: 'mapbox://mapbox.mapbox-terrain-dem-v1', tileSize: 512, maxzoom: 14 });
        }
        map.setTerrain(terrainEnabled ? { source: 'mapbox-dem', exaggeration: 1.5 } : null);
    });

    const markers = listings.map((listing) => {
        const photo = listing.image
            ? `<img src="${escapeAttr(listing.image)}" alt="" class="mb-2 h-24 w-full rounded-sm object-cover">`
            : '';

        const marker = new mapboxgl.Marker({ color: listing.isDestination ? '#125d5a' : '#cb6e30' })
            .setLngLat([listing.lng, listing.lat])
            .setPopup(new mapboxgl.Popup({ offset: 24, maxWidth: '240px' }).setHTML(`
                ${photo}
                <p class="font-semibold text-sand-900">${escapeAttr(listing.name)}</p>
                <p class="text-xs text-sand-600">${escapeAttr(listing.categoryLabel)} · ${escapeAttr(listing.barangay)}, ${escapeAttr(listing.municipality)}</p>
                <p class="mt-1 text-xs text-sand-500">Status: ${escapeAttr(listing.status)}</p>
            `))
            .addTo(map);

        return { listing, marker };
    });

    if (markers.length) {
        const bounds = new mapboxgl.LngLatBounds();
        listings.forEach((listing) => bounds.extend([listing.lng, listing.lat]));
        map.fitBounds(bounds, { padding: 60, maxZoom: 12, duration: 0 });
    } else {
        setStatus('No listings with coordinates to plot yet.');
    }

    styleButtons.forEach((button) => {
        button.addEventListener('click', () => {
            if (button.getAttribute('aria-pressed') === 'true') return;

            styleButtons.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            map.setStyle(styles[button.dataset.tourismMapStyle]);
        });
    });

    terrainButton?.addEventListener('click', () => {
        terrainEnabled = !terrainEnabled;
        terrainButton.setAttribute('aria-pressed', String(terrainEnabled));
        map.setTerrain(terrainEnabled ? { source: 'mapbox-dem', exaggeration: 1.5 } : null);
        map.easeTo({ pitch: terrainEnabled ? 60 : 0, bearing: terrainEnabled ? -20 : 0, duration: 1000 });
    });

    filters.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            const visible = Object.fromEntries(filters.map((filter) => [filter.dataset.tourismMapFilter, filter.checked]));

            markers.forEach(({ listing, marker }) => {
                const show = listing.isDestination ? visible.destinations : visible.establishments;
                marker.getElement().hidden = !show;
                if (!show && marker.getPopup()?.isOpen()) marker.togglePopup();
            });
        });
    });
}

function escapeAttr(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';
    return div.innerHTML.replace(/"/g, '&quot;');
}

// Lets other, independently-bundled entry scripts (establishment.js, app.js)
// trigger the same toast used everywhere else, without importing across
// Vite entry points.
window.addEventListener('itour:toast', (e) => {
    showToast(e.detail?.message ?? 'Done.', e.detail?.tone ?? 'success');
});

/**
 * Shows a toast for a message flashed by the server on the previous
 * request — either `session('toast')` (a successful save/action) or the
 * first validation error — via `data-flash-toast`/`data-flash-tone` on
 * `<body>` (see resources/views/components/layouts/dashboard.blade.php).
 */
function initFlashToast() {
    const message = document.body.dataset.flashToast;
    if (message) {
        showToast(message, document.body.dataset.flashTone || 'success');
    }
}

/**
 * Sidebar accordion submenus animate via a CSS-grid `grid-template-rows`
 * transition (0fr <-> 1fr — see the `[data-nav-submenu]` markup in
 * dashboard.blade.php) instead of toggling `hidden`, so opening/closing one
 * eases the items below it up/down rather than snapping them instantly.
 * `inert` is kept in sync so a closed submenu's links drop out of tab order
 * and the accessibility tree even though they're still technically in the DOM.
 */
function initSidebarSubmenus() {
    document.querySelectorAll('[data-nav-toggle]').forEach((button) => {
        const submenu = button.nextElementSibling;
        const chevron = button.querySelector('[data-nav-chevron]');
        if (!submenu) return;

        button.addEventListener('click', () => {
            const isOpen = submenu.classList.contains('grid-rows-[1fr]');
            submenu.classList.toggle('grid-rows-[1fr]', !isOpen);
            submenu.classList.toggle('grid-rows-[0fr]', isOpen);
            submenu.toggleAttribute('inert', isOpen);
            button.setAttribute('aria-expanded', String(!isOpen));
            chevron?.classList.toggle('rotate-180', !isOpen);
        });
    });
}

/**
 * Off-canvas sidebar drawer, below the `standard` (1024px) breakpoint —
 * see the `standard:*` classes on `[data-sidebar]` in
 * resources/views/components/layouts/dashboard.blade.php. The header's
 * `[data-sidebar-toggle]` button (itself hidden at `standard` and up) opens
 * it; the backdrop, Escape, or navigating to a link closes it. At `standard`
 * and up the sidebar is always visible via CSS alone — this only matters
 * below that breakpoint.
 */
function initSidebarDrawer() {
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const sidebar = document.querySelector('[data-sidebar]');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');
    if (!toggle || !sidebar) return;

    function setOpen(open) {
        sidebar.classList.toggle('-translate-x-full', !open);
        sidebar.classList.toggle('translate-x-0', open);
        backdrop?.classList.toggle('hidden', !open);
        toggle.setAttribute('aria-expanded', String(open));
    }

    toggle.addEventListener('click', () => setOpen(sidebar.classList.contains('-translate-x-full')));
    backdrop?.addEventListener('click', () => setOpen(false));
    sidebar.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setOpen(false)));

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') setOpen(false);
    });
}

/**
 * Generic filterable, paginated table: wrap a table (or card list) in
 * `[data-filterable-table]`, mark each row `[data-row]` with
 * `data-field-<key>="value"` attributes, and wire up controls with
 * `[data-filter-input]` (free-text, checked against every data-field-*) or
 * `[data-filter-select]` (exact match against `data-filter-key`).
 *
 * Optionally include `[data-result-count]` (text updated with the visible
 * count), `[data-empty-state]` (shown when nothing matches), and
 * `[data-page-size="10"]` on the root plus a `[data-pagination]` element to
 * paginate the filtered results.
 */
function initFilterableTables() {
    document.querySelectorAll('[data-filterable-table]').forEach((root) => {
        const rows = Array.from(root.querySelectorAll('[data-row]'));
        const textInputs = Array.from(root.querySelectorAll('[data-filter-input]'));
        const selects = Array.from(root.querySelectorAll('[data-filter-select]'));
        const countEl = root.querySelector('[data-result-count]');
        const emptyEl = root.querySelector('[data-empty-state]');
        const resetButton = root.querySelector('[data-filter-reset]');
        const paginationEl = root.querySelector('[data-pagination]');
        const pageSize = parseInt(root.dataset.pageSize, 10) || 0;
        let page = 1;

        function matches(row) {
            const query = textInputs.map((i) => i.value.trim().toLowerCase()).filter(Boolean);
            const activeSelects = selects
                .map((select) => ({ key: select.dataset.filterKey, value: select.value }))
                .filter((f) => f.value);

            const haystack = row.dataset.searchText ?? Object.values(row.dataset).join(' ').toLowerCase();
            const matchesText = query.every((q) => haystack.includes(q));
            const matchesSelects = activeSelects.every((f) => row.dataset[toCamel(f.key)] === f.value);

            return matchesText && matchesSelects;
        }

        function apply() {
            const matched = rows.filter(matches);
            const totalPages = pageSize ? Math.max(1, Math.ceil(matched.length / pageSize)) : 1;
            page = Math.min(page, totalPages);

            rows.forEach((row) => row.classList.add('hidden'));

            const pageRows = pageSize ? matched.slice((page - 1) * pageSize, page * pageSize) : matched;
            pageRows.forEach((row) => row.classList.remove('hidden'));

            if (countEl) countEl.textContent = String(matched.length);
            if (emptyEl) emptyEl.classList.toggle('hidden', matched.length !== 0);

            if (paginationEl) renderPagination(paginationEl, page, totalPages, (p) => { page = p; apply(); });
        }

        textInputs.forEach((input) => input.addEventListener('input', () => { page = 1; apply(); }));
        selects.forEach((select) => select.addEventListener('change', () => { page = 1; apply(); }));
        resetButton?.addEventListener('click', () => {
            textInputs.forEach((input) => (input.value = ''));
            selects.forEach((select) => (select.value = ''));
            page = 1;
            apply();
        });

        apply();
    });
}

function renderPagination(el, page, totalPages, onChange) {
    if (totalPages <= 1) {
        el.innerHTML = '';
        return;
    }

    const button = (label, target, disabled, active) => `
        <button
            type="button"
            data-page="${target}"
            ${disabled ? 'disabled' : ''}
            class="rounded-sm px-3 py-1.5 text-xs font-semibold transition-colors ${
                active ? 'bg-primary-700 text-white' : disabled ? 'text-sand-300' : 'text-sand-700 hover:bg-sand-100'
            }"
        >${label}</button>
    `;

    el.innerHTML = [
        button('Previous', page - 1, page === 1, false),
        ...Array.from({ length: totalPages }, (_, i) => i + 1).map((p) => button(String(p), p, false, p === page)),
        button('Next', page + 1, page === totalPages, false),
    ].join('');

    el.querySelectorAll('[data-page]').forEach((btn) => {
        btn.addEventListener('click', () => onChange(parseInt(btn.dataset.page, 10)));
    });
}

function toCamel(key) {
    return key.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
}

/**
 * Tab group: `[data-tabs]` wraps `button[data-tab-target="panelId"]`
 * triggers and `[data-tab-panel="panelId"]` panels.
 */
function initTabs() {
    document.querySelectorAll('[data-tabs]').forEach((group) => {
        const buttons = Array.from(group.querySelectorAll('[data-tab-target]'));
        const panelHost = group.dataset.tabPanelHost
            ? document.querySelector(group.dataset.tabPanelHost)
            : document;

        function activate(target) {
            buttons.forEach((btn) => {
                const active = btn.dataset.tabTarget === target;
                btn.setAttribute('aria-selected', String(active));
                btn.classList.toggle('border-primary-700', active);
                btn.classList.toggle('text-primary-700', active);
                btn.classList.toggle('border-transparent', !active);
                btn.classList.toggle('text-sand-500', !active);
            });
            panelHost.querySelectorAll('[data-tab-panel]').forEach((panel) => {
                panel.classList.toggle('hidden', panel.dataset.tabPanel !== target);
            });

            // Opt-in (data-tab-sync="<query param>"): remember the open tab in
            // the URL so a refresh or the year filter keeps the user on the
            // same tab — without reloading the page when switching tabs.
            const syncParam = group.dataset.tabSync;
            if (syncParam) {
                const url = new URL(window.location.href);
                url.searchParams.set(syncParam, target);
                window.history.replaceState(null, '', url);
                document.querySelectorAll(`[data-active-tab-input="${syncParam}"]`).forEach((input) => {
                    input.value = target;
                });
                // Links back to this same page inside [data-tab-sync-scope]
                // (e.g. server-rendered filter and page links) keep the tab too.
                document.querySelectorAll(`[data-tab-sync-scope="${syncParam}"] a[href]`).forEach((link) => {
                    const linkUrl = new URL(link.getAttribute('href'), window.location.href);
                    if (linkUrl.pathname !== url.pathname) return;
                    linkUrl.searchParams.set(syncParam, target);
                    link.setAttribute('href', linkUrl.toString());
                });
            }
        }

        buttons.forEach((btn) => btn.addEventListener('click', () => activate(btn.dataset.tabTarget)));
    });
}

/**
 * Modal: `[data-modal-open="id"]` opens `#id`, `[data-modal-close]` inside
 * it (or the `[data-modal-backdrop]`) closes it, Escape closes the topmost
 * open modal.
 */
function initModals() {
    document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            document.getElementById(trigger.dataset.modalOpen)?.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach((closer) => {
        closer.addEventListener('click', () => {
            closeModal(closer.closest('[data-modal]'));
            if (closer.dataset.toastMessage) {
                showToast(closer.dataset.toastMessage, closer.dataset.toastTone ?? 'success');
            }
        });
    });

    document.querySelectorAll('[data-modal-backdrop]').forEach((backdrop) => {
        backdrop.addEventListener('click', (e) => {
            if (e.target !== backdrop) return;

            const modal = backdrop.closest('[data-modal]');
            // A form modal marked data-confirm-outside-close asks first, so a
            // stray click outside it doesn't throw away what was typed.
            if (modal?.hasAttribute('data-confirm-outside-close')) {
                askYesNo({
                    title: 'Are you sure?',
                    message: 'Do you want to close this form? Anything you have entered will be lost.',
                    yesLabel: 'Yes',
                    noLabel: 'No',
                    onYes: () => closeModal(modal),
                });

                return;
            }

            closeModal(modal);
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const open = Array.from(document.querySelectorAll('[data-modal]:not(.hidden)')).pop();
        if (open) closeModal(open);
    });
}

/**
 * User Guide spotlight tour and Help & Support dialog (resources/views/
 * components/walkthrough-modal.blade.php). The role's steps are rendered by
 * the server, each naming a `data-tour` target; this dims the page around the
 * target, places the guide card beside it (kept inside the viewport and
 * recalculated on resize and scroll), and opens the mobile sidebar drawer for
 * sidebar steps. A step whose target is not on this page centers the card.
 * Opens from the account menu (always at Step 1) and once automatically per
 * role per browser (localStorage) unless another dialog is already open.
 * Skip, Escape and Done mark the guide as seen.
 */
const TOUR_GAP = 12;
const TOUR_PADDING = 6;
const TOUR_DESKTOP_MIN_WIDTH = 1024;

function initWalkthrough() {
    const objGuide = document.querySelector('[data-walkthrough]');
    const objHelp = document.querySelector('[data-help-modal]');

    if (!objGuide || !objHelp) return;

    const arrSteps = Array.from(objGuide.querySelectorAll('[data-walkthrough-step]'));
    const arrDots = Array.from(objGuide.querySelectorAll('[data-walkthrough-dot]'));
    const objBadge = objGuide.querySelector('[data-walkthrough-badge]');
    const objBack = objGuide.querySelector('[data-walkthrough-back]');
    const objNext = objGuide.querySelector('[data-walkthrough-next]');
    const objCard = objGuide.querySelector('[data-walkthrough-card]');
    const objFrame = objGuide.querySelector('[data-walkthrough-frame]');
    const objDim = objGuide.querySelector('[data-walkthrough-dim]');
    const strStorageKey = objGuide.dataset.walkthroughKey;
    let intStep = 0;
    let objReturnFocus = null;
    let blnDrawerOpenedByTour = false;
    let intFrameRequest = 0;

    const isOpen = (objDialog) => !objDialog.classList.contains('hidden');

    const markSeen = () => {
        try {
            window.localStorage.setItem(strStorageKey, 'true');
        } catch (objError) {
            // Storage blocked: the guide simply opens again next visit.
        }
    };

    const hasSeen = () => {
        try {
            return window.localStorage.getItem(strStorageKey) === 'true';
        } catch (objError) {
            return false;
        }
    };

    // The step's highlighted element, or null when it is missing or not shown.
    const findTarget = () => {
        const objTarget = document.querySelector(`[data-tour="${arrSteps[intStep].dataset.target}"]`);

        if (!objTarget) return null;

        const objRect = objTarget.getBoundingClientRect();

        return objRect.width > 0 && objRect.height > 0 ? objTarget : null;
    };

    // Opens or closes the mobile/tablet sidebar drawer through its own toggle.
    const setDrawer = (blnOpen) => {
        const objToggle = document.querySelector('[data-sidebar-toggle]');
        const objSidebar = document.querySelector('[data-sidebar]');

        if (!objToggle || !objSidebar || objToggle.offsetParent === null) return;

        const blnIsOpen = !objSidebar.classList.contains('-translate-x-full');

        if (blnIsOpen !== blnOpen) objToggle.click();
    };

    // Puts the card centered in the viewport (no target on this page).
    const centerCard = () => {
        objFrame.classList.add('hidden');
        objDim.classList.remove('hidden');
        objCard.style.left = `${Math.max(TOUR_GAP, (window.innerWidth - objCard.offsetWidth) / 2)}px`;
        objCard.style.top = `${Math.max(TOUR_GAP, (window.innerHeight - objCard.offsetHeight) / 2)}px`;
    };

    // Frames the target and places the card to its right, below, above or left,
    // whichever fits first, always clamped inside the viewport.
    const positionTour = () => {
        const objTarget = findTarget();

        if (!objTarget) {
            centerCard();
            return;
        }

        const objRect = objTarget.getBoundingClientRect();
        const intTop = objRect.top - TOUR_PADDING;
        const intLeft = objRect.left - TOUR_PADDING;
        const intWidth = objRect.width + TOUR_PADDING * 2;
        const intHeight = objRect.height + TOUR_PADDING * 2;
        const intCardWidth = objCard.offsetWidth;
        const intCardHeight = objCard.offsetHeight;
        const intMaxLeft = window.innerWidth - intCardWidth - TOUR_GAP;
        const intMaxTop = window.innerHeight - intCardHeight - TOUR_GAP;
        const clamp = (intValue, intMax) => Math.min(Math.max(TOUR_GAP, intValue), Math.max(TOUR_GAP, intMax));

        objDim.classList.add('hidden');
        objFrame.classList.remove('hidden');
        Object.assign(objFrame.style, { top: `${intTop}px`, left: `${intLeft}px`, width: `${intWidth}px`, height: `${intHeight}px` });

        const blnFitsRight = intLeft + intWidth + TOUR_GAP + intCardWidth <= window.innerWidth - TOUR_GAP;
        const blnFitsBelow = intTop + intHeight + TOUR_GAP + intCardHeight <= window.innerHeight - TOUR_GAP;
        const blnFitsAbove = intTop - TOUR_GAP - intCardHeight >= TOUR_GAP;
        const blnFitsLeft = intLeft - TOUR_GAP - intCardWidth >= TOUR_GAP;
        let intCardLeft = clamp(intLeft, intMaxLeft);
        let intCardTop = clamp(intTop + (intHeight - intCardHeight) / 2, intMaxTop);

        if (blnFitsRight) {
            intCardLeft = intLeft + intWidth + TOUR_GAP;
            intCardTop = clamp(intTop, intMaxTop);
        } else if (blnFitsBelow) {
            intCardTop = intTop + intHeight + TOUR_GAP;
        } else if (blnFitsAbove) {
            intCardTop = intTop - TOUR_GAP - intCardHeight;
        } else if (blnFitsLeft) {
            intCardLeft = intLeft - TOUR_GAP - intCardWidth;
            intCardTop = clamp(intTop, intMaxTop);
        }

        objCard.style.left = `${intCardLeft}px`;
        objCard.style.top = `${intCardTop}px`;
    };

    // Coalesces scroll/resize bursts into one reposition per frame.
    const schedulePosition = () => {
        if (!isOpen(objGuide) || intFrameRequest) return;

        intFrameRequest = window.requestAnimationFrame(() => {
            intFrameRequest = 0;
            positionTour();
        });
    };

    // Shows one step: text, badge, dots, buttons, drawer, scroll and spotlight.
    const showStep = (intIndex) => {
        intStep = Math.min(Math.max(intIndex, 0), arrSteps.length - 1);

        arrSteps.forEach((objPanel, intPosition) => objPanel.classList.toggle('hidden', intPosition !== intStep));
        arrDots.forEach((objDot, intPosition) => {
            objDot.classList.toggle('w-5', intPosition === intStep);
            objDot.classList.toggle('bg-primary-700', intPosition === intStep);
            objDot.classList.toggle('w-2', intPosition !== intStep);
            objDot.classList.toggle('bg-sand-300', intPosition !== intStep);
        });
        objBadge.textContent = `Step ${intStep + 1} of ${arrSteps.length}`;
        objBack.classList.toggle('invisible', intStep === 0);
        objNext.textContent = intStep === arrSteps.length - 1 ? 'Done' : 'Next';

        // Sidebar steps need the drawer open below the desktop breakpoint.
        const blnSidebarStep = arrSteps[intStep].dataset.target.startsWith('nav-');
        const blnCollapsed = window.innerWidth < TOUR_DESKTOP_MIN_WIDTH;

        if (blnCollapsed && blnSidebarStep) {
            setDrawer(true);
            blnDrawerOpenedByTour = true;
        } else if (blnDrawerOpenedByTour) {
            setDrawer(false);
            blnDrawerOpenedByTour = false;
        }

        // Wait a frame so the drawer's slide-in / text change has been laid out.
        window.requestAnimationFrame(() => {
            findTarget()?.scrollIntoView({ block: 'center', behavior: 'smooth' });
            positionTour();
        });
        window.setTimeout(positionTour, 260);
    };

    const openDialog = (objDialog, objFocus) => {
        objReturnFocus = document.activeElement;
        objDialog.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        objFocus?.focus();
    };

    const closeDialog = (objDialog) => {
        objDialog.classList.add('hidden');

        if (!document.querySelector('[data-modal]:not(.hidden), [data-walkthrough]:not(.hidden), [data-help-modal]:not(.hidden)')) {
            document.body.classList.remove('overflow-hidden');
        }

        if (objReturnFocus instanceof HTMLElement) objReturnFocus.focus();
    };

    // Starts the tour at Step 1.
    const openGuide = () => {
        closeDropdowns();
        openDialog(objGuide, objNext);
        showStep(0);
    };

    const closeGuide = () => {
        markSeen();

        if (blnDrawerOpenedByTour) {
            setDrawer(false);
            blnDrawerOpenedByTour = false;
        }

        closeDialog(objGuide);
    };

    objNext.addEventListener('click', () => {
        if (intStep === arrSteps.length - 1) {
            closeGuide();
        } else {
            showStep(intStep + 1);
        }
    });
    objBack.addEventListener('click', () => showStep(intStep - 1));
    objGuide.querySelector('[data-walkthrough-skip]').addEventListener('click', closeGuide);

    window.addEventListener('resize', schedulePosition);
    // Capture phase: also catches scrolling inside the sidebar and the main column.
    window.addEventListener('scroll', schedulePosition, true);

    document.querySelectorAll('[data-walkthrough-open]').forEach((objTrigger) => objTrigger.addEventListener('click', openGuide));
    document.querySelectorAll('[data-help-open]').forEach((objTrigger) => {
        objTrigger.addEventListener('click', () => {
            closeDropdowns();
            openDialog(objHelp, objHelp.querySelector('[data-help-open-guide]'));
        });
    });

    objHelp.querySelector('[data-help-close]').addEventListener('click', () => closeDialog(objHelp));
    objHelp.querySelector('[data-help-open-guide]').addEventListener('click', () => {
        closeDialog(objHelp);
        openGuide();
    });
    objHelp.querySelector('[data-help-backdrop]').addEventListener('click', (objEvent) => {
        if (objEvent.target === objEvent.currentTarget) closeDialog(objHelp);
    });

    document.addEventListener('keydown', (objEvent) => {
        if (objEvent.key !== 'Escape') return;

        if (isOpen(objGuide)) {
            objEvent.stopImmediatePropagation();
            closeGuide();
        } else if (isOpen(objHelp)) {
            closeDialog(objHelp);
        }
    }, true);

    // First visit for this role: open once, unless another dialog is already showing.
    if (!hasSeen() && !document.querySelector('[data-modal]:not(.hidden)')) {
        openGuide();
    }
}

/**
 * Opens the shared `#confirm-modal` as a plain Yes / No question and runs
 * `onYes` if the user picks Yes. Picking No (or the X / outside click) just
 * closes the question.
 */
function askYesNo({ title, message, yesLabel = 'Yes', noLabel = 'No', onYes }) {
    const modal = document.getElementById('confirm-modal');
    if (!modal) return;

    modal.querySelector('[data-confirm-title]').textContent = title;
    modal.querySelector('[data-confirm-message]').textContent = message;

    const noButton = modal.querySelector('[data-modal-close]');
    if (noButton) noButton.textContent = noLabel;

    const yesButton = modal.querySelector('[data-confirm-button]');
    yesButton.textContent = yesLabel;
    yesButton.classList.add('bg-danger');
    yesButton.classList.remove('bg-primary-700');
    yesButton.onclick = () => {
        closeModal(modal);
        onYes();
    };

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}

function closeModal(modal) {
    if (!modal) return;
    modal.classList.add('hidden');
    if (!document.querySelector('[data-modal]:not(.hidden)')) {
        document.body.classList.remove('overflow-hidden');
    }
}

/**
 * Edit trigger: `[data-edit-trigger="modalId"]` with a `data-edit-values`
 * JSON blob copies those values into the named form fields inside that
 * modal, so one shared "Add/Edit" modal can be reused for every row.
 *
 * `data-edit-action` (the row's own update URL) repoints the shared form's
 * `action` at that row for the duration of the edit, via a real PUT
 * (method-spoofed with a hidden `_method` field the form doesn't otherwise
 * have). Not clicking any edit trigger leaves the form on its blade-authored
 * default `action`/method — the "Add" case.
 */
function initEditTriggers() {
    document.querySelectorAll('[data-edit-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const modal = document.getElementById(trigger.dataset.editTrigger);
            const form = modal?.querySelector('form');
            if (!form) return;

            const values = JSON.parse(trigger.dataset.editValues || '{}');
            Object.entries(values).forEach(([key, value]) => {
                const field = form.elements.namedItem(key);
                if (field && field.type === 'checkbox') {
                    field.checked = Boolean(value);
                } else if (field) {
                    field.value = value ?? '';
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            if (trigger.dataset.editAction) {
                form.action = trigger.dataset.editAction;
                form.method = 'POST';

                let methodField = form.querySelector('input[name="_method"]');
                if (!methodField) {
                    methodField = document.createElement('input');
                    methodField.type = 'hidden';
                    methodField.name = '_method';
                    form.prepend(methodField);
                }
                methodField.value = 'PUT';
            }
        });
    });

    // Opening the modal fresh via its own "Add" trigger (not an edit
    // trigger) resets the form back to its original create action/method —
    // otherwise a previous Edit click would leave it pointed at that row's
    // update URL.
    document.querySelectorAll('[data-modal-open]:not([data-edit-trigger])').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const modal = document.getElementById(trigger.dataset.modalOpen);
            const form = modal?.querySelector('form[data-default-action]');
            if (!form) return;

            form.reset();
            form.action = form.dataset.defaultAction;
            form.method = form.dataset.defaultMethod || 'POST';
            form.querySelector('input[name="_method"]')?.remove();
        });
    });
}

/**
 * Read-only counterpart to initEditTriggers() above, for the Audit Logs
 * details modal: `[data-details-trigger="modalId"]` with a `data-details`
 * JSON blob fills `[data-field="key"]` text content inside that modal (its
 * row is hidden via `[data-field-row]` when the key is absent/empty), plus
 * a `[data-diff-container]` "Before/After" list built from `old_values`/
 * `new_values` (operation logs only). All dynamic text goes through
 * escapeHtml() before any innerHTML use — log content can contain anything
 * a user typed, including HTML/script, and must render as inert text.
 */
function initDetailsTriggers() {
    document.querySelectorAll('[data-details-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const modal = document.getElementById(trigger.dataset.detailsTrigger);
            if (!modal) return;

            const values = JSON.parse(trigger.dataset.details || '{}');

            modal.querySelectorAll('[data-field]').forEach((el) => {
                const key = el.dataset.field;
                const value = values[key];
                el.textContent = value === undefined || value === null || value === '' ? '—' : value;
                const row = el.closest('[data-field-row]');
                if (row) row.classList.toggle('hidden', value === undefined || value === null || value === '');
            });

            const diffSection = modal.querySelector('[data-diff-section]');
            const diffContainer = modal.querySelector('[data-diff-container]');
            const isOperationLog = 'old_values' in values || 'new_values' in values;
            if (diffSection) diffSection.classList.toggle('hidden', ! isOperationLog);

            if (diffContainer && isOperationLog) {
                const oldValues = values.old_values || {};
                const newValues = values.new_values || {};
                const keys = Array.from(new Set([...Object.keys(oldValues), ...Object.keys(newValues)]));

                diffContainer.innerHTML = keys.length
                    ? keys.map((key) => `
                        <div class="grid grid-cols-2 gap-3 border-b border-sand-100 py-2 text-sm last:border-0">
                            <div>
                                <span class="block text-[10px] font-semibold tracking-wide text-sand-500 uppercase">${escapeHtml(key)} (before)</span>
                                <span class="text-sand-700">${escapeHtml(oldValues[key])}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-semibold tracking-wide text-sand-500 uppercase">${escapeHtml(key)} (after)</span>
                                <span class="font-semibold text-primary-700">${escapeHtml(newValues[key])}</span>
                            </div>
                        </div>
                    `).join('')
                    : '<p class="text-sm text-sand-500">No field changes recorded.</p>';
            }
        });
    });
}

function escapeHtml(value) {
    return String(value === undefined || value === null || value === '' ? '—' : value).replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

/**
 * Confirmation dialog for destructive/state-changing actions (archive,
 * enable/disable, verify, remove): `[data-confirm-trigger]` with
 * `data-confirm-title`, `data-confirm-message`, `data-confirm-label`, and
 * `data-confirm-tone` ("danger" | "success") opens `#confirm-modal`.
 * The confirm button uses the primary colour unless the trigger sets
 * `data-confirm-tone="danger"`: red is reserved for destructive actions
 * (disable, turn off, deactivate), never for ordinary submit or verify.
 * Confirming submits the trigger's own wrapping `<form>` (a real POST to
 * the backend — the page reloads and the new state, plus a flashed toast,
 * comes back from the server) when there is one. Otherwise it falls back
 * to the original client-only behavior: show a toast and, if the trigger
 * carries `data-confirm-remove-target="<selector>"`, remove the trigger's
 * closest matching ancestor from the DOM.
 *
 * Delegated on `document` (rather than bound per-trigger) so it also works
 * for triggers added dynamically after page load, e.g. a newly uploaded
 * image card's Remove button.
 */
function initConfirmActions() {
    const modal = document.getElementById('confirm-modal');
    if (!modal) return;

    const titleEl = modal.querySelector('[data-confirm-title]');
    const messageEl = modal.querySelector('[data-confirm-message]');
    const confirmButton = modal.querySelector('[data-confirm-button]');

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-confirm-trigger]');
        if (!trigger) return;

        const cancelButton = modal.querySelector('[data-modal-close]');
        if (cancelButton) cancelButton.textContent = 'Cancel';

        titleEl.textContent = trigger.dataset.confirmTitle ?? 'Are you sure?';
        messageEl.textContent = trigger.dataset.confirmMessage ?? 'This action cannot be undone.';
        confirmButton.textContent = trigger.dataset.confirmLabel ?? 'Confirm';
        confirmButton.dataset.confirmTone = trigger.dataset.confirmTone ?? 'primary';
        const isDanger = confirmButton.dataset.confirmTone === 'danger';
        confirmButton.classList.toggle('bg-danger', isDanger);
        confirmButton.classList.toggle('hover:opacity-90', isDanger);
        confirmButton.classList.toggle('bg-primary-700', !isDanger);
        confirmButton.classList.toggle('hover:bg-primary-900', !isDanger);

        confirmButton.onclick = () => {
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');

            // closest('form') finds a trigger nested inside its form;
            // trigger.form resolves one associated via a form="" attribute
            // instead, for a trigger placed elsewhere in the page (e.g.
            // action buttons after a separate section, same pattern as any
            // <button form="other-form-id">).
            const ownForm = trigger.closest('form') || trigger.form;
            if (ownForm) {
                // A trigger can point the shared form at a different
                // endpoint/verb (e.g. one form, two actions — "Save draft"
                // vs "Save and submit to LGU" on the establishment profile
                // page) via real formaction/formmethod attributes. A plain
                // form.submit() ignores those, so apply them to the form
                // itself first — a no-op for every trigger that doesn't set
                // them.
                if (trigger.hasAttribute('formaction')) {
                    ownForm.action = trigger.getAttribute('formaction');
                }
                if (trigger.hasAttribute('formmethod')) {
                    const verb = trigger.getAttribute('formmethod').toUpperCase();
                    if (verb === 'GET' || verb === 'POST') {
                        ownForm.method = verb;
                    } else {
                        ownForm.method = 'POST';
                        let spoof = ownForm.querySelector('input[name="_method"]');
                        if (!spoof) {
                            spoof = document.createElement('input');
                            spoof.type = 'hidden';
                            spoof.name = '_method';
                            ownForm.appendChild(spoof);
                        }
                        spoof.value = verb;
                    }
                }

                // form.submit() fires no submit event, so a one-time form
                // is marked here too.
                if (ownForm.hasAttribute('data-submit-once')) {
                    if (ownForm.dataset.submitted) return;
                    markSubmitted(ownForm);
                }

                ownForm.submit();

                return;
            }

            showToast(trigger.dataset.confirmSuccess ?? 'Done.', 'success');

            const removeTarget = trigger.dataset.confirmRemoveTarget;
            if (removeTarget) {
                trigger.closest(removeTarget)?.remove();
            }
        };

        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    });
}

/** Marks a [data-submit-once] form as sent and disables its buttons. */
function markSubmitted(form) {
    form.dataset.submitted = 'true';
    // After the current event, so the clicked button still submits.
    window.setTimeout(() => {
        form.querySelectorAll('button').forEach((button) => {
            button.disabled = true;
            button.classList.add('cursor-wait', 'opacity-60');
        });
    }, 0);
}

/** [data-submit-once]: a second click or Enter never sends the form twice. */
function initSubmitOnce() {
    const forms = document.querySelectorAll('form[data-submit-once]');

    forms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitted) {
                event.preventDefault();
                return;
            }
            markSubmitted(form);
        });
    });
    // Returning with the browser's Back button must not leave them disabled.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        forms.forEach((form) => {
            if (!form.dataset.submitted) return;
            delete form.dataset.submitted;
            form.querySelectorAll('button').forEach((button) => {
                button.disabled = false;
                button.classList.remove('cursor-wait', 'opacity-60');
            });
        });
    });
}

/**
 * Standalone toast trigger, for actions that aren't inside a modal:
 * `[data-toast-trigger]` with `data-toast-message` / `data-toast-tone`.
 */
function initToastTriggers() {
    document.querySelectorAll('[data-toast-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            showToast(trigger.dataset.toastMessage ?? 'Done.', trigger.dataset.toastTone ?? 'success');
        });
    });
}

/**
 * Success/error toast, auto-dismissed after a few seconds. The message is
 * always shown as plain text.
 */
function showToast(message, tone = 'success') {
    let root = document.getElementById('toast-root');
    if (!root) {
        root = document.createElement('div');
        root.id = 'toast-root';
        root.className = 'fixed bottom-5 right-5 z-[60] flex flex-col gap-2';
        document.body.appendChild(root);
    }

    // The message is set as text, never HTML (resources/js/toast.js).
    const toast = buildToastElement(document, message, tone);
    root.appendChild(toast);

    setTimeout(() => {
        toast.style.transition = 'opacity 0.3s';
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

/**
 * Dropdown: `[data-dropdown-toggle]` toggles the nearest following
 * `[data-dropdown-menu]` (row action menus, the Add menu, the account menu,
 * the notification bell). The open menu is placed with `position: fixed`
 * next to its button, so a table's scroll container can never clip it: it
 * opens below the button, or above when there is not enough room below,
 * and is kept inside the viewport (scrolling inside itself if it is taller
 * than the room available).
 *
 * Accessible disclosure pattern: the button carries aria-expanded and
 * aria-controls; opening it from the keyboard (Enter, Space, or Arrow Down)
 * moves focus to the first item; Arrow Up/Down, Home, and End move between
 * items; Escape closes and returns focus to the button; tabbing out, an
 * outside click, scrolling the page, or resizing closes it. The menu's
 * items (and their permission checks) are rendered by the server and are
 * never changed here.
 */
const DROPDOWN_GAP = 4;
const DROPDOWN_EDGE = 8;
const DROPDOWN_ITEM_SELECTOR = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])';
let intDropdownCount = 0;

function initDropdowns() {
    document.querySelectorAll('[data-dropdown-toggle]').forEach((toggle) => {
        const menu = toggle.parentElement?.querySelector('[data-dropdown-menu]');
        if (!menu) return;

        intDropdownCount += 1;
        menu.id ||= `dropdown-menu-${intDropdownCount}`;
        toggle.setAttribute('aria-haspopup', 'true');
        toggle.setAttribute('aria-controls', menu.id);
        toggle.setAttribute('aria-expanded', 'false');

        toggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = menu.classList.contains('hidden');
            closeDropdowns();

            if (willOpen) {
                // detail 0 = activated from the keyboard, not a pointer.
                openDropdown(toggle, menu, e.detail === 0);
            }
        });

        toggle.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' && menu.classList.contains('hidden')) {
                e.preventDefault();
                closeDropdowns();
                openDropdown(toggle, menu, true);
            }
        });

        menu.addEventListener('keydown', (e) => handleDropdownKeys(e, toggle, menu));
        menu.addEventListener('focusout', (e) => {
            const leftBoth = !menu.contains(e.relatedTarget) && e.relatedTarget !== toggle;
            if (e.relatedTarget && leftBoth) closeDropdown(toggle, menu);
        });
    });

    document.addEventListener('click', () => closeDropdowns());
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeDropdowns();
    });
    // Capture phase, so scrolling any container (a table, the main pane)
    // closes the menu; scrolling inside the open menu itself does not.
    document.addEventListener('scroll', (e) => {
        if (!(e.target instanceof Element) || !e.target.closest('[data-dropdown-menu]')) closeDropdowns();
    }, true);
    window.addEventListener('resize', () => closeDropdowns());
}

function dropdownItems(menu) {
    return Array.from(menu.querySelectorAll(DROPDOWN_ITEM_SELECTOR)).filter((item) => item.getClientRects().length > 0);
}

function openDropdown(toggle, menu, focusFirstItem) {
    menu.classList.remove('hidden');
    toggle.setAttribute('aria-expanded', 'true');
    positionDropdown(toggle, menu);

    if (focusFirstItem) dropdownItems(menu)[0]?.focus();
}

/**
 * Fixed position beside the toggle: right edges aligned (as the menus'
 * `right-0` intends), below the button unless only the space above fits,
 * then clamped to the viewport.
 */
function positionDropdown(toggle, menu) {
    // z-index 40: above sticky headers and table content, below modals (z-50).
    Object.assign(menu.style, { position: 'fixed', zIndex: '40', top: '0px', left: '0px', right: 'auto', margin: '0', maxHeight: '', overflowY: '' });

    const anchor = toggle.getBoundingClientRect();
    const intViewportWidth = document.documentElement.clientWidth;
    const intViewportHeight = window.innerHeight;
    const intWidth = menu.offsetWidth;
    const intHeight = menu.offsetHeight;
    const intRoomBelow = intViewportHeight - anchor.bottom - DROPDOWN_GAP - DROPDOWN_EDGE;
    const intRoomAbove = anchor.top - DROPDOWN_GAP - DROPDOWN_EDGE;
    const blnOpensUp = intHeight > intRoomBelow && intRoomAbove > intRoomBelow;
    const intRoom = blnOpensUp ? intRoomAbove : intRoomBelow;
    const intShownHeight = Math.min(intHeight, intRoom);

    if (intHeight > intRoom) {
        menu.style.maxHeight = `${Math.max(intRoom, 120)}px`;
        menu.style.overflowY = 'auto';
    }

    const intTop = blnOpensUp ? anchor.top - DROPDOWN_GAP - intShownHeight : anchor.bottom + DROPDOWN_GAP;
    const intLeft = Math.min(Math.max(anchor.right - intWidth, DROPDOWN_EDGE), intViewportWidth - intWidth - DROPDOWN_EDGE);

    menu.style.top = `${Math.max(intTop, DROPDOWN_EDGE)}px`;
    menu.style.left = `${Math.max(intLeft, DROPDOWN_EDGE)}px`;
    menu.dataset.placement = blnOpensUp ? 'top' : 'bottom';
}

function closeDropdown(toggle, menu) {
    menu.classList.add('hidden');
    toggle.setAttribute('aria-expanded', 'false');
}

function closeDropdowns() {
    document.querySelectorAll('[data-dropdown-toggle][aria-expanded="true"]').forEach((toggle) => {
        const menu = document.getElementById(toggle.getAttribute('aria-controls'));
        if (menu) closeDropdown(toggle, menu);
    });
}

function handleDropdownKeys(e, toggle, menu) {
    const items = dropdownItems(menu);
    const intIndex = items.indexOf(document.activeElement);

    switch (e.key) {
        case 'ArrowDown':
            e.preventDefault();
            items[(intIndex + 1) % items.length]?.focus();
            break;
        case 'ArrowUp':
            e.preventDefault();
            items[(intIndex - 1 + items.length) % items.length]?.focus();
            break;
        case 'Home':
            e.preventDefault();
            items[0]?.focus();
            break;
        case 'End':
            e.preventDefault();
            items[items.length - 1]?.focus();
            break;
        case 'Escape':
            e.preventDefault();
            e.stopPropagation();
            closeDropdown(toggle, menu);
            toggle.focus();
            break;
        default:
            break;
    }
}

/**
 * Renders a lightweight SVG line chart into `[data-trend-chart]` elements
 * from an embedded JSON payload, with optional period-filter buttons
 * (`[data-trend-period]`) that swap the active series.
 */
function initTrendCharts() {
    document.querySelectorAll('[data-trend-chart]').forEach((container) => {
        const dataEl = document.getElementById(container.dataset.trendChart);
        if (!dataEl) return;

        const series = JSON.parse(dataEl.textContent);
        const svg = container.querySelector('svg');
        const labelsEl = container.querySelector('[data-trend-labels]');
        const periodButtons = document.querySelectorAll(`[data-trend-period][data-trend-target="${container.id}"]`);

        function render(period) {
            const points = series[period] ?? Object.values(series)[0];
            drawLineChart(svg, points.map((p) => p.value));
            if (labelsEl) {
                labelsEl.innerHTML = points.map((p) => `<span>${p.label}</span>`).join('');
            }
        }

        periodButtons.forEach((button) => {
            button.addEventListener('click', () => {
                periodButtons.forEach((b) => {
                    b.classList.remove('bg-sand-0', 'shadow-sm', 'text-primary-700');
                    b.classList.add('text-sand-600');
                });
                button.classList.add('bg-sand-0', 'shadow-sm', 'text-primary-700');
                button.classList.remove('text-sand-600');
                render(button.dataset.trendPeriod);
            });
        });

        const defaultButton = container.id
            ? document.querySelector(`[data-trend-period][data-trend-target="${container.id}"].bg-sand-0`)
            : null;
        render(defaultButton?.dataset.trendPeriod ?? Object.keys(series)[0]);
    });
}

function drawLineChart(svg, values, padding = 8) {
    if (!svg || !values.length) return;

    const width = 460;
    const height = 140;
    const max = Math.max(...values);
    const min = Math.min(...values, 0);
    const range = max - min || 1;

    const points = values.map((value, i) => {
        const x = padding + (i / (values.length - 1 || 1)) * (width - padding * 2);
        const y = height - padding - ((value - min) / range) * (height - padding * 2);
        return [x, y];
    });

    const linePath = points.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x.toFixed(1)},${y.toFixed(1)}`).join(' ');
    const areaPath = `${linePath} L${points[points.length - 1][0].toFixed(1)},${height} L${points[0][0].toFixed(1)},${height} Z`;

    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.innerHTML = `
        <path d="${areaPath}" fill="var(--color-primary-100)" stroke="none"></path>
        <path d="${linePath}" fill="none" stroke="var(--color-primary-700)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"></path>
        ${points.map(([x, y]) => `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="2.5" fill="var(--color-primary-700)"></circle>`).join('')}
    `;
}

/**
 * Reports page: Report Generator → Preview → Recent Reports, shared by all
 * three roles via <x-dashboard.report-workspace> + <x-dashboard.report-history-table>.
 * There is no report-generation backend yet, so "generating" a report just
 * reveals the matching pre-rendered preview panel (built server-side from
 * real mock data — see each role's MockData::reportPreviewData()) after a
 * short simulated delay. Every preview panel already exists in the DOM;
 * this function only ever toggles visibility and fills in a few header
 * fields, it never builds report content from raw strings.
 */
function initReportGenerator() {
    const typeSelect = document.getElementById('report-type-select');
    const form = document.getElementById('report-generator-form');
    if (!typeSelect || !form) return;

    const fromInput = document.getElementById('report-from');
    const toInput = document.getElementById('report-to');
    const descriptionEl = document.getElementById('report-type-description');
    const filtersSection = document.getElementById('report-filters-section');
    const errorEl = document.getElementById('report-generator-error');
    const generateButton = document.getElementById('report-generate-button');
    const generateIcon = generateButton?.querySelector('[data-generate-icon]');
    const generateLabel = generateButton?.querySelector('[data-generate-label]');
    const successBanner = document.getElementById('report-success-banner');
    const previewSection = document.getElementById('report-preview');
    const historyBody = document.getElementById('report-history-body');
    const historyTable = document.querySelector('[data-report-history-table]');
    const historyEmpty = document.querySelector('[data-report-history-empty]');
    const currentUserName = document.querySelector('[data-preview-generated-by]')?.textContent ?? '';

    function updateFiltersForSelectedType() {
        const selected = typeSelect.selectedOptions[0];
        const activeFilters = (selected?.dataset.filters ?? '').split(',').filter(Boolean);

        document.querySelectorAll('[data-report-filter]').forEach((el) => {
            el.classList.toggle('hidden', !activeFilters.includes(el.dataset.reportFilter));
        });

        filtersSection?.classList.toggle('hidden', activeFilters.length === 0);

        if (descriptionEl) {
            descriptionEl.textContent = selected?.dataset.description ?? '';
        }
    }

    typeSelect.addEventListener('change', updateFiltersForSelectedType);
    updateFiltersForSelectedType();

    function showError(message) {
        if (!errorEl) return;
        errorEl.textContent = message;
        errorEl.classList.remove('hidden');
    }

    function clearError() {
        errorEl?.classList.add('hidden');
    }

    function formatInputDate(value) {
        if (!value) return '';
        const [y, m, d] = value.split('-').map(Number);

        return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function setLoading(isLoading) {
        if (!generateButton) return;
        generateButton.disabled = isLoading;
        generateIcon?.classList.toggle('ti-file-report', !isLoading);
        generateIcon?.classList.toggle('ti-loader-2', isLoading);
        generateIcon?.classList.toggle('animate-spin', isLoading);
        if (generateLabel) {
            generateLabel.textContent = isLoading ? 'Generating report…' : 'Generate Report';
        }
    }

    /**
     * Reveals the pre-rendered panel for `typeKey` and fills in the
     * letterhead fields. Returns false if that type has no panel (nothing
     * to show), so callers can bail out cleanly.
     */
    function renderPreview(typeKey, periodLabel, generatedAtLabel, generatedByLabel) {
        const panels = document.querySelectorAll('[data-preview-panel]');
        let matched = false;
        panels.forEach((panel) => {
            const isMatch = panel.dataset.previewPanel === typeKey;
            panel.classList.toggle('hidden', !isMatch);
            matched = matched || isMatch;
        });
        if (!matched || !previewSection) return false;

        const typeOption = typeSelect.querySelector(`option[value="${typeKey}"]`);
        const titleEl = document.querySelector('[data-preview-title]');
        const periodEl = document.querySelector('[data-preview-period]');
        const generatedDateEl = document.querySelector('[data-preview-generated-date]');
        const generatedByEl = document.querySelector('[data-preview-generated-by]');

        if (titleEl) titleEl.textContent = typeOption?.textContent ?? '';
        if (periodEl) periodEl.textContent = periodLabel;
        if (generatedDateEl) generatedDateEl.textContent = generatedAtLabel;
        if (generatedByEl) generatedByEl.textContent = generatedByLabel;

        // The trend chart's SVG path can't be pre-rendered server-side (it's
        // drawn, not looped), so the one visible panel's chart is drawn here
        // by reusing the existing drawLineChart() — same function the
        // dashboard's own trend charts already use, just called once instead
        // of wired to period-toggle buttons.
        const visiblePanel = document.querySelector('[data-preview-panel]:not(.hidden)');
        const trendSvg = visiblePanel?.querySelector('[data-trend-chart-static]');
        if (trendSvg) {
            const values = JSON.parse(trendSvg.dataset.values || '[]');
            drawLineChart(trendSvg, values);
        }

        previewSection.classList.remove('hidden');

        return true;
    }

    function addToRecentReports(typeLabel, typeKey, periodLabel) {
        if (!historyBody) return;

        historyTable?.classList.remove('hidden');
        historyEmpty?.classList.add('hidden');

        const row = document.createElement('tr');
        row.innerHTML = `
            <td class="py-2.5 pr-2 font-medium text-sand-900"></td>
            <td class="py-2.5 pr-2 text-sand-600"></td>
            <td class="py-2.5 pr-2 text-sand-600"></td>
            <td class="py-2.5 pr-2 text-sand-600"></td>
            <td class="py-2.5 pr-2 text-right">
                <div class="inline-flex items-center gap-1.5">
                    <button type="button" data-view-report class="rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">View</button>
                    <button type="button" data-toast-trigger data-toast-message="" class="rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300">Download</button>
                </div>
            </td>
        `;

        const reportName = `${typeLabel} — ${periodLabel}`;
        const today = new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

        row.children[0].textContent = reportName;
        row.children[1].textContent = periodLabel;
        row.children[2].textContent = today;
        row.children[3].textContent = currentUserName;

        const viewButton = row.querySelector('[data-view-report]');
        viewButton.dataset.typeKey = typeKey;
        viewButton.dataset.range = periodLabel;
        viewButton.dataset.generatedAt = today;
        viewButton.dataset.generatedBy = currentUserName;

        row.querySelector('[data-toast-trigger]').dataset.toastMessage = `Downloading ${reportName}...`;

        historyBody.prepend(row);
    }

    generateButton?.addEventListener('click', () => {
        clearError();

        if (!form.reportValidity()) {
            return;
        }

        if (fromInput.value && toInput.value && fromInput.value > toInput.value) {
            showError('Unable to generate the report. Please check the selected date range and try again.');

            return;
        }

        const typeKey = typeSelect.value;
        const typeLabel = typeSelect.selectedOptions[0]?.textContent ?? '';
        const periodLabel = `${formatInputDate(fromInput.value)} – ${formatInputDate(toInput.value)}`;
        const today = new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

        setLoading(true);
        successBanner?.classList.add('hidden');

        window.setTimeout(() => {
            setLoading(false);

            const rendered = renderPreview(typeKey, periodLabel, today, currentUserName);
            if (!rendered) {
                showError('Unable to generate the report. Please check the selected filters and reporting period.');

                return;
            }

            successBanner?.classList.remove('hidden');
            addToRecentReports(typeLabel, typeKey, periodLabel);
        }, 700);
    });

    document.addEventListener('click', (e) => {
        const viewTrigger = e.target.closest('[data-view-report]');
        if (viewTrigger) {
            renderPreview(
                viewTrigger.dataset.typeKey,
                viewTrigger.dataset.range,
                viewTrigger.dataset.generatedAt,
                viewTrigger.dataset.generatedBy
            );
            document.getElementById('report-preview')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

            return;
        }

        const scrollTrigger = e.target.closest('[data-preview-scroll]');
        if (scrollTrigger) {
            document.getElementById('report-preview')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

            return;
        }

        const downloadTrigger = e.target.closest('[data-report-download]');
        if (downloadTrigger) {
            const kind = downloadTrigger.dataset.reportDownload === 'pdf' ? 'PDF downloaded.' : 'Excel file exported.';
            showToast(kind, 'success');

            return;
        }

        if (e.target.closest('#report-print-button')) {
            window.print();
        }
    });
}

/**
 * Tourism Directory Add/Edit form: shows only the fields that apply to the
 * selected category/type. `[data-show-when="establishment"]` (the
 * dependent Type select) shows for every category except Tourist
 * Destinations, `[data-show-when="guide"]` only for the tour guide type,
 * `[data-show-when="guide-or-destination"]` (accreditation status) for a
 * tour guide or Tourist Destinations,
 * `[[data-hide-when="guide"]]` (coordinates, QR) hide for a guide,
 * `[data-show-when="others"]` (the category note) only shows for the
 * Others category, and `[data-show-when="destination"]` (destination type,
 * visitor information, entrance fee, managing level) only shows for
 * Tourist Destinations — the server ignores those fields for any other
 * category. Re-run after an edit trigger populates the form (see
 * initEditTriggers) since setting .value directly doesn't fire `change`.
 */
function initDirectoryFormToggles() {
    // The PTO directory modal form, plus any page form marked
    // `data-listing-form` (LGU Add/Edit Establishment).
    document.querySelectorAll('#listing-form, [data-listing-form]').forEach((form) => initListingFormToggles(form));
}

/**
 * Fills the Barangay select with the barangays of the chosen municipality.
 * A saved value not in the list (older free-text records) is kept as an option.
 */
function initBarangayDropdown(form) {
    const barangaySelect = form.elements.namedItem('barangay');
    const municipalitySelect = form.elements.namedItem('municipality');
    if (!barangaySelect || !municipalitySelect || !barangaySelect.dataset.barangayOptions) return;

    const optionsByMunicipality = JSON.parse(barangaySelect.dataset.barangayOptions);

    function fill() {
        const previous = barangaySelect.value;
        const names = optionsByMunicipality[municipalitySelect.value] || [];
        barangaySelect.replaceChildren(new Option('Select barangay', ''));
        names.forEach((name) => barangaySelect.add(new Option(name, name)));
        if (previous && names.includes(previous)) barangaySelect.value = previous;
    }

    // Edit triggers set `.value` directly, so a legacy value must be added as an option first.
    const nativeDescriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    Object.defineProperty(barangaySelect, 'value', {
        get() { return nativeDescriptor.get.call(this); },
        set(next) {
            if (next && ![...this.options].some((option) => option.value === next)) {
                this.add(new Option(next, next));
            }
            nativeDescriptor.set.call(this, next);
        },
    });

    municipalitySelect.addEventListener('change', fill);
    form.addEventListener('reset', () => window.setTimeout(fill, 0));
    fill();
}

function initListingFormToggles(form) {
    initBarangayDropdown(form);
    const categorySelect = form.elements.namedItem('cat_id');
    const typeSelect = form.elements.namedItem('type');

    function apply() {
        const categoryName = categorySelect?.selectedOptions?.[0]?.dataset.categoryName;
        const isEstablishment = categoryName !== undefined && categoryName !== 'Tourist Destinations';
        const isDestination = categoryName === 'Tourist Destinations';
        const isOthers = categoryName === 'Others';

        if (typeSelect && categorySelect) {
            syncEstablishmentTypeOptions(typeSelect, categorySelect.value);
        }

        const isGuide = isEstablishment && isTourGuideTypeSelected(typeSelect);

        form.querySelectorAll('[data-show-when="establishment"]').forEach((el) => el.classList.toggle('hidden', !isEstablishment));
        form.querySelectorAll('[data-show-when="destination"]').forEach((el) => el.classList.toggle('hidden', !isDestination));
        form.querySelectorAll('[data-show-when="others"]').forEach((el) => el.classList.toggle('hidden', !isOthers));
        form.querySelectorAll('[data-show-when="guide"]').forEach((el) => el.classList.toggle('hidden', !isGuide));
        form.querySelectorAll('[data-show-when="guide-or-destination"]').forEach((el) => el.classList.toggle('hidden', !(isGuide || isDestination)));
        form.querySelectorAll('[data-hide-when="guide"]').forEach((el) => el.classList.toggle('hidden', isGuide));
    }

    categorySelect?.addEventListener('change', apply);
    typeSelect?.addEventListener('change', apply);
    document.querySelectorAll('[data-edit-trigger="listing-form-modal"], [data-modal-open="listing-form-modal"]').forEach((trigger) => {
        trigger.addEventListener('click', () => window.setTimeout(apply, 0));
    });

    apply();
}

/**
 * Drag-to-reorder for the shared photo manager
 * (resources/views/components/dashboard/photo-manager.blade.php):
 * `[data-photo-reorder]` wraps `[data-photo-item]` cards. Native HTML5
 * drag-and-drop (no library) — on drop, the new left-to-right order of
 * every card in the grid is posted to `data-reorder-action`
 * (Concerns\ManagesEstablishmentImages::reorderImages()). The server is
 * the source of truth for the final order; this is an optimistic DOM
 * reorder that a page refresh always reconciles against it.
 */
function initPhotoReorder() {
    document.querySelectorAll('[data-photo-reorder]').forEach((container) => {
        let draggedItem = null;

        container.addEventListener('dragstart', (e) => {
            const item = e.target.closest('[data-photo-item]');
            if (!item) return;
            draggedItem = item;
            e.dataTransfer.effectAllowed = 'move';
        });

        container.addEventListener('dragover', (e) => {
            e.preventDefault();
            const target = e.target.closest('[data-photo-item]');
            if (!target || target === draggedItem || !draggedItem) return;

            const items = Array.from(container.querySelectorAll('[data-photo-item]'));
            const draggedIndex = items.indexOf(draggedItem);
            const targetIndex = items.indexOf(target);

            if (draggedIndex < targetIndex) {
                target.after(draggedItem);
            } else {
                target.before(draggedItem);
            }
        });

        container.addEventListener('dragend', () => {
            if (!draggedItem) return;
            draggedItem = null;

            const order = Array.from(container.querySelectorAll('[data-photo-item]')).map((item) => item.dataset.imageId);

            // Summary comment: an error status (expired page, server error)
            // or a request that takes too long shows the same retry toast.
            fetchWithTimeout(container.dataset.reorderAction, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ order }),
            }).then((response) => {
                if (!response.ok) throw new Error('reorder failed');
            }).catch(() => showToast("Couldn't save the new photo order. Please check your connection and try again.", 'danger'));
        });
    });
}

/**
 * Live character counters: `[data-char-count-for="inputId"]` shows the
 * length of that input or textarea as it is typed or filled in.
 */
function initCharCounters() {
    document.querySelectorAll('[data-char-count-for]').forEach((counter) => {
        const field = document.getElementById(counter.dataset.charCountFor);
        if (!field) return;

        const update = () => {
            counter.textContent = String(field.value.length);
        };
        field.addEventListener('input', update);
        field.addEventListener('change', update);
        field.form?.addEventListener('reset', () => setTimeout(update));
        update();
    });
}

initCharCounters();

/**
 * Slug from name (PTO activity form): `[data-slug-source="slugInputId"]`
 * fills that slug input from the typed name until the slug is edited by
 * hand. The server makes the slug unique and validates it.
 */
function initSlugFromName() {
    document.querySelectorAll('[data-slug-source]').forEach((source) => {
        const target = document.getElementById(source.dataset.slugSource);
        if (!target) return;

        let isEditedByHand = target.value !== '';
        const toSlug = (text) => text
            .toLowerCase()
            .normalize('NFKD')
            .replace(/[̀-ͯ]/g, '')
            .replace(/['’]/g, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');

        target.addEventListener('input', () => {
            isEditedByHand = target.value !== '';
        });
        source.addEventListener('input', () => {
            if (!isEditedByHand) target.value = toSlug(source.value);
        });
    });
}

initSlugFromName();
