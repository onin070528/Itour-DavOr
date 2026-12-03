/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: One-time build of the About section's province map from official
 * boundary data. Run it again only to refresh the map; the page never
 * downloads or converts anything at runtime.
 *
 *   1. Only when scripts/data/davao_oriental_adm3.geojson is missing, or with
 *      --refresh: downloads ONLY the admin level 3 layer (zip member
 *      phl_admin3.geojson, about 172 MB compressed) out of the HDX GeoJSON
 *      zip, using HTTP range requests, into a temporary folder outside the
 *      project; keeps the 11 Davao Oriental municipalities (adm2_pcode
 *      PH11025) in scripts/data/davao_oriental_adm3.geojson, not simplified
 *      (only the properties kept and coordinates rounded to 6 decimals,
 *      about 0.1 m); then deletes the temporary download.
 *   2. Simplifies the municipalities with mapshaper (shared borders stay
 *      aligned), finds a label point inside each one, and writes
 *      resources/svg/davao_oriental_map.svg (must stay under 60 KB). The
 *      province is drawn alone: no neighbouring land and no sea.
 *
 * Data source: "Philippines - Subnational Administrative Boundaries"
 *   (HDX dataset id cod-ab-phl), COD-AB version v03, reviewed 2024-04-01;
 *   source: Philippine Statistics Authority (PSA) and National Mapping and
 *   Resource Information Authority (NAMRIA); published by OCHA Philippines / HDX.
 *   Dataset page: https://data.humdata.org/dataset/cod-ab-phl
 *   Download URL (GeoJSON zip, member phl_admin3.geojson):
 *   https://data.humdata.org/dataset/caf116df-f984-4deb-85ca-41b349d3f313/resource/0120c30e-ba8b-487d-83f5-a664eddd3a8e/download/phl_admin_boundaries.geojson.zip
 *   Downloaded: 2026-12-03. No HDX geoservice (FeatureServer) is published for
 *   this dataset, so the zip member is read with range requests instead.
 * License: CC BY-IGO 3.0 (Creative Commons Attribution for Intergovernmental
 *   Organisations), http://creativecommons.org/licenses/by/3.0/igo/legalcode.
 *   Attribution shown in the site footer:
 *   "Map boundaries: PSA and NAMRIA, via OCHA/HDX (CC BY-IGO)."
 *
 * Projection (also written on the <svg> as data-* attributes, so the page can
 * place landmark pins and labels with the same formula, see
 * App\Support\ProvinceMap):
 *   x = (lng - west) * kx * scale,  y = (north - lat) * scale,
 *   kx = cos(middle latitude). GeoJSON input is [lng, lat] (longitude first).
 *   The frame is wider on the west so pin labels fit beside the province.
 *
 * Tools: Node 22, mapshaper 0.8.17 (MPL-2.0) run through npx, version pinned.
 * Usage: node scripts/build_province_map.mjs [--refresh] [--temp <folder>]
 *
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { spawnSync } from 'node:child_process';
import { createReadStream, createWriteStream, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { Readable } from 'node:stream';
import { pipeline } from 'node:stream/promises';
import { fileURLToPath } from 'node:url';
import { createInflateRaw } from 'node:zlib';

const ZIP_URL = 'https://data.humdata.org/dataset/caf116df-f984-4deb-85ca-41b349d3f313/resource/0120c30e-ba8b-487d-83f5-a664eddd3a8e/download/phl_admin_boundaries.geojson.zip';
const ZIP_MEMBER = 'phl_admin3.geojson';
const PROVINCE_PCODE = 'PH11025';
const EXPECTED_MUNICIPALITIES = 11;
const MAPSHAPER = 'mapshaper@0.8.17';
const SIMPLIFY_PERCENT = '2.5%';
// Frame margins in degrees around the province: [west, south, east, north].
const FRAME_MARGINS = [0.3, 0.1, 0.1, 0.1];
const VIEW_HEIGHT = 1000;
const MAX_SVG_BYTES = 60 * 1024;
const USER_AGENT = 'itour-build-script';
const KEPT_PROPERTIES = ['adm3_name', 'adm3_pcode', 'adm2_name', 'adm2_pcode', 'adm1_name', 'adm1_pcode', 'version', 'valid_on'];

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const DATA_DIR = join(ROOT, 'scripts', 'data');
const PROVINCE_FILE = join(DATA_DIR, 'davao_oriental_adm3.geojson');
const SVG_FILE = join(ROOT, 'resources', 'svg', 'davao_oriental_map.svg');

/**
 * Bytes start..end (inclusive) of the remote zip.
 */
async function fetchRange(intStart, intEnd) {
    const objResponse = await fetch(ZIP_URL, { headers: { 'User-Agent': USER_AGENT, Range: `bytes=${intStart}-${intEnd}` } });

    if (objResponse.status !== 206) {
        throw new Error(`Range request refused (HTTP ${objResponse.status}).`);
    }

    return Buffer.from(await objResponse.arrayBuffer());
}

/**
 * Where the member's compressed bytes start, and how many there are, read
 * from the zip's central directory (zip64 aware).
 */
async function locateMember() {
    const objHead = await fetch(ZIP_URL, { headers: { 'User-Agent': USER_AGENT, Range: 'bytes=0-0' } });
    const intTotal = Number(objHead.headers.get('content-range').split('/').pop());
    await objHead.arrayBuffer();

    const bufTail = await fetchRange(Math.max(0, intTotal - 65536), intTotal - 1);
    const intEnd = bufTail.lastIndexOf(Buffer.from('PK\x05\x06', 'latin1'));
    let intDirSize = bufTail.readUInt32LE(intEnd + 12);
    let intDirOffset = bufTail.readUInt32LE(intEnd + 16);
    const intLocator = bufTail.lastIndexOf(Buffer.from('PK\x06\x07', 'latin1'));

    if (intLocator !== -1) {
        const intRecord = Number(bufTail.readBigUInt64LE(intLocator + 8));
        const bufRecord = await fetchRange(intRecord, intRecord + 55);
        intDirSize = Number(bufRecord.readBigUInt64LE(40));
        intDirOffset = Number(bufRecord.readBigUInt64LE(48));
    }

    const bufDir = await fetchRange(intDirOffset, intDirOffset + intDirSize - 1);
    let intPos = 0;

    while (bufDir.readUInt32LE(intPos) === 0x02014b50) {
        const intMethod = bufDir.readUInt16LE(intPos + 10);
        let intCompressed = bufDir.readUInt32LE(intPos + 20);
        let intUncompressed = bufDir.readUInt32LE(intPos + 24);
        const intNameLength = bufDir.readUInt16LE(intPos + 28);
        const intExtraLength = bufDir.readUInt16LE(intPos + 30);
        const intCommentLength = bufDir.readUInt16LE(intPos + 32);
        let intLocalOffset = bufDir.readUInt32LE(intPos + 42);
        const strName = bufDir.toString('utf8', intPos + 46, intPos + 46 + intNameLength);
        const bufExtra = bufDir.subarray(intPos + 46 + intNameLength, intPos + 46 + intNameLength + intExtraLength);

        // Zip64: the real sizes and offset are in extra field 0x0001.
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

/**
 * Downloads the member's compressed bytes to a temporary file.
 */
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

/**
 * [west, south, east, north] of any GeoJSON geometry ([lng, lat] pairs).
 */
function boundsOf(objGeometry) {
    const arrBounds = [Infinity, Infinity, -Infinity, -Infinity];
    const fnWalk = (arrItem) => {
        if (typeof arrItem[0] === 'number') {
            arrBounds[0] = Math.min(arrBounds[0], arrItem[0]);
            arrBounds[1] = Math.min(arrBounds[1], arrItem[1]);
            arrBounds[2] = Math.max(arrBounds[2], arrItem[0]);
            arrBounds[3] = Math.max(arrBounds[3], arrItem[1]);
        } else {
            arrItem.forEach(fnWalk);
        }
    };
    fnWalk(objGeometry.coordinates);

    return arrBounds;
}

/**
 * One pass over the inflated layer (one feature per line), keeping the
 * province's municipalities.
 */
async function filterLayer(strTempFile) {
    const arrProvince = [];
    const objLines = createInterface({ input: createReadStream(strTempFile).pipe(createInflateRaw()), crlfDelay: Infinity });

    for await (const strLine of objLines) {
        if (!strLine.startsWith('{"type":"Feature"') || !strLine.includes(`"adm2_pcode":"${PROVINCE_PCODE}"`)) {
            continue;
        }
        const objFeature = JSON.parse(strLine.replace(/,\s*$/, ''));
        const objProperties = Object.fromEntries(KEPT_PROPERTIES.map((strKey) => [strKey, objFeature.properties[strKey] ?? null]));
        arrProvince.push({ type: 'Feature', properties: objProperties, geometry: objFeature.geometry });
    }

    return arrProvince;
}

/**
 * Downloads and filters the official layer into scripts/data, deleting the
 * temporary download afterwards.
 */
async function refreshProvinceFile(strTempParent) {
    mkdirSync(strTempParent, { recursive: true });
    const strWorkDir = mkdtempSync(join(strTempParent, 'itour-map-'));
    const strTempFile = join(strWorkDir, `${ZIP_MEMBER}.deflate`);

    try {
        await downloadMember(strTempFile);
        const arrProvince = await filterLayer(strTempFile);

        if (arrProvince.length !== EXPECTED_MUNICIPALITIES) {
            throw new Error(`Expected ${EXPECTED_MUNICIPALITIES} municipalities, found ${arrProvince.length}.`);
        }

        mkdirSync(DATA_DIR, { recursive: true });
        const fnRound = (_strKey, mixValue) => (typeof mixValue === 'number' ? Math.round(mixValue * 1e6) / 1e6 : mixValue);
        writeFileSync(PROVINCE_FILE, JSON.stringify({ type: 'FeatureCollection', name: 'davao_oriental_adm3', features: arrProvince }, fnRound));
    } finally {
        // The large download never stays: the temporary folder is always removed.
        rmSync(strWorkDir, { recursive: true, force: true });
    }
}

/**
 * Runs the pinned mapshaper through npx.
 */
function runMapshaper(arrArgs) {
    const strCommand = ['npx', '--yes', MAPSHAPER, ...arrArgs].map((strPart) => (/[\s"]/.test(strPart) ? `"${strPart}"` : strPart)).join(' ');
    const objResult = spawnSync(strCommand, { shell: true, stdio: 'inherit' });

    if (objResult.status !== 0) {
        throw new Error('mapshaper failed.');
    }
}

/**
 * SVG path data for a Polygon/MultiPolygon in projected coordinates
 * (absolute start, relative steps, one decimal).
 */
function pathOf(objGeometry, fnProject) {
    const arrPolygons = objGeometry.type === 'Polygon' ? [objGeometry.coordinates] : objGeometry.coordinates;
    const arrParts = [];

    for (const arrPolygon of arrPolygons) {
        for (const arrRing of arrPolygon) {
            let arrPrevious = null;
            let strRing = '';
            for (const arrPoint of arrRing.slice(0, -1)) {
                const [fltX, fltY] = fnProject(arrPoint).map((fltValue) => Math.round(fltValue * 10));
                if (arrPrevious === null) {
                    strRing += `M${fltX / 10} ${fltY / 10}`;
                } else if (fltX !== arrPrevious[0] || fltY !== arrPrevious[1]) {
                    strRing += `l${(fltX - arrPrevious[0]) / 10} ${(fltY - arrPrevious[1]) / 10}`;
                }
                arrPrevious = [fltX, fltY];
            }
            arrParts.push(`${strRing}z`);
        }
    }

    return arrParts.join('').replace(/ -/g, '-');
}

function escapeXml(strValue) {
    return String(strValue).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

async function main() {
    const intTempFlag = process.argv.indexOf('--temp');
    const strTempParent = intTempFlag !== -1 ? process.argv[intTempFlag + 1] : tmpdir();

    if (process.argv.includes('--refresh') || !existsSync(PROVINCE_FILE)) {
        await refreshProvinceFile(strTempParent);
    } else {
        console.log(`Using the saved official file ${PROVINCE_FILE} (pass --refresh to download it again).`);
    }

    const objSource = JSON.parse(readFileSync(PROVINCE_FILE, 'utf8'));
    if (objSource.features.length !== EXPECTED_MUNICIPALITIES) {
        throw new Error(`Expected ${EXPECTED_MUNICIPALITIES} municipalities in ${PROVINCE_FILE}.`);
    }

    // Map frame: the province's bounds plus the margins.
    const arrBounds = objSource.features.map((objFeature) => boundsOf(objFeature.geometry)).reduce((arrA, arrB) => [
        Math.min(arrA[0], arrB[0]), Math.min(arrA[1], arrB[1]), Math.max(arrA[2], arrB[2]), Math.max(arrA[3], arrB[3]),
    ]);
    const fltWest = arrBounds[0] - FRAME_MARGINS[0];
    const fltSouth = arrBounds[1] - FRAME_MARGINS[1];
    const fltEast = arrBounds[2] + FRAME_MARGINS[2];
    const fltNorth = arrBounds[3] + FRAME_MARGINS[3];

    const strWorkDir = mkdtempSync(join(tmpdir(), 'itour-map-build-'));

    try {
        const strProvinceOut = join(strWorkDir, 'province.json');
        const strLabelsOut = join(strWorkDir, 'labels.json');
        runMapshaper(['-i', PROVINCE_FILE, '-simplify', SIMPLIFY_PERCENT, 'keep-shapes', '-o', strProvinceOut, 'format=geojson', 'precision=0.00001']);
        runMapshaper(['-i', strProvinceOut, '-points', 'inner', '-o', strLabelsOut, 'format=geojson', 'precision=0.00001']);

        // Projection: equirectangular, scaled so the frame is VIEW_HEIGHT units tall.
        const fltKx = Math.cos(((fltNorth + fltSouth) / 2) * Math.PI / 180);
        const fltScale = VIEW_HEIGHT / (fltNorth - fltSouth);
        const fnProject = ([fltLng, fltLat]) => [(fltLng - fltWest) * fltKx * fltScale, (fltNorth - fltLat) * fltScale];
        const fltWidth = Math.round((fltEast - fltWest) * fltKx * fltScale * 10) / 10;

        const objProvince = JSON.parse(readFileSync(strProvinceOut, 'utf8'));
        const objLabels = JSON.parse(readFileSync(strLabelsOut, 'utf8'));
        const objLabelByCode = Object.fromEntries(objLabels.features.map((objPoint) => [objPoint.properties.adm3_pcode, fnProject(objPoint.geometry.coordinates)]));

        const arrLines = [
            `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${fltWidth} ${VIEW_HEIGHT}" data-west="${fltWest.toFixed(6)}" data-north="${fltNorth.toFixed(6)}" data-kx="${fltKx.toFixed(8)}" data-scale="${fltScale.toFixed(6)}" data-source="PSA and NAMRIA via OCHA/HDX cod-ab-phl v03 (CC BY-IGO)">`,
        ];
        for (const objFeature of [...objProvince.features].sort((objA, objB) => objA.properties.adm3_pcode.localeCompare(objB.properties.adm3_pcode))) {
            const strCode = objFeature.properties.adm3_pcode;
            const [fltLabelX, fltLabelY] = objLabelByCode[strCode];
            arrLines.push(`<path data-role="municipality" data-pcode="${escapeXml(strCode)}" data-name="${escapeXml(objFeature.properties.adm3_name)}" data-label-x="${fltLabelX.toFixed(1)}" data-label-y="${fltLabelY.toFixed(1)}" d="${pathOf(objFeature.geometry, fnProject)}"/>`);
        }
        arrLines.push('</svg>');

        mkdirSync(dirname(SVG_FILE), { recursive: true });
        writeFileSync(SVG_FILE, `${arrLines.join('\n')}\n`);
        const intBytes = statSync(SVG_FILE).size;
        console.log(`Wrote ${SVG_FILE}: ${(intBytes / 1024).toFixed(1)} KB.`);

        if (intBytes > MAX_SVG_BYTES) {
            throw new Error('The SVG is over 60 KB; lower SIMPLIFY_PERCENT.');
        }
    } finally {
        rmSync(strWorkDir, { recursive: true, force: true });
    }
}

main().catch((errBuild) => {
    console.error(errBuild.message);
    process.exit(1);
});
