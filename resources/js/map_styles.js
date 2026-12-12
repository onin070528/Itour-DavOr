/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: One shared set of Mapbox map views (Satellite, Streets, 3D) and the
 * on-map control that switches between them, used by every map in the system.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/**
 * Mapbox styles per view. "3d" uses the Mapbox Standard style, which draws 3D
 * buildings and landmarks; real terrain is added on top by applyMapView().
 */
export const MAP_STYLES = {
    satellite: 'mapbox://styles/mapbox/satellite-streets-v12',
    streets: 'mapbox://styles/mapbox/streets-v12',
    '3d': 'mapbox://styles/mapbox/standard',
};

const MAP_VIEW_LABELS = { satellite: 'Satellite', streets: 'Streets', '3d': '3D' };

const TERRAIN_SOURCE_ID = 'mapbox-dem';
const TERRAIN_EXAGGERATION = 1.3;
const VIEW_3D_PITCH = 60;
const VIEW_3D_BEARING = -20;

/**
 * Terrain only exists in the 3D view. Custom sources are dropped on every
 * style change, so this runs after each style load.
 */
function applyMapView(map) {
    if (map.itourMapView === '3d') {
        if (!map.getSource(TERRAIN_SOURCE_ID)) {
            map.addSource(TERRAIN_SOURCE_ID, {
                type: 'raster-dem',
                url: 'mapbox://mapbox.mapbox-terrain-dem-v1',
                tileSize: 512,
                maxzoom: 14,
            });
        }
        map.setTerrain({ source: TERRAIN_SOURCE_ID, exaggeration: TERRAIN_EXAGGERATION });

        return;
    }

    map.setTerrain(null);
}

/** Switches a map to "satellite", "streets" or "3d" and tilts the camera for 3D. */
export function setMapView(map, strView) {
    if (!MAP_STYLES[strView] || (map.itourMapView ?? map.itourInitialView) === strView) {
        return;
    }

    if (!map.itourMapViewReady) {
        map.itourMapViewReady = true;
        map.on('style.load', () => applyMapView(map));
    }

    const blnIs3d = strView === '3d';

    map.itourMapView = strView;
    map.setStyle(MAP_STYLES[strView]);
    map.easeTo({
        pitch: blnIs3d ? VIEW_3D_PITCH : 0,
        bearing: blnIs3d ? VIEW_3D_BEARING : 0,
        duration: 1000,
    });
}

/**
 * Mapbox control with "Satellite" / "Streets" / "3D" buttons. Markers are DOM
 * elements and survive a switch; custom sources and layers do not, so maps
 * that add them must re-add them on 'style.load'. Inline styles are used
 * because mapbox-gl.css (unlayered) overrides Tailwind utilities on
 * .mapboxgl-ctrl-group buttons.
 */
export class MapStyleToggleControl {
    /** strInitialView: the view the map was created with (default "satellite"). */
    constructor(strInitialView = 'satellite') {
        this.strInitialView = strInitialView;
    }

    onAdd(map) {
        map.itourInitialView = this.strInitialView;
        this.container = document.createElement('div');
        this.container.className = 'mapboxgl-ctrl mapboxgl-ctrl-group';
        this.container.style.display = 'flex';

        const paint = (button, blnActive) => {
            button.setAttribute('aria-pressed', String(blnActive));
            button.style.backgroundColor = blnActive ? '#125d5a' : '';
            button.style.color = blnActive ? '#fff' : '#333';
        };

        const arrButtons = Object.entries(MAP_VIEW_LABELS).map(([strView, strLabel], intIndex) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = strLabel;
            Object.assign(button.style, {
                width: 'auto',
                padding: '0 10px',
                fontSize: '12px',
                fontWeight: '600',
                borderTop: 'none',
                borderLeft: intIndex === 0 ? 'none' : '1px solid #ddd',
            });
            button.addEventListener('click', () => {
                if (button.getAttribute('aria-pressed') === 'true') {
                    return;
                }
                arrButtons.forEach((other) => paint(other, other === button));
                setMapView(map, strView);
            });
            paint(button, strView === this.strInitialView);
            this.container.appendChild(button);

            return button;
        });

        return this.container;
    }

    onRemove() {
        this.container.remove();
    }
}
