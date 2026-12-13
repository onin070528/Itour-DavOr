<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO management of announcements, promotions, and advisories —
 * create, edit, schedule, and publish/unpublish. Published items appear on
 * the public landing page (see LandingController).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Http\Controllers\Pto;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Support\Notifier;
use App\Support\OperationLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnnouncementsController extends PtoController
{
    private const TYPES = ['Promotion', 'Advisory', 'Event', 'Announcement'];

    public function index(Request $objRequest): View
    {
        $objAnnouncements = Announcement::query()->orderByDesc('ann_start_date')->get();

        return $this->renderPto($objRequest, 'pto.announcements.index', 'announcements', 'Announcements', [
            'announcements' => $objAnnouncements,
            'types' => self::TYPES,
            // Summary comment: the live items the landing page actually lists, so
            // the status line can say when a live item is past the list's limit.
            'landingIds' => Announcement::landingList()->pluck('ann_id')->all(),
        ]);
    }

    public function store(Request $objRequest): RedirectResponse
    {
        abort_unless($objRequest->user()->can('create', Announcement::class), 403);

        $arrData = $this->validatedFields($objRequest);

        try {
            $objAnnouncement = Announcement::query()->create([
                ...$arrData,
                'ann_is_published' => false,
                'ann_created_by' => $objRequest->user()->usr_id,
            ]);
        } catch (\Throwable $objException) {
            Log::error('Failed to create announcement.', ['exception' => $objException]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::created($objRequest->user(), 'announcement', $objAnnouncement->ann_id, null, null, $arrData);

        return back()->with('toast', "{$objAnnouncement->ann_title} was created as a draft.");
    }

    public function update(Request $objRequest, Announcement $announcement): RedirectResponse
    {
        abort_unless($objRequest->user()->can('update', $announcement), 403);

        $arrData = $this->validatedFields($objRequest);
        $arrBefore = $announcement->getOriginal();

        try {
            $announcement->update([...$arrData, 'ann_updated_by' => $objRequest->user()->usr_id]);
        } catch (\Throwable $objException) {
            Log::error('Failed to update announcement.', ['exception' => $objException, 'announcement_id' => $announcement->ann_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::updated($objRequest->user(), 'announcement', $announcement->ann_id, null, null, OperationLogger::diff($arrBefore, $announcement));

        return back()->with('toast', 'Announcement saved.');
    }

    public function togglePublish(Request $objRequest, Announcement $announcement): RedirectResponse
    {
        abort_unless($objRequest->user()->can('togglePublish', $announcement), 403);

        $arrBefore = $announcement->getOriginal();

        try {
            $announcement->update(['ann_is_published' => ! $announcement->ann_is_published, 'ann_updated_by' => $objRequest->user()->usr_id]);
        } catch (\Throwable $objException) {
            Log::error('Failed to toggle announcement publication.', ['exception' => $objException, 'ann_id' => $announcement->ann_id]);

            return back()->with('toast', 'Something went wrong while saving. Please try again.')->with('toast_tone', 'danger');
        }

        OperationLogger::updated($objRequest->user(), 'announcement', $announcement->ann_id, null, null, OperationLogger::diff($arrBefore, $announcement));

        if ($announcement->ann_is_published) {
            Notifier::toRoles(
                [UserRole::Lgu, UserRole::Establishment],
                'pto-announcement',
                "PTO {$announcement->ann_type}: {$announcement->ann_title}",
                null,
                'ti-speakerphone',
            );
        }

        return back()->with('toast', $announcement->ann_is_published ? "{$announcement->ann_title} published." : "{$announcement->ann_title} unpublished.");
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * The validated form, ready to save. The end date is picked as a day and
     * shown as "until 11:59 PM"; it is stored as 00:00 of the next day.
     * Banner text, level, and the water flag apply to Advisory items.
     *
     * @return array<string, mixed>
     */
    private function validatedFields(Request $objRequest): array
    {
        $arrData = $objRequest->validate([
            'ann_title' => ['required', 'string', 'max:255'],
            'ann_body' => ['required', 'string'],
            'ann_type' => ['required', 'string', Rule::in(self::TYPES)],
            'ann_start_date' => ['nullable', 'date'],
            'ann_end_date' => ['nullable', 'date', function (string $strAttribute, mixed $mixValue, \Closure $fnFail) use ($objRequest) {
                $strStart = (string) $objRequest->input('ann_start_date');
                $blnIsComparable = $strStart !== '' && strtotime($strStart) !== false && strtotime((string) $mixValue) !== false;

                if ($blnIsComparable && Carbon::parse($mixValue)->startOfDay()->addDay()->lessThanOrEqualTo(Carbon::parse($strStart))) {
                    $fnFail('The end must be after the start.');
                }
            }],
            'ann_level' => ['nullable', Rule::in([Announcement::LEVEL_URGENT, Announcement::LEVEL_INFO])],
            'ann_affects_water' => ['nullable', 'boolean'],
            'ann_short_text' => ['nullable', 'required_if:ann_type,'.Announcement::TYPE_ADVISORY, 'string', 'max:140'],
        ], [
            'ann_short_text.required_if' => 'Banner text is required for an advisory.',
        ]);

        $dtmStart = filled($arrData['ann_start_date'] ?? null) ? Carbon::parse($arrData['ann_start_date']) : null;
        $dtmEnd = filled($arrData['ann_end_date'] ?? null) ? Carbon::parse($arrData['ann_end_date'])->startOfDay()->addDay() : null;

        $blnIsAdvisory = $arrData['ann_type'] === Announcement::TYPE_ADVISORY;

        return [
            'ann_title' => $arrData['ann_title'],
            'ann_body' => $arrData['ann_body'],
            'ann_type' => $arrData['ann_type'],
            'ann_start_date' => $dtmStart?->format('Y-m-d H:i:s'),
            'ann_end_date' => $dtmEnd?->format('Y-m-d H:i:s'),
            'ann_level' => $blnIsAdvisory ? ($arrData['ann_level'] ?? Announcement::LEVEL_INFO) : Announcement::LEVEL_INFO,
            'ann_affects_water' => $blnIsAdvisory && $objRequest->boolean('ann_affects_water'),
            'ann_short_text' => $blnIsAdvisory ? $arrData['ann_short_text'] : null,
        ];
    }
}
