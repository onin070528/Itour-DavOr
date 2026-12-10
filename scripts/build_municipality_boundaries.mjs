/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: One-time build of the small municipality boundary file used by
 * the listing form map picker (resources/js/location_picker.js). Reads the
 * official boundaries already in scripts/data/davao_oriental_adm3.geojson
 * (see build_province_map.mjs for the source and license), simplifies each
 * outline (Douglas-Peucker, about 90 m), rounds coordinates to 4 decimals
 * (about 11 m) and keeps only the municipality name. Output:
 * public/data/davao_oriental_municipalities.geojson. GeoJSON order is
 * [longitude, latitude].
 *
 * Usage: node scripts/build_municipality_boundaries.mjs
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

const TOLERANCE_DEGREES = 0.0008;
const DECIMALS = 4;

function squaredSegmentDistance(arrPoint, arrStart, arrEnd) {
    let fltX = arrStart[0];
    let fltY = arrStart[1];
    let fltDx = arrEnd[0] - fltX;
    let fltDy = arrEnd[1] - fltY;

    if (fltDx !== 0 || fltDy !== 0) {
        const fltT = ((arrPoint[0] - fltX) * fltDx + (arrPoint[1] - fltY) * fltDy) / (fltDx * fltDx + fltDy * fltDy);

        if (fltT > 1) {
            fltX = arrEnd[0];
            fltY = arrEnd[1];
        } else if (fltT > 0) {
            fltX += fltDx * fltT;
            fltY += fltDy * fltT;
        }
    }

    fltDx = arrPoint[0] - fltX;
    fltDy = arrPoint[1] - fltY;

    return fltDx * fltDx + fltDy * fltDy;
}

/** Douglas-Peucker, iterative (rings have tens of thousands of points). */
function simplify(arrPoints, fltTolerance) {
    const fltSquared = fltTolerance * fltTolerance;
    const arrKeep = new Uint8Array(arrPoints.length);
    const arrStack = [[0, arrPoints.length - 1]];
    arrKeep[0] = 1;
    arrKeep[arrPoints.length - 1] = 1;

    while (arrStack.length > 0) {
        const [intFirst, intLast] = arrStack.pop();
        let fltMax = fltSquared;
        let intIndex = -1;

        for (let intI = intFirst + 1; intI < intLast; intI++) {
            const fltDistance = squaredSegmentDistance(arrPoints[intI], arrPoints[intFirst], arrPoints[intLast]);

            if (fltDistance > fltMax) {
                fltMax = fltDistance;
                intIndex = intI;
            }
        }

        if (intIndex !== -1) {
            arrKeep[intIndex] = 1;
            arrStack.push([intFirst, intIndex], [intIndex, intLast]);
        }
    }

    return arrPoints.filter((arrPoint, intI) => arrKeep[intI] === 1);
}

function roundPoint(arrPoint) {
    return [Number(arrPoint[0].toFixed(DECIMALS)), Number(arrPoint[1].toFixed(DECIMALS))];
}

function simplifyRing(arrRing) {
    const arrSimple = simplify(arrRing, TOLERANCE_DEGREES).map(roundPoint);

    return arrSimple.length >= 4 ? arrSimple : null;
}

const objSource = JSON.parse(readFileSync('scripts/data/davao_oriental_adm3.geojson', 'utf8'));
const arrFeatures = objSource.features.map((objFeature) => {
    const arrPolygons = objFeature.geometry.type === 'Polygon' ? [objFeature.geometry.coordinates] : objFeature.geometry.coordinates;
    const arrOut = arrPolygons
        .map((arrRings) => arrRings.map(simplifyRing).filter((arrRing) => arrRing !== null))
        .filter((arrRings) => arrRings.length > 0);

    return {
        type: 'Feature',
        properties: { name: objFeature.properties.adm3_name },
        geometry: { type: 'MultiPolygon', coordinates: arrOut },
    };
});

mkdirSync('public/data', { recursive: true });
const strJson = JSON.stringify({ type: 'FeatureCollection', features: arrFeatures });
writeFileSync('public/data/davao_oriental_municipalities.geojson', strJson);
console.log(`${arrFeatures.length} municipalities, ${(strJson.length / 1024).toFixed(1)} KB`);
