/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: One-time build of one approximate map point per barangay of
 * Davao Oriental, used by the listing form map picker (choosing a barangay
 * zooms the map there and drops the pin; the user can drag it to the exact
 * spot). Reads ONLY the admin level 4 (barangay) layer, phl_admin4.geojson,
 * out of the HDX GeoJSON zip using HTTP range requests, into a temporary
 * folder outside the project; keeps the barangays of Davao Oriental
 * (adm2_name); for each one finds a point inside
 * its largest polygon; writes public/data/davao_oriental_barangays.json and
 * deletes the temporary download. Coordinates are decimal degrees written
 * as {lat, lng}; the project stores latitude and longitude separately.
 * The same pass also writes the barangay outlines, simplified (Douglas-
 * Peucker, about 33 m, coordinates rounded to 5 decimals) to
 * public/data/davao_oriental_barangays.geojson so a barangay can be clicked
 * on the picker map. GeoJSON order is [longitude, latitude].
 *
 * Data source: "Philippines - Subnational Administrative Boundaries"
 *   (HDX dataset cod-ab-phl), PSA and NAMRIA, published by OCHA Philippines.
 *   Same dataset as build_province_map.mjs.
 *   https://data.humdata.org/dataset/cod-ab-phl
 * License: CC BY-IGO 3.0, attribution in the site footer:
 *   "Map boundaries: PSA and NAMRIA, via OCHA/HDX (CC BY-IGO)."
 *
 * Usage: node scripts/build_barangay_points.mjs [--temp <folder>]
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { createReadStream, createWriteStream, mkdirSync, mkdtempSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createInterface } from 'node:readline';
import { Readable } from 'node:stream';
import { pipeline } from 'node:stream/promises';
import { createInflateRaw } from 'node:zlib';

const ZIP_URL = 'https://data.humdata.org/dataset/caf116df-f984-4deb-85ca-41b349d3f313/resource/42c38758-4f07-4b97-9e28-c498c68b8fa0/download/phl_admin_boundaries.geojson.zip';
const ZIP_MEMBER = 'phl_admin4.geojson';
const USER_AGENT = 'itour-build-script';
// The 2026 release names places with PHL.* codes; the old PSGC-style codes (PH1102509 ...) are kept in *_srcid.
const PROVINCE_NAME = 'Davao Oriental';

async function fetchRange(intStart, intEnd) {
    const objResponse = await fetch(ZIP_URL, { headers: { 'User-Agent': USER_AGENT, Range: `bytes=${intStart}-${intEnd}` } });

    if (objResponse.status !== 206) {
        throw new Error(`Range request refused (HTTP ${objResponse.status}).`);
    }

    return Buffer.from(await objResponse.arrayBuffer());
}

/** Finds the member in the zip's central directory (zip64 aware). */
async function locateMember() {
    const objHead = await fetch(ZIP_URL, { headers: { 'User-Agent': USER_AGENT, Range: 'bytes=0-0' } });
    const intTotal = Number(objHead.headers.get('content-range').split('/').pop());
    const bufTail = await fetchRange(Math.max(0, intTotal - 65536), intTotal - 1);
    const intEnd = bufTail.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
    const intLocator = bufTail.lastIndexOf(Buffer.from([0x50, 0x4b, 0x06, 0x07]));
    let intDirOffset = bufTail.readUInt32LE(intEnd + 16);
    let intDirSize = bufTail.readUInt32LE(intEnd + 12);

    if (intDirOffset === 0xffffffff && intLocator >= 0) {
        const intRecord = Number(bufTail.readBigUInt64LE(intLocator + 8));
        const bufRecord = await fetchRange(intRecord, intRecord + 55);
        intDirOffset = Number(bufRecord.readBigUInt64LE(48));
        intDirSize = Number(bufRecord.readBigUInt64LE(40));
    }

    const bufDir = await fetchRange(intDirOffset, intDirOffset + intDirSize - 1);

    for (let intPos = 0; bufDir.readUInt32LE(intPos) === 0x02014b50;) {
        const intMethod = bufDir.readUInt16LE(intPos + 10);
        let intCompressed = bufDir.readUInt32LE(intPos + 20);
        let intUncompressed = bufDir.readUInt32LE(intPos + 24);
        const intNameLength = bufDir.readUInt16LE(intPos + 28);
        const intExtraLength = bufDir.readUInt16LE(intPos + 30);
        const intCommentLength = bufDir.readUInt16LE(intPos + 32);
        let intLocalOffset = bufDir.readUInt32LE(intPos + 42);
        const strName = bufDir.subarray(intPos + 46, intPos + 46 + intNameLength).toString();
        const bufExtra = bufDir.subarray(intPos + 46 + intNameLength, intPos + 46 + intNameLength + intExtraLength);

        for (let intE = 0; intE + 4 <= bufExtra.length;) {
            const intId = bufExtra.readUInt16LE(intE);
            const intLength = bufExtra.readUInt16LE(intE + 2);

            if (intId === 1) {
                let intAt = intE + 4;
                if (intUncompressed === 0xffffffff) { intUncompressed = Number(bufExtra.readBigUInt64LE(intAt)); intAt += 8; }
                if (intCompressed === 0xffffffff) { intCompressed = Number(bufExtra.readBigUInt64LE(intAt)); intAt += 8; }
                if (intLocalOffset === 0xffffffff) { intLocalOffset = Number(bufExtra.readBigUInt64LE(intAt)); }
            }

            intE += 4 + intLength;
        }

        if (strName === ZIP_MEMBER) {
            if (intMethod !== 8) {
                throw new Error('Unexpected compression method.');
            }

            const bufLocal = await fetchRange(intLocalOffset, intLocalOffset + 29);
            const intDataStart = intLocalOffset + 30 + bufLocal.readUInt16LE(26) + bufLocal.readUInt16LE(28);

            return { intDataStart, intCompressed, intUncompressed };
        }

        intPos += 46 + intNameLength + intExtraLength + intCommentLength;
    }

    throw new Error(`${ZIP_MEMBER} not found in the zip.`);
}

