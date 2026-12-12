/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Fixed FAQ menu inside the Ori chatbot panel. Choosing a topic
 * lists its questions in the chat (no request); choosing a question sends
 * its id through initChatbot()'s sender (POST /chatbot {faq_id}); "Back to
 * topics" shows the topic buttons again. The questions come from the
 * #chatbot-faq-data JSON (config('chatbot.faq')); answers come only from
 * the server.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

/** Topic button style — the same classes as the Blade topic buttons. */
const TOPIC_CLASS = 'chatbot-suggestion inline-flex items-center gap-1.5 rounded-full border border-primary-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100';

/** Question button style: full-width rows so long questions wrap. */
const QUESTION_CLASS = 'chatbot-suggestion rounded-md border border-primary-300 bg-sand-0 px-3 py-1.5 text-left text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100';

/** "Back to topics" button style. */
const BACK_CLASS = 'chatbot-suggestion inline-flex items-center gap-1.5 rounded-full border border-sand-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-sand-700 transition-colors hover:bg-sand-100';

/**
 * Reads the FAQ topics from the embedded JSON; an empty list when it is
 * missing or unreadable, so the chatbot still works without the menu.
 */
function readCategories() {
    const objData = document.getElementById('chatbot-faq-data');

    if (!objData) {
        return [];
    }

    try {
        const arrCategories = JSON.parse(objData.textContent);

        return Array.isArray(arrCategories) ? arrCategories : [];
    } catch (objError) {
        return [];
    }
}

/**
 * A button with the given style, text and data attributes. Text is set
 * with textContent, never as HTML.
 */
function makeButton(strClass, strText, objDataset, strIcon = null) {
    const objButton = document.createElement('button');
    objButton.type = 'button';
    objButton.className = strClass;
    objButton.textContent = strText;
    Object.assign(objButton.dataset, objDataset);

    if (strIcon) {
        const objIcon = document.createElement('i');
        objIcon.className = `ti ${strIcon} text-sm`;
        objIcon.setAttribute('aria-hidden', 'true');
        objButton.prepend(objIcon);
    }

    return objButton;
}

/**
 * Starts the FAQ menu. objOptions.messages is the chat message list,
 * objOptions.appendMessage(text, from) adds a chat bubble, and
 * objOptions.sendFaq(text, faqId) posts the question and resolves to false
 * when another request is still waiting.
 */
export function initOriFaq(objOptions) {
    const objMessages = objOptions.messages;
    const arrCategories = readCategories();

    if (!objMessages || arrCategories.length === 0) {
        return;
    }

    const objCategoriesById = new Map(arrCategories.map((objCategory) => [objCategory.id, objCategory]));

    const appendRow = (objRow) => {
        objMessages.appendChild(objRow);
        objMessages.scrollTop = objMessages.scrollHeight;
    };

    const makeRow = (strClass) => {
        const objRow = document.createElement('div');
        objRow.className = strClass;

        return objRow;
    };

    const makeBackButton = () => makeButton(BACK_CLASS, 'Back to topics', { chatbotFaqBack: '' }, 'ti-arrow-left');

    // Lists one topic's questions as buttons, then a back button.
    const showQuestions = (strCategoryId) => {
        const objCategory = objCategoriesById.get(strCategoryId);

        if (!objCategory) {
            return;
        }

        objOptions.appendMessage(`${objCategory.label}: choose a question.`, 'bot');

        const objRow = makeRow('flex flex-col items-start gap-2 pl-9');
        objRow.setAttribute('role', 'group');
        objRow.setAttribute('aria-label', `${objCategory.label} questions`);

        objCategory.questions.forEach((objQuestion) => {
            objRow.appendChild(makeButton(QUESTION_CLASS, objQuestion.question, { chatbotFaqQuestion: objQuestion.id }));
        });

        objRow.appendChild(makeBackButton());
        appendRow(objRow);
        objRow.querySelector('button')?.focus({ preventScroll: true });
    };

    // Shows the topic buttons again at the bottom of the chat.
    const showTopics = () => {
        objOptions.appendMessage('Choose a topic:', 'bot');

        const objRow = makeRow('flex flex-wrap gap-2 pl-9');
        objRow.setAttribute('role', 'group');
        objRow.setAttribute('aria-label', 'Frequently asked topics');

        arrCategories.forEach((objCategory) => {
            objRow.appendChild(makeButton(TOPIC_CLASS, objCategory.label, { chatbotFaqCategory: objCategory.id }, objCategory.icon));
        });

        appendRow(objRow);
        objRow.querySelector('button')?.focus({ preventScroll: true });
    };

    // Asks one question; a back button follows the answer.
    const askQuestion = async (strFaqId, strQuestion) => {
        const blnSent = await objOptions.sendFaq(strQuestion, strFaqId);

        if (!blnSent) {
            return;
        }

        const objRow = makeRow('flex flex-wrap gap-2 pl-9');
        objRow.appendChild(makeBackButton());
        appendRow(objRow);
    };

    // One delegated listener covers the Blade topic buttons and every row
    // added later.
    objMessages.addEventListener('click', (objEvent) => {
        const objButton = objEvent.target.closest('button');

        if (!objButton || !objMessages.contains(objButton)) {
            return;
        }

        const objDataset = objButton.dataset;

        if (objDataset.chatbotFaqCategory) {
            showQuestions(objDataset.chatbotFaqCategory);
        } else if (objDataset.chatbotFaqQuestion) {
            askQuestion(objDataset.chatbotFaqQuestion, objButton.textContent.trim());
        } else if ('chatbotFaqBack' in objDataset) {
            showTopics();
        }
    });
}
