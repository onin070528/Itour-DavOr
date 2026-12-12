<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public endpoint for the Ori chatbot — validates a typed message or
 * a fixed FAQ selection and returns the knowledge-base reply as JSON.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Services\ChatbotAnswerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChatbotController extends Controller
{
    public function __construct(private readonly ChatbotAnswerService $objAnswerService) {}

    /**
     * POST /chatbot — answers one typed message or one FAQ question
     * (exactly one of the two). The message and the optional history (the
     * last exchanges the browser kept, sent with a typed message only) are
     * validated, used for this request only, and never stored or logged;
     * faq_id must be one of the configured FAQ question ids.
     */
    public function ask(Request $objRequest): JsonResponse
    {
        $intHistoryTextLength = (int) config('chatbot.ai.history_text_length');

        $arrValidated = $objRequest->validate([
            'message' => ['required_without:faq_id', 'prohibits:faq_id', 'string', 'max:'.(int) config('chatbot.max_message_length')],
            'faq_id' => ['required_without:message', 'string', Rule::in($this->objAnswerService->faqQuestionIds())],
            'history' => ['nullable', 'array', 'list', 'max:'.(int) config('chatbot.ai.history_items'), 'prohibits:faq_id'],
            'history.*' => ['array:role,text,signature'],
            'history.*.role' => ['required', 'string', Rule::in(['user', 'ori'])],
            'history.*.text' => ['required', 'string', 'max:'.$intHistoryTextLength],
            'history.*.signature' => ['nullable', 'string', 'max:100'],
        ]);

        $blnIsFaq = isset($arrValidated['faq_id']);
        $arrReply = $blnIsFaq
            ? $this->objAnswerService->answerFaq($arrValidated['faq_id'])
            : $this->objAnswerService->answer($arrValidated['message'], $arrValidated['history'] ?? []);

        $objResponse = response()->json($arrReply);

        // Only while the AI fallback is on: a signature for this exchange,
        // which the browser sends back with its history so the server can
        // tell real earlier exchanges from invented ones. Not stored.
        if (config('chatbot.ai.enabled')) {
            $strQuestion = $blnIsFaq ? $this->objAnswerService->faqQuestionText($arrValidated['faq_id']) : $arrValidated['message'];
            $objResponse->header('X-Ori-Context', $this->objAnswerService->historySignature($strQuestion, $arrReply['reply']));
        }

        return $objResponse;
    }
}
