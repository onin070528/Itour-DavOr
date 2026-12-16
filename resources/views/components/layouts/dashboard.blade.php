{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Layout for the PTO, LGU and Establishment dashboards — sidebar, header and toasts.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props([
    'user',
    'navSections' => [],
    'pageTitle' => 'Dashboard',
    'accountHeading' => 'Account',
    'profileHref' => null,
    'settingsHref' => '#',
    'showBreadcrumb' => true,
    'breadcrumb' => null,
    // Reporting pages: [[label, href|null], ...] ending at the current page.
    'trail' => null,
])

@php
    // Establishment has a dedicated profile page; PTO and LGU manage their
    // profile from within Settings, so "My Profile" points there instead
    // unless a page explicitly overrides it.
    // LGU accounts show "<Municipality> Tourism" in the account menu (their
    // own account name is a personal/test label); initials skip "City of".
    $strMenuName = $user->isLgu() && $user->usr_organization_subtitle
        ? $user->usr_organization_subtitle.' Tourism'
        : $user->usr_name;
    $strMenuInitials = collect(explode(' ', $strMenuName))
        ->reject(fn ($strPart) => in_array(strtolower($strPart), ['city', 'of'], true))
        ->map(fn ($strPart) => mb_substr($strPart, 0, 1))->take(2)->implode('');
    $profileHref ??= $user->usr_role === \App\Enums\UserRole::Establishment
        ? route('establishment.profile')
        : $settingsHref;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($user->usr_role === \App\Enums\UserRole::Establishment)
            {{-- Opaque marker that ties offline-saved arrivals to this account (no id is exposed). --}}
            <meta name="itour-queue-owner" content="{{ substr(hash_hmac('sha256', (string) $user->usr_id, (string) config('app.key')), 0, 24) }}">
        @endif

        <title>{{ $pageTitle }} · iTOUR</title>
        <x-pwa-head />

        @fonts
        @stack('head')

        @vite(array_filter([
            'resources/css/app.css',
            'resources/css/tabler_icons.css',
            'resources/js/app.js',
            in_array($user->usr_role, [\App\Enums\UserRole::PtoAdministrator, \App\Enums\UserRole::Lgu, \App\Enums\UserRole::Establishment], true) ? 'resources/js/dashboard.js' : null,
            $user->usr_role === \App\Enums\UserRole::Establishment ? 'resources/js/establishment.js' : null,
        ]))
    </head>
    {{-- h-dvh: follows the visible screen height as mobile browser toolbars
         show and hide, so the bottom of the scrolling main area is never
         hidden behind them (same as h-screen on desktop). --}}
    <body
        class="flex h-dvh overflow-hidden bg-sand-100 text-sand-900"
        @if (session('toast')) data-flash-toast="{{ session('toast') }}" data-flash-tone="{{ session('toast_tone', 'success') }}"
        @elseif ($errors->any()) data-flash-toast="{{ $errors->first() }}" data-flash-tone="danger"
        @endif
    >
        {{-- Below the `standard` (1024px) breakpoint the sidebar becomes an
             off-canvas drawer (fixed, translated off-screen, toggled via the
             header button below) so it never eats into the content column
             down to the 640×360 minimum viewport — see initSidebarDrawer()
             in resources/js/dashboard.js. At `standard` and up it reverts to
             the original always-visible flex-item sidebar. --}}
        <div data-sidebar-backdrop class="fixed inset-0 z-40 hidden bg-sand-900/50 standard:hidden" aria-hidden="true"></div>

        <aside
            id="dashboard-sidebar"
            data-sidebar
            class="fixed inset-y-0 left-0 isolate z-50 flex h-full w-64 max-w-[85vw] -translate-x-full flex-col overflow-hidden bg-primary-900 text-sand-0 transition-transform duration-200 standard:relative standard:z-auto standard:max-w-none standard:min-w-64 standard:translate-x-0 standard:shrink-0 standard:transition-none"
        >
            <x-dashboard.sunrise-watermark view-box="250 -40 440 440" preserveAspectRatio="xMidYMax slice" class="absolute bottom-0 left-0 -z-10 h-64 w-full text-primary-300 opacity-[0.1]" />

            <div class="flex items-center px-5 pt-6 pb-4">
                <a href="{{ url('/') }}" class="flex items-center gap-2">
                    <x-logo :dark="true" class="text-lg" />
                </a>
            </div>

            {{-- Role-based sidebar identity — one seal (the Provincial
                 Tourism Office's own artwork, clipped into a circle on a
                 white disc so it doesn't clash as a white square against
                 the navy sidebar), but the title/subtitle and card treatment
                 differ per role so PTO/LGU/Establishment each see their own
                 identity instead of a generic province-wide label.
                 bg-white/10 + border-white/10 is this app's own "card on the
                 dark sidebar" idiom (already used by the nav's active-item
                 state below) — used here in place of the slate/rounded-xl
                 classes originally specified, since this codebase has no
                 slate token and doesn't use rounded-xl anywhere. --}}
            @if ($user->isPto())
                <div class="mx-4 mb-5 flex items-center gap-3 rounded-md border border-white/10 bg-white/10 p-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white p-0.5 shadow-sm">
                        <img
                            src="{{ asset('storage/itour-images/davor-tourism-128.webp') }}"
                            alt="Provincial Government of Davao Oriental — Tourism Office seal"
                            class="h-full w-full rounded-full object-cover"
                        >
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm leading-tight font-semibold text-sand-0">Davao Oriental</p>
                        <p class="truncate text-xs leading-tight text-white/65">Provincial Tourism</p>
                    </div>
                </div>
            @elseif ($user->isLgu())
                <div class="mx-4 mb-5 flex items-center gap-2.5 rounded-md border border-white/10 bg-white/10 px-3 py-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white p-0.5 shadow-sm">
                        <img
                            src="{{ asset('storage/itour-images/davor-tourism-128.webp') }}"
                            alt="Provincial Government of Davao Oriental — Tourism Office seal"
                            class="h-full w-full rounded-full object-cover"
                        >
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm leading-tight font-semibold text-sand-0">{{ $user->usr_organization_subtitle }}</p>
                        <p class="truncate text-xs leading-tight text-white/65">Davao Oriental</p>
                    </div>
                </div>
            @else
                <div class="mx-4 mb-5 flex items-center gap-3 rounded-md border border-white/10 bg-white/10 p-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-white p-0.5 shadow-sm">
                        <img
                            src="{{ asset('storage/itour-images/davor-tourism-128.webp') }}"
                            alt="Provincial Government of Davao Oriental — Tourism Office seal"
                            class="h-full w-full rounded-full object-cover"
                        >
                    </span>
                    {{-- Establishment card: barangay and municipality only (the name is the dashboard
                         heading), so long names never truncate here. Falls back to
                         the account's own labels when no listing is linked. --}}
                    @php $objSidebarListing = $user->establishment; @endphp
                    <div class="min-w-0">
                        @if ($objSidebarListing)
                            <p class="truncate text-sm leading-tight font-semibold text-sand-0">{{ preg_replace('/^Brgy\.?\s*/i', '', (string) $objSidebarListing->lst_barangay) }}</p>
                            <p class="truncate text-xs leading-tight text-white/65">{{ $objSidebarListing->lst_municipality }}</p>
                        @else
                            <p class="truncate text-sm leading-tight font-semibold text-sand-0">{{ $user->usr_organization_name }}</p>
                            <p class="truncate text-xs leading-tight text-white/65">{{ $user->usr_organization_subtitle }}</p>
                        @endif
                    </div>
                </div>
            @endif

            <nav class="flex-1 overflow-y-auto px-3 pb-4 [scrollbar-gutter:stable]" aria-label="Dashboard" data-nav>
                @foreach ($navSections as $heading => $items)
                    <p class="mt-4 mb-1.5 px-2 text-[10px] font-bold tracking-widest text-white/45 uppercase">{{ $heading }}</p>
                    <ul class="flex flex-col gap-0.5">
                        @foreach ($items as $item)
                            <li>
                                @if (! empty($item['children']))
                                    {{-- Group heading: when one of its pages is open only that page
                                         gets the highlighted box; the heading just turns bright, so
                                         the two never look like two selected items. --}}
                                    <button
                                        type="button"
                                        data-nav-toggle
                                        data-tour="nav-{{ $item['key'] }}"
                                        aria-expanded="{{ $item['active'] ? 'true' : 'false' }}"
                                        @class([
                                            'flex w-full items-center gap-2 rounded-md border-l-[3px] border-transparent px-2.5 py-2 text-left text-sm font-semibold transition-colors hover:bg-white/10',
                                            'text-sand-0' => $item['active'],
                                            'text-white/78 hover:text-sand-0' => ! $item['active'],
                                        ])
                                    >
                                        <span class="flex min-w-0 flex-1 items-center gap-2.5">
                                            <i @class(['ti', $item['icon'], 'shrink-0 text-base', 'text-accent-500' => $item['active'] ?? false]) aria-hidden="true"></i>
                                            <span class="truncate">{{ $item['label'] }}</span>
                                        </span>
                                        @if (! empty($item['badge']))
                                            <x-dashboard.count-badge :count="$item['badge']" :nav-key="$item['key']" class="shrink-0" />
                                        @endif
                                        <i @class(['ti ti-chevron-down shrink-0 text-sm transition-transform', 'rotate-180' => $item['active']]) data-nav-chevron aria-hidden="true"></i>
                                    </button>
                                    {{-- CSS-grid accordion: grid-template-rows animates 0fr -> 1fr so the
                                         submenu's height transitions smoothly instead of the abrupt
                                         `hidden` toggle that used to snap every item below it up/down.
                                         The inner <ul> needs overflow-hidden so the 0fr row can actually
                                         clip it to zero instead of keeping its min-content height, and
                                         `inert` when closed keeps its links out of tab order / a11y tree. --}}
                                    <div
                                        data-nav-submenu
                                        @class([
                                            'grid transition-[grid-template-rows] duration-200 ease-out',
                                            'grid-rows-[1fr]' => $item['active'],
                                            'grid-rows-[0fr]' => ! $item['active'],
                                        ])
                                        @if (! $item['active']) inert @endif
                                    >
                                        {{-- A thin guide line ties the pages to their group. --}}
                                        <ul class="ml-[1.15rem] flex flex-col gap-0.5 overflow-hidden border-l border-white/15 pl-2">
                                            @foreach ($item['children'] as $child)
                                                <li>
                                                    <a
                                                        href="{{ $child['href'] }}"
                                                        data-tour="nav-{{ $child['key'] }}"
                                                        @class([
                                                            'flex items-center gap-2.5 rounded-md border-l-[3px] border-transparent px-2.5 py-2 text-sm font-semibold transition-colors',
                                                            'border-accent-500 bg-primary-500/30 text-sand-0' => $child['active'] ?? false,
                                                            'text-white/78 hover:bg-white/10 hover:text-sand-0' => ! ($child['active'] ?? false),
                                                        ])
                                                    >
                                                        <i @class(['ti', $child['icon'], 'shrink-0 text-sm', 'text-accent-500' => $child['active'] ?? false]) aria-hidden="true"></i>
                                                        <span class="truncate">{{ $child['label'] }}</span>
                                                        @if (! empty($child['badge']))
                                                            <x-dashboard.count-badge :count="$child['badge']" :nav-key="$child['key']" class="ml-auto" />
                                                        @endif
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @else
                                    <a
                                        href="{{ $item['href'] }}"
                                        data-tour="nav-{{ $item['key'] }}"
                                        @class([
                                            'flex items-center justify-between gap-2 rounded-md border-l-[3px] border-transparent px-2.5 py-2 text-sm font-semibold transition-colors',
                                            'border-accent-500 bg-primary-500/30 text-sand-0' => $item['active'] ?? false,
                                            'text-white/78 hover:bg-white/10 hover:text-sand-0' => ! ($item['active'] ?? false),
                                        ])
                                    >
                                        <span class="flex items-center gap-2.5">
                                            <i @class(['ti', $item['icon'], 'text-base', 'text-accent-500' => $item['active'] ?? false]) aria-hidden="true"></i>
                                            {{ $item['label'] }}
                                        </span>
                                        @if (! empty($item['badge']))
                                            <x-dashboard.count-badge :count="$item['badge']" :nav-key="$item['key']" />
                                        @elseif ($item['soon'] ?? ! ($item['active'] ?? false))
                                            <span class="rounded-sm bg-white/10 px-1.5 py-0.5 text-[9px] font-semibold tracking-wide text-white/50 uppercase">Soon</span>
                                        @endif
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </nav>

        </aside>

        <div class="flex min-w-0 flex-1 flex-col overflow-hidden">
            <header class="flex shrink-0 items-center justify-between gap-4 border-b border-sand-200 bg-sand-0 px-4 py-3.5 standard:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        data-sidebar-toggle
                        aria-expanded="false"
                        aria-controls="dashboard-sidebar"
                        aria-label="Toggle navigation menu"
                        class="flex shrink-0 items-center justify-center rounded-sm border border-sand-300 p-2 text-sand-700 standard:hidden"
                    >
                        <i class="ti ti-menu-2 text-lg" aria-hidden="true"></i>
                    </button>

                    {{-- Provincial Reports already repeats the role/portal context shown
                         in the sidebar header and account menu, so that page passes
                         :show-breadcrumb="false" to skip it here. --}}
                    @if ($trail)
                        <nav aria-label="Breadcrumb" class="min-w-0">
                            <ol class="flex flex-wrap items-center gap-x-1 text-sm text-sand-500">
                                @foreach ($trail as [$strCrumb, $strCrumbHref])
                                    <li class="flex items-center gap-x-1">
                                        @if (! $loop->first)
                                            <span class="mr-1 text-sand-300" aria-hidden="true">/</span>
                                        @endif
                                        @if ($loop->last)
                                            <span class="font-semibold text-sand-900" aria-current="page">{{ $strCrumb }}</span>
                                        @elseif ($strCrumbHref)
                                            <a href="{{ $strCrumbHref }}" class="text-primary-700 underline-offset-2 hover:underline">{{ $strCrumb }}</a>
                                        @else
                                            <span>{{ $strCrumb }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </nav>
                    @elseif ($showBreadcrumb)
                        <p class="min-w-0 truncate text-sm text-sand-500">
                            {{-- A page may pass [section, page] to override the default role / page title. --}}
                            {{ $breadcrumb[0] ?? $user->usr_role->title() }} <span class="mx-1 text-sand-300">/</span> <span class="font-semibold text-sand-900">{{ $breadcrumb[1] ?? $pageTitle }}</span>
                        </p>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-4">
                    @php
                        $objBellNotifications = $user->notifications()->latest()->limit(8)->get();
                        $intUnreadCount = $user->unreadNotifications()->count();
                    @endphp
                    <div class="relative">
                        <button type="button" data-dropdown-toggle class="relative text-sand-600" aria-label="Notifications{{ $intUnreadCount ? ' ('.$intUnreadCount.' unread)' : '' }}">
                            <i class="ti ti-bell text-lg" aria-hidden="true"></i>
                            @if ($intUnreadCount > 0)
                                <span class="absolute -top-1.5 -right-2 flex h-4 min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-bold text-sand-0">{{ $intUnreadCount > 9 ? '9+' : $intUnreadCount }}</span>
                            @endif
                        </button>

                        <div data-dropdown-menu class="absolute right-0 z-20 mt-2 hidden w-80 max-w-[calc(100vw-2rem)] rounded-md border border-sand-200 bg-sand-0 shadow-md">
                            <div class="flex items-center justify-between border-b border-sand-100 px-3.5 py-2.5">
                                <p class="text-sm font-semibold text-sand-900">Notifications</p>
                                @if ($intUnreadCount > 0)
                                    <form method="POST" action="{{ route('notifications.readAll') }}">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-primary-700 hover:underline">Mark all as read</button>
                                    </form>
                                @endif
                            </div>
                            <div class="max-h-80 overflow-y-auto">
                                @forelse ($objBellNotifications as $objBellNotification)
                                    {{-- POST: opening marks the notification read. --}}
                                    <form method="POST" action="{{ route('notifications.open', $objBellNotification->id) }}">
                                        @csrf
                                        <button type="submit" @class(['flex w-full items-start gap-2.5 border-b border-sand-100 px-3.5 py-2.5 text-left hover:bg-sand-50', 'bg-primary-50' => $objBellNotification->read_at === null])>
                                            <i class="ti {{ $objBellNotification->data['icon'] ?? 'ti-bell' }} mt-0.5 text-base text-primary-700" aria-hidden="true"></i>
                                            <span class="min-w-0">
                                                <span class="block text-sm text-sand-800">{{ $objBellNotification->data['message'] ?? 'You have a new notification.' }}</span>
                                                <span class="block text-xs text-sand-500">{{ $objBellNotification->created_at->diffForHumans() }}</span>
                                            </span>
                                        </button>
                                    </form>
                                @empty
                                    <p class="px-3.5 py-6 text-center text-sm text-sand-500">You're all caught up.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <div class="relative">
                        <button type="button" data-dropdown-toggle data-tour="profile-menu" class="flex cursor-pointer items-center gap-2.5 rounded-sm">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary-100 font-display text-sm font-bold text-primary-700">
                                {{ $strMenuInitials }}
                            </span>
                            <span class="hidden leading-tight sm:block">
                                <span class="block text-sm font-semibold text-sand-900">{{ $strMenuName }}</span>
                                <span class="block text-xs text-sand-500">{{ $user->isPto() ? 'Provincial Tourism Admin' : $user->usr_role->title() }}</span>
                            </span>
                            <i class="ti ti-chevron-down hidden text-sm text-sand-500 sm:block" aria-hidden="true"></i>
                        </button>

                        <div data-dropdown-menu class="absolute right-0 z-20 mt-2 hidden w-48 rounded-md border border-sand-200 bg-sand-0 py-1 shadow-md">
                            <a href="{{ $profileHref }}" class="flex items-center gap-2.5 px-3.5 py-2 text-sm text-sand-700 hover:bg-sand-50">
                                <i class="ti ti-user-circle text-base" aria-hidden="true"></i>
                                My Profile
                            </a>
                            <a href="{{ $settingsHref }}" class="flex items-center gap-2.5 px-3.5 py-2 text-sm text-sand-700 hover:bg-sand-50">
                                <i class="ti ti-settings text-base" aria-hidden="true"></i>
                                Settings
                            </a>
                            <button type="button" data-help-open class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm text-sand-700 hover:bg-sand-50">
                                <i class="ti ti-help-circle text-base" aria-hidden="true"></i>
                                Help &amp; Support
                            </button>
                            <button type="button" data-walkthrough-open class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm text-sand-700 hover:bg-sand-50">
                                <i class="ti ti-book-2 text-base" aria-hidden="true"></i>
                                User Guide
                            </button>
                            <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-sand-200 pt-1">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm text-sand-700 hover:bg-sand-50">
                                    <i class="ti ti-logout text-base" aria-hidden="true"></i>
                                    Log Out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 overflow-y-auto p-6">
                {{-- Informational only: a saved photo below the recommended resolution (App\Support\PhotoUploadLimits). --}}
                @if (session('photo_notice'))
                    <p role="status" data-photo-resolution-notice class="mb-4 flex items-start gap-2 rounded-sm bg-warning-bg px-3 py-2 text-sm text-warning-strong">
                        <i class="ti ti-info-circle mt-0.5" aria-hidden="true"></i>
                        <span>{{ session('photo_notice') }}</span>
                    </p>
                @endif
                {{ $slot }}
            </main>
        </div>

        <x-establishment.monthly-report-reminder :user="$user" />

        <x-walkthrough-modal :user="$user" />

        {{-- Shared confirmation dialog for submit / verify / enable / disable actions.
             Triggered via [data-confirm-trigger] — see resources/js/dashboard.js.
             Primary colour by default; red only for data-confirm-tone="danger". --}}
        <div id="confirm-modal" data-modal class="fixed inset-0 z-50 hidden">
            <div data-modal-backdrop class="flex min-h-full items-center justify-center bg-sand-900/50 p-4">
                <div class="w-full max-w-sm rounded-lg bg-sand-0 p-5 shadow-md">
                    <p data-confirm-title class="font-display text-base font-bold text-sand-900">Are you sure?</p>
                    <p data-confirm-message class="mt-1.5 text-sm text-sand-600">This action cannot be undone.</p>
                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" data-modal-close class="rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">
                            Cancel
                        </button>
                        <button type="button" data-confirm-button class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-sand-0 hover:bg-primary-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2">
                            Confirm
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
