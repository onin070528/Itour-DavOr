{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Call-to-action band shown on the public pages.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<section class="bg-sand-50">
    <div class="mx-auto max-w-[1200px] px-4 py-16 sm:px-6 lg:px-8">
        <div class="grid gap-5 md:grid-cols-2">
            {{-- Directory card --}}
            <div class="flex gap-5 rounded-lg border border-sand-200 bg-sand-0 p-6 sm:p-8">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-primary-100 text-primary-700">
                    <i class="ti ti-info-circle text-xl" aria-hidden="true"></i>
                </span>
                <div>
                    <h2 class="text-xl font-bold text-sand-900 sm:text-2xl">Plan with verified local information</h2>
                    <p class="mt-3 text-sm leading-relaxed text-sand-700">
                        The directory lists destinations, establishments and tourism services for every municipality, with contact details and location information for trip planning.
                    </p>
                    <a href="{{ route('explore') }}" class="mt-5 inline-flex items-center gap-2 rounded-sm border border-sand-300 bg-sand-0 px-4 py-2 text-sm font-medium text-sand-900 transition-colors hover:bg-sand-100">
                        Open the directory
                        <i class="ti ti-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </div>

            {{-- Feedback card --}}
            <div class="flex gap-5 rounded-lg border border-sand-200 bg-accent-100 p-6 sm:p-8">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-sand-0 text-accent-600">
                    <i class="ti ti-quote text-xl" aria-hidden="true"></i>
                </span>
                <div>
                    <h2 class="text-xl font-bold text-sand-900 sm:text-2xl">Share your experience</h2>
                    <p class="mt-3 text-sm leading-relaxed text-sand-700">
                        Visitors can submit feedback in English, Filipino or Cebuano. Reports go to the tourism offices responsible for each destination, helping improve services where they are needed.
                    </p>
                    <a href="{{ route('feedback.create') }}" class="mt-5 inline-flex items-center gap-2 rounded-sm bg-accent-500 px-4 py-2 text-sm font-semibold text-sand-0 shadow-sm transition-colors hover:bg-accent-600">
                        Give feedback
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>