async function downloadMember(strTempFile) {
    const { intDataStart, intCompressed, intUncompressed } = await locateMember();
    console.log(`Downloading ${ZIP_MEMBER}: ${(intCompressed / 1e6).toFixed(1)} MB compressed, ${(intUncompressed / 1e6).toFixed(1)} MB uncompressed.`);

    const objResponse = await fetch(ZIP_URL, { headers: { 'User-Agent': USER_AGENT, Range: `bytes=${intDataStart}-${intDataStart + intCompressed - 1}` } });

    if (objResponse.status !== 206) {
        throw new Error(`Range request refused (HTTP ${objResponse.status}).`);
    }

    await pipeline(Readable.fromWeb(objResponse.body), createWriteStream(strTempFile));

    if (statSync(strTempFile).size !== intCompressed) {
        throw new Error('The download is incomplete.');
    }
}

const TOLERANCE_DEGREES = 0.0003;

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

/** Douglas-Peucker, iterative. */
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

function simplifyRing(arrRing) {
    const arrSimple = simplify(arrRing, TOLERANCE_DEGREES).map((arrPoint) => [Number(arrPoint[0].toFixed(5)), Number(arrPoint[1].toFixed(5))]);

    return arrSimple.length >= 4 ? arrSimple : null;
}

function isPointInRing(fltLng, fltLat, arrRing) {
    let blnInside = false;

    for (let intI = 0, intJ = arrRing.length - 1; intI < arrRing.length; intJ = intI++) {
        const blnCrosses = (arrRing[intI][1] > fltLat) !== (arrRing[intJ][1] > fltLat)
            && fltLng < ((arrRing[intJ][0] - arrRing[intI][0]) * (fltLat - arrRing[intI][1])) / (arrRing[intJ][1] - arrRing[intI][1]) + arrRing[intI][0];

        if (blnCrosses) {
            blnInside = !blnInside;
        }
    }

    return blnInside;
}

function ringArea(arrRing) {
    let fltArea = 0;

    for (let intI = 0, intJ = arrRing.length - 1; intI < arrRing.length; intJ = intI++) {
        fltArea += (arrRing[intJ][0] * arrRing[intI][1]) - (arrRing[intI][0] * arrRing[intJ][1]);
    }

    return fltArea / 2;
}

