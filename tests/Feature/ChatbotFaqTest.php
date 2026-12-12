<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — Ori fixed FAQ: configuration integrity, POST /chatbot
 * {faq_id} answers (no outside call, published listings only, verified
 * facts only), validation, the panel menu, and the corrected emergency and
 * directions answers.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Activity;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Services\ChatbotAnswerService;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
});

/**
 * A listing in the given category (legacy slug), published unless
 * overridden.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function faqListing(string $strName, string $strCategoryName, array $arrOverrides = []): Listing
{
    test()->seed(CategorySeeder::class);
    $objCategory = Category::query()->where('cat_name', $strCategoryName)->firstOrFail();
    $strSlug = $objCategory->legacySlug();

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => $strSlug,
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_description' => "About {$strName}.",
        'lst_status' => $strSlug === 'destinations' ? 'Active' : 'PUBLISHED',
        'lst_owner_name' => 'Secret Owner',
    ], $arrOverrides));
}

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function faqActivity(string $strName, array $arrOverrides = []): Activity
{
    $objActivity = new Activity;
    $objActivity->forceFill(array_merge([
        'act_name' => $strName,
        'act_slug' => Str::slug($strName),
        'act_summary' => "About {$strName}.",
        'act_is_published' => true,
        'act_sort_order' => 0,
    ], $arrOverrides))->save();

    return $objActivity;
}

/**
 * @return array<int, array<string, mixed>>
 */
function faqQuestions(): array
{
    return collect(config('chatbot.faq'))->flatMap(fn (array $arrCategory): array => $arrCategory['questions'])->all();
}

test('the FAQ has the six approved topics', function () {
    expect(array_column(config('chatbot.faq'), 'label'))->toBe([
        'Destinations', 'Accommodation', 'Food & Delicacies', 'Activities & Attractions', 'Municipalities', 'Travel Information',
    ]);
});

test('every FAQ question is well formed and points at something that exists', function () {
    $arrKnowledgeIds = array_column(config('chatbot.knowledge'), 'id');
    $arrQuestions = faqQuestions();
    $arrIds = array_column($arrQuestions, 'id');

    expect($arrIds)->toHaveCount(count(array_unique($arrIds)));

    foreach ($arrQuestions as $arrQuestion) {
        expect($arrQuestion['question'])->not->toBeEmpty();

        // Exactly one answer source.
        $blnHasEntry = isset($arrQuestion['entry']);
        $blnHasAnswer = isset($arrQuestion['answer']);
        expect($blnHasEntry xor $blnHasAnswer)->toBeTrue("{$arrQuestion['id']} needs exactly one of entry/answer");

        if ($blnHasEntry) {
            expect($arrKnowledgeIds)->toContain($arrQuestion['entry']);
        }

        if (isset($arrQuestion['link'])) {
            expect(Route::has($arrQuestion['link']['route']))->toBeTrue();
        }

        if (isset($arrQuestion['source'])) {
            expect(['municipalities', 'activities'])->toContain($arrQuestion['source']);
        }
    }

    expect(app(ChatbotAnswerService::class)->faqQuestionIds())->toBe($arrIds);
});

test('the unverified local food question stays out of the FAQ', function () {
    $strQuestions = Str::lower(implode(' ', array_column(faqQuestions(), 'question')));

    expect($strQuestions)->not->toContain('known for')->not->toContain('local dish');
});

test('every FAQ question is answered in scope without any outside call', function (string $strFaqId) {
    Http::fake();

    $this->postJson(route('chatbot.ask'), ['faq_id' => $strFaqId])
        ->assertOk()
        ->assertJsonStructure(['reply', 'in_scope', 'links'])
        ->assertJson(['in_scope' => true]);

    Http::assertNothingSent();
})->with(function (): array {
    // Datasets load before the application boots, so read the file itself.
    $arrConfig = require dirname(__DIR__, 2).'/config/chatbot.php';

    return array_merge(...array_map(fn (array $arrCategory): array => array_column($arrCategory['questions'], 'id'), $arrConfig['faq']));
});

test('FAQ answers never invent fees, rates or fares', function (string $strFaqId) {
    $strReply = $this->postJson(route('chatbot.ask'), ['faq_id' => $strFaqId])->assertOk()->json('reply');

    expect($strReply)->not->toMatch('/₱|\bPHP\s?\d|\d+\s?pesos/i');
})->with(['destinations_fee', 'destinations_hours', 'accommodation_rates', 'travel_fares']);

