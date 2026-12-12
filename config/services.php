<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Configuration — services.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'mapbox' => [
        'token' => env('MAPBOX_SECRET_KEY'),
    ],

    // Objective 4: used ONLY to translate tourist feedback into English
    // (App\Services\OpenAiTranslationService). Sentiment, issue detection,
    // and recommendations never call it.
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => 'https://api.openai.com/v1',
        'translation_model' => env('OPENAI_TRANSLATION_MODEL', 'gpt-4.1-mini'),
    ],

    // Objective 4: the free-tier alternative translation provider, used only
    // when TRANSLATION_PROVIDER=gemini (App\Services\GeminiTranslationService).
    // Same single purpose as 'openai' above: tourist feedback into English.
    // The Flash-Lite alias answers in about a second; the full Flash models
    // can take over a minute, longer than the translation timeout.
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'translation_model' => env('GEMINI_TRANSLATION_MODEL', 'gemini-flash-lite-latest'),
    ],

    // Ori chatbot AI fallback (App\Services\ChatbotGeminiService). Its own key
    // and model, fully separate from the 'gemini' translation block above,
    // so the chatbot never shares or spends the translation key's quota.
    // Off unless CHATBOT_AI_ENABLED=true (config/chatbot.php 'ai').
    // gemini-3.5-flash-lite was verified on 2026-12-12 (listed by the
    // models endpoint; structured JSON reply in about one second).
    'gemini_chatbot' => [
        'api_key' => env('GEMINI_CHATBOT_API_KEY'),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'model' => env('GEMINI_CHATBOT_MODEL', 'gemini-3.5-flash-lite'),
        // Gemini 3.x models accept thinkingLevel ("minimal" = no thinking
        // tokens, verified); thinkingBudget 0 is rejected. Leave empty for a
        // model that does not support thinkingLevel.
        'thinking_level' => env('GEMINI_CHATBOT_THINKING_LEVEL', 'minimal'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

];
