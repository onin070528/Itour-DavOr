/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests for Ori's in-memory conversation history
 * (resources/js/ori_history.js), run with Node's built-in test runner
 * (node --test tests/js/ori_history.test.js); also run by
 * tests/Feature/ChatbotHistoryScriptTest.php.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createOriHistory } from '../../resources/js/ori_history.js';

const makeHistory = (overrides = {}) => createOriHistory({ isEnabled: true, maxItems: 6, maxTextLength: 600, ...overrides });

test('remembers an exchange answered while Ori stays open', () => {
    const history = makeHistory();
    const ticket = history.ticket();

    assert.equal(history.remember(ticket, 'Is Dahican good for surfing?', 'Yes.'), true);
    assert.deepEqual(history.items(), [
        { role: 'user', text: 'Is Dahican good for surfing?' },
        { role: 'ori', text: 'Yes.' },
    ]);
});

test('a reply that arrives after Ori was closed is not remembered', () => {
    const history = makeHistory();
    const ticket = history.ticket();

    history.clear(); // Ori closed while the reply was pending

    assert.equal(history.remember(ticket, 'Is it open?', 'Late reply'), false);
    assert.deepEqual(history.items(), []);
});

test('closing and reopening several times never brings an old reply back', () => {
    const history = makeHistory();
    const firstTicket = history.ticket();

    history.clear(); // closed
    const secondTicket = history.ticket(); // reopened, asked again
    history.clear(); // closed again
    history.clear(); // hidden

    assert.equal(history.remember(firstTicket, 'First', 'Late 1'), false);
    assert.equal(history.remember(secondTicket, 'Second', 'Late 2'), false);
    assert.deepEqual(history.items(), []);

    // A question asked in the new conversation is still remembered.
    assert.equal(history.remember(history.ticket(), 'Third', 'On time'), true);
    assert.equal(history.items().length, 2);
});

test('keeps only the last exchanges and trims long text', () => {
    const history = makeHistory({ maxItems: 4, maxTextLength: 5 });

    ['one', 'two', 'three'].forEach((word) => history.remember(history.ticket(), `${word} question`, `${word} reply`));

    assert.deepEqual(history.items().map((item) => item.text), ['two q', 'two r', 'three', 'three']);
});

test('remembers nothing while the AI fallback is off', () => {
    const history = makeHistory({ isEnabled: false });

    assert.equal(history.remember(history.ticket(), 'Question', 'Reply'), false);
    assert.deepEqual(history.items(), []);
});

test('items() returns a copy the caller cannot change', () => {
    const history = makeHistory();
    history.remember(history.ticket(), 'Question', 'Reply');

    history.items()[0].text = 'changed';
    history.items().pop();

    assert.equal(history.items()[0].text, 'Question');
    assert.equal(history.items().length, 2);
});

test('keeps the server signature with the reply and leaves it out when there is none', () => {
    const history = makeHistory();

    history.remember(history.ticket(), 'Where can I stay?', 'Here are some places.', '1900000000.abc');
    history.remember(history.ticket(), 'Is it open?', 'Please check its page.', null);

    assert.deepEqual(history.items(), [
        { role: 'user', text: 'Where can I stay?' },
        { role: 'ori', text: 'Here are some places.', signature: '1900000000.abc' },
        { role: 'user', text: 'Is it open?' },
        { role: 'ori', text: 'Please check its page.' },
    ]);
});

test('cuts text by characters, like the server, never splitting an emoji', () => {
    const history = makeHistory({ maxTextLength: 3 });

    history.remember(history.ticket(), '👋👋👋👋', 'ñandú!');

    assert.deepEqual(history.items().map((item) => item.text), ['👋👋👋', 'ñan']);
});
