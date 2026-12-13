{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Role-specific User Guide walkthrough and the Help & Support dialog for the dashboard portals.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['user'])

{{-- Opened from the account menu's "User Guide" / "Help & Support" items
     (data-walkthrough-open / data-help-open) and, once per role per browser,
     automatically on first visit (initWalkthrough() in resources/js/dashboard.js).
     The steps describe the pages each role really has in its sidebar. --}}
@php
    $strRoleKey = $user->usr_role->value;

    // 'target' is the data-tour hook the spotlight points at; when it is not on
    // the current page (or the role has no such menu) the card is centered.
    $arrSteps = match (true) {
        $user->isPto() => [
            ['target' => 'dashboard-overview', 'icon' => 'ti-layout-dashboard', 'title' => 'Province-Wide Overview', 'text' => 'These cards show verified tourist arrivals and reporting status across the City of Mati and the other 10 municipalities of Davao Oriental. Use the filters below them to change the year or month.'],
            ['target' => 'nav-municipalReports', 'icon' => 'ti-clipboard-check', 'title' => 'Step 1: Track LGU Compliance', 'text' => 'Click LGU Submissions to see which LGUs have submitted their municipal reports. Open a report to review it, or return it to the LGU for correction.'],
            ['target' => 'nav-monthlyReports', 'icon' => 'ti-calendar-event', 'title' => 'Step 2: Provincial Reports', 'text' => 'Click Provincial Reports to generate the consolidated Davao Oriental tourism report from the verified municipal reports.'],
            ['target' => 'nav-directory', 'icon' => 'ti-list-details', 'title' => 'Step 3: Manage the Directory', 'text' => 'Click Tourism Directory to review and publish destinations and establishments. Hotlines, Announcements and Users in the same menu keep public content and accounts up to date.'],
            ['target' => 'profile-menu', 'icon' => 'ti-user-circle', 'title' => 'Need Help Later?', 'text' => 'Open your account menu anytime to visit Help & Support or replay this User Guide.'],
        ],
        $user->isLgu() => [
            ['target' => 'dashboard-overview', 'icon' => 'ti-layout-dashboard', 'title' => 'Your Municipal Overview', 'text' => 'Monitor tourist arrivals, reporting status and tourism activity across your municipality or city here.'],
            ['target' => 'nav-directory', 'icon' => 'ti-building-store', 'title' => 'Step 1: Manage Local Listings', 'text' => 'Click Tourism Directory, then Establishments or Attractions, to keep listings in your municipality accurate and submit them to the Provincial Tourism Office for review.'],
            ['target' => 'nav-users', 'icon' => 'ti-users-group', 'title' => 'Step 2: Establishment Accounts', 'text' => 'Click Accounts to create logins for establishments in your municipality and see who has an account.'],
            ['target' => 'nav-reports.monthly', 'icon' => 'ti-clipboard-check', 'title' => 'Step 3: Review Establishment Submissions', 'text' => 'Click Establishment Submissions to review what establishments submitted, return reports that need correction, then consolidate and submit the municipal report to the PTO.'],
            ['target' => 'profile-menu', 'icon' => 'ti-user-circle', 'title' => 'Account and Guide', 'text' => 'Open your account menu anytime to visit Help & Support or replay this User Guide.'],
        ],
        default => [],
    };

    // Summary comment: an establishment account only gets the steps for pages
    // its sidebar really has (DashboardNavigation::_establishmentSections()):
    // arrival and monthly-report steps only when its type records arrivals,
    // and a destination's account has Photos instead of Establishment Profile.
    if ($arrSteps === []) {
        $objListing = $user->establishment;
        $blnRecordsArrivals = $objListing?->requiresArrivalRecords() ?? false;
        $blnIsDestination = $objListing?->lst_category === 'destinations';

        $arrMiddleSteps = array_values(array_filter([
            $blnRecordsArrivals ? ['target' => 'nav-arrivals', 'icon' => 'ti-send', 'title' => 'Record Tourist Arrivals', 'text' => 'Click Arrival Management, then Record Arrival, to log arrivals and where guests come from. Arrival Records lists everything you have saved.'] : null,
            $blnIsDestination
                ? ['target' => 'nav-establishment.photos', 'icon' => 'ti-photo', 'title' => 'Add Photos', 'text' => 'Click Photos to send photos of your destination to your LGU Tourism Office for approval before they appear in the public directory.']
                : ['target' => 'nav-establishment.profile', 'icon' => 'ti-info-circle', 'title' => 'Keep Your Details Updated', 'text' => 'Click Establishment Profile to update your contact details, operating information and photos so the public directory stays accurate.'],
            $blnRecordsArrivals ? ['target' => 'nav-reports.monthly', 'icon' => 'ti-calendar-event', 'title' => 'Submit Your Monthly Report', 'text' => 'At month-end, click Monthly Reports to review your recorded figures and submit the report to your LGU Tourism Office.'] : null,
        ]));

        $intStepNumber = 0;
        $arrSteps[] = ['target' => 'dashboard-overview', 'icon' => 'ti-layout-dashboard', 'title' => 'Your Property Overview', 'text' => $blnRecordsArrivals
            ? 'Check your recent tourist arrivals, guest feedback and activity here before recording new entries.'
            : 'Check your guest feedback and recent activity here.'];

        foreach ($arrMiddleSteps as $arrStep) {
            $intStepNumber++;
            $arrStep['title'] = 'Step '.$intStepNumber.': '.$arrStep['title'];
            $arrSteps[] = $arrStep;
        } // end foreach middle step

        $arrSteps[] = ['target' => 'profile-menu', 'icon' => 'ti-user-circle', 'title' => 'Need Help Later?', 'text' => 'Open your account menu anytime to visit Help & Support or replay this User Guide.'];
    }

    $strContact = match (true) {
        $user->isPto() => 'the iTOUR system administrators',
        $user->isLgu() => 'the Provincial Tourism Office (PTO)',
        default => 'your municipal tourism office (LGU)',
    };

    $intStepCount = count($arrSteps);
