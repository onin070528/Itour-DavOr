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
import { buildToastElement, resolveToastTone, toastDuration } from '../../resources/js/toast.js';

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
    assert.deepEqual(objDocument.created.map((objElement) => objElement.tagName), ['DIV', 'I', 'SPAN', 'BUTTON', 'I']);
    assert.equal(objDocument.created.some((objElement) => objElement.tagName === 'IMG'), false);
});

test('the danger tone uses the alert icon, danger colours and role alert', () => {
    const objDanger = buildToastElement(makeDocument(), 'Something went wrong.', 'danger');

    assert.match(objDanger.className, /bg-danger-bg/);
    assert.match(objDanger.className, /text-danger-strong/);
    assert.equal(objDanger.children[0].className, 'ti ti-alert-triangle');
    assert.equal(objDanger.children[0].attributes['aria-hidden'], 'true');
    assert.equal(objDanger.attributes.role, 'alert');
});

test('success, warning and info tones each have their own style and role status', () => {
    const objSuccess = buildToastElement(makeDocument(), 'Saved.', 'success');
    const objWarning = buildToastElement(makeDocument(), 'Check this.', 'warning');
    const objInfo = buildToastElement(makeDocument(), 'Saved arrivals are waiting.', 'info');

    assert.match(objSuccess.className, /bg-success-bg/);
    assert.equal(objSuccess.children[0].className, 'ti ti-circle-check');
    assert.match(objWarning.className, /bg-warning-bg/);
    assert.match(objWarning.className, /text-warning-strong/);
    assert.match(objInfo.className, /bg-primary-100/);
    assert.equal(objInfo.children[0].className, 'ti ti-info-circle');
    [objSuccess, objWarning, objInfo].forEach((objToast) => assert.equal(objToast.attributes.role, 'status'));
});

test('error and neutral are aliases; an unknown or missing tone keeps the success style', () => {
    assert.equal(resolveToastTone('error'), 'danger');
    assert.equal(resolveToastTone('neutral'), 'info');
    assert.equal(resolveToastTone('something-else'), 'success');
    assert.equal(resolveToastTone(undefined), 'success');
    assert.match(buildToastElement(makeDocument(), 'Done.').className, /bg-success-bg/);
});

test('errors stay on screen longer than other toasts', () => {
    assert.ok(toastDuration('danger') > toastDuration('warning'));
    assert.ok(toastDuration('warning') > toastDuration('success'));
    assert.ok(toastDuration('success') >= 4000);
});

test('every toast has a labelled dismiss button', () => {
    const objClose = buildToastElement(makeDocument(), 'Saved.').children[2];

    assert.equal(objClose.tagName, 'BUTTON');
    assert.equal(objClose.attributes.type, 'button');
    assert.equal(objClose.attributes['aria-label'], 'Dismiss message');
    assert.equal(objClose.children[0].attributes['aria-hidden'], 'true');
});

test('a missing message becomes an empty text, never the word undefined', () => {
    const objToast = buildToastElement(makeDocument(), undefined);

    assert.equal(objToast.children[1].textContent, '');
});
