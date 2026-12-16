/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The calculations behind the "Group Breakdown" of both arrival
 * forms (public QR Check-in and establishment Record Arrival), kept free of
 * Alpine and the DOM so they can be tested on Node: a row's count (the
 * only place chosen carries the whole group), the visitors assigned to a
 * place and the Not Specified remainder, the one-tap "are they all male?"
 * offer, the per-group sums shown in the Registration Summary, the request
 * payload, the searchable option lists, and the +/- steppers. The server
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
 * A row's own count: the entered Total for a total-only row (older
 * records), else Male + Female when either is known, else null (not
 * specified).
 */
export function rowTotal(row) {
    if (row.totalOnly) return countOf(row.total);
    const male = countOf(row.male);
    const female = countOf(row.female);
    return male === null && female === null ? null : (male ?? 0) + (female ?? 0);
}

/**
 * Whether $row is the only place chosen: then the whole group is from
 * there, so it carries every Total Visitors (Male / Female stay optional).
 */
export function isWholeGroupRow(rows, row) {
    return rows.length === 1 && rows[0] === row && !row.totalOnly;
}

/**
 * Visitors counted for a row: the whole Total Visitors for the only place
 * chosen (or Male + Female if that is larger), else the row's own count.
 */
export function effectiveRowTotal(row, rows, totalVisitors) {
    const own = rowTotal(row);
    const total = countOf(totalVisitors);
    if (!isWholeGroupRow(rows, row) || total === null || total < 1) return own;
    return Math.max(total, own ?? 0);
}

/** Visitors assigned to a place: the sum of the counted row totals. */
export function assignedCount(rows, totalVisitors = null) {
    return rows.reduce((sum, row) => sum + (effectiveRowTotal(row, rows, totalVisitors) ?? 0), 0);
}

/**
 * Visitors with a known place but no Male / Female: a total-only row's
 * total, plus what a row counts beyond its known Male + Female.
 */
export function genderUnknownCount(rows, totalVisitors = null) {
    return rows.reduce((sum, row) => {
        if (row.totalOnly) return sum + (countOf(row.total) ?? 0);
        const counted = effectiveRowTotal(row, rows, totalVisitors) ?? 0;
        return sum + Math.max(0, counted - (rowTotal(row) ?? 0));
    }, 0);
}

/**
 * The single status line. Never blocks: an over-assigned breakdown is a
 * warning only, and it is saved as entered. `labelOf` names a row (used
 * when one place covers the whole group).
 *
 * @returns {{assigned: number, notSpecified: number, over: boolean, text: string, tone: string}}
 */
export function assignmentStatus(totalVisitors, rows, labelOf = (row) => row.name ?? '') {
    const total = countOf(totalVisitors);
    const assigned = assignedCount(rows, totalVisitors);

    if (total === null || total < 1) {
        return { assigned, notSpecified: 0, over: false, text: 'Enter Total Visitors above first', tone: 'neutral' };
    }
    if (assigned > total) {
        return { assigned, notSpecified: 0, over: true, text: `${assigned} of ${total} assigned`, tone: 'warning' };
    }
    if (rows.length === 1 && isWholeGroupRow(rows, rows[0])) {
        const place = labelOf(rows[0]);
        const text = place ? `All ${total} visitors are from ${place} ✓` : `All ${total} visitors assigned ✓`;
        return { assigned, notSpecified: 0, over: false, text, tone: 'success' };
    }
    if (assigned === total) {
        return { assigned, notSpecified: 0, over: false, text: `${total} of ${total} visitors assigned ✓`, tone: 'success' };
    }

    // No place chosen yet: no line at all (the section heading already says
    // that anything left blank is recorded as Not Specified).
    const notSpecified = total - assigned;
    const text = rows.length === 0 ? '' : `${assigned} of ${total} assigned (${notSpecified} Not Specified)`;

    return { assigned, notSpecified, over: false, text, tone: 'neutral' };
}

/**
 * The one-tap offer on a card where only Male or only Female is filled
 * and visitors are left without a sex: "5 left — are they all male?". It
 * is only an offer; nothing changes unless the visitor taps it, and it
 * never fills more than the visitors left or a box already typed in.
 *
 * @returns {{part: string, label: string, count: number}|null}
 */
export function remainderSuggestion(totalVisitors, rows, row) {
    const total = countOf(totalVisitors);
    if (total === null || total < 1 || row.totalOnly) return null;

    const male = countOf(row.male);
    const female = countOf(row.female);
    const isOneSideBlank = (male === null) !== (female === null);
    if (!isOneSideBlank) return null;

    const known = rows.reduce((sum, item) => sum + (rowTotal(item) ?? 0), 0);
    const left = Math.min(MAX_COUNT, total - known);
    if (left < 1) return null;

    return male === null
        ? { part: 'male', label: 'Male', count: left }
        : { part: 'female', label: 'Female', count: left };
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
export function bucketSums(rows, totalVisitors = null) {
    const sums = {};
    BUCKETS.forEach((bucket) => {
        const bucketRows = rows.filter((row) => row.bucket === bucket);
        sums[bucket] = {
            male: knownSum(bucketRows.map((row) => (row.totalOnly ? null : countOf(row.male)))),
            female: knownSum(bucketRows.map((row) => (row.totalOnly ? null : countOf(row.female)))),
            total: knownSum(bucketRows.map((row) => effectiveRowTotal(row, rows, totalVisitors))),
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
 * value hidden by switching modes is never saved by accident. The only
 * place chosen also sends the whole group as its Total (the server keeps
 * it when larger than Male + Female).
 */
export function originsPayload(rows, totalVisitors = null) {
    return rows.map((row) => {
        const isWhole = isWholeGroupRow(rows, row) && countOf(totalVisitors) !== null;
        let total = null;
        if (row.totalOnly) total = countOf(row.total);
        else if (isWhole) total = effectiveRowTotal(row, rows, totalVisitors);

        return {
            bucket: row.bucket,
            name: NAMED_BUCKETS.includes(row.bucket) ? (row.name || null) : null,
            male: row.totalOnly ? null : countOf(row.male),
            female: row.totalOnly ? null : countOf(row.female),
            total,
            totalOnly: Boolean(row.totalOnly),
        };
    });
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