test('a listing FAQ shows only published listings and no private fields', function () {
    $objListing = faqListing('Botanika Nature Resort', 'Accommodation');
    faqListing('Draft Inn', 'Accommodation', ['lst_status' => 'DRAFT']);

    $objResponse = $this->postJson(route('chatbot.ask'), ['faq_id' => 'accommodation_list'])->assertOk();
    $strReply = $objResponse->json('reply');

    expect($strReply)->toContain('Botanika Nature Resort')
        ->not->toContain('Draft Inn')
        ->not->toContain('Secret Owner')
        ->not->toContain((string) $objListing->lst_uuid);
    expect(collect($objResponse->json('links'))->pluck('url'))->toContain(route('listings.show', $objListing));
});

test('a listing FAQ with nothing published gets the friendly not-found reply', function () {
    $this->postJson(route('chatbot.ask'), ['faq_id' => 'activities_tour_guides'])
        ->assertOk()
        ->assertJson(['in_scope' => true])
        ->assertJsonPath('reply', 'I could not find published listings for that yet. You can still browse the full directory.');
});

test('the towns FAQ lists the stored municipalities', function () {
    Municipality::query()->create(['mun_name' => 'Cateel', 'mun_code' => 'CAT']);
    Municipality::query()->create(['mun_name' => 'City of Mati', 'mun_code' => 'MATI']);

    $strReply = $this->postJson(route('chatbot.ask'), ['faq_id' => 'municipalities_covered'])->assertOk()->json('reply');

    expect($strReply)->toContain("• Cateel\n• City of Mati");
});

test('the things-to-do FAQ lists only published activities, linked to Explore', function () {
    faqActivity('Chase waterfalls', ['act_sort_order' => 2]);
    faqActivity('Surf and skimboard', ['act_sort_order' => 1]);
    faqActivity('Hidden draft activity', ['act_is_published' => false]);

    $objResponse = $this->postJson(route('chatbot.ask'), ['faq_id' => 'activities_things_to_do'])->assertOk();

    expect($objResponse->json('reply'))->toContain("• Surf and skimboard\n• Chase waterfalls")->not->toContain('Hidden draft activity');
    expect($objResponse->json('links.0.url'))->toBe(route('explore', ['activity' => 'surf-and-skimboard']));
});

test('the things-to-do FAQ points to Explore when no activity is published', function () {
    $this->postJson(route('chatbot.ask'), ['faq_id' => 'activities_things_to_do'])
        ->assertOk()
        ->assertJsonPath('links.0.url', route('explore'));
});

test('an FAQ request must name a known question and cannot be mixed with a message', function () {
    $this->postJson(route('chatbot.ask'), ['faq_id' => 'not_a_question'])->assertUnprocessable()->assertJsonValidationErrors('faq_id');
    $this->postJson(route('chatbot.ask'), ['faq_id' => 'travel_qr_checkin', 'message' => 'hello'])->assertUnprocessable();
    $this->postJson(route('chatbot.ask'), ['faq_id' => ['travel_qr_checkin']])->assertUnprocessable();
    $this->postJson(route('chatbot.ask'), [])->assertUnprocessable();
});

test('FAQ requests share the chatbot rate limit', function () {
    $intLimit = (int) config('chatbot.requests_per_minute');

    for ($intIndex = 0; $intIndex < $intLimit; $intIndex++) {
        $this->postJson(route('chatbot.ask'), ['faq_id' => 'travel_qr_checkin'])->assertOk();
    }

    $this->postJson(route('chatbot.ask'), ['faq_id' => 'travel_qr_checkin'])->assertTooManyRequests();
});

test('the panel shows the six topic buttons and embeds questions but not answers', function () {
    $strHtml = $this->get(route('home'))->assertOk()->getContent();

    foreach (config('chatbot.faq') as $arrCategory) {
        expect($strHtml)->toContain('data-chatbot-faq-category="'.$arrCategory['id'].'"');
    }

    expect($strHtml)->toContain('id="chatbot-faq-data"')
        ->not->toContain('data-chatbot-suggestion')
        ->not->toContain('What places can I visit in Mati?')
        ->toContain('id="chatbot-input"')
        ->not->toContain(e(config('chatbot.faq.0.questions.2.answer')));
});

test('the emergency answer links to the Emergency Hotlines page', function () {
    $objResponse = $this->postJson(route('chatbot.ask'), ['message' => 'emergency hotline'])->assertOk();

    expect($objResponse->json('reply'))->toContain('Emergency Hotlines page')->not->toContain('footer');
    expect(collect($objResponse->json('links'))->pluck('url'))->toContain(route('hotlines'));
    $this->postJson(route('chatbot.ask'), ['faq_id' => 'travel_emergency'])->assertJsonPath('links.0.url', route('hotlines'));
});

test('the directions answer explains both route options', function () {
    $strReply = $this->postJson(route('chatbot.ask'), ['message' => 'How do I get directions?'])->assertOk()->json('reply');

    expect($strReply)->toContain('Get directions')
        ->toContain('Show route from my location')
        ->toContain('Mapbox')
        ->toContain('does not store your location')
        ->toContain('straight-line');
});
