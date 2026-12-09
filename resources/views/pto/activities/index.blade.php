{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO Activities list — the landing page "Things to do" activities.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')">
    <x-dashboard.page-header
        title="Activities"
        description="The “Things to do” section of the landing page. An activity appears only when it is published, has a photo, and matches at least one public listing through its tags."
    >
        <x-slot:actions>
            <a href="{{ route('pto.activities.create') }}" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                <i class="ti ti-plus" aria-hidden="true"></i>
                Add Activity
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
        <table class="w-full min-w-[860px] border-collapse text-sm">
            <thead>
                <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                    <th class="px-4 py-3">Order</th>
                    <th class="px-4 py-3">Activity</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Signature</th>
                    <th class="px-4 py-3">Water-based</th>
                    <th class="px-4 py-3">Public places</th>
                    <th class="px-4 py-3">Last updated</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-sand-100">
                @forelse ($activities as $activity)
                    <tr class="hover:bg-sand-50">
                        <td class="px-4 py-3 text-sand-700">{{ $activity->act_sort_order }}</td>
                        <td class="px-4 py-3">
                            <p class="font-medium text-sand-900">{{ $activity->act_name }}</p>
                            <p class="mt-0.5 text-[11px] text-sand-500">{{ implode(', ', $activity->tagNames()) }}</p>
                            @if ($activity->act_image === null)
                                <p class="mt-0.5 text-[11px] font-semibold text-warning-strong">No photo yet</p>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <x-dashboard.status-badge :tone="$activity->act_is_published ? 'success' : 'neutral'">{{ $activity->act_is_published ? 'Published' : 'Draft' }}</x-dashboard.status-badge>
                        </td>
                        <td class="px-4 py-3 text-sand-700">{{ $activity->act_is_signature ? 'Yes' : 'No' }}</td>
                        <td class="px-4 py-3 text-sand-700">{{ $activity->act_water_based ? 'Yes' : 'No' }}</td>
                        <td class="px-4 py-3 text-sand-700">{{ (int) $activity->public_listing_count }}</td>
                        <td class="px-4 py-3 text-sand-700">{{ $activity->act_updated_at?->format('M j, Y g:i A') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-3">
                                <a href="{{ route('pto.activities.edit', $activity) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
                                    <i class="ti ti-pencil" aria-hidden="true"></i> Edit
                                </a>
                                <form method="POST" action="{{ route('pto.activities.destroy', $activity) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="button"
                                        data-confirm-trigger
                                        data-confirm-title="Delete {{ $activity->act_name }}?"
                                        data-confirm-message="The activity and its photo are removed from the landing page and the admin. The listings it links to are not changed. This cannot be undone."
                                        data-confirm-label="Delete"
                                        data-confirm-tone="danger"
                                        class="inline-flex items-center gap-1 text-xs font-semibold text-danger hover:opacity-80"
                                    >
                                        <i class="ti ti-trash" aria-hidden="true"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-sm text-sand-500">No activities yet. Add the first one above.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.dashboard>
