/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Adds municipality areas to a Mapbox map. Hovering a municipality
 * shows its minimum fare notice; clicking it shows the full notice with a link to Explore
 * filtered to that municipality. Data comes from config/municipality_fares.php through the
 * #municipality-fare-data script tag.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const STATUS_LABELS = {
    reported: 'Reported notice',
    dated: 'Older source',
    partial: 'Partial pricing',
};

const SOURCE_ID = 'fare-municipalities';
const FILL_LAYER_ID = 'fare-municipalities-fill';
const LINE_LAYER_ID = 'fare-municipalities-line';

/** The boundary file names Mati "City of Mati (Capital)"; Explore uses "City of Mati". */
function exploreNameOf(strBoundaryName) {
    return String(strBoundaryName ?? '').replace(/\s*\(capital\)/i, '').trim();
}

function textElement(strTag, strText, strClass) {
    const element = document.createElement(strTag);
    element.textContent = strText;
    element.className = strClass ?? '';

    return element;
}

/**
 * Popup content built with textContent only, so nothing is parsed as HTML.
 * The hover version is a short summary; the click version adds the full
 * notice and a link to Explore for that municipality.
 */
function buildFareContent(strName, objFare, strCheckedOn, strExploreHref) {
    const blnFull = strExploreHref !== null;
    const root = document.createElement('div');
    root.style.maxWidth = '250px';
    root.appendChild(textElement('p', strName, 'font-semibold text-sand-900'));

    if (!objFare) {
        root.appendChild(textElement('p', 'No fare information yet.', 'text-xs text-sand-600'));
    } else {
        root.appendChild(textElement('p', `Minimum fare: ${objFare.minimum_fare}`, 'mt-1 text-sm font-semibold text-primary-700'));
        root.appendChild(textElement('p', `${STATUS_LABELS[objFare.basis] ?? 'Notice'} · ${objFare.mode}`, 'text-xs text-sand-600'));

        if (blnFull) {
            root.appendChild(textElement('p', objFare.notice, 'mt-2 text-xs text-sand-700'));
            root.appendChild(textElement('p', `Source: ${objFare.source}`, 'mt-1 text-xs text-sand-500'));
            root.appendChild(textElement('p', `Checked ${strCheckedOn}. Not official unless the LGU confirms it.`, 'mt-1 text-[10px] text-sand-400'));
        }
    }

    if (blnFull) {
        const link = textElement('a', `See places in ${strName} →`, 'mt-2 block text-xs font-semibold text-primary-700 underline');
        link.href = strExploreHref;
        root.appendChild(link);
    } else {
        root.appendChild(textElement('p', 'Click for the fare notice', 'mt-1 text-xs font-semibold text-primary-700'));
    }

    return root;
}

/**
 * Draws the municipality areas and wires hover and click. The layers are put
 * back after every view switch (Satellite/Streets/3D), which drops them.
 * Never throws: a failed boundary file leaves the map as it was.
 */
export function initMunicipalityFares(map) {
    const dataEl = document.getElementById('municipality-fare-data');

    if (!dataEl || !map) {
        return;
    }

    let objConfig;

    try {
        objConfig = JSON.parse(dataEl.textContent);
    } catch (error) {
        console.error('[municipality-fares] fare data unreadable:', error);

        return;
    }

    let objBoundaries = null;
    let intHoveredId = null;
    const popup = new mapboxgl.Popup({ closeButton: false, closeOnClick: false, offset: 14, className: 'fare-popup' });
    const noticePopup = new mapboxgl.Popup({ closeButton: true, closeOnClick: true, offset: 6, maxWidth: '260px' });

    // The hover popup must never sit between the cursor and the map, or the map
    // would see the mouse leave and remove it again (flicker).
    popup.on('open', () => { popup.getElement().style.pointerEvents = 'none'; });

    async function loadBoundaries() {
        if (objBoundaries) {
            return objBoundaries;
        }

        try {
            const response = await fetch(objConfig.boundariesUrl);
            objBoundaries = await response.json();
        } catch (error) {
            console.error('[municipality-fares] boundaries unavailable:', error);
        }

        return objBoundaries;
    }

    async function addLayers() {
        const data = await loadBoundaries();

        if (!data || map.getSource(SOURCE_ID)) {
            return;
        }

        try {
            // Mapbox/GeoJSON order is [lng, lat]; ids are generated for hover state.
            map.addSource(SOURCE_ID, { type: 'geojson', data, generateId: true });
            map.addLayer({
                id: FILL_LAYER_ID,
                type: 'fill',
                source: SOURCE_ID,
                paint: {
                    'fill-color': '#125d5a',
                    'fill-opacity': ['case', ['boolean', ['feature-state', 'hover'], false], 0.3, 0.04],
                },
            });
            map.addLayer({
                id: LINE_LAYER_ID,
                type: 'line',
                source: SOURCE_ID,
                paint: { 'line-color': '#125d5a', 'line-width': 1.5, 'line-opacity': 0.6 },
            });
        } catch (error) {
            console.error('[municipality-fares] layers could not be added:', error);
        }
    }

    function clearHover() {
        if (intHoveredId !== null && map.getSource(SOURCE_ID)) {
            map.setFeatureState({ source: SOURCE_ID, id: intHoveredId }, { hover: false });
        }
        intHoveredId = null;
        popup.remove();
        map.getCanvas().style.cursor = '';
    }

    map.on('style.load', () => {
        intHoveredId = null;
        addLayers();
    });

    if (map.isStyleLoaded()) {
        addLayers();
    }

    map.on('mousemove', FILL_LAYER_ID, (event) => {
        if (noticePopup.isOpen()) {
            return;
        }

        const feature = event.features?.[0];

        if (!feature) {
            return;
        }

        map.getCanvas().style.cursor = 'pointer';

        if (intHoveredId !== feature.id) {
            if (intHoveredId !== null) {
                map.setFeatureState({ source: SOURCE_ID, id: intHoveredId }, { hover: false });
            }
            intHoveredId = feature.id;
            map.setFeatureState({ source: SOURCE_ID, id: intHoveredId }, { hover: true });

            const strName = exploreNameOf(feature.properties.name);
            popup.setDOMContent(buildFareContent(strName, objConfig.fares[strName], objConfig.checkedOn, null));
        }

        popup.setLngLat(event.lngLat).addTo(map);
    });

    map.on('mouseleave', FILL_LAYER_ID, clearHover);

    map.on('click', FILL_LAYER_ID, (event) => {
        // A click on a listing marker is handled by the marker, not here.
        if (event.originalEvent?.target?.closest?.('.mapboxgl-marker')) {
            return;
        }

        const strName = exploreNameOf(event.features?.[0]?.properties?.name);

        if (strName === '') {
            return;
        }

        const strHref = `${objConfig.exploreUrl}?municipality=${encodeURIComponent(strName)}`;

        popup.remove();
        noticePopup
            .setLngLat(event.lngLat)
            .setDOMContent(buildFareContent(strName, objConfig.fares[strName], objConfig.checkedOn, strHref))
            .addTo(map);
    });
}
