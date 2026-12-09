/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Landing page weather chip — loads the cached weather batch for all
 * 11 municipalities from GET /weather (the browser never calls the weather
 * API), shows the chosen municipality in a one-line chip, and lets the visitor
 * switch municipality in an accessible listbox dropdown (a bottom sheet on
 * small screens). The choice is remembered in localStorage. If no weather is
 * available the chip is removed from the page entirely.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { fetchWithTimeout } from './fetch_timeout';

const STORAGE_KEY = 'itour_weather_location';

/** A slow /weather answer removes the chip instead of leaving its skeleton showing. */
const WEATHER_TIMEOUT_MS = 10000;

/**
 * Reads the remembered municipality key; blocked storage just means "none".
 */
function readSavedLocation() {
    try {
        return window.localStorage.getItem(STORAGE_KEY);
    } catch (objError) {
        return null;
    }
}

/**
 * Remembers the chosen municipality key.
 */
function saveLocation(strKey) {
    try {
        window.localStorage.setItem(STORAGE_KEY, strKey);
    } catch (objError) {
        // Storage blocked: the default is used next visit.
    }
}

/**
 * Wires the weather chip and its dropdown.
 */
export function initWeatherChip() {
    const objRoot = document.querySelector('[data-weather-chip]');

    if (!objRoot) {
        return;
    }

    const find = (strName) => objRoot.querySelector(`[data-weather-${strName}]`);
    const objSkeleton = find('skeleton');
    const objButton = find('button');
    const objPanel = find('panel');
    const objBackdrop = find('backdrop');
    const objList = find('list');
    const objIcon = find('icon');
    let arrLocations = [];
    let strSelected = '';
    let intActive = 0;

    // Weather is a nice-to-have: with no data the chip simply disappears.
    const removeChip = () => objRoot.remove();

    const safeIcon = (strIcon) => (/^ti-[a-z0-9-]+$/.test(strIcon) ? strIcon : 'ti-cloud');

    const selectedLocation = () => arrLocations.find((objLocation) => objLocation.key === strSelected) ?? arrLocations[0];

    // Paints the chip and the dropdown's detail block for the selected place.
    const renderSelected = () => {
        const objLocation = selectedLocation();

        objIcon.className = `ti ${safeIcon(objLocation.icon)} text-base text-accent-300`;
        objIcon.setAttribute('aria-label', objLocation.label);
        find('temperature').textContent = String(objLocation.temperature);

        // No note for an unmatched condition: hide the text and its "·" separator.
        const strNote = typeof objLocation.note === 'string' ? objLocation.note : '';

        find('note').textContent = strNote;
        find('note').hidden = strNote === '';
        // The server marks an advisory note as a warning: amber text.
        find('note').classList.toggle('text-amber-300', objLocation.noteTone === 'warning');
        find('note-separator').hidden = strNote === '';
        find('place').textContent = objLocation.shortName;
        find('sunrise').textContent = objLocation.sunrise;
        find('detail-name').textContent = `${objLocation.name} · ${objLocation.label}`;
        find('detail-humidity').textContent = `${objLocation.humidity}%`;
        find('detail-wind').textContent = `${objLocation.windSpeed} km/h`;
    };

    // Builds the 11 option rows: name left; check mark, temperature and icon right.
    const renderOptions = () => {
        objList.replaceChildren();

        arrLocations.forEach((objLocation, intIndex) => {
            const objOption = document.createElement('li');
            const blnSelected = objLocation.key === selectedLocation().key;
            const objName = document.createElement('span');
            const objRight = document.createElement('span');
            const objCheck = document.createElement('i');
            const objTemp = document.createElement('span');
            const objOptionIcon = document.createElement('i');

            objOption.id = `weather-option-${objLocation.key}`;
            objOption.setAttribute('role', 'option');
            objOption.setAttribute('aria-selected', String(blnSelected));
            objOption.dataset.index = String(intIndex);
            objOption.className = 'flex cursor-pointer items-center justify-between gap-3 px-4 py-1.5 text-sm hover:bg-white/10 sm:py-2';

            objName.className = blnSelected ? 'font-semibold' : '';
            objName.textContent = objLocation.name;

            objRight.className = 'flex items-center gap-2 text-white/90';
            objCheck.className = `ti ti-check text-accent-300 ${blnSelected ? '' : 'invisible'}`;
            objCheck.setAttribute('aria-hidden', 'true');
            objTemp.textContent = `${objLocation.temperature}°C`;
            objOptionIcon.className = `ti ${safeIcon(objLocation.icon)} text-base`;
            objOptionIcon.setAttribute('role', 'img');
            objOptionIcon.setAttribute('aria-label', objLocation.label);

            objRight.append(objCheck, objTemp, objOptionIcon);
            objOption.append(objName, objRight);
            objList.append(objOption);
        });
    };

    // Highlights the keyboard-active row and tells assistive tech about it.
    const markActive = () => {
        Array.from(objList.children).forEach((objOption, intIndex) => {
            objOption.classList.toggle('bg-white/10', intIndex === intActive);
        });
        objList.setAttribute('aria-activedescendant', arrLocations[intActive] ? `weather-option-${arrLocations[intActive].key}` : '');
        
    };

    const isOpen = () => !objPanel.hidden;

    const open = () => {
        intActive = Math.max(0, arrLocations.findIndex((objLocation) => objLocation.key === selectedLocation().key));
        objPanel.hidden = false;
        objBackdrop.hidden = false;
        objButton.setAttribute('aria-expanded', 'true');
        markActive();
        objList.focus();
    };

    const close = (blnReturnFocus = true) => {
        objPanel.hidden = true;
        objBackdrop.hidden = true;
        objButton.setAttribute('aria-expanded', 'false');

        if (blnReturnFocus) objButton.focus();
    };

    const choose = (intIndex) => {
        strSelected = arrLocations[intIndex].key;
        saveLocation(strSelected);
        renderSelected();
        renderOptions();
        close();
    };

    objButton.addEventListener('click', () => (isOpen() ? close() : open()));
    objBackdrop.addEventListener('click', () => close());
    find('close').addEventListener('click', () => close());

    objList.addEventListener('click', (objEvent) => {
        const objOption = objEvent.target.closest('[role="option"]');

        if (objOption) choose(Number(objOption.dataset.index));
    });

    // Enter / Space / ArrowDown on the chip also open the list.
    objButton.addEventListener('keydown', (objEvent) => {
        if (objEvent.key === 'ArrowDown' && !isOpen()) {
            objEvent.preventDefault();
            open();
        }
    });

    objList.addEventListener('keydown', (objEvent) => {
        const intLast = arrLocations.length - 1;

        switch (objEvent.key) {
            case 'ArrowDown':
                objEvent.preventDefault();
                intActive = Math.min(intActive + 1, intLast);
                markActive();
                break;
            case 'ArrowUp':
                objEvent.preventDefault();
                intActive = Math.max(intActive - 1, 0);
                markActive();
                break;
            case 'Home':
                objEvent.preventDefault();
                intActive = 0;
                markActive();
                break;
            case 'End':
                objEvent.preventDefault();
                intActive = intLast;
                markActive();
                break;
            case 'Enter':
            case ' ':
                objEvent.preventDefault();
                choose(intActive);
                break;
            case 'Tab':
                close(false);
                break;
            default:
                break;
        }
    });

    document.addEventListener('keydown', (objEvent) => {
        if (objEvent.key === 'Escape' && isOpen()) {
            objEvent.preventDefault();
            close();
        }
    });

    document.addEventListener('click', (objEvent) => {
        if (isOpen() && !objRoot.contains(objEvent.target)) close(false);
    });

    // Loads the batch once; any failure or empty result removes the chip.
    const load = async () => {
        try {
            const objResponse = await fetchWithTimeout(objRoot.dataset.weatherUrl, { headers: { Accept: 'application/json' } }, WEATHER_TIMEOUT_MS);

            if (!objResponse.ok) {
                removeChip();
                return;
            }

            const objData = await objResponse.json();

            if (!objData.available || !Array.isArray(objData.locations) || objData.locations.length === 0) {
                removeChip();
                return;
            }

            arrLocations = objData.locations;
            const strSaved = readSavedLocation();

            strSelected = arrLocations.some((objLocation) => objLocation.key === strSaved) ? strSaved : objData.defaultLocation;
            find('updated').textContent = `Updated ${objData.updatedAt}`;
            renderSelected();
            renderOptions();
            objSkeleton.remove();
            objButton.hidden = false;
        } catch (objError) {
            removeChip();
        }
    };

    load();
}
