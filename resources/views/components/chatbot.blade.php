{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Ori chatbot panel opened from the floating launcher.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{--
    Floating Ori tourism assistant widget, pinned to the bottom-right corner of
    the public site. initChatbot() in app.js posts each message to
    POST /chatbot, which answers from the local knowledge base and published
    listings, with the optional Gemini fallback only when CHATBOT_AI_ENABLED.
--}}
@php
    // Public FAQ topics and questions for the menu — never the answers.
    $arrFaqCategories = collect((array) config('chatbot.faq'))->map(fn (array $arrCategory): array => [
        'id' => $arrCategory['id'],
        'label' => $arrCategory['label'],
        'icon' => $arrCategory['icon'],
        'questions' => collect($arrCategory['questions'])->map(fn (array $arrQuestion): array => [
            'id' => $arrQuestion['id'],
            'question' => $arrQuestion['question'],
        ])->all(),
    ])->all();
@endphp
<div id="chatbot-root">
    <div
        id="chatbot-panel"
        class="fixed right-3 bottom-20 z-50 hidden h-[430px] max-h-[70vh] w-[330px] max-sm:h-[530px] max-sm:max-h-[calc(100dvh-6rem)] max-w-[calc(100vw-24px)] flex-col overflow-hidden rounded-2xl border border-sand-200 bg-sand-0 shadow-2xl sm:right-6 sm:w-[350px]"
        role="dialog"
        aria-modal="false"
        aria-labelledby="chatbot-heading"
    >
        {{-- The header is the drag handle (resources/js/ori_widget.js). --}}
        <div id="chatbot-header" class="flex cursor-grab touch-none items-center justify-between gap-3 border-b border-sand-100 bg-sand-50 px-3.5 py-2.5 select-none">
            <div class="flex items-center gap-2 text-sand-900">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-accent-500 bg-sand-0">
                    <img
                        src="{{ asset('storage/itour-images/ori-chatbot-ai-128.webp') }}"
                        loading="lazy"
                        alt="Ori"
                        class="h-full w-full object-cover"
                    >
                </span>
                <div>
                    <p id="chatbot-heading" class="text-sm font-semibold leading-tight text-sand-900">Ori <span class="text-sand-400">&bull;</span> iTOUR Guide</p>
                    <p class="text-xs leading-tight text-sand-500">Your iTOUR Tourism Assistant</p>
                </div>
            </div>
            <div class="flex items-center gap-0.5">
            <button
                type="button"
                id="chatbot-hide"
                class="rounded-sm p-1.5 text-sand-500 transition-colors hover:bg-sand-100 hover:text-sand-800"
                aria-label="Hide Ori"
                title="Hide Ori"
            >
                <i class="ti ti-eye-off text-lg" aria-hidden="true"></i>
            </button>
            <button
                type="button"
                id="chatbot-close"
                class="rounded-sm p-1.5 text-sand-500 transition-colors hover:bg-sand-100 hover:text-sand-800"
                aria-label="Close chat"
            >
                <i class="ti ti-x text-lg" aria-hidden="true"></i>
            </button>
            </div>
        </div>

        <div id="chatbot-messages" class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto bg-sand-0 px-3.5 py-3">
            <div class="flex items-start gap-2">
                <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-full border border-accent-300">
                    <img
                        src="{{ asset('storage/itour-images/ori-chatbot-ai-128.webp') }}"
                        loading="lazy"
                        alt="Ori"
                        class="h-full w-full object-cover"
                    >
                </span>
                <div class="max-w-[85%] rounded-md rounded-tl-none bg-sand-100 px-3 py-2 text-sm leading-relaxed text-sand-800">
                    <p class="mb-2 font-medium text-sand-900">Hi! I'm Ori. 👋</p>
                    {{-- Small screens get a shorter welcome so the topic buttons stay in view. --}}
                    <p class="sm:hidden">Ask me about Davao Oriental tourism: choose a topic below, or type your own question.</p>
                    <p class="hidden sm:block">I can help you explore tourism information in Davao Oriental, including destinations, accommodations, activities, and other available tourism information.</p>
                    <p class="mt-2 hidden sm:block">Choose a topic below, or type your own question.</p>
                    @if (config('chatbot.ai.enabled'))
                        {{-- Wider screens; small screens show the compact notice under the message box. --}}
                        <p class="mt-2 hidden text-xs text-sand-600 sm:block" data-chatbot-ai-notice>
                            Some typed questions may be answered with the help of Google Gemini AI.
                            Please don't share personal details.
                            <a href="{{ route('privacy') }}" class="font-medium text-primary-700 underline">Privacy notice</a>
                        </p>
                    @endif
                </div>
            </div>

            {{-- Fixed FAQ topics (config('chatbot.faq')). Choosing one lists its
                 questions in the chat (resources/js/ori_faq.js); choosing a
                 question posts its id to POST /chatbot. --}}
            <div class="flex flex-wrap gap-2 pl-9" data-chatbot-faq-menu aria-label="Frequently asked topics" role="group">
                @foreach ($arrFaqCategories as $arrCategory)
                    <button type="button" data-chatbot-faq-category="{{ $arrCategory['id'] }}" class="chatbot-suggestion inline-flex items-center gap-1.5 rounded-full border border-primary-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100">
                        <i class="ti {{ $arrCategory['icon'] }} text-sm" aria-hidden="true"></i>
                        {{ $arrCategory['label'] }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Topic and question text only; answers are built by the server. --}}
        <script type="application/json" id="chatbot-faq-data">@json($arrFaqCategories)</script>

        {{-- data-ai-enabled: only then does the browser send the last
             exchanges (kept in memory, at most data-history-items messages
             of data-history-text-length characters) with a typed question. --}}
        <form
            id="chatbot-form"
            class="flex items-center gap-2 border-t border-sand-200 bg-sand-0 p-2.5"
            data-ai-enabled="{{ config('chatbot.ai.enabled') ? 'true' : 'false' }}"
            data-history-items="{{ (int) config('chatbot.ai.history_items') }}"
            data-history-text-length="{{ (int) config('chatbot.ai.history_text_length') }}"
        >
            <label for="chatbot-input" class="sr-only">Type your message</label>
            <input
                id="chatbot-input"
                type="text"
                autocomplete="off"
                placeholder="Ask Ori about Davao Oriental…"
                class="w-full flex-1 rounded-sm border border-sand-300 bg-sand-0 px-3 py-2 text-sm text-sand-800 placeholder-sand-400 focus:border-primary-500 focus:outline-none"
            >
            <button
                type="submit"
                class="shrink-0 rounded-sm bg-accent-500 p-2.5 text-sand-0 transition-colors hover:bg-accent-600"
                aria-label="Send message"
            >
                <i class="ti ti-send text-lg" aria-hidden="true"></i>
            </button>
        </form>

        @if (config('chatbot.ai.enabled'))
            {{-- Small screens: the same notice in one short line, always visible
                 under the message box, so the topic buttons stay in view. --}}
            <p class="bg-sand-0 px-3 pb-2 text-[11px] leading-snug text-sand-600 sm:hidden" data-chatbot-ai-notice-compact>
                Some answers may use Google Gemini AI. Don't share personal details.
                <a href="{{ route('privacy') }}" class="font-medium text-primary-700 underline">Privacy notice</a>
            </p>
        @endif
    </div>

    {{-- Slim restore tab on the right edge, shown only while Ori is hidden. --}}
    <button
        type="button"
        id="ori-edge-tab"
        hidden
        class="fixed top-1/2 right-0 z-40 flex -translate-y-1/2 flex-col items-center gap-1 rounded-l-md border border-r-0 border-sand-300 bg-sand-0 px-1.5 py-2.5 text-xs font-semibold text-primary-700 shadow-md hover:bg-primary-100"
        aria-label="Show Ori, the iTOUR tourism assistant"
    >
        <i class="ti ti-message-chatbot text-base" aria-hidden="true"></i>
        <span class="[writing-mode:vertical-rl]">Ori</span>
    </button>
</div>

<x-ori_launcher />
