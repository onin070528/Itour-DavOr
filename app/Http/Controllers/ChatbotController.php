<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Public endpoint for the Ori chatbot — validates the message and
 * returns the knowledge-base reply as JSON.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers;

use App\Services\ChatbotAnswerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    public function __construct(private readonly ChatbotAnswerService $objAnswerService) {}

    /**
     * POST /chatbot — answers one message. The message is validated, used
     * for this request only, and never stored or logged.
     */
    public function ask(Request $objRequest): JsonResponse
    {
        $arrValidated = $objRequest->validate([
            'message' => ['required', 'string', 'max:'.(int) config('chatbot.max_message_length')],
        ]);

        return response()->json($this->objAnswerService->answer($arrValidated['message']));
    }
}
