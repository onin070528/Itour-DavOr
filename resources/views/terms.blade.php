{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Public Terms and Conditions. Personal data is covered by the
    Privacy Notice (privacy.blade.php), not repeated here. Draft wording,
    to be reviewed and approved by the Provincial Tourism Office.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.public title="Terms and Conditions">
    <div class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8">
        <h1 class="text-2xl sm:text-3xl">Terms and Conditions</h1>
        <p class="mt-2 text-sm text-sand-600">Last reviewed: {{ now()->format('F Y') }}</p>

        <div class="mt-8 space-y-8 text-sm leading-relaxed text-sand-700 sm:text-base">
            <p class="rounded-sm border border-dashed border-sand-300 bg-sand-100 px-4 py-3">
                <strong>Draft.</strong> These terms are awaiting review and approval by the Provincial Tourism
                Office of Davao Oriental. This page will be updated once they are approved.
            </p>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">About these terms</h2>
                <p class="mt-2">
                    iTOUR is the tourism information and monitoring system of the Provincial Tourism Office (PTO)
                    of Davao Oriental. By using iTOUR — browsing the directory, scanning a check-in QR code,
                    submitting feedback, using the chatbot, or signing in to a staff account — you agree to these
                    terms. How iTOUR handles personal information is explained in the
                    <a href="{{ route('privacy') }}" class="font-semibold text-primary-700 hover:text-primary-900">Privacy Notice</a>.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Tourism information</h2>
                <p class="mt-2">
                    Listings, events, entrance fees, opening hours, and contact details are provided for general
                    information and are reviewed by the PTO before they are published. They may change without
                    notice. Please confirm important details, such as fees, schedules, and availability, directly
                    with the destination or establishment before you travel.
                </p>
                <p class="mt-3">
                    Distances shown in iTOUR are straight-line distances, not road distances. Maps and directions
                    are provided by Mapbox and are a guide only.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">QR check-in</h2>
                <p class="mt-2">
                    Check-in QR codes are issued to individual tourism establishments. Submit the arrival form
                    only when you are actually visiting that establishment, and give accurate information.
                    Arrival records are used for tourism statistics of the province.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Feedback and reviews</h2>
                <p class="mt-2">Feedback you submit must be honest and about a real visit. Do not submit content that:</p>
                <ul class="mt-2 list-disc space-y-1.5 pl-5">
                    <li>is false, misleading, or written for or against an establishment in exchange for payment or favors;</li>
                    <li>is abusive, hateful, obscene, or threatening;</li>
                    <li>includes personal details of yourself or others, such as phone numbers or addresses;</li>
                    <li>is advertising, spam, or unrelated to tourism in Davao Oriental.</li>
                </ul>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Ori, the tourism chatbot</h2>
                <p class="mt-2">
                    Ori answers general questions about tourism in Davao Oriental and about iTOUR. Its answers are
                    for information only and may be incomplete or out of date. For emergencies, use the official
                    <a href="{{ route('hotlines') }}" class="font-semibold text-primary-700 hover:text-primary-900">emergency hotlines</a>.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Staff and establishment accounts</h2>
                <p class="mt-2">
                    Accounts are given only to authorized PTO, LGU, and tourism establishment users. If you have
                    an account, you must:
                </p>
                <ul class="mt-2 list-disc space-y-1.5 pl-5">
                    <li>keep your password private and not share your account;</li>
                    <li>submit only accurate and complete tourism records and listing information;</li>
                    <li>use the data you can see only for your official tourism work;</li>
                    <li>report suspected misuse of your account to the PTO right away.</li>
                </ul>
                <p class="mt-3">
                    The PTO may suspend or remove an account that breaks these terms. Actions in iTOUR are logged.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Acceptable use</h2>
                <p class="mt-2">
                    Do not attempt to access records or functions you are not authorized to use, disrupt or
                    overload the system, collect data from it automatically, or upload harmful files.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Photos and content</h2>
                <p class="mt-2">
                    Photos and descriptions in iTOUR belong to the PTO, the municipal tourism offices, the
                    establishments, or the credited photographers. Do not reuse them for commercial purposes
                    without permission from their owners. Establishments that upload photos confirm they have
                    the right to use them.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Limitation of liability</h2>
                <p class="mt-2">
                    iTOUR is provided as is. The PTO works to keep it accurate and available, but does not
                    guarantee that it is always error-free or uninterrupted, and is not responsible for the
                    services, prices, or conduct of the establishments listed.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Changes to these terms</h2>
                <p class="mt-2">
                    These terms may be updated from time to time. The date at the top of this page shows when
                    they were last reviewed. Continuing to use iTOUR after a change means you accept the updated terms.
                </p>
            </section>

            <section>
                <h2 class="font-display text-lg font-bold text-sand-900">Contact</h2>
                <p class="mt-2">
                    Questions about these terms can be sent to the Provincial Tourism Office at
                    <a href="mailto:tourism@davaooriental.gov.ph" class="font-semibold text-primary-700 hover:text-primary-900">tourism@davaooriental.gov.ph</a>
                    or (087) 388 3611.
                </p>
            </section>
        </div>
    </div>
</x-layouts.public>
