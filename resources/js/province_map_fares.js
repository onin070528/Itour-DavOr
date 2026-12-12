/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Hover (or keyboard focus) on a municipality of the landing-page
 * province map shows its minimum fare notice. Clicking still opens Explore
 * for that municipality, where the full notice is shown. Data comes from
 * config/municipality_fares.php through #municipality-fare-data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

const BASIS_LABELS = {
    reported: 'Reported notice',
    dated: 'Older source',
    partial: 'Partial pricing',
};

function textElement(strTag, strText, strClass) {
    const element = document.createElement(strTag);
    element.textContent = strText;
    element.className = strClass;

    return element;
}

export function initProvinceMapFares() {
    const figure = document.querySelector('[data-province-map]');
    const dataEl = document.getElementById('municipality-fare-data');

    if (!figure || !dataEl) {
        return;
    }

    let objFares;
    let strCheckedOn;

    try {
        const objData = JSON.parse(dataEl.textContent);
        objFares = objData.fares;
        strCheckedOn = objData.checkedOn;
    } catch (error) {
        console.error('[province-map-fares] fare data unreadable:', error);

        return;
    }

    const tooltip = document.createElement('div');
    tooltip.setAttribute('role', 'tooltip');
    tooltip.hidden = true;
    tooltip.className = 'pointer-events-none absolute z-20 w-60 rounded-md border border-sand-200 bg-sand-0 p-3 text-left shadow-lg';
    figure.classList.add('relative');
    figure.appendChild(tooltip);

    function show(link, clientX, clientY) {
        const strName = link.dataset.munName;
        const objFare = objFares[strName];

        tooltip.replaceChildren(textElement('p', strName, 'text-sm font-semibold text-sand-900'));

        if (objFare) {
            tooltip.appendChild(textElement('p', `Minimum fare: ${objFare.minimum_fare}`, 'mt-1 text-sm font-semibold text-primary-700'));
            tooltip.appendChild(textElement('p', `${BASIS_LABELS[objFare.basis] ?? 'Notice'} · ${objFare.mode}`, 'text-xs text-sand-600'));
            tooltip.appendChild(textElement('p', `Checked ${strCheckedOn}`, 'text-[10px] text-sand-400'));
        } else {
            tooltip.appendChild(textElement('p', 'No fare information yet.', 'text-xs text-sand-600'));
        }

        tooltip.appendChild(textElement('p', 'Click to explore and see the fare notice', 'mt-1 text-xs font-semibold text-primary-700'));
        tooltip.hidden = false;
        place(clientX, clientY);
    }

    /** Keeps the tooltip beside the pointer and inside the figure. */
    function place(clientX, clientY) {
        const box = figure.getBoundingClientRect();
        const intLeft = Math.min(Math.max(clientX - box.left + 14, 0), Math.max(box.width - tooltip.offsetWidth, 0));
        const intTop = Math.min(Math.max(clientY - box.top + 14, 0), Math.max(box.height - tooltip.offsetHeight, 0));

        tooltip.style.left = `${intLeft}px`;
        tooltip.style.top = `${intTop}px`;
    }

    figure.querySelectorAll('a[data-mun-name]').forEach((link) => {
        link.addEventListener('pointerenter', (event) => show(link, event.clientX, event.clientY));
        link.addEventListener('pointermove', (event) => place(event.clientX, event.clientY));
        link.addEventListener('pointerleave', () => { tooltip.hidden = true; });
        link.addEventListener('focus', () => {
            const box = link.getBoundingClientRect();
            show(link, box.left + (box.width / 2), box.top + (box.height / 2));
        });
        link.addEventListener('blur', () => { tooltip.hidden = true; });
    });
}
