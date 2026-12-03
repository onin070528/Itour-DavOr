<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the site-wide advisory banner, the weather chip's advisory
 * note, and the PTO-editable About Davao Oriental section.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\WeatherService;
use Illuminate\Support\Facades\Cache;

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function bannerAnnouncement(array $arrOverrides = []): Announcement
{
    return Announcement::query()->create(array_merge([
        'ann_title' => 'Road repair on the coastal highway',
        'ann_body' => 'One lane is closed near Mati.',
        'ann_type' => Announcement::TYPE_ADVISORY,
        'ann_level' => Announcement::LEVEL_INFO,
        'ann_short_text' => 'One lane closed on the coastal highway',
        'ann_is_published' => true,
    ], $arrOverrides));
}

test('the banner shows above the navigation on public pages and never on admin pages', function () {
    bannerAnnouncement();

    foreach (['/', '/hotlines', '/privacy'] as $strUrl) {
        $strHtml = $this->get($strUrl)->assertOk()->getContent();
        expect(strpos($strHtml, 'data-advisory-banner'))->toBeLessThan(strpos($strHtml, '<nav'))
            ->and($strHtml)->toContain('One lane closed on the coastal highway')->toContain('role="status"');
    }

    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $this->actingAs($objPto)->get(route('pto.dashboard'))->assertOk()->assertDontSee('data-advisory-banner', false);
});

test('urgent wins over info, +N more counts the rest, and the text is escaped', function () {
    bannerAnnouncement(['ann_short_text' => 'Info notice']);
    bannerAnnouncement(['ann_level' => Announcement::LEVEL_URGENT, 'ann_short_text' => 'Typhoon signal no. 2 <b>x</b>']);

    $strHtml = $this->get('/')->assertOk()->getContent();
    $strBanner = substr($strHtml, strpos($strHtml, 'data-advisory-banner'), 3000);

    expect($strBanner)->toContain('role="alert"')->toContain('Typhoon signal no. 2')->toContain('+1 more')
        ->toContain('data-advisory-storage="session"')
        ->toContain('Typhoon signal no. 2 &lt;b&gt;x&lt;/b&gt;')
        ->not->toContain('Info notice');
});

test('one active advisory has no +N more, and the window decides what is active (Asia/Manila)', function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
    bannerAnnouncement(['ann_short_text' => 'Running now', 'ann_end_date' => '2026-12-11 00:00:00']);
    bannerAnnouncement(['ann_short_text' => 'Not started', 'ann_start_date' => '2026-12-10 13:00:00']);
    bannerAnnouncement(['ann_short_text' => 'Already ended', 'ann_end_date' => '2026-12-10 00:00:00']);
    bannerAnnouncement(['ann_short_text' => 'A draft', 'ann_is_published' => false]);

    $this->get('/')->assertSee('Running now')->assertDontSee('Not started')->assertDontSee('Already ended')
        ->assertDontSee('A draft')->assertDontSee('more</button>', false);

    $this->travelTo(now()->setTime(13, 0));
    $this->get('/')->assertSee('Not started')->assertSee('+1 more');
});

test('the landing announcements block skips advisories and other types still show', function () {
    bannerAnnouncement(['ann_title' => 'Advisory title only in panel']);
    Announcement::query()->create(['ann_title' => 'Surf festival', 'ann_body' => 'This weekend.', 'ann_type' => 'Event', 'ann_is_published' => true]);

    $strHtml = $this->get('/')->assertOk()->getContent();
    $strMain = substr($strHtml, strpos($strHtml, '<main'));

    expect($strMain)->toContain('Surf festival')->not->toContain('Advisory title only in panel');
});

