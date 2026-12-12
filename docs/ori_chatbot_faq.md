# Ori Chatbot — Fixed FAQ

iTOUR — Davao Oriental Tourism Information System
Programmer/s: iTOUR Development Team
Copyright (c) 2026 iTOUR Development Team. All rights reserved.

## What it is

Ori, the public tourism chatbot, opens with six fixed FAQ topics:

1. Destinations
2. Accommodation
3. Food & Delicacies
4. Activities & Attractions
5. Municipalities
6. Travel Information

The visitor chooses a topic, then a question, and Ori shows the answer. After each answer there is a "Back to topics" button. The message box below stays available for questions the FAQ doesn't cover.

The FAQ is written by the development team. There is no PTO or LGU screen for editing it. It never calls an AI or any other outside service.

## How it works

| Part | Location |
|---|---|
| Topics, questions, FAQ-only answers | `config/chatbot.php`, `faq` key |
| Answer logic | `App\Services\ChatbotAnswerService::answerFaq()` |
| Endpoint | the existing `POST /chatbot` (`ChatbotController::ask`), body `{"faq_id": "<question id>"}` |
| Topic buttons and question data | `resources/views/components/chatbot.blade.php` (`#chatbot-faq-data` holds question text only) |
| Menu behavior | `resources/js/ori_faq.js`, started from `initChatbot()` in `resources/js/app.js` |
| Tests | `tests/Feature/ChatbotFaqTest.php` |

How a request works:

- A request carries either `message` (a typed question) or `faq_id`, never both.
- `faq_id` must be one of the configured question ids. Anything else returns HTTP 422.
- The response shape is unchanged: `{reply, in_scope, links}`.
- FAQ requests share the chatbot rate limit (`chatbot.requests_per_minute`, per IP).
- Nothing is stored or logged.

Each question has exactly one answer source:

- `entry`: the id of an existing knowledge entry. Its answer text, live published listings and link are reused, so the same text is never written twice.
- `answer`: text used only by the FAQ, with an optional named-route `link`. An `answer` question may also have a `source` that adds a live list:
  - `municipalities`: names from `tbl_municipalities`
  - `activities`: published "Things to do" from `tbl_activities`, each linked to Explore filtered by that activity

Listings always come from `Listing::publiclyVisible()`, and only public fields are shown.

## Rules for FAQ content

- State only facts that iTOUR actually shows or does.
- Never write entrance fees, operating hours, room rates, fares, contact numbers or directions into an answer. Point instead to:
  - the listing page
  - Explore (including its municipality fare notice)
  - the Contact section at the bottom of every page
  - the Emergency Hotlines page
- When adding a question, give it a unique `id` and exactly one answer source. The configuration test in `ChatbotFaqTest` enforces this.

## Waiting on the PTO

- **Local food question left out.** "What local food is Davao Oriental known for?" is not in the FAQ, because the codebase has no verified information about local dishes. Add it once the PTO provides verified content.
- **Pusan Point municipality conflict.** The published listing "Pusan Point" is stored in Governor Generoso, Brgy. Lavigan. The "Catch the country's first sunrise" activity summary in `database/seeders/ActivitySeeder.php` says Pusan Point is in Caraga. No data was changed. The PTO must confirm the correct municipality and correct the record through the normal Tourism Directory workflow. FAQ answers don't name Pusan Point's town; listing answers show whatever the published record says.

## Changes to existing answers (2026-12-12)

These answers changed for typed questions as well as for the FAQ:

- **Emergency:** now points to the Emergency Hotlines page and links to it. The old answer wrongly said the numbers were in the footer.
- **Directions:** now explains both route options on Explore. "Get directions" shows the place on the iTOUR map. "Show route from my location" asks permission and sends the visitor's position, for that request only, to Mapbox for a road route with an estimated distance and travel time; iTOUR doesn't store it. Find Near Me distances are straight-line.

## AI fallback

FAQ selections never use AI. The optional Gemini fallback, which is off by default, is used only for typed questions the rules can't answer. See `docs/ori_chatbot_ai.md`.
