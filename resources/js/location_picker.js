/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Mapbox location picker for the LGU/PTO listing forms
 * (resources/views/components/dashboard/location-picker.blade.php).
 * Click the map or drag the pin to fill the form's latitude/longitude
 * inputs; typing in the inputs moves the pin. The inputs stay the real
 * form fields — the server validates them again on save
 * (App\Rules\WithinDavaoOrientalBounds), so nothing here is trusted. The
 * outside-the-province note is only a hint. Mapbox order is [lng, lat].
 * When the form has a municipality (a locked value, or the form's
 * municipality select), the map outlines that municipality, dims the rest
 * of the province and zooms to it; a pin outside it shows a hint. The
 * outlines are a small static file; if it cannot load, the picker works
 * exactly as before. Choosing a barangay in the form's barangay select
 * zooms to it and drops the pin at an approximate point inside the barangay
 * (public/data/davao_oriental_barangays.json, one point per barangay); the
 * pin can then be dragged to the exact spot. Saved pins are never moved by
 * loading a form, only by the user choosing a barangay. With the municipality
 * known, its barangay outlines are drawn too (public/data/
 * davao_oriental_barangays.geojson): clicking a barangay selects it in the
 * form, zooms to it and drops the pin where it was clicked; later clicks in
 * the same barangay only move the pin.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { ensureMapbox } from './mapbox_loader';
import { MAP_STYLES, MapStyleToggleControl } from './map_styles';

/** Pin color — the destination color of the public maps. */
const PICKER_PIN_COLOR = '#125d5a';

/** Simplified municipality outlines (scripts/build_municipality_boundaries.mjs). */
const MUNICIPALITY_BOUNDARIES_URL = '/data/davao_oriental_municipalities.geojson';

let municipalityBoundariesPromise = null;

/** Loads the outlines once per page; resolves null when they are unavailable. */
function loadMunicipalityBoundaries() {
    municipalityBoundariesPromise ??= fetch(MUNICIPALITY_BOUNDARIES_URL, { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : null))
        .catch(() => null);

    return municipalityBoundariesPromise;
}

/** One approximate point per barangay (scripts/build_barangay_points.mjs). */
const BARANGAY_POINTS_URL = '/data/davao_oriental_barangays.json';

let barangayPointsPromise = null;

function loadBarangayPoints() {
    barangayPointsPromise ??= fetch(BARANGAY_POINTS_URL, { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : null))
        .catch(() => null);

    return barangayPointsPromise;
}

/** Simplified barangay outlines (scripts/build_barangay_points.mjs). */
const BARANGAY_OUTLINES_URL = '/data/davao_oriental_barangays.geojson';

let barangayOutlinesPromise = null;

function loadBarangayOutlines() {
    barangayOutlinesPromise ??= fetch(BARANGAY_OUTLINES_URL, { headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : null))
        .catch(() => null);

    return barangayOutlinesPromise;
}

/** "Brgy. Poblacion", "Poblacion" and "Poblacion (Pob.)" are the same barangay. */
function normalizeBarangayName(name) {
    return String(name ?? '').toLowerCase().replace(/\(.*?\)/g, '').replace(/^brgy\.?\s*/, '').replace(/[^a-z0-9]/g, '');
}

/** "City of Mati (Capital)" and "City of Mati" are the same place. */
function normalizeMunicipalityName(name) {
    return String(name ?? '').toLowerCase().replace(/\(capital\)/g, '').replace(/[^a-z ]/g, '').trim();
}

/** Ray casting; ring is [[lng, lat], ...]. */
function isPointInRing(longitude, latitude, ring) {
    let isInside = false;

    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const crosses = (ring[i][1] > latitude) !== (ring[j][1] > latitude)
            && longitude < ((ring[j][0] - ring[i][0]) * (latitude - ring[i][1])) / (ring[j][1] - ring[i][1]) + ring[i][0];

        if (crosses) {
            isInside = !isInside;
        }
    }

    return isInside;
}

/** feature.geometry is a MultiPolygon: inside the outer ring and outside every hole. */
function isPointInFeature(longitude, latitude, feature) {
    return feature.geometry.coordinates.some((rings) => isPointInRing(longitude, latitude, rings[0])
        && !rings.slice(1).some((hole) => isPointInRing(longitude, latitude, hole)));
}

