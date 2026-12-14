{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: PTO Announcements management page.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    use App\Models\Announcement;

    $typeTone = fn ($type) => match ($type) {
        'Promotion' => 'success',
        'Advisory' => 'danger',
        'Event' => 'info',
        default => 'neutral',
    };

    // Summary comment: the public status, by the same rules the public pages
    // use (Announcement::visibilityStatus() and landingList()).
    $statusBadge = fn (string $status) => match ($status) {
        Announcement::VISIBILITY_LIVE => ['label' => 'Live', 'tone' => 'success'],
        Announcement::VISIBILITY_SCHEDULED => ['label' => 'Scheduled', 'tone' => 'info'],
        Announcement::VISIBILITY_EXPIRED => ['label' => 'Expired', 'tone' => 'warning'],
        default => ['label' => 'Draft', 'tone' => 'neutral'],
    };
    $statusLine = function (Announcement $announcement, string $status) use ($landingIds) {
        $strPlace = $announcement->isAdvisory() ? 'the site banner' : 'the landing page';

        return match ($status) {
            Announcement::VISIBILITY_LIVE => match (true) {
                $announcement->isAdvisory() => ['text' => 'Showing now in the site banner on every public page (not in the landing page list).', 'warn' => false],
                in_array($announcement->ann_id, $landingIds, true) => ['text' => 'Showing now on the landing page.', 'warn' => false],
                default => ['text' => 'Published but not showing: the landing page lists only the '.Announcement::LANDING_LIMIT.' newest live items.', 'warn' => true],
            },
            Announcement::VISIBILITY_SCHEDULED => ['text' => 'Published. Appears in '.$strPlace.' from '.$announcement->ann_start_date->format('M j, Y g:i A').'.', 'warn' => false],
            Announcement::VISIBILITY_EXPIRED => ['text' => 'Published but no longer showing: it ended '.$announcement->lastDay()->format('M j, Y').'.', 'warn' => true],
            default => ['text' => 'Not public. Publish it to show it in '.$strPlace.'.', 'warn' => false],
        };
    };
@endphp

<x-layouts.dashboard :user="$user" :nav-sections="$navSections" :page-title="$pageTitle" account-heading="System" :settings-href="route('pto.settings')">
    <x-dashboard.page-header
        title="Announcements"
        description="Published advisories appear in the banner above the site navigation; promotions, events, and announcements appear on the landing page. Each shows only within its scheduled window."
    >
        <x-slot:actions>
            <button type="button" data-modal-open="announcement-form-modal" data-modal-mode="add" class="inline-flex items-center gap-2 rounded-sm bg-primary-700 px-4 py-2.5 text-sm font-semibold text-sand-0 hover:bg-primary-900">
                <i class="ti ti-plus" aria-hidden="true"></i>
                New Announcement
            </button>
        </x-slot:actions>
    </x-dashboard.page-header>

    <div class="mt-6 flex flex-col gap-3">
        @forelse ($announcements as $announcement)
            @php
                $status = $announcement->visibilityStatus();
                $badge = $statusBadge($status);
                $line = $statusLine($announcement, $status);
            @endphp
            <div class="rounded-md border border-sand-200 bg-sand-0 p-4" data-announcement-status="{{ $status }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <x-dashboard.status-badge :tone="$typeTone($announcement->ann_type)">{{ $announcement->ann_type }}</x-dashboard.status-badge>
                            @if ($announcement->ann_type === 'Advisory')
                                <x-dashboard.status-badge :tone="$announcement->isUrgent() ? 'danger' : 'info'">{{ $announcement->isUrgent() ? 'Urgent' : 'Info' }}</x-dashboard.status-badge>
                                @if ($announcement->ann_affects_water)
                                    <x-dashboard.status-badge tone="warning">Affects water activities</x-dashboard.status-badge>
                                @endif
                            @endif
                            <x-dashboard.status-badge :tone="$badge['tone']">{{ $badge['label'] }}</x-dashboard.status-badge>
                        </div>
                        <p class="mt-1.5 font-display text-sm font-bold text-sand-900">{{ $announcement->ann_title }}</p>
                        <p class="mt-1 line-clamp-2 text-sm text-sand-600">{{ $announcement->ann_body }}</p>
                        @if ($announcement->ann_short_text)
                            <p class="mt-1 text-xs text-sand-700">Banner: {{ $announcement->ann_short_text }}</p>
                        @endif
                        <p class="mt-1.5 text-xs text-sand-500">{{ $announcement->windowLabel() }}</p>
                        <p @class(['mt-1 text-xs', 'font-semibold text-warning-strong' => $line['warn'], 'text-sand-600' => ! $line['warn']])>{{ $line['text'] }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            data-modal-open="announcement-form-modal"
                            data-edit-trigger="announcement-form-modal"
                            data-edit-values="{{ json_encode([
                                'ann_title' => $announcement->ann_title,
                                'ann_body' => $announcement->ann_body,
                                'ann_type' => $announcement->ann_type,
                                'ann_start_date' => $announcement->ann_start_date?->format('Y-m-d\TH:i'),
                                'ann_end_date' => $announcement->lastDay()?->toDateString(),
                                'ann_level' => $announcement->ann_level,
                                'ann_affects_water' => $announcement->ann_affects_water,
                                'ann_short_text' => $announcement->ann_short_text,
                            ]) }}"
                            data-edit-action="{{ route('pto.announcements.update', $announcement) }}"
                            class="rounded-sm border border-sand-300 px-3 py-1.5 text-xs font-semibold text-sand-800 hover:border-primary-300"
                        >
                            Edit
                        </button>
                        <form method="POST" action="{{ route('pto.announcements.togglePublish', $announcement) }}">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="rounded-sm border px-3 py-1.5 text-xs font-semibold {{ $announcement->ann_is_published ? 'border-danger/30 text-danger hover:bg-danger-bg' : 'border-primary-300 text-primary-700 hover:bg-primary-100/50' }}">
                                {{ $announcement->ann_is_published ? 'Unpublish' : 'Publish' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <x-dashboard.empty-state icon="ti-speakerphone" title="No announcements yet" description="Create one above — it stays a draft until you publish it." />
        @endforelse
    </div>

    <x-dashboard.modal id="announcement-form-modal" title="Announcement" max-width="max-w-2xl">
        <form
            id="announcement-form"
            method="POST"
            action="{{ route('pto.announcements.store') }}"
            data-default-action="{{ route('pto.announcements.store') }}"
            data-default-method="POST"
            class="flex flex-col gap-4"
        >
            @csrf
            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Title <span class="text-danger" aria-hidden="true">*</span></label>
                <input name="ann_title" type="text" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-sand-700">Body <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea name="ann_body" rows="4" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-sand-700">Type <span class="text-danger" aria-hidden="true">*</span></label>
                    <select name="ann_type" required class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                        @foreach ($types as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="announcement-start" class="mb-1 block text-xs font-semibold text-sand-700">Start</label>
                    <input id="announcement-start" name="ann_start_date" type="datetime-local" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                    <p class="mt-1 text-[11px] text-sand-500">Empty: starts when published.</p>
                </div>
                <div>
                    <label for="announcement-end" class="mb-1 block text-xs font-semibold text-sand-700">End</label>
                    <input id="announcement-end" name="ann_end_date" type="date" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                    <p class="mt-1 text-[11px] text-sand-500">Shown until 11:59 PM of this day (Manila time). Empty: until unpublished.</p>
                </div>
            </div>

            <fieldset class="flex flex-col gap-3 rounded-md border border-sand-200 p-3">
                <legend class="px-1 text-xs font-semibold text-sand-700">Advisory banner (Advisory type only)</legend>
                <div>
                    <label for="announcement-short-text" class="mb-1 block text-xs font-semibold text-sand-700">Banner text <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="announcement-short-text" name="ann_short_text" type="text" maxlength="140" data-char-count-source class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                    <p class="mt-1 text-[11px] text-sand-500"><span data-char-count-for="announcement-short-text">0</span>/140 · One line shown above the site navigation.</p>
                </div>
                <div>
                    <label for="announcement-level" class="mb-1 block text-xs font-semibold text-sand-700">Level</label>
                    <select id="announcement-level" name="ann_level" class="w-full rounded-sm border border-sand-300 px-3 py-2 text-sm">
                        <option value="info">Info</option>
                        <option value="urgent">Urgent</option>
                    </select>
                    <p class="mt-1 text-[11px] text-sand-500">Urgent: safety — suspensions, typhoon signals, closures for safety. Info: non-safety advisories — road repairs, office closures.</p>
                </div>
                <label class="flex items-center gap-2 text-sm text-sand-800">
                    <input type="checkbox" name="ann_affects_water" value="1" class="h-4 w-4 rounded border-sand-300 text-primary-700 focus:ring-primary-500">
                    Affects water activities (the weather chip then shows "Water activities suspended")
                </label>
            </fieldset>
            @if ($errors->any())
                <p role="alert" class="text-xs text-danger">{{ $errors->first() }}</p>
            @endif
            <p class="text-xs text-sand-500">New announcements save as a draft — use Publish from the list once you're ready.</p>
        </form>

        <x-slot:footer>
            <button type="button" data-modal-close class="rounded-sm border border-sand-300 bg-sand-0 px-4 py-2.5 text-sm font-semibold text-sand-800 hover:border-primary-300">Cancel</button>
            <button type="submit" form="announcement-form" class="rounded-sm bg-primary-700 px-4 py-2 text-sm font-semibold text-sand-0 hover:bg-primary-900">Save Announcement</button>
        </x-slot:footer>
    </x-dashboard.modal>
</x-layouts.dashboard>
