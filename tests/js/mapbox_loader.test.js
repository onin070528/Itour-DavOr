/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests whenNearViewport() (resources/js/mapbox_loader.js): a map
 * below the first screen starts only when it comes near the screen, starts
 * at once when it is already there, starts only once, and starts at once in
 * a browser without IntersectionObserver. Runs on Node's built-in test
 * runner, no extra packages:
 *     node --test tests/js/mapbox_loader.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { whenNearViewport } from '../../resources/js/mapbox_loader.js';

/** The observers created by the code under test, newest last. */
let arrObservers = [];

/** Stand-in for the browser's IntersectionObserver. */
class FakeIntersectionObserver {
    constructor(fnCallback, objOptions) {
        this.fnCallback = fnCallback;
        this.objOptions = objOptions;
        this.arrObserved = [];
        this.blnDisconnected = false;
        arrObservers.push(this);
    }

    observe(objElement) {
        this.arrObserved.push(objElement);
    }

    disconnect() {
        this.blnDisconnected = true;
    }

    /** Simulates the browser reporting whether the element is near the screen. */
    report(blnIsIntersecting) {
        this.fnCallback([{ isIntersecting: blnIsIntersecting, target: this.arrObserved[0] }]);
    }
}

beforeEach(() => {
    arrObservers = [];
    globalThis.window = { IntersectionObserver: FakeIntersectionObserver };
    globalThis.IntersectionObserver = FakeIntersectionObserver;
});

test('waits until the map comes near the screen, with a margin to load ahead', () => {
    const objMap = { id: 'listing-map' };
    let intStarts = 0;

    whenNearViewport(objMap, () => { intStarts += 1; });

    assert.equal(arrObservers.length, 1);
    assert.deepEqual(arrObservers[0].arrObserved, [objMap]);
    assert.match(arrObservers[0].objOptions.rootMargin, /^\d+px/);

    arrObservers[0].report(false);
    assert.equal(intStarts, 0);

    arrObservers[0].report(true);
    assert.equal(intStarts, 1);
    assert.equal(arrObservers[0].blnDisconnected, true);
});

test('starts at once when the map is already on the screen', () => {
    let intStarts = 0;

    whenNearViewport({}, () => { intStarts += 1; });
    // The browser reports the first state straight after observe().
    arrObservers[0].report(true);

    assert.equal(intStarts, 1);
});

test('starts only once, even when the map scrolls out and back in', () => {
    let intStarts = 0;

    whenNearViewport({}, () => { intStarts += 1; });
    arrObservers[0].report(true);
    arrObservers[0].report(false);
    arrObservers[0].report(true);

    assert.equal(intStarts, 1);
});

test('starts at once without IntersectionObserver', () => {
    globalThis.window = {};
    let intStarts = 0;

    whenNearViewport({}, () => { intStarts += 1; });

    assert.equal(intStarts, 1);
    assert.equal(arrObservers.length, 0);
});
