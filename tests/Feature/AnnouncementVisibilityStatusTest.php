<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the PTO announcement list shows each item's real public
 * status (Draft, Scheduled, Live, Expired), where a live item shows (site
 * banner or landing page), and when a live item is past the landing
 * list's limit; the status follows the same rules as the public pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\User;

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function visibilityAnnouncement(array $arrOverrides = []): Announcement
{
    return Announcement::query()->create(array_merge([
        'ann_title' => 'Notice '.uniqid(),
        'ann_body' => 'Body text.',
        'ann_type' => Announcement::TYPE_ANNOUNCEMENT,
        'ann_is_published' => true,
        'ann_start_date' => null,
        'ann_end_date' => null,
        'ann_level' => Announcement::LEVEL_INFO,
        'ann_short_text' => null,
    ], $arrOverrides));
}

function visibilityPtoPage(): string
{
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    return test()->actingAs($objPto)->get(route('pto.announcements.index'))->assertOk()->getContent();
}

test('the status follows publication and the date window, matching the public query', function () {
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(10, 0));

    $draft = visibilityAnnouncement(['ann_is_published' => false]);
    $scheduled = visibilityAnnouncement(['ann_start_date' => '2026-12-20 00:00:00']);
    $live = visibilityAnnouncement(['ann_start_date' => '2026-12-13 00:00:00', 'ann_end_date' => '2026-12-14 00:00:00']);
    $expired = visibilityAnnouncement(['ann_start_date' => '2026-12-01 00:00:00', 'ann_end_date' => '2026-12-13 00:00:00']);

    expect($draft->visibilityStatus())->toBe(Announcement::VISIBILITY_DRAFT);
    expect($scheduled->visibilityStatus())->toBe(Announcement::VISIBILITY_SCHEDULED);
    expect($live->visibilityStatus())->toBe(Announcement::VISIBILITY_LIVE);
    expect($expired->visibilityStatus())->toBe(Announcement::VISIBILITY_EXPIRED);

    // Only the Live one is in the public query.
    expect(Announcement::query()->active()->pluck('ann_id')->all())->toBe([$live->ann_id]);
});

test('the PTO list labels Draft, Scheduled with its start, Live, and Expired', function () {
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(10, 0));

    visibilityAnnouncement(['ann_title' => 'Draft One', 'ann_is_published' => false]);
    visibilityAnnouncement(['ann_title' => 'Later One', 'ann_start_date' => '2026-12-20 08:00:00']);
    visibilityAnnouncement(['ann_title' => 'Live One']);
    visibilityAnnouncement(['ann_title' => 'Ended One', 'ann_end_date' => '2026-12-10 00:00:00']);

    $strHtml = visibilityPtoPage();

    expect($strHtml)
        ->toContain('data-announcement-status="draft"')
        ->toContain('data-announcement-status="scheduled"')
        ->toContain('data-announcement-status="live"')
        ->toContain('data-announcement-status="expired"')
        ->toContain('Not public. Publish it to show it in the landing page.')
        ->toContain('Published. Appears in the landing page from Dec 20, 2026 8:00 AM.')
        ->toContain('Showing now on the landing page.')
        ->toContain('Published but no longer showing: it ended Dec 9, 2026.');
});

test('a live advisory is shown in the banner, not the landing list, and the PTO list says so', function () {
    visibilityAnnouncement(['ann_title' => 'Typhoon Advisory', 'ann_type' => Announcement::TYPE_ADVISORY, 'ann_short_text' => 'Typhoon signal no. 1']);
    visibilityAnnouncement(['ann_title' => 'Regular Promo', 'ann_type' => Announcement::TYPE_PROMOTION]);

    expect(Announcement::landingList()->pluck('ann_title')->all())->toBe(['Regular Promo']);

    test()->get(route('home'))
        ->assertOk()
        ->assertSee('Typhoon signal no. 1')
        ->assertSee('Regular Promo');

    expect(visibilityPtoPage())
        ->toContain('Showing now in the site banner on every public page (not in the landing page list).')
        ->toContain('Showing now on the landing page.');
});

test('a live item past the landing limit is flagged instead of looking published and visible', function () {
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(10, 0));

    foreach (range(1, Announcement::LANDING_LIMIT) as $intDay) {
        visibilityAnnouncement(['ann_title' => "Recent {$intDay}", 'ann_start_date' => "2026-12-{$intDay} 00:00:00"]);
    }
    $oldest = visibilityAnnouncement(['ann_title' => 'Oldest Live', 'ann_start_date' => '2026-11-01 00:00:00']);

    expect(Announcement::landingList())->toHaveCount(Announcement::LANDING_LIMIT);
    expect(Announcement::landingList()->pluck('ann_id'))->not->toContain($oldest->ann_id);

    test()->get(route('home'))->assertOk()->assertDontSee('Oldest Live');

    expect(visibilityPtoPage())->toContain('Published but not showing: the landing page lists only the 5 newest live items.');
});

test('scheduled and expired items stay off the landing page and the banner', function () {
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(10, 0));

    visibilityAnnouncement(['ann_title' => 'Future Promo', 'ann_start_date' => '2026-12-20 00:00:00']);
    visibilityAnnouncement(['ann_title' => 'Old Promo', 'ann_end_date' => '2026-12-01 00:00:00']);
    visibilityAnnouncement(['ann_title' => 'Future Advisory', 'ann_type' => Announcement::TYPE_ADVISORY, 'ann_short_text' => 'Future banner text', 'ann_start_date' => '2026-12-20 00:00:00']);

    test()->get(route('home'))
        ->assertOk()
        ->assertDontSee('Future Promo')
        ->assertDontSee('Old Promo')
        ->assertDontSee('Future banner text');
});
