/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The LGU Municipality Map and PTO Province Map pages. Mapbox shows
 * the boundary of the LGU's own municipality (or all 11 municipalities for
 * the PTO) and the destinations and establishments inside, with the
 * Satellite, Streets and 3D views. The pins come from the server, already
 * limited to what the account may see (Listing::scopeVisibleTo());
 * nothing here decides access.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { ensureMapbox } from './mapbox_loader';
import { MAP_STYLES, MapStyleToggleControl } from './map_styles';
import { ratingStarsHtml } from './rating_stars';

const SOURCE_ID = 'municipality-scope';
const DESTINATION_COLOR = '#125d5a';
const ESTABLISHMENT_COLOR = '#cb6e30';

/** Boundary names differ in form ("City of Mati (Capital)" vs "City of Mati"). */
function normalizeName(strName) {
    return String(strName ?? '').toLowerCase().replace(/\(capital\)/g, '').replace(/[^a-z ]/g, '').trim();
}

function escapeText(strValue) {
    const element = document.createElement('div');
    element.textContent = strValue ?? '';

    return element.innerHTML;
}

/** Every [lng, lat] position of a Polygon or MultiPolygon, for fitting the view. */
function collectPositions(geometry) {
    const arrPolygons = geometry.type === 'Polygon' ? [geometry.coordinates] : geometry.coordinates;

    return arrPolygons.flatMap((polygon) => polygon.flat());
}

export function initScopeMap() {
    const container = document.getElementById('scope-map');
    const dataEl = document.getElementById('scope-map-data');
    const statusEl = document.getElementById('scope-map-status');

    if (!container || !dataEl || !statusEl) {
        return;
    }

    const setStatus = (strMessage) => {
        statusEl.hidden = !strMessage;
        statusEl.textContent = strMessage ?? '';
    };

    const token = container.dataset.mapboxToken;
    const unavailable = 'The map is currently unavailable — Mapbox failed to load or no token is configured.';

    if (!token) {
        setStatus(unavailable);

        return;
    }

    let objData;

    try {
        objData = JSON.parse(dataEl.textContent);
    } catch (error) {
        console.error('[scope-map] pin data unreadable:', error);
        setStatus(unavailable);

        return;
    }

    // The map is built when it nears the viewport: it sits below the dashboard,
    // so most visits never need to load Mapbox at all.
    let isStarting = false;
    const observer = new IntersectionObserver(async (entries) => {
        if (isStarting || !entries.some((entry) => entry.isIntersecting)) {
            return;
        }

        isStarting = true;
        setStatus('Loading map…');

        if (!(await ensureMapbox(token))) {
            setStatus(window.mapboxgl ? "Your browser doesn't support this map (WebGL required)." : unavailable);
            isStarting = false;

            return;
        }

        observer.disconnect();
        setStatus('');

        try {
            buildMap(container, token, objData, setStatus);
        } catch (error) {
            console.error('[scope-map] the map could not be created:', error);
            setStatus(unavailable);
        }
    }, { rootMargin: '300px' });
    observer.observe(container);
}

