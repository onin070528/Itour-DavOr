/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: One random UUID (v4) per arrival form fill — sent as
 * `submissionKey` so the server saves a group only once even if the form is
 * submitted twice (double tap, retry after a dropped response). Shared by
 * the public QR Check-in form (app.js) and staff Record Arrival
 * (establishment.js). Uses crypto.getRandomValues(), which, unlike
 * crypto.randomUUID(), also works on plain-HTTP LAN addresses.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

export function newSubmissionKey() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