test('an advisory needs banner text, and the end day is stored as the next midnight', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $arrForm = ['ann_title' => 'Suspension', 'ann_body' => 'No boats.', 'ann_type' => 'Advisory', 'ann_level' => 'urgent', 'ann_affects_water' => '1'];

    $this->actingAs($objPto)->post(route('pto.announcements.store'), $arrForm)->assertSessionHasErrors('ann_short_text');
    $this->actingAs($objPto)->post(route('pto.announcements.store'), $arrForm + ['ann_short_text' => str_repeat('a', 141)])->assertSessionHasErrors('ann_short_text');
    $this->actingAs($objPto)->post(route('pto.announcements.store'), $arrForm + [
        'ann_short_text' => 'Boats suspended', 'ann_start_date' => '2026-12-05T08:00', 'ann_end_date' => '2026-12-19',
    ])->assertSessionHasNoErrors();

    $objAnnouncement = Announcement::query()->where('ann_title', 'Suspension')->sole();
    expect($objAnnouncement->ann_end_date->format('Y-m-d H:i'))->toBe('2026-12-20 00:00')
        ->and($objAnnouncement->ann_affects_water)->toBeTrue()
        ->and($objAnnouncement->windowLabel())->toBe('From Dec 5, 2026 8:00 AM until Dec 19, 2026 11:59 PM');
});

test('an active water advisory replaces every weather note, and the normal note returns after it ends', function () {
    Cache::put('weather.batch', ['updatedAt' => 'now', 'defaultLocation' => 'mati', 'locations' => [
        ['key' => 'mati', 'note' => 'Good for beaches'],
        ['key' => 'lupon', 'note' => null],
    ]], now()->addHour());

    $objAdvisory = bannerAnnouncement(['ann_affects_water' => true]);
    $arrLocations = app(WeatherService::class)->batch()['locations'];
    expect(array_column($arrLocations, 'note'))->toBe(['Water activities suspended', 'Water activities suspended'])
        ->and(array_column($arrLocations, 'noteTone'))->toBe(['warning', 'warning']);

    $objAdvisory->update(['ann_is_published' => false]);
    expect(app(WeatherService::class)->batch()['locations'][0])->toBe(['key' => 'mati', 'note' => 'Good for beaches']);
});

test('the About section shows the stored text, hides empty facts and an empty link, and escapes input', function () {
    $this->get('/')->assertOk()
        ->assertSee("The province where the country's day begins")
        ->assertSee('UNESCO 2014')
        ->assertDontSee('Read the full history');

    SiteSetting::query()->where('sts_key', 'about_fact_2_value')->update(['sts_value' => '']);
    SiteSetting::query()->where('sts_key', 'about_fact_2_label')->update(['sts_value' => '']);
    SiteSetting::query()->where('sts_key', 'about_heading')->update(['sts_value' => '<script>alert(1)</script>']);
    SiteSetting::query()->where('sts_key', 'about_link_url')->update(['sts_value' => 'https://example.com/history']);

    $this->get('/')->assertOk()
        ->assertDontSee('UNESCO 2014')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertSee('Read the full history');
});

test('only the PTO can edit the About section, and changes record who made them', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $arrForm = ['about_heading' => 'New heading', 'about_intro' => str_repeat('a', 601)];

    $this->actingAs($objPto)->put(route('pto.settings.about'), $arrForm)->assertSessionHasErrors('about_intro');
    $this->actingAs($objPto)->put(route('pto.settings.about'), ['about_heading' => 'New heading', 'about_fact_1_value' => str_repeat('b', 21)])->assertSessionHasErrors('about_fact_1_value');
    $this->actingAs($objPto)->put(route('pto.settings.about'), ['about_heading' => 'New heading', 'about_intro' => 'Short intro'])->assertSessionHasNoErrors();

    $objHeading = SiteSetting::query()->where('sts_key', 'about_heading')->sole();
    expect($objHeading->sts_value)->toBe('New heading')->and($objHeading->sts_updated_by)->toBe($objPto->usr_id);
    $this->actingAs($objPto)->get(route('pto.settings'))->assertOk()->assertSee('About Section');

    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu]);
    $this->actingAs($objLgu)->put(route('pto.settings.about'), ['about_heading' => 'No'])->assertForbidden();
    $this->actingAs($objLgu)->get(route('lgu.settings'))->assertDontSee('About Section');
});
