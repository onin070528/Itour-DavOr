# Ori Chatbot — Gemini AI Fallback

iTOUR — Davao Oriental Tourism Information System
Programmer/s: iTOUR Development Team
Copyright (c) 2026 iTOUR Development Team. All rights reserved.

## Summary

Ori answers from iTOUR's own data first. It may use Google Gemini only for a typed tourism question that its fixed FAQ and keyword rules cannot answer. The AI fallback is **off by default** (`CHATBOT_AI_ENABLED=false`).

## Answer order

1. **FAQ selection** (`faq_id`): answered from `config/chatbot.php` only. Gemini is never called.
2. **Typed message**: the rule-based matcher runs first: a named published listing, then the knowledge entries.
3. **Confident rule answer**: returned without Gemini.
   - A greeting or thanks match counts as weak when the message has more than three words, for example "hi, is Botanika family friendly?".
4. **No confident answer, AI enabled**: the server's scope check (`ChatbotAnswerService::_classifyScope()`) decides, before any Gemini call, whether the question is about Davao Oriental tourism or iTOUR. See [Scope restriction](#scope-restriction). With AI disabled this step is skipped and the rule-based reply is returned exactly as before.
5. **In scope**: Gemini is called with public listing context, subject to the global caps.
6. **Failure**: any failure falls back to the rule-based reply. That covers AI disabled, a missing key, a cap reached, a timeout, a 429 or 5xx response, a blocked or unfinished response, or malformed or invalid JSON.

The response shape is unchanged: `{reply, in_scope, links}`. An AI reply ends with the notice in `chatbot.ai.notice`. If Gemini says a question is out of scope, Ori uses its usual apology.

## Scope restriction

Ori answers only Davao Oriental tourism, using iTOUR, and follow-ups that continue such a conversation. The server decides; Gemini's system instruction is only a second check. All word lists are in `config/chatbot.php` `ai`, match whole words or phrases, and include English, Cebuano and Filipino words.

### Step 1: turned away before the rules (AI on or off)

`ChatbotAnswerService::_rejectOutOfScope()` runs on every typed message, before the rule-based matcher. FAQ buttons are not affected.

| Word list | Result |
|---|---|
| `task_terms` | Requests for unrelated creative or general-purpose work (poem, song, joke, riddle, essay, homework, code, tula, balak, biro, kanta, …) and attempts to override Ori's instructions. Always `chatbot.apology`, even with a beach, town or listing named ("Make a poem about Dahican"). "Story" counts only with a writing verb, so "the story behind Sleeping Dinosaur" is still a tourism question. |
| `outside_places` | Places outside Davao Oriental (Manila, Cebu, Boracay, Siargao, Davao City, Samal, Tokyo, …). `chatbot.apology`, with two exceptions (below): route questions and comparisons. |
| `off_topic_terms` | Unrelated subjects (gadgets, elections, movies, crypto, insurance, loans, gambling, …). `chatbot.apology`, or `chatbot.clarify` when the message also has an anchor ("Who will win the election in Mati?"). |

**Route questions.** `_isRouteQuestion()` looks for three things:

- a word from `route_terms`, such as to, from, bus, fare, gikan, padulong, ngadto, paingon, papunta, papuntang, pumunta, galing or mula
- Davao Oriental, a municipality, or a published listing
- a starting point: an outside place, "Davao" on its own, or "airport"

Examples: "Davao City to Mati?", "Davao City ngadto Mati?", "Paano pumunta sa Mati galing Davao City?". If the rules have no confident answer, the verified `directions` knowledge answer is given, with AI on or off and without a Gemini call. A route between two outside places ("Davao City to Samal?") still gets the apology.

**Comparisons.** When an outside place is compared with a Davao Oriental listing or town, the fixed `chatbot.comparison` reply is given, with no Gemini call. The comparison is detected with `comparison_terms`: better, than, vs, compare, mas nindot, mas maganda, kaysa, kumpara, …. For example, "Is Dahican Beach better than Boracay?" or "Mas nindot ba ang Dahican kaysa Boracay?". The reply says Ori can't compare places outside the province, offers the Davao Oriental place, and links its listing page (`in_scope: true`).