@endphp

{{-- User Guide: interactive spotlight tour. The root is a full-screen
     transparent layer (blocks clicks while touring); the frame dims the page
     around the target with a huge box-shadow, and the card is placed beside it
     by initWalkthrough() in resources/js/dashboard.js. --}}
<div
    id="walkthrough-modal"
    data-walkthrough
    data-walkthrough-key="itour_walkthrough_completed_{{ $strRoleKey }}"
    class="fixed inset-0 z-[70] hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="walkthrough-title"
>
    <div data-walkthrough-dim class="absolute inset-0 hidden bg-black/55 backdrop-blur-xs"></div>
    <div
        data-walkthrough-frame
        class="pointer-events-none absolute hidden rounded-md ring-2 ring-accent-500 transition-all duration-200"
        style="box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.55)"
    ></div>

    <div data-walkthrough-card class="absolute w-[calc(100vw-1.5rem)] max-w-sm overflow-hidden rounded-2xl shadow-2xl">
        <div class="flex items-start justify-between gap-3 bg-primary-900 px-4 py-3 text-sand-0">
            <div>
                <span data-walkthrough-badge class="inline-flex rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold">Step 1 of {{ $intStepCount }}</span>
                <h2 id="walkthrough-title" class="mt-1.5 font-display text-base font-bold text-sand-0">iTOUR User Guide</h2>
            </div>
            <button type="button" data-walkthrough-skip class="text-sm text-white/80 hover:text-white">Skip</button>
        </div>

        <div class="bg-sand-50 px-4 py-4">
            @foreach ($arrSteps as $intIndex => $arrStep)
                <div data-walkthrough-step data-target="{{ $arrStep['target'] }}" @class(['hidden' => $intIndex > 0]) aria-live="polite">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-100 text-accent-600">
                            <i class="ti {{ $arrStep['icon'] }} text-xl" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h3 class="font-display text-base font-bold text-sand-900">{{ $arrStep['title'] }}</h3>
                            <p class="mt-1 text-sm leading-relaxed text-sand-600">{{ $arrStep['text'] }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-between gap-3 border-t border-sand-200 bg-sand-0 px-4 py-3">
            <div class="flex items-center gap-1.5" aria-hidden="true">
                @foreach ($arrSteps as $intIndex => $arrStep)
                    <span data-walkthrough-dot @class(['h-2 rounded-full transition-all', 'w-5 bg-primary-700' => $intIndex === 0, 'w-2 bg-sand-300' => $intIndex !== 0])></span>
                @endforeach
            </div>
            <div class="flex items-center gap-2">
                <button type="button" data-walkthrough-back class="invisible rounded-sm border border-sand-300 bg-sand-0 px-3.5 py-1.5 text-sm font-semibold text-sand-800 hover:border-primary-300">Back</button>
                <button type="button" data-walkthrough-next class="rounded-sm bg-accent-500 px-3.5 py-1.5 text-sm font-semibold text-sand-0 hover:bg-accent-600">Next</button>
            </div>
        </div>
    </div>
</div>

{{-- Help & Support. overflow-y-auto: on a short screen (a phone held
     sideways) the dialog scrolls instead of being cut off. --}}
<div id="help-modal" data-help-modal class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="help-title">
    <div data-help-backdrop class="flex min-h-full items-center justify-center bg-black/50 p-4 backdrop-blur-xs">
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-sand-50 shadow-2xl">
            <div class="flex items-center justify-between gap-3 bg-primary-900 px-5 py-4 text-sand-0">
                <h2 id="help-title" class="font-display text-lg font-bold text-sand-0">Help &amp; Support</h2>
                <button type="button" data-help-close class="text-sm text-white/80 hover:text-white">Close</button>
            </div>
            <div class="space-y-4 px-5 py-5 text-sm leading-relaxed text-sand-700">
                <p>New to iTOUR or not sure where to start? The User Guide highlights the main pages of your portal in {{ $intStepCount }} short steps.</p>
                <button type="button" data-help-open-guide class="inline-flex items-center gap-2 rounded-sm bg-accent-500 px-4 py-2 text-sm font-semibold text-sand-0 hover:bg-accent-600">
                    <i class="ti ti-book-2" aria-hidden="true"></i>
                    Open the User Guide
                </button>
                <p class="border-t border-sand-200 pt-4">Still need help with your account, records or reports? Please contact {{ $strContact }}.</p>
            </div>
        </div>
    </div>
</div>