/** Area-weighted centroid of the outer ring; if it falls outside, the inside grid point nearest to it. */
function pointInside(arrPolygon) {
    const arrOuter = arrPolygon[0];
    const fltArea = ringArea(arrOuter);
    let fltX = 0;
    let fltY = 0;

    for (let intI = 0, intJ = arrOuter.length - 1; intI < arrOuter.length; intJ = intI++) {
        const fltCross = (arrOuter[intJ][0] * arrOuter[intI][1]) - (arrOuter[intI][0] * arrOuter[intJ][1]);
        fltX += (arrOuter[intJ][0] + arrOuter[intI][0]) * fltCross;
        fltY += (arrOuter[intJ][1] + arrOuter[intI][1]) * fltCross;
    }

    const arrCentroid = [fltX / (6 * fltArea), fltY / (6 * fltArea)];
    const fnInside = (fltLng, fltLat) => isPointInRing(fltLng, fltLat, arrOuter) && !arrPolygon.slice(1).some((arrHole) => isPointInRing(fltLng, fltLat, arrHole));

    if (fnInside(arrCentroid[0], arrCentroid[1])) {
        return arrCentroid;
    }

    const arrLngs = arrOuter.map((arrPoint) => arrPoint[0]);
    const arrLats = arrOuter.map((arrPoint) => arrPoint[1]);
    const fltMinLng = Math.min(...arrLngs);
    const fltMaxLng = Math.max(...arrLngs);
    const fltMinLat = Math.min(...arrLats);
    const fltMaxLat = Math.max(...arrLats);
    let arrBest = null;
    let fltBest = Infinity;

    for (let intX = 1; intX < 60; intX++) {
        for (let intY = 1; intY < 60; intY++) {
            const fltLng = fltMinLng + ((fltMaxLng - fltMinLng) * intX) / 60;
            const fltLat = fltMinLat + ((fltMaxLat - fltMinLat) * intY) / 60;
            const fltDistance = ((fltLng - arrCentroid[0]) ** 2) + ((fltLat - arrCentroid[1]) ** 2);

            if (fltDistance < fltBest && fnInside(fltLng, fltLat)) {
                fltBest = fltDistance;
                arrBest = [fltLng, fltLat];
            }
        }
    }

    return arrBest ?? arrOuter[0];
}

async function filterLayer(strTempFile) {
    const arrResult = [];
    const arrFeatures = [];
    const objLines = createInterface({ input: createReadStream(strTempFile).pipe(createInflateRaw()), crlfDelay: Infinity });
    let blnShown = false;

    for await (const strLine of objLines) {
        const strTrimmed = strLine.trim().replace(/,$/, '');

        if (!strTrimmed.startsWith('{"type":"Feature"') && !strTrimmed.startsWith('{ "type": "Feature"')) {
            continue;
        }

        const objFeature = JSON.parse(strTrimmed);
        const objProps = objFeature.properties;

        if (!blnShown) {
            console.log('Sample properties:', Object.keys(objProps).join(', '));
            blnShown = true;
        }

        if (objProps.adm2_name !== PROVINCE_NAME) {
            continue;
        }

        const arrPolygons = objFeature.geometry.type === 'Polygon' ? [objFeature.geometry.coordinates] : objFeature.geometry.coordinates;
        const arrLargest = arrPolygons.reduce((arrA, arrB) => (Math.abs(ringArea(arrB[0])) > Math.abs(ringArea(arrA[0])) ? arrB : arrA));
        const [fltLng, fltLat] = pointInside(arrLargest);

        arrFeatures.push({
            type: 'Feature',
            properties: { name: objProps.adm4_name, municipality: objProps.adm3_name },
            geometry: {
                type: 'MultiPolygon',
                coordinates: arrPolygons
                    .map((arrRings) => arrRings.map(simplifyRing).filter((arrRing) => arrRing !== null))
                    .filter((arrRings) => arrRings.length > 0),
            },
        });

        arrResult.push({
            municipality: objProps.adm3_name,
            municipalityPcode: objProps.adm3_srcid,
            name: objProps.adm4_name,
            pcode: objProps.adm4_srcid,
            lat: Number(fltLat.toFixed(5)),
            lng: Number(fltLng.toFixed(5)),
        });
    }

    return { arrResult, arrFeatures };
}

const intTempArg = process.argv.indexOf('--temp');
const strTempDir = mkdtempSync(join(intTempArg > -1 ? process.argv[intTempArg + 1] : tmpdir(), 'itour-adm4-'));
const strTempFile = join(strTempDir, 'phl_admin4.deflate');

try {
    await downloadMember(strTempFile);
    const { arrResult: arrBarangays, arrFeatures } = await filterLayer(strTempFile);
    arrBarangays.sort((objA, objB) => objA.municipality.localeCompare(objB.municipality) || objA.name.localeCompare(objB.name));

    mkdirSync('public/data', { recursive: true });
    writeFileSync('public/data/davao_oriental_barangays.json', JSON.stringify(arrBarangays));
    const strOutlines = JSON.stringify({ type: 'FeatureCollection', features: arrFeatures });
    writeFileSync('public/data/davao_oriental_barangays.geojson', strOutlines);
    console.log(`Barangay outlines: ${(strOutlines.length / 1024).toFixed(1)} KB.`);
    console.log(`${arrBarangays.length} barangays written to public/data/davao_oriental_barangays.json`);
} finally {
    if (!process.argv.includes('--keep')) {
        rmSync(strTempDir, { recursive: true, force: true });
    }
}