function buildMap(container, token, objData, setStatus) {
    mapboxgl.accessToken = token;

    const map = new mapboxgl.Map({
        container,
        style: MAP_STYLES.satellite,
        center: [Number(container.dataset.centerLng), Number(container.dataset.centerLat)],
        zoom: 10,
    });

    map.addControl(new MapStyleToggleControl(), 'top-left');
    map.addControl(new mapboxgl.NavigationControl({ visualizePitch: true }), 'top-right');
    map.addControl(new mapboxgl.FullscreenControl(), 'top-right');
    map.addControl(new mapboxgl.ScaleControl(), 'bottom-right');
    map.on('error', (event) => console.error('[scope-map] map error:', event?.error ?? event));
    new ResizeObserver(() => map.resize()).observe(container);

    let objBoundary = null;
    let objFullBoundaries = null;

    // Pins: teal = destination, orange = establishment. Mapbox order is [lng, lat].
    const arrPositions = [];
    const arrEntries = [];

    objData.pins.forEach((pin) => {
        const strColor = pin.isDestination ? DESTINATION_COLOR : ESTABLISHMENT_COLOR;
        const html = `
            <p class="font-semibold text-sand-900">${escapeText(pin.name)}</p>
            <p class="text-xs text-sand-600">${escapeText(pin.categoryLabel)} · ${escapeText([pin.barangay, pin.municipality].filter(Boolean).join(', '))}</p>
            ${ratingStarsHtml(pin.rating, pin.ratingCount)}
            <p class="mt-1 text-xs text-sand-500">Status: ${escapeText(pin.status)}</p>
        `;

        const marker = new mapboxgl.Marker({ color: strColor })
            .setLngLat([pin.lng, pin.lat])
            .setPopup(new mapboxgl.Popup({ offset: 24, maxWidth: '240px' }).setHTML(html))
            .addTo(map);
        arrEntries.push({ pin, marker });
        arrPositions.push([pin.lng, pin.lat]);
    });

    /** Draws the municipality outline; it is dropped on every view switch, so this runs again. */
    function addBoundary() {
        if (!objBoundary || map.getSource(SOURCE_ID)) {
            return;
        }

        try {
            map.addSource(SOURCE_ID, { type: 'geojson', data: objBoundary });
            map.addLayer({ id: `${SOURCE_ID}-fill`, type: 'fill', source: SOURCE_ID, paint: { 'fill-color': '#125d5a', 'fill-opacity': 0.12 } });
            map.addLayer({ id: `${SOURCE_ID}-line`, type: 'line', source: SOURCE_ID, paint: { 'line-color': '#fff', 'line-width': 4, 'line-opacity': 0.8 } });
            map.addLayer({ id: `${SOURCE_ID}-line-main`, type: 'line', source: SOURCE_ID, paint: { 'line-color': '#125d5a', 'line-width': 2.5 } });
        } catch (error) {
            console.error('[scope-map] outline could not be drawn:', error);
        }
    }

    map.on('style.load', addBoundary);

    /** Frames the municipality: its boundary when found, otherwise its pins. */
    function fitView(arrFramePositions) {
        if (arrFramePositions.length === 0) {
            return;
        }

        const bounds = new mapboxgl.LngLatBounds();
        arrFramePositions.forEach((position) => bounds.extend(position));
        map.fitBounds(bounds, { padding: 40, maxZoom: 14, duration: 0 });
    }

    fitView(arrPositions);

    fetch(container.dataset.boundariesUrl)
        .then((response) => response.json())
        .then((collection) => {
            objFullBoundaries = collection;

            // An LGU sees its own municipality's outline; the PTO sees all of them.
            const wanted = normalizeName(objData.municipality);
            const arrFeatures = wanted === ''
                ? collection.features
                : collection.features.filter((item) => normalizeName(item.properties.name) === wanted);

            if (arrFeatures.length === 0) {
                return;
            }

            objBoundary = { type: 'FeatureCollection', features: arrFeatures };
            fitView(arrFeatures.flatMap((feature) => collectPositions(feature.geometry)));

            if (map.isStyleLoaded()) {
                addBoundary();
            }
        })
        .catch((error) => console.error('[scope-map] boundary unavailable:', error));

    // Filters (PTO Province Map): selects with data-scope-filter="municipality|status|type".
    // They only narrow what the server already sent; access is never decided here.
    const filters = Array.from(document.querySelectorAll('[data-scope-filter]'));
    const countEl = document.getElementById('scope-map-count');

    function applyFilters() {
        const objWanted = Object.fromEntries(filters.map((select) => [select.dataset.scopeFilter, select.value]));
        const arrVisible = arrEntries.filter(({ pin }) => {
            const strKind = pin.isDestination ? 'destination' : 'establishment';

            return (objWanted.municipality === '' || pin.municipality === objWanted.municipality)
                && (objWanted.status === '' || pin.status === objWanted.status)
                && (objWanted.type === '' || strKind === objWanted.type);
        });

        arrEntries.forEach((entry) => {
            const blnShow = arrVisible.includes(entry);
            entry.marker.getElement().style.display = blnShow ? '' : 'none';

            if (!blnShow && entry.marker.getPopup()?.isOpen()) {
                entry.marker.togglePopup();
            }
        });

        if (countEl) {
            countEl.textContent = `Showing ${arrVisible.length} of ${arrEntries.length} ${arrEntries.length === 1 ? 'pin' : 'pins'} with a saved map location, including records not yet published.`;
        }

        setStatus(arrVisible.length === 0 && arrEntries.length > 0 ? 'No records match these filters.' : '');

        // Frame the chosen municipality's outline, otherwise the pins that remain.
        const objFeature = objWanted.municipality === '' ? null : objFullBoundaries?.features.find((item) => normalizeName(item.properties.name) === normalizeName(objWanted.municipality));

        if (objFeature) {
            fitView(collectPositions(objFeature.geometry));
        } else if (arrVisible.length > 0) {
            fitView(arrVisible.map(({ pin }) => [pin.lng, pin.lat]));
        }
    }

    filters.forEach((select) => select.addEventListener('change', applyFilters));

    if (objData.pins.length === 0) {
        setStatus('No destinations or establishments with a saved map location yet.');
    }
}
