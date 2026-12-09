/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests that the dashboard toast (resources/js/toast.js) shows its
 * message as plain text: an event title such as
 * "<img src=x onerror=alert(1)>" becomes text, no element is created from
 * it, and innerHTML is never used.
 * Runs on Node's built-in test runner, no extra packages:
 *     node --test tests/js/toast.test.js
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildToastElement } from '../../resources/js/toast.js';

/**
 * A minimal stand-in for the DOM: elements record their children and text,
 * and setting innerHTML (or outerHTML) throws, so any use of HTML parsing
 * fails the test.
 */
function makeDocument() {
    const arrCreated = [];

    return {
        created: arrCreated,
        createElement(strTag) {
            const objElement = {
                tagName: strTag.toUpperCase(),
                className: '',
                children: [],
                attributes: {},
                textContent: '',
                setAttribute(strName, strValue) {
                    this.attributes[strName] = strValue;
                },
                appendChild(objChild) {
                    this.children.push(objChild);

                    return objChild;
                },
                set innerHTML(mixValue) {
                    throw new Error(`innerHTML must not be used (got ${mixValue})`);
                },
                set outerHTML(mixValue) {
                    throw new Error(`outerHTML must not be used (got ${mixValue})`);
                },
            };
            arrCreated.push(objElement);

            return objElement;
        },
    };
}

const STR_ATTACK = '<img src=x onerror=alert(1)>';

test('an event title with HTML is shown as text and creates no element from it', () => {
    const objDocument = makeDocument();
    const strMessage = `${STR_ATTACK} was sent to the Provincial Tourism Office for review.`;

    const objToast = buildToastElement(objDocument, strMessage, 'success');
    const objText = objToast.children[1];

    assert.equal(objText.textContent, strMessage);
    assert.deepEqual(objDocument.created.map((objElement) => objElement.tagName), ['DIV', 'I', 'SPAN']);
    assert.equal(objDocument.created.some((objElement) => objElement.tagName === 'IMG'), false);
});

test('the danger tone uses the alert icon and danger colours; other tones use the success style', () => {
    const objDanger = buildToastElement(makeDocument(), 'Something went wrong.', 'danger');
    const objSuccess = buildToastElement(makeDocument(), 'Saved.', 'neutral');

    assert.match(objDanger.className, /bg-danger-bg/);
    assert.equal(objDanger.children[0].className, 'ti ti-alert-triangle');
    assert.equal(objDanger.children[0].attributes['aria-hidden'], 'true');
    assert.match(objSuccess.className, /bg-success-bg/);
    assert.equal(objSuccess.children[0].className, 'ti ti-circle-check');
});

test('a missing message becomes an empty text, never the word undefined', () => {
    const objToast = buildToastElement(makeDocument(), undefined);

    assert.equal(objToast.children[1].textContent, '');
});