function featureBounds(feature) {
    const bounds = new mapboxgl.LngLatBounds();
    feature.geometry.coordinates.forEach((rings) => rings[0].forEach((point) => bounds.extend(point)));

    return bounds;
}

/** Decimal places written to the inputs (about 0.1 m). */
const PICKER_COORDINATE_DECIMALS = 6;

/**
 * Every [data-location-picker] on the page.
 */
export function initLocationPickers() {
    document.querySelectorAll('[data-location-picker]').forEach((root) => initLocationPicker(root));
}

function initLocationPicker(root) {
    const latitudeInput = document.getElementById(root.dataset.latitudeInput);
    const longitudeInput = document.getElementById(root.dataset.longitudeInput);
    const mapElement = root.querySelector('[data-location-picker-map]');
    const warning = root.querySelector('[data-location-picker-warning]');
    const clearButton = root.querySelector('[data-location-picker-clear]');

    if (!latitudeInput || !longitudeInput || !mapElement) {
        return;
    }

    const bounds = {
        minLatitude: Number(root.dataset.minLatitude),
        maxLatitude: Number(root.dataset.maxLatitude),
        minLongitude: Number(root.dataset.minLongitude),
        maxLongitude: Number(root.dataset.maxLongitude),
    };
    const isDisabled = root.dataset.disabled === 'true' || latitudeInput.disabled;
    const token = root.dataset.mapboxToken;
    let map = null;
    let marker = null;
    let isMarkerShown = false;
    let municipalityFeatures = null;
    let barangayFeatures = null;
    let isSyncingBarangay = false;
    let isMapLoaded = false;
    let hasFittedMunicipality = false;
    const municipalitySelect = root.closest('form')?.elements.namedItem('municipality') ?? null;
    const municipalityWarning = root.querySelector('[data-location-picker-municipality-warning]');
    const barangaySelect = root.closest('form')?.elements.namedItem('barangay') ?? null;

    if (isDisabled && clearButton) {
        clearButton.hidden = true;
    }

    // Summary comment: inputs <-> pin, both ways; typing never loops back.
    latitudeInput.addEventListener('input', () => syncFromInputs(false));
    longitudeInput.addEventListener('input', () => syncFromInputs(false));
    clearButton?.addEventListener('click', clearLocation);

    if (!token) {
        console.error('[location-picker] no public Mapbox token — coordinates can still be typed.');
        showFallback();
        return;
    }

    let isLoading = false;

    // Summary comment: build the map only once it is visible (a map made in a
    // hidden modal measures 0x0), and re-read the inputs every time it is
    // shown again — the PTO modal fills them without input events.
    // Mapbox itself is also loaded only then; after a failed load, showing
    // the picker again tries once more.
    const observer = new IntersectionObserver(async (entries) => {
        const isVisible = entries.some((entry) => entry.isIntersecting);

        if (!isVisible || isLoading) {
            return;
        }

        if (!map) {
            isLoading = true;
            const isReady = await ensureMapbox(token);
            isLoading = false;

            if (!isReady) {
                console.error('[location-picker] mapbox-gl unavailable or no WebGL — coordinates can still be typed.');
                showFallback();
                return;
            }

            // Closed while loading: build it the next time it is shown.
            if (mapElement.offsetWidth === 0) {
                return;
            }

            hideFallback();
            createMap();
        } else {
            map.resize();
        }

        syncFromInputs(true);
    });
    observer.observe(mapElement);

    function createMap() {
        try {
            mapboxgl.accessToken = token;
            map = new mapboxgl.Map({
                container: mapElement,
                style: MAP_STYLES.streets,
                center: [Number(root.dataset.centerLongitude), Number(root.dataset.centerLatitude)],
                zoom: 8,
            });
        } catch (error) {
            console.error('[location-picker] mapboxgl.Map() threw:', error);
            showFallback();
            return;
        }

        let isLoaded = false;
        map.on('load', () => {
            isLoaded = true;
            isMapLoaded = true;
            hideLoading();
            setUpMunicipalityLayers();
        });
        map.on('error', (event) => {
            console.error('[location-picker] map error:', event?.error ?? event);

            if (!isLoaded) {
                showFallback();
            }
        });
        map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
        map.addControl(new MapStyleToggleControl('streets'), 'top-left');

        // A view switch (Satellite/Streets/3D) drops the outline layers, so they are rebuilt.
        map.on('style.load', () => {
            if (!isLoaded) {
                return;
            }
            municipalityFeatures = null;
            barangayFeatures = null;
            setUpMunicipalityLayers();
        });

        marker = new mapboxgl.Marker({ color: PICKER_PIN_COLOR, draggable: !isDisabled });
        marker.on('dragend', () => {
            const position = marker.getLngLat();
            writeInputs(position.lat, position.lng);
        });

        if (!isDisabled) {
            map.on('click', (event) => {
                placeMarker(event.lngLat.lat, event.lngLat.lng);
                writeInputs(event.lngLat.lat, event.lngLat.lng);
                selectClickedBarangay(event.point);
            });
            map.on('mouseenter', 'barangays-hit', () => { map.getCanvas().style.cursor = 'pointer'; });
            map.on('mouseleave', 'barangays-hit', () => { map.getCanvas().style.cursor = ''; });
        }
    }

    /** The chosen municipality: the form's select when it has one, else the locked value. */
    function chosenMunicipality() {
        const name = municipalitySelect instanceof HTMLSelectElement ? municipalitySelect.value : root.dataset.municipality;

        return normalizeMunicipalityName(name);
    }

    function chosenFeature() {
        const wanted = chosenMunicipality();

        return wanted === '' ? null : municipalityFeatures?.find((feature) => normalizeMunicipalityName(feature.properties.name) === wanted) ?? null;
    }

    /**
     * Adds the outline layers once the map and the boundary file are both
     * ready: the chosen municipality is filled and outlined, the others are
     * dimmed. Any failure leaves the plain picker.
     */
    async function setUpMunicipalityLayers() {
        const data = await loadMunicipalityBoundaries();

        if (!data || !map || !isMapLoaded) {
            return;
        }

        try {
            municipalityFeatures = data.features;
            map.addSource('municipalities', { type: 'geojson', data });
            map.addLayer({ id: 'municipalities-dim', type: 'fill', source: 'municipalities', paint: { 'fill-color': '#1f2937', 'fill-opacity': 0.18 }, filter: ['==', ['get', 'name'], ''] });
            map.addLayer({ id: 'municipalities-fill', type: 'fill', source: 'municipalities', paint: { 'fill-color': '#125d5a', 'fill-opacity': 0.12 }, filter: ['==', ['get', 'name'], ''] });
            map.addLayer({ id: 'municipalities-line', type: 'line', source: 'municipalities', paint: { 'line-color': '#125d5a', 'line-width': 2.5 }, filter: ['==', ['get', 'name'], ''] });
        } catch (error) {
            console.error('[location-picker] municipality outlines unavailable:', error);
            municipalityFeatures = null;

            return;
        }

        applyMunicipality(false);
        setUpBarangayLayers();
    }

    /**
     * Barangay outlines of the chosen municipality: thin lines, an invisible
     * layer to click on, and a tint for the selected barangay. Failure
     * leaves the municipality view and the barangay dropdown as they are.
     */
    async function setUpBarangayLayers() {
        const data = await loadBarangayOutlines();

        if (!data || !map || !isMapLoaded || map.getSource('barangays')) {
            return;
        }

        try {
            barangayFeatures = data.features;
            const none = ['==', ['get', 'name'], ''];
            map.addSource('barangays', { type: 'geojson', data });
            map.addLayer({ id: 'barangays-hit', type: 'fill', source: 'barangays', paint: { 'fill-color': '#125d5a', 'fill-opacity': 0.01 }, filter: none });
            map.addLayer({ id: 'barangays-selected', type: 'fill', source: 'barangays', paint: { 'fill-color': '#cb6e30', 'fill-opacity': 0.25 }, filter: none });
            map.addLayer({ id: 'barangays-line', type: 'line', source: 'barangays', paint: { 'line-color': '#125d5a', 'line-width': 1, 'line-opacity': 0.7, 'line-dasharray': [2, 2] }, filter: none });
        } catch (error) {
            console.error('[location-picker] barangay outlines unavailable:', error);
            barangayFeatures = null;

            return;
        }

        applyBarangayLayers();
    }

    /** The outline of the barangay currently chosen in the select, within the chosen municipality. */
    function selectedBarangayFeature() {
        const municipality = chosenFeature();
        const wanted = barangaySelect instanceof HTMLSelectElement ? normalizeBarangayName(barangaySelect.value) : '';

        if (!municipality || wanted === '' || !barangayFeatures) {
            return null;
        }

        return barangayFeatures.find((feature) => feature.properties.municipality === municipality.properties.name
            && normalizeBarangayName(feature.properties.name) === wanted) ?? null;
    }

    /** Shows the chosen municipality's barangay outlines and tints the selected one. */
    function applyBarangayLayers() {
        if (!map || !barangayFeatures || !map.getLayer('barangays-hit')) {
            return;
        }

        const municipality = chosenFeature();
        const inMunicipality = ['==', ['get', 'municipality'], municipality?.properties.name ?? ''];
        const selected = selectedBarangayFeature();

        map.setFilter('barangays-hit', inMunicipality);
        map.setFilter('barangays-line', inMunicipality);
        map.setFilter('barangays-selected', selected
            ? ['all', inMunicipality, ['==', ['get', 'name'], selected.properties.name]]
            : ['==', ['get', 'name'], '']);
    }

    /**
     * A click on a barangay other than the selected one selects it in the
     * form and zooms to it (the pin stays where it was clicked); a click in
     * the selected barangay only moves the pin.
     */
    function selectClickedBarangay(point) {
        if (!map || !barangayFeatures || !map.getLayer('barangays-hit') || !(barangaySelect instanceof HTMLSelectElement)) {
            return;
        }

        const hit = map.queryRenderedFeatures(point, { layers: ['barangays-hit'] })[0];

        if (!hit || normalizeBarangayName(hit.properties.name) === normalizeBarangayName(barangaySelect.value)) {
            return;
        }

        const option = [...barangaySelect.options].find((candidate) => candidate.value !== ''
            && normalizeBarangayName(candidate.value) === normalizeBarangayName(hit.properties.name));

        if (!option) {
            return;
        }

        isSyncingBarangay = true;
        barangaySelect.value = option.value;
        barangaySelect.dispatchEvent(new Event('change', { bubbles: true }));
        isSyncingBarangay = false;

        applyBarangayLayers();

        const feature = barangayFeatures.find((candidate) => candidate.properties.municipality === hit.properties.municipality
            && candidate.properties.name === hit.properties.name);

        if (feature) {
            map.fitBounds(featureBounds(feature), { padding: 40, duration: 900, maxZoom: 15 });
        }
    }

    /**
     * Highlights the chosen municipality, dims the rest, and (when asked, or
     * the first time with no pin to show) zooms to it with a short animation.
     */
    function applyMunicipality(shouldAnimate) {
        if (!map || !municipalityFeatures || !map.getLayer('municipalities-fill')) {
            return;
        }

        const feature = chosenFeature();
        const name = feature?.properties.name ?? '';

        map.setFilter('municipalities-fill', ['==', ['get', 'name'], name]);
        map.setFilter('municipalities-line', ['==', ['get', 'name'], name]);
        map.setFilter('municipalities-dim', name === '' ? ['==', ['get', 'name'], ''] : ['!=', ['get', 'name'], name]);
        updateMunicipalityWarning();
        applyBarangayLayers();

        if (!feature) {
            return;
        }

        const hasPin = parseCoordinate(latitudeInput.value) !== null && parseCoordinate(longitudeInput.value) !== null;

        // A saved pin keeps the map centered on it; only a new choice moves the view.
        if (shouldAnimate || (!hasPin && !hasFittedMunicipality)) {
            hasFittedMunicipality = true;
            map.fitBounds(featureBounds(feature), { padding: 24, duration: shouldAnimate ? 900 : 0, maxZoom: 12 });
        }
    }

    /** A hint only, like the province note: the pin is outside the chosen municipality. */
    function updateMunicipalityWarning() {
        if (!municipalityWarning) {
            return;
        }

        const feature = chosenFeature();
        const latitude = parseCoordinate(latitudeInput.value);
        const longitude = parseCoordinate(longitudeInput.value);
        const hasPoint = feature !== null && latitude !== null && longitude !== null;

        municipalityWarning.hidden = !hasPoint || isPointInFeature(longitude, latitude, feature);
    }

    municipalitySelect?.addEventListener('change', () => applyMunicipality(true));

    /**
     * The user chose a barangay: zoom there and drop the pin at its
     * approximate point (written to the inputs, which stay the real fields).
     */
    async function goToBarangay() {
        if (isDisabled || isSyncingBarangay || !(barangaySelect instanceof HTMLSelectElement)) {
            return;
        }

        const points = await loadBarangayPoints();
        const wantedBarangay = normalizeBarangayName(barangaySelect.value);
        const wantedMunicipality = chosenMunicipality();

        if (!points || wantedBarangay === '') {
            return;
        }

        const point = points.find((candidate) => normalizeBarangayName(candidate.name) === wantedBarangay
            && (wantedMunicipality === '' || normalizeMunicipalityName(candidate.municipality) === wantedMunicipality));

        if (!point) {
            return;
        }

        writeInputs(point.lat, point.lng);

        if (map && marker) {
            placeMarker(point.lat, point.lng);
            applyBarangayLayers();

            const outline = selectedBarangayFeature();

            if (outline) {
                map.fitBounds(featureBounds(outline), { padding: 40, duration: 1100, maxZoom: 15 });
            } else {
                map.flyTo({ center: [point.lng, point.lat], zoom: 14, duration: 1100, essential: false });
            }
        }
    }

    barangaySelect?.addEventListener('change', goToBarangay);

    /**
     * Moves (or removes) the pin to match the inputs. With $shouldCenter the
     * map also jumps to the pin, once — no animation.
     */
    function syncFromInputs(shouldCenter) {
        const latitude = parseCoordinate(latitudeInput.value);
        const longitude = parseCoordinate(longitudeInput.value);
        const isValidPoint = latitude !== null && longitude !== null
            && latitude >= -90 && latitude <= 90 && longitude >= -180 && longitude <= 180;

        updateWarning(isValidPoint ? latitude : null, isValidPoint ? longitude : null);

        if (!map || !marker) {
            return;
        }

        if (!isValidPoint) {
            hideMarker();
            return;
        }

        placeMarker(latitude, longitude);

        if (shouldCenter) {
            map.jumpTo({ center: [longitude, latitude], zoom: Math.max(map.getZoom(), 13) });
        }
    }

    function placeMarker(latitude, longitude) {
        marker.setLngLat([longitude, latitude]);

        if (!isMarkerShown) {
            marker.addTo(map);
            isMarkerShown = true;
        }
    }

    function hideMarker() {
        marker?.remove();
        isMarkerShown = false;
    }

    function writeInputs(latitude, longitude) {
        latitudeInput.value = latitude.toFixed(PICKER_COORDINATE_DECIMALS);
        longitudeInput.value = longitude.toFixed(PICKER_COORDINATE_DECIMALS);
        updateWarning(latitude, longitude);
    }

    function clearLocation() {
        latitudeInput.value = '';
        longitudeInput.value = '';
        hideMarker();
        updateWarning(null, null);
    }

    /**
     * A hint only — the server rejects points outside the guard on save.
     */
    function updateWarning(latitude, longitude) {
        if (!warning) {
            updateMunicipalityWarning();

            return;
        }

        const hasPoint = latitude !== null && longitude !== null;
        const isInside = hasPoint
            && latitude >= bounds.minLatitude && latitude <= bounds.maxLatitude
            && longitude >= bounds.minLongitude && longitude <= bounds.maxLongitude;

        warning.hidden = !hasPoint || isInside;
        updateMunicipalityWarning();
    }

    function hideFallback() {
        const fallback = root.querySelector('[data-map-fallback]');

        if (fallback) {
            fallback.hidden = true;
        }
    }

    function showFallback() {
        const fallback = root.querySelector('[data-map-fallback]');

        hideLoading();

        if (fallback) {
            fallback.hidden = false;
        }
    }

    // The "Loading map…" placeholder goes once the map has loaded or the fallback shows.
    function hideLoading() {
        const loading = root.querySelector('[data-map-loading]');

        if (loading) {
            loading.hidden = true;
        }
    }
}

/**
 * A typed coordinate as a number, or null when blank or not a number.
 */
function parseCoordinate(value) {
    const trimmed = String(value ?? '').trim();

    if (trimmed === '') {
        return null;
    }

    const number = Number(trimmed);

    return Number.isFinite(number) ? number : null;
}
