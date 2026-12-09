{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO Travel Tips list — the "Know before you go" cards of the public Explore page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="$settingsHref">
    <x-dashboard.page-header
        title="Travel Tips"
        description="The “Know before you go” cards on the public Explore page. Published tips are shown in sort order; the section is hidden when none is published."
    >
        <x-slot:actions>
            <a href="{{ route('pto.travelTips.create') }}" class="btn-primary">
                <i class="ti ti-plus" aria-hidden="true"></i>
                Add Travel Tip
            </a>
        </x-slot:actions>
    </x-dashboard.page-header>

    @if ($tips->isEmpty())
        <x-dashboard.empty-state class="mt-6" icon="ti-bulb" title="No travel tips yet" description="Add the first tip above." />
    @else
        <div class="mt-6 overflow-x-auto rounded-md border border-sand-200 bg-sand-0 shadow-sm">
            <table class="w-full min-w-[760px] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                        <th class="px-4 py-3">Order</th>
                        <th class="px-4 py-3">Tip</th>
                        <th class="px-4 py-3">Links to</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Last updated</th>
                        <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-sand-100">
                    @foreach ($tips as $objTip)
                        <tr class="hover:bg-sand-50">
                            <td class="px-4 py-3 text-sand-700">{{ $objTip->tip_sort_order }}</td>
                            <td class="px-4 py-3">
                                <p class="flex items-center gap-2 font-medium text-sand-900">
                                    <i class="ti {{ $objTip->iconClass() }} text-primary-700" aria-hidden="true"></i>
                                    {{ $objTip->tip_title }}
                                </p>
                                <p class="mt-0.5 line-clamp-1 text-[11px] text-sand-500">{{ $objTip->tip_content }}</p>
                            </td>
                            <td class="px-4 py-3 text-sand-700">{{ $objTip->tip_link_route !== null ? (config('tourism_directory.travel_tip_link_routes')[$objTip->tip_link_route] ?? '—') : '—' }}</td>
                            <td class="px-4 py-3">
                                <x-dashboard.status-badge :tone="$objTip->tip_is_published ? 'success' : 'neutral'">{{ $objTip->tip_is_published ? 'Published' : 'Draft' }}</x-dashboard.status-badge>
                            </td>
                            <td class="px-4 py-3 text-sand-700">{{ $objTip->tip_updated_at?->format('M j, Y g:i A') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-3">
                                    <a href="{{ route('pto.travelTips.edit', $objTip) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
                                        <i class="ti ti-pencil" aria-hidden="true"></i> Edit
                                    </a>
                                    <form method="POST" action="{{ route('pto.travelTips.togglePublish', $objTip) }}">
                                        @csrf
                                        @method('PUT')
                                        <button type="submit" class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-900">
                                            <i class="ti {{ $objTip->tip_is_published ? 'ti-eye-off' : 'ti-eye' }}" aria-hidden="true"></i>
                                            {{ $objTip->tip_is_published ? 'Unpublish' : 'Publish' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('pto.travelTips.destroy', $objTip) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="button"
                                            data-confirm-trigger
                                            data-confirm-title="Delete this travel tip?"
                                            data-confirm-message="It is removed from the Explore page and the admin. This cannot be undone."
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
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.dashboard>
