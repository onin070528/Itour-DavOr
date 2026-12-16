{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: LGU dashboard for the account's municipality.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $trendLabels = ['month' => (string) $trendYear, 'year' => 'All Years'];
    $hasTrendData = collect($arrivalTrend['month'])->sum('value') > 0 || collect($arrivalTrend['year'])->sum('value') > 0;
    $sentimentTotal = array_sum($sentiment);
    $strDashboardTitle = $municipality === 'City of Mati' ? 'City Tourism Dashboard' : 'Municipal Tourism Dashboard';
    $positivePct = $sentimentTotal ? round(($sentiment['positive'] / $sentimentTotal) * 100) : 0;
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('lgu.settings')">
    <x-dashboard.page-header
        title="{{ $strDashboardTitle }}"
        description="Tourist arrivals, destinations, establishments, and tourist experience for {{ $municipality }}."
    />

    <x-dashboard.attention-card class="mt-6" :items="$attentionItems ?? []" />

    {{-- Summary Cards --}}
    <div data-tour="dashboard-overview" class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($summary as $card)
            <x-dashboard.kpi-card :label="$card['label']" :value="$card['value']" :delta="$card['delta']" :tone="$card['tone']" />
        @endforeach
    </div>

    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Tourist Arrival Overview --}}
        <div class="rounded-md border border-sand-200 bg-sand-0 p-5 lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-display text-base font-bold text-sand-900">Tourist Arrival Overview</h2>
                    <p class="text-xs text-sand-500">Verified arrivals in {{ $municipality }}</p>
                </div>
                @if ($hasTrendData)
                <div class="flex items-center gap-1 rounded-sm border border-sand-300 bg-sand-50 p-1 text-xs font-semibold">
                    @foreach ($trendLabels as $period => $label)
                        <button
                            type="button"
                            data-trend-period="{{ $period }}"
                            data-trend-target="lgu-dashboard-trend"
                            @class(['rounded-sm px-2.5 py-1.5 transition-colors', 'bg-sand-0 shadow-sm text-primary-700' => $period === 'month', 'text-sand-600' => $period !== 'month'])
                        >{{ $label }}</button>
                    @endforeach
                </div>
                @endif
            </div>

            @if ($hasTrendData)
                <div class="mt-4" id="lgu-dashboard-trend" data-trend-chart="lgu-dashboard-trend-data">
                    <svg class="h-36 w-full" preserveAspectRatio="none"></svg>
                    <div class="mt-2 flex justify-between text-[10px] text-sand-500" data-trend-labels></div>
                </div>
                <script type="application/json" id="lgu-dashboard-trend-data">@json($arrivalTrend)</script>
            @else
                <p class="mt-4 text-sm text-sand-500">No verified monthly reports for {{ $municipality }} yet.</p>
            @endif
        </div>

        {{-- Tourist Experience Overview --}}
        <div class="rounded-md border border-sand-200 bg-sand-0 p-5">
            <h2 class="font-display text-base font-bold text-sand-900">Tourist Experience Overview</h2>
            <p class="text-xs text-sand-500">{{ number_format($sentimentTotal) }} feedback entries</p>

            @if ($sentimentTotal)
                <div class="mt-4 flex items-center gap-5">
                    <x-dashboard.donut-chart
                        :segments="[
                            ['label' => 'Positive', 'value' => $sentiment['positive'], 'color' => 'var(--color-success)'],
                            ['label' => 'Neutral', 'value' => $sentiment['neutral'], 'color' => 'var(--color-warning)'],
                            ['label' => 'Negative', 'value' => $sentiment['negative'], 'color' => 'var(--color-danger)'],
                        ]"
                        :center-label="$positivePct.'%'"
                        center-sublabel="Positive"
                    />
                    <div class="flex flex-col gap-2 text-xs">
                        <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-success"></span>Positive <b class="ml-auto font-semibold">{{ $sentiment['positive'] }}</b></span>
                        <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-warning"></span>Neutral <b class="ml-auto font-semibold">{{ $sentiment['neutral'] }}</b></span>
                        <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-danger"></span>Negative <b class="ml-auto font-semibold">{{ $sentiment['negative'] }}</b></span>
                    </div>
                </div>
            @else
                <p class="mt-4 text-sm text-sand-500">No feedback recorded for {{ $municipality }} yet.</p>
            @endif

            <a href="{{ route('lgu.feedback.analytics') }}" class="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
                View Experience Analytics <i class="ti ti-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Establishment Performance (destinations do not record arrivals) --}}
        <div class="rounded-md border border-sand-200 bg-sand-0 p-5 lg:col-span-2">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-display text-base font-bold text-sand-900">Establishment Performance</h2>
                    <p class="text-xs text-sand-500">Ranked by verified arrivals in {{ $trendYear }}</p>
                </div>
                <a href="{{ route('lgu.directory.establishments') }}" class="text-xs font-semibold text-primary-700 hover:text-primary-900">View all</a>
            </div>

            @if (count($topEstablishments))
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[480px] text-sm">
                        <thead>
                            <tr class="border-b border-sand-200 text-left text-xs font-semibold text-sand-500 uppercase">
                                <th class="py-2 pr-2">#</th>
                                <th class="py-2 pr-2">Establishment</th>
                                <th class="py-2 pr-2 text-right">Verified Arrivals</th>
                                <th class="py-2 pr-2 text-right">Feedback</th>
                                <th class="py-2 pr-2 text-right">Positive</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sand-100">
                            @foreach ($topEstablishments as $row)
                                <tr>
                                    <td class="py-2 pr-2 text-sand-500">{{ $row['rank'] ?? '—' }}</td>
                                    <td class="py-2 pr-2">
                                        <span class="block font-medium text-sand-900">{{ $row['destination'] }}</span>
                                        @if ($row['category'])
                                            <span class="block text-xs text-sand-500">{{ $row['category'] }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-2 text-right">
                                        @if ($row['total'] !== null)
                                            <span class="font-semibold text-sand-800">{{ number_format($row['total']) }}</span>
                                        @else
                                            <span class="text-xs text-sand-400">No report</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-2 text-right text-sand-700">{{ number_format($row['feedbackCount']) }}</td>
                                    <td class="py-2 pr-2 text-right text-sand-700">{{ $row['positivePercent'] !== null ? $row['positivePercent'].'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="mt-3 text-sm text-sand-500">No establishments that record tourist arrivals in {{ $municipality }} yet.</p>
            @endif
        </div>

        {{-- Recent Activity --}}
        <div class="rounded-md border border-sand-200 bg-sand-0 p-5">
            <h2 class="font-display text-base font-bold text-sand-900">Recent Activity</h2>
            @if (count($recentActivity))
                <ul class="mt-3 flex flex-col gap-3">
                    @foreach ($recentActivity as $activity)
                        <li class="flex gap-2.5">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700">
                                <i class="ti {{ $activity['icon'] }} text-sm" aria-hidden="true"></i>
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-sand-900">{{ $activity['title'] }}</p>
                                <p class="text-xs text-sand-500">{{ $activity['description'] }}</p>
                                <p class="mt-0.5 text-[10px] text-sand-400">{{ $activity['time']->diffForHumans() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-3 text-sm text-sand-500">No recent activity for {{ $municipality }}.</p>
            @endif
        </div>
    </div>

    {{-- Establishment Overview --}}
    <div class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
        <div class="flex items-center justify-between">
            <h2 class="font-display text-base font-bold text-sand-900">Establishment Overview</h2>
            <a href="{{ route('lgu.directory.establishments') }}" class="text-xs font-semibold text-primary-700 hover:text-primary-900">View all</a>
        </div>
        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div>
                <p class="text-xs font-medium text-sand-500">Total Establishments</p>
                <p class="mt-1 font-display text-2xl font-extrabold text-sand-900">{{ $establishmentCount }}</p>
            </div>
            <div class="sm:col-span-2">
                <p class="text-xs font-medium text-sand-500">By Category</p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @forelse ($establishmentCategories as $cat)
                        <span class="rounded-sm bg-sand-100 px-2 py-1 text-xs font-medium text-sand-700">{{ $cat['label'] }} <b>{{ $cat['count'] }}</b></span>
                    @empty
                        <p class="text-sm text-sand-500">No establishments registered yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5">
        <h2 class="font-display text-base font-bold text-sand-900">Quick Actions</h2>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['icon' => 'ti-calendar-event', 'label' => 'Monthly Reports', 'href' => route('lgu.monthlyReports.index')],
                ['icon' => 'ti-mountain', 'label' => 'View Attractions', 'href' => route('lgu.directory.establishments', ['view' => 'attractions'])],
                ['icon' => 'ti-building-store', 'label' => 'View Establishments', 'href' => route('lgu.directory.establishments')],
                ['icon' => 'ti-message-2', 'label' => 'View Feedback', 'href' => route('lgu.feedback.index')],
            ] as $action)
                <a href="{{ $action['href'] }}" class="flex items-center gap-2.5 rounded-md border border-sand-200 px-3.5 py-3 text-sm font-semibold text-sand-800 transition-colors hover:border-primary-300 hover:text-primary-700">
                    <i class="ti {{ $action['icon'] }} text-primary-700" aria-hidden="true"></i>
                    {{ $action['label'] }}
                </a>
            @endforeach
        </div>
    </div>
</x-layouts.dashboard>