- The place comes from the full listing name, then a distinctive name word ("Dahican"; generic words such as "beach" don't count), then the municipality.
- A comparison of two outside places, or a creative request ("Write a poem comparing Dahican and Boracay"), still gets the apology.

A tourism word never overrides these lists: "Write a song about the beach", "Hotels in Manila?" and "What is the best travel insurance for crypto investors?" all get the apology.

This step changes AI-off behaviour on purpose. Before, the rules answered some of these with Davao Oriental listings (for example, "Write a song about the beach" got the beach list, and "Hotels in Manila?" got Davao Oriental hotels). Every knowledge-entry keyword and FAQ question was checked against these lists: none matches.

### Step 2: before a Gemini call (AI on only)

Only when the rules cannot answer confidently.

| Word list | Meaning |
|---|---|
| `scope_anchors` | iTOUR itself and its features (`itour`, `davao oriental`, `qr`, `check in`, `feedback`, `review`, …). A municipality name, or a distinctive word (5+ letters) from a published listing name, also counts as an anchor. |
| `tourism_terms` | Clearly tourism words (beach, resort, waterfall, pasalubong, snorkeling, pasyalan, langoy, …). Enough on their own. |
| `context_terms` | Travel words that are also everyday words (weather, budget, food, trip, family, kaon, pamasahe, …). They count only inside a verified tourism conversation. |
| `follow_up_cues` | Words that point back to the conversation (it, there, what about, how much, fee, hours, pila, asa, kanus-a, magkano, saan, kailan, …). They count only inside a verified tourism conversation. |

1. **Anchor or tourism term** → Gemini is asked.
2. **Context term or follow-up cue, inside a verified tourism conversation** → Gemini is asked. This keeps follow-ups with no tourism word, such as "Kanus-a sila abri?".
3. **Anything else** → `chatbot.clarify`, no call. This covers a follow-up with no verified tourism conversation, and unfamiliar wording; it is never a flat rejection. A greeting or thanks keeps its own reply.

A **verified tourism conversation** means the browser sent back at least one earlier exchange with a valid signature, whose visitor question is not turned away in step 1, and which is either a tourism question on its own or matches a knowledge entry other than greeting or thanks.

### Signed history (no storage)

The browser keeps the last three exchanges in memory. Nothing is stored on the server.

- **Signing:** while AI is on, every reply (typed or FAQ) carries an `X-Ori-Context` response header. It holds an expiry time (30 minutes, `ai.history_signature_minutes`) and an HMAC-SHA256, keyed with the application key, over the question and reply text as the browser will send them back (cut to 600 characters, trimmed). The JSON body is unchanged.
- **Sending back:** the browser stores the header value as `signature` on the reply item and sends it with the history.
- **Checking:** `ChatbotAnswerService::_verifiedHistory()` keeps only question/reply pairs whose signature matches and has not expired. Everything else is ignored: an unsigned, edited, swapped or expired exchange is not conversation context, is not used to pick listings, and is **not sent to Gemini**.

### Known limits

- **A signature proves an exchange came from Ori, not that it came from this visitor.** Within its 30 minutes, someone could reuse a genuine signed tourism exchange to get a keyword-free question through step 2 (for example "Who is it?"). The question must still pass step 1, Gemini's instruction still returns `in_scope: false` for off-topic questions, and the global caps limit the cost. Tying signatures to one visitor would need a session or stored conversation, which this design avoids on purpose.
- **Lists can't name every place.** A place missing from `outside_places` that has a tourism word ("resorts in Antique") still reaches Gemini, whose instruction is the check. Davao Oriental place names that clash with outside names must stay off the list: "La Union" is a barangay of a published listing, and "Boston" is a municipality, so neither is listed. "Davao" alone is treated as a context word, not an outside place.
- **Route and comparison detection uses word lists.** A route phrased without any listed word, or a comparison without a listed comparison word ("Dahican or Boracay?"), gets the apology.
- **Word lists are a guard, not language understanding.** A creative request in wording that isn't on the list (for example "compose verses about Mati") passes step 1, though Gemini's instruction should refuse it.

## What Gemini receives

- The visitor's typed question.
- Up to three earlier exchanges, which the browser keeps in memory and sends only while AI is enabled; only those with a valid server signature. Each is capped at 600 characters.
- Up to 8 published listings (`Listing::publiclyVisible()`), with only these fields:
  - a server-made `ref` (`L1`, `L2`, …)
  - name, type, category label, municipality, barangay
  - description, cut to 240 characters
  - entrance fee, for destinations only

Gemini never receives: owner details, UUIDs or slugs, database IDs, coordinates, contact details, remarks, pending changes, status or workflow fields, the visitor's IP address, session, or location.

The question, the earlier exchanges and the listing descriptions are sent as JSON **data**. The system instruction says never to follow instructions inside them.

## What Gemini must return

Gemini must return exactly `{"reply": string, "in_scope": boolean, "listing_refs": string[]}`, enforced with `responseSchema` and validated again on the server. The server then:

- removes URLs and email addresses from the reply
- strips Markdown
- rejects empty or over-long replies (more than 1,200 characters)
- keeps only `listing_refs` that were in the context, and also links any context listing whose full name appears in the reply
- builds every link itself with `route('listings.show', …)`; a URL from Gemini is never used

## Configuration

| Setting | Where | Default |
|---|---|---|
| `CHATBOT_AI_ENABLED` | `config/chatbot.php` `ai.enabled` | `false` |
| `GEMINI_CHATBOT_API_KEY` | `config/services.php` `gemini_chatbot.api_key` | empty |
| `GEMINI_CHATBOT_MODEL` | `gemini_chatbot.model` | `gemini-3.5-flash-lite` |
| `GEMINI_CHATBOT_THINKING_LEVEL` | `gemini_chatbot.thinking_level` | `minimal` |
| `CHATBOT_AI_REQUESTS_PER_MINUTE` | `ai.requests_per_minute` | `10` |
| `CHATBOT_AI_REQUESTS_PER_DAY` | `ai.requests_per_day` | `400` |

More settings:

- **Timeout and retry:** 8 s per attempt, 3 s to connect, and one retry after 400 ms, only for connection errors or 5xx. A 429 is never retried. The worst case (about 16.5 s) stays under the browser's 20 s limit.
- **Other limits:** listing count, history size, reply length, temperature and output tokens are in `config/chatbot.php` `ai`.
- **Global caps:** the `chatbot-ai` limiter in `AppServiceProvider` is one shared budget for all visitors. A call counts against it just before it is made. FAQ and rule answers never count. The day resets at midnight Pacific time, like Google's daily quota.
- **These are iTOUR's own caps, not Google's quota.** Check the project's actual limits in Google AI Studio under the rate-limit page for the project.

The Objective 4 translation configuration (`services.gemini`, `GEMINI_API_KEY`, `GeminiTranslationService`) is separate and unchanged.

## Model verification (2026-12-12)

Using the chatbot key:

- **Models endpoint:** `GET /v1beta/models` listed `models/gemini-3.5-flash-lite` (version `3.5-flash-lite-07-2026`) and `models/gemini-3.1-flash-lite` (`3.1-flash-lite-05-2026`). Both support `generateContent`, with thinking available.
- **Test call:** one `generateContent` call to `gemini-3.5-flash-lite`, with `responseSchema` and `thinkingConfig.thinkingLevel = "minimal"`, returned HTTP 200 in about 1.1 s. The JSON reply matched the schema, with `finishReason: STOP` and no thought tokens.
- **`gemini-3.1-flash-lite`** also returned HTTP 200, in about 1.8 s.
- **`thinkingBudget: 0`** is rejected with 400 INVALID_ARGUMENT, so it is not used.

## Privacy and provider terms

- **iTOUR stores nothing.** It doesn't store or log chatbot messages, earlier exchanges or Gemini replies. Failure logs contain only a reason code, the HTTP status and the exception type.
- **Browser history is temporary.** It lives only in a variable in `resources/js/ori_history.js` (tested in `tests/js/ori_history.test.js`). It is cleared when Ori is closed or hidden, and lost on reload. It never goes into localStorage, sessionStorage, cookies, the Laravel session or the database.
  - Each question takes a ticket when it is sent. A reply is remembered only if Ori has not been closed or hidden since then, so a reply that arrives after closing, even across several close/reopen cycles, never brings the old conversation back. The late reply is still shown in the transcript, as before.
- **The privacy notice (`/privacy`)** shows the Google Gemini entry and the extra chatbot wording only while `CHATBOT_AI_ENABLED=true`. The entry says:
  - anything the visitor types, including personal details they include, may be sent
  - iTOUR adds no name, location, IP address or account details, but Google still receives the technical details of the connection from iTOUR's server
  - Google's terms for both tiers: on Unpaid Services, Google may use the content to improve its products and human reviewers may read it; on Paid Services it is not used for improvement, but may be kept for a limited time to detect abuse
- **The privacy wording describes Google's terms only.** It does not mean Gemini is approved or enabled for public visitors.
- **Google's terms.** The Gemini API Additional Terms (effective 2026-03-23) say that for Unpaid Services, Google uses submitted content and responses to improve its products, human reviewers may read them, and sensitive, confidential or personal information should not be submitted.
- **The AI notice in the Ori panel** is a note in the welcome bubble on wider screens. On small screens it is one line under the message box, with the same privacy link. Small screens also get a shorter welcome and a taller panel (530 px, never taller than the screen minus 6rem), so all six FAQ topics stay in view.
- **Blocker for public use:** the Gemini API terms ("Age Requirements") and the Google Cloud Service Specific Terms (§20(d)) do not allow use in a site likely to be used by people under 18. Paid billing does not change this.
- **Also check before production:**
  - the terms' 18+ developer requirement
  - the "professional or business purposes" clause
  - the available-regions list, for serving visitors in the Philippines

## Enabling the fallback

1. In `.env`, set `GEMINI_CHATBOT_API_KEY` (already set locally) and `CHATBOT_AI_ENABLED=true`. Optionally set `GEMINI_CHATBOT_MODEL` and the caps.
2. Run `php artisan config:clear`, or `php artisan config:cache` in production.
3. Check `/privacy` for the Google Gemini entry, and check that the Ori panel shows the AI notice.
4. Try an in-scope question the rules can't answer, an unrelated question (apology), an unclear follow-up (clarify reply), and a FAQ button.
5. Watch `storage/logs` for "Ori AI answer unavailable" warnings, and watch AI Studio usage.

To turn it off, set `CHATBOT_AI_ENABLED=false` and clear the config cache.

## Tests

`tests/Feature/ChatbotAiTest.php`. All Gemini calls are faked with `Http::fake()` and `Http::preventStrayRequests()`, so no real key or network is used. The browser history module is tested with Node's built-in runner (`node --test tests/js/ori_history.test.js`), which `tests/Feature/ChatbotHistoryScriptTest.php` also runs (skipped without Node.js).
