/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests the browser-side photo resolution check of the listing
 * photo fields (resources/js/establishment_form.js): refused below the
 * mandatory 640 × 426 minimum, an informational note below the
 * recommended 1200 × 800, and nothing at or above it.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/establishment_form.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { classifyListingPhotoSize } from '../../resources/js/establishment_form.js';

const OBJ_LIMITS = { minWidth: 640, minHeight: 426, recommendedWidth: 1200, recommendedHeight: 800 };

test('a 1200 × 800 photo is accepted without a note', () => {
    assert.deepEqual(classifyListingPhotoSize(1200, 800, OBJ_LIMITS), { state: 'ok', message: '' });
    assert.equal(classifyListingPhotoSize(4000, 3000, OBJ_LIMITS).state, 'ok');
});

test('a 970 × 646 photo is accepted with an informational note', () => {
    const objResult = classifyListingPhotoSize(970, 646, OBJ_LIMITS);

    assert.equal(objResult.state, 'below-recommended');
    assert.equal(objResult.message, 'This photo is 970 × 646 pixels, smaller than the recommended 1200 × 800 pixels. You can still upload it, but it may look less sharp on large screens.');
});

test('a 640 × 426 photo, exactly the minimum, is accepted with the note', () => {
    assert.equal(classifyListingPhotoSize(640, 426, OBJ_LIMITS).state, 'below-recommended');
});

test('a photo below 640 × 426 is refused with the same words as the server', () => {
    assert.equal(classifyListingPhotoSize(639, 426, OBJ_LIMITS).state, 'too-small');
    assert.equal(classifyListingPhotoSize(640, 425, OBJ_LIMITS).state, 'too-small');
    assert.equal(
        classifyListingPhotoSize(400, 300, OBJ_LIMITS).message,
        'This photo is 400 × 300 pixels, which is too small. Please use a photo at least 640 × 426 pixels.',
    );
});
