{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public privacy notice.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.public title="Privacy Notice">
    <div class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
        <h1 class="text-2xl sm:text-3xl">Privacy Notice</h1>
        <p class="mt-2 text-sm text-sand-600">Last reviewed: {{ now()->format('F Y') }}</p>

        <div class="mt-8 space-y-8 text-sm leading-relaxed text-sand-700 sm:text-base">
            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Who we are</h2>
                <p class="mt-2">
                    iTOUR is operated by the Provincial Tourism Office (PTO) of Davao Oriental, with the
                    municipal tourism offices (LGUs) and registered tourism establishments of the province
                    as co-users of the system.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">What we collect</h2>
                <ul class="mt-2 list-disc space-y-1.5 pl-5">
                    <li>
                        <strong>QR visitor arrival forms</strong> — name, gender, place of origin
                        (local/foreign), and companion headcounts, submitted when you scan an establishment's
                        check-in QR code.
                    </li>
                    <li>
                        <strong>Tourist feedback</strong> you choose to submit about a destination or establishment — your
                        feedback text, and optionally your name and visit date, together with the time you gave consent.
                        No account, contact details, or location are collected with it.
                    </li>
                    <li><strong>Staff accounts</strong> — name, email, and role, for PTO, LGU, and establishment users who log in to manage listings.</li>
                </ul>
                <p class="mt-3">
                    <strong>Your location (Find Near Me).</strong> Only when you choose Allow Location, your device's
                    current location is sent once to iTOUR, rounded to about 11 metres, and used for that one
                    nearby search. It is not stored in our database, logs, or your session, and it is never
                    shared with anyone else.
                </p>
                <p class="mt-3" data-privacy-chatbot>
                    <strong>Chatbot messages (Ori).</strong> What you type to Ori is used only to answer it. iTOUR
                    does not store your chatbot conversation in its database, logs, or your session. Ori's topic
                    buttons (FAQ) and its fixed answers come from iTOUR itself.
                    @if (config('chatbot.ai.enabled'))
                        If Ori cannot answer a typed tourism question itself, the question may be sent to Google
                        Gemini to write the answer (see Third parties). So that Ori can follow up, your browser keeps
                        your last three exchanges with Ori in memory until you close Ori or reload the page.
                    @endif
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Saved tourism directory (offline browsing)</h2>
                <p class="mt-2">
                    So you can still browse when you have no connection, iTOUR may save a copy of its published
                    tourism directory on your device, in your browser's Cache Storage. This happens when you visit
                    the public pages in a browser that supports it. It is public tourism information, the same for
                    every visitor, not private account information, and your browser downloads it without sending
                    your iTOUR cookies.
                </p>
                <ul class="mt-2 list-disc space-y-1.5 pl-5">
                    <li><strong>What is saved</strong> — for each published listing: name, slug (the name used in its web address), category, type, municipality, barangay, and description, as published. The copy also records when it was saved.</li>
                    <li><strong>How long</strong> — at most 24 hours. It is not shown once it is that old, and it is deleted the next time iTOUR checks it in your browser. Until you reconnect, it may show listings that have since changed or been withdrawn.</li>
                    <li><strong>Replacing and removing</strong> — while you are online on a public page, an older copy is replaced as a whole. It is also deleted when your browser finds that the feature has been turned off. You can delete it at any time by clearing this site's data in your browser.</li>
                </ul>
                <p class="mt-3">
                    This offline directory does not save forms or anything you submit, signed-in pages, or personal
                    account information.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Why we collect it</h2>
                <p class="mt-2">
                    Arrival and feedback data is used to produce tourism statistics and reports for the
                    province and its municipalities — visitor volume, origin, and satisfaction trends that
                    inform tourism planning. Staff account data exists only so authorized users can manage
                    listings, reports, and photos.
                </p>
                <p class="mt-3">
                    <strong>How feedback is analyzed.</strong> Feedback is read in English. If you write in another
                    language (for example Bisaya or Tagalog), its text is first sent to an external translation service
                    to be translated into English. The English text is then scored with a fixed tourism word list — not
                    AI — to measure positive, neutral, or negative experiences and recurring concerns for tourism
                    analysis. Your original words are kept as you wrote them, and the results are never shown publicly.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Who sees it</h2>
                <p class="mt-2">
                    Arrival and feedback data tied to a specific establishment is visible to the PTO, the
                    LGU tourism office of that establishment's municipality, and the establishment itself.
                    Consolidated statistics (not individual visitor records) may be shared more broadly as
                    part of provincial tourism reporting.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Third parties</h2>
                <p class="mt-2">We don't sell your data. A few third-party services help run the site and do receive some data:</p>
                <ul class="mt-2 list-disc space-y-1.5 pl-5">
                    <li><strong>Mapbox</strong> — powers the maps; receives your IP address and the map area you view. If you choose "Show route from my location", your browser also sends your current position to Mapbox for that one request to draw the route; iTOUR does not receive, store, or log it. When you view a map, the Mapbox map library may also save map tiles (small pieces of the map image and map data) on your device, in your browser's Cache Storage. The library manages that storage: iTOUR does not set how long the tiles are kept and does not delete them. You can remove them by clearing this site's data in your browser. When you view a map, the Mapbox library also stores an identifier in your browser's local storage and sends Mapbox map-loading, style-loading, and performance information to its servers.</li>
                    <li><strong>OpenAI (translation service)</strong> — receives only the text of feedback that is not in English, so it can be translated into English for tourism analysis. Your name, visit date, and IP address are not sent with it. Please don't include personal details in your feedback.</li>
                    @if (config('chatbot.ai.enabled'))
                        <li data-privacy-gemini-chatbot><strong>Google Gemini (Ori chatbot)</strong> — only when Ori cannot answer a typed question about Davao Oriental tourism or iTOUR from its topic buttons or fixed answers, iTOUR's server sends Google's Gemini service that question exactly as you typed it, together with your last three exchanges with Ori in the open chat and public information about published listings (name, type, category, municipality, barangay, a short description, and a destination's entrance fee), so it can write the answer. Anything you type in those messages, including any personal details you choose to include, may be sent. iTOUR does not add your name, location, IP address, or account details to what it sends; like any online service, Google still receives the technical details of the connection from iTOUR's server. Topic-button (FAQ) answers and Ori's fixed answers never use Gemini. iTOUR does not store your chatbot conversation. What Google does with what it receives is set by Google's own terms, which depend on whether the Gemini service used is free or paid. In summary: on Google's free (unpaid) service, Google may use what is sent and the answers to improve its products, and human reviewers may read them; on Google's paid service, Google does not use them to improve its products, but may keep them for a limited time to detect abuse. Google's current terms apply. Please don't type personal details to Ori.</li>
                    @endif
                    <li><strong>Our hosting provider</strong> — stores the application and its database, and sees standard web traffic logs (IP address, pages requested) like any hosted web application.</li>
                </ul>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">How long we keep it</h2>
                <p class="mt-2 rounded-sm border border-dashed border-sand-300 bg-sand-100 px-4 py-3">
                    <strong>Not yet confirmed.</strong> A specific retention period for arrival records and
                    feedback is to be confirmed by the Provincial Tourism Office. This page will be updated
                    once that period is set.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Your rights</h2>
                <p class="mt-2">
                    Under the Data Privacy Act of 2012 (Republic Act No. 10173), you have the right to be
                    informed, to access, to object, to correct, to erase or block, to data portability, and
                    to file a complaint regarding your personal data. To exercise any of these rights,
                    contact us using the details below.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Contact</h2>
                <p class="mt-2 rounded-sm border border-dashed border-sand-300 bg-sand-100 px-4 py-3">
                    <strong>Not yet confirmed.</strong> A designated Data Protection Officer (DPO) contact
                    for the Provincial Tourism Office has not been published here yet. In the meantime,
                    reach the PTO at
                    <a href="mailto:tourism@davaooriental.gov.ph" class="font-semibold text-primary-700 hover:text-primary-900">tourism@davaooriental.gov.ph</a>
                    or (087) 388 3611.
                </p>
            </section>
        </div>
    </div>
</x-layouts.public>
