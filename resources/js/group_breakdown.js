/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The calculations behind the "Group Breakdown" of both arrival
 * forms (public QR Check-in and establishment Record Arrival), kept free of
 * Alpine and the DOM so they can be tested on Node: a row's total, the
 * visitors assigned to an origin and the Not Specified remainder, the
 * per-group sums shown in the Registration Summary, the request payload,
 * the searchable option lists, and the +/- steppers. The server
 * (App\Support\ArrivalOrigins and App\Services\ArrivalRecorder) stays
 * authoritative.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** Upper bound per count, the same as ArrivalRecorder::MAX_COUNT. */
export const MAX_COUNT = 999;

/** The four DOT DTA-1 residence groups, in form order. */
export const BUCKETS = ['this_mun', 'other_mun', 'other_prov', 'foreign'];

/** Groups whose rows name a specific province or country. */
export const NAMED_BUCKETS = ['other_prov', 'foreign'];

/** A box's value as a whole number, or null when left blank. */
export function countOf(value) {
    if (value === '' || value === null || value === undefined) return null;
    const number = Number(value);
    return Number.isFinite(number) ? Math.trunc(number) : null;
}

/**
 * A row's total: the entered Total for a total-only row, else Male +
 * Female when either is known, else null (not specified).
 */
export function rowTotal(row) {
    if (row.totalOnly) return countOf(row.total);
    const male = countOf(row.male);
    const female = countOf(row.female);
    return male === null && female === null ? null : (male ?? 0) + (female ?? 0);
}

/** Visitors assigned to an origin: the sum of the known row totals. */
export function assignedCount(rows) {
    return rows.reduce((sum, row) => sum + (rowTotal(row) ?? 0), 0);
}

/** Visitors with a known origin but no male/female split (total-only rows). */
export function genderUnknownCount(rows) {
    return rows.filter((row) => row.totalOnly).reduce((sum, row) => sum + (countOf(row.total) ?? 0), 0);
}

/**
 * The live assignment line. Never blocks: an over-assigned breakdown is a
 * warning only, and it is saved as entered.
 *
 * @returns {{assigned: number, notSpecified: number, over: boolean, text: string, tone: string}}
 */
export function assignmentStatus(totalVisitors, rows) {
    const total = countOf(totalVisitors);
    const assigned = assignedCount(rows);

    if (total === null || total < 1) {
        return { assigned, notSpecified: 0, over: false, text: 'Enter Total Visitors first', tone: 'neutral' };
    }
    if (assigned > total) {
        return { assigned, notSpecified: 0, over: true, text: `${assigned} of ${total} assigned`, tone: 'warning' };
    }
    if (assigned === total) {
        return { assigned, notSpecified: 0, over: false, text: `${total} of ${total} visitors assigned ✓`, tone: 'success' };
    }

    const notSpecified = total - assigned;
    const text = assigned === 0
        ? `0 of ${total} assigned (${notSpecified} will be recorded as Not Specified)`
        : `${assigned} of ${total} assigned (${notSpecified} Not Specified)`;

    return { assigned, notSpecified, over: false, text, tone: 'neutral' };
}

/** Sum of the known values, or null when all are blank. */
function knownSum(values) {
    const known = values.filter((value) => value !== null);
    return known.length ? known.reduce((sum, value) => sum + value, 0) : null;
}

/**
 * Per-group sums, as the server stores them in the DTA-1 columns: a part is
 * the sum of the rows that gave it, or null when none did.
 */
export function bucketSums(rows) {
    const sums = {};
    BUCKETS.forEach((bucket) => {
        const bucketRows = rows.filter((row) => row.bucket === bucket);
        sums[bucket] = {
            male: knownSum(bucketRows.map((row) => (row.totalOnly ? null : countOf(row.male)))),
            female: knownSum(bucketRows.map((row) => (row.totalOnly ? null : countOf(row.female)))),
            total: knownSum(bucketRows.map((row) => rowTotal(row))),
        };
    });
    return sums;
}

/** Known Male and Female across every row (null when none given). */
export function sexSums(rows) {
    return {
        male: knownSum(rows.map((row) => (row.totalOnly ? null : countOf(row.male)))),
        female: knownSum(rows.map((row) => (row.totalOnly ? null : countOf(row.female)))),
    };
}

/**
 * The `origins` request field: only the active mode's counts are sent —
 * Male and Female for a split row, Total for a total-only row — so a
 * value hidden by switching modes is never saved by accident.
 */
export function originsPayload(rows) {
    return rows.map((row) => ({
        bucket: row.bucket,
        name: NAMED_BUCKETS.includes(row.bucket) ? (row.name || null) : null,
        male: row.totalOnly ? null : countOf(row.male),
        female: row.totalOnly ? null : countOf(row.female),
        total: row.totalOnly ? countOf(row.total) : null,
        totalOnly: Boolean(row.totalOnly),
    }));
}

/** Lower-case text without accents, so "cote" finds "Côte d'Ivoire". */
export function searchKey(text) {
    return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}

/**
 * The options to list for a search: pinned ones first (when no search is
 * typed), then the rest, leaving out names already chosen in that group.
 *
 * @returns {{pinned: string[], others: string[]}}
 */
export function filterOptions(options, query, chosen = []) {
    const key = searchKey(query ?? '');
    const taken = new Set(chosen.map(searchKey));
    const matches = (name) => !taken.has(searchKey(name)) && (key === '' || searchKey(name).includes(key));
    const pinned = key === '' ? options.pinned.filter(matches) : [];
    const pinnedKeys = new Set(pinned.map(searchKey));

    return { pinned, others: options.all.filter((name) => matches(name) && !pinnedKeys.has(searchKey(name))) };
}

/**
 * A +/- step on a count box: blank + 1 is 1, blank - 1 stays blank (still
 * not specified), and the value stays within 0..MAX_COUNT.
 */
export function stepCount(value, delta) {
    const current = countOf(value);
    if (current === null) return delta > 0 ? String(Math.min(MAX_COUNT, delta)) : '';
    return String(Math.min(MAX_COUNT, Math.max(0, current + delta)));
}
