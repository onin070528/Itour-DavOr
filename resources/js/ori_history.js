/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Ori's short conversation memory for the optional AI fallback —
 * the last exchanges, kept in a variable in this page's memory only
 * (nothing is saved in the browser or stored on the server) and cleared
 * when Ori is closed or hidden.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/**
 * Creates the in-memory history. Every clear() starts a new conversation:
 * a reply that arrives for a question asked before Ori was closed carries
 * an older ticket and is not remembered, so closing Ori always forgets the
 * conversation, even while a reply is still on its way.
 *
 * Each reply keeps the signature the server sent with it (X-Ori-Context);
 * the server counts an earlier exchange only when its signature matches.
 * Texts are cut by characters (code points), as the server does.
 *
 * @param {{ isEnabled: boolean, maxItems: number, maxTextLength: number }} options
 */
export function createOriHistory({ isEnabled, maxItems, maxTextLength }) {
    let items = [];
    let conversation = 0;
    const cut = (text) => Array.from(String(text)).slice(0, maxTextLength).join('');

    return {
        // Taken when a question is sent; handed back with its reply.
        ticket: () => conversation,

        // Adds one question and its reply (with the server's signature, if
        // any), unless AI is off or Ori was closed since the ticket was
        // taken. Returns whether it was kept.
        remember(ticket, question, reply, signature = null) {
            if (!isEnabled || ticket !== conversation) return false;

            items.push(
                { role: 'user', text: cut(question) },
                { role: 'ori', text: cut(reply), ...(signature ? { signature: String(signature) } : {}) },
            );
            items = items.slice(-maxItems);

            return true;
        },

        // Forgets everything and ends the current conversation.
        clear() {
            items = [];
            conversation += 1;
        },

        // A copy of the items to send with a typed question.
        items: () => items.map((item) => ({ ...item })),
    };
}
