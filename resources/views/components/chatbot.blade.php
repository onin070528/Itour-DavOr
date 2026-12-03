{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Ori chatbot panel opened from the floating launcher.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{--
    Floating Ori tourism assistant widget, pinned to the bottom-right corner of
    the public site. initChatbot() in app.js posts each message to
    POST /chatbot, which answers from the local knowledge base only.
--}}
<div id="chatbot-root">
    <div
        id="chatbot-panel"
        class="fixed right-3 bottom-20 z-50 hidden h-[430px] max-h-[70vh] w-[330px] max-w-[calc(100vw-24px)] flex-col overflow-hidden rounded-2xl border border-sand-200 bg-sand-0 shadow-2xl sm:right-6 sm:w-[350px]"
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
                    <p>I can help you explore tourism information in Davao Oriental, including destinations, accommodations, activities, and other available tourism information.</p>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pl-9">
                <button type="button" data-chatbot-suggestion class="chatbot-suggestion rounded-full border border-primary-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100">
                    What places can I visit in Mati?
                </button>
                <button type="button" data-chatbot-suggestion class="chatbot-suggestion rounded-full border border-primary-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100">
                    What destinations are near me?
                </button>
                <button type="button" data-chatbot-suggestion class="chatbot-suggestion rounded-full border border-primary-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100">
                    Where can I stay in Davao Oriental?
                </button>
                <button type="button" data-chatbot-suggestion class="chatbot-suggestion rounded-full border border-primary-300 bg-sand-0 px-3 py-1.5 text-xs font-medium text-primary-700 transition-colors hover:bg-primary-100">
                    What tourism activities are available?
                </button>
            </div>
        </div>

        <form id="chatbot-form" class="flex items-center gap-2 border-t border-sand-200 bg-sand-0 p-2.5">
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
