<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — privacy and storage notice.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Str;

test('the privacy notice page loads and covers every required section', function () {
    test()->get(route('privacy'))
        ->assertOk()
        ->assertSee('Privacy Notice')
        ->assertSee('Who we are')
        ->assertSee('What we collect')
        ->assertSee('Why we collect it')
        ->assertSee('Who sees it')
        ->assertSee('Third parties')
        ->assertSee('Mapbox')
        ->assertSee('How long we keep it')
        ->assertSee('Not yet confirmed.')
        ->assertSee('Your rights')
        ->assertSee('Data Privacy Act')
        ->assertSee('Contact');
});

test('the privacy notice discloses translation of non-English feedback and claims no other AI use', function () {
    // Objective 4: OpenAI receives only non-English feedback text, for
    // translation; scoring uses the fixed word list, not AI. Ori (the
    // chatbot) is not listed as a third party: its Gemini fallback is off by
    // default and disclosed only when enabled (ChatbotAiTest).
    test()->get(route('privacy'))
        ->assertSee('OpenAI (translation service)')
        ->assertSee('external translation service')
        ->assertSee('not in English')
        ->assertSee('Your name, visit date, and IP address are not sent with it.')
        ->assertSee('fixed tourism word list')
        ->assertDontSee('<strong>Ori', false);
});

test('the privacy notice states what the offline directory saves, where, for how long and what it leaves out', function () {
    test()->get(route('privacy'))->assertOk()
        ->assertSee('Saved tourism directory (offline browsing)')
        ->assertSee('Cache Storage')
        ->assertSeeText('name, slug (the name used in its web address), category, type, municipality, barangay, and description')
        ->assertSee('at most 24 hours')
        ->assertSee('changed or been withdrawn')
        ->assertSeeText('does not save forms or anything you submit, signed-in pages, or personal');
});

test('the privacy notice discloses the map tiles the Mapbox library saves, under third parties, without a retention period', function () {
    $strHtml = test()->get(route('privacy'))->assertOk()->getContent();
    preg_match('#Third parties</h2>(.*?)</section>#s', $strHtml, $arrSection);
    preg_match('#<li><strong>Mapbox</strong>(.*?)</li>#s', $arrSection[1] ?? '', $arrMapbox);
    $strMapbox = $arrMapbox[1] ?? '';

    expect($strMapbox)->toContain('When you view a map, the Mapbox map library may also save map tiles')
        ->toContain("in your browser's Cache Storage")
        ->toContain('iTOUR does not set how long the tiles are kept and does not delete them')
        ->toContain("clearing this site's data in your browser")
        ->toContain("stores an identifier in your browser's local storage")
        ->toContain('sends Mapbox map-loading, style-loading, and performance information to its servers')
        ->not->toMatch('/\d+\s*(hours?|days?|weeks?|months?)/i');
});

test('the storage notice describes the saved directory, its age limit and its removal, and is shown again', function () {
    test()->get('/hotlines')->assertOk()
        ->assertSee('published tourism directory information may be saved on this device')
        ->assertSee('up to 24 hours old')
        ->assertSee('changed or been withdrawn')
        ->assertSee('replaced when refreshed')
        ->assertSee('turned off');

    expect(file_get_contents(resource_path('js/storage_notice.js')))->toContain('const NOTICE_VERSION = 2;');
});

test('the chatbot says the saved directory can be browsed offline and the rest needs a connection', function (string $strQuestion) {
    $strReply = test()->postJson(route('chatbot.ask'), ['message' => $strQuestion])->assertOk()->json('reply');

    expect($strReply)->toContain('saved on your device')
        ->toContain('up to 24 hours')
        ->toContain('Live chatbot answers')
        ->toContain('need a connection');
})->with(['Can I use iTOUR offline?', 'Does iTOUR work offline?', 'Can I browse without internet?', 'How do I install the app?', 'offline']);

test('the added offline phrases leave other chatbot questions where they were', function () {
    expect(test()->postJson(route('chatbot.ask'), ['message' => 'What is iTOUR?'])->json('reply'))
        ->toStartWith('iTOUR is the tourism information and monitoring system');
});

test('the public footer links to the privacy notice', function () {
    test()->get(route('home'))
        ->assertOk()
        ->assertSee(route('privacy'), false);
});

test('the storage and cache usage notice markup appears on a public page', function () {
    test()->get(route('home'))
        ->assertOk()
        ->assertSee('id="storage-notice"', false)
        ->assertSee('Storage &amp; Cache Usage', false)
        ->assertSee('id="storage-notice-dismiss"', false)
        ->assertSee('id="storage-notice-understand"', false)
        ->assertSee(route('privacy'), false);
});

test('the storage and cache usage notice does not appear inside a portal', function () {
    $pto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($pto)->get(route('pto.dashboard'))
        ->assertOk()
        ->assertDontSee('id="storage-notice"', false);
});

test('the QR arrival form links to the privacy notice above its submit button', function () {
    $category = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    $listing = Listing::query()->create([
        'lst_slug' => Str::slug('privacy-qr-fixture-'.Str::random(6)),
        'lst_name' => 'Privacy QR Fixture Inn',
        'lst_category' => 'accommodation',
        'cat_id' => $category->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
    ]);
    $listing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();
    User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $listing->lst_name,
        'usr_organization_subtitle' => 'Brgy. Dahican, City of Mati',
        'lst_id' => $listing->lst_id,
    ]);

    test()->get(route('lgu.establishmentQr', $listing->lst_uuid))
        ->assertOk()
        ->assertSee('Provincial Tourism Office of Davao Oriental')
        ->assertSee(route('privacy'), false);
});
