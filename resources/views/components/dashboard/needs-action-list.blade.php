{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: The "Needs action" tab of a report page: every record waiting
    for the signed-in user, from all months (decision R4), newest month
    first, each with a link to where it is handled. The rows come from the
    same App\Services\ActionRequiredService query as the sidebar badge, so
    the list length always equals the badge.
    Props:
      rows  — array<int, array{period: string, title: string, subtitle?: ?string, status: string, tone: string, href: string, action: string}>
      empty — sentence shown when nothing is waiting
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['rows' => [], 'empty' => 'Nothing is waiting for your action.'])

<div {{ $attributes->merge(['class' => 'mt-4 overflow-hidden rounded-md border border-sand-200 bg-sand-0']) }} data-needs-action-list>
    @if ($rows === [])
        <x-dashboard.empty-state class="py-8" icon="ti-circle-check" title="All caught up" :description="$empty" />
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">Records waiting for your action, from all months</caption>
                <thead class="border-b border-sand-200 bg-sand-50 text-xs font-semibold tracking-wide text-sand-600 uppercase">
                    <tr>
                        <th scope="col" class="px-4 py-3">Period</th>
                        <th scope="col" class="px-4 py-3">Report</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3 text-right"><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-200">
                    @foreach ($rows as $arrRow)
                        <tr data-needs-action-row>
                            <td class="px-4 py-3 whitespace-nowrap text-sand-700">{{ $arrRow['period'] }}</td>
                            <td class="px-4 py-3">
                                <span class="font-semibold text-sand-900">{{ $arrRow['title'] }}</span>
                                @if (! empty($arrRow['subtitle']))
                                    <span class="block text-xs text-sand-500">{{ $arrRow['subtitle'] }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-dashboard.status-badge :tone="$arrRow['tone']">{{ $arrRow['status'] }}</x-dashboard.status-badge></td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ $arrRow['href'] }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
                                    {{ $arrRow['action'] }}
                                    <i class="ti ti-chevron-right" aria-hidden="true"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
