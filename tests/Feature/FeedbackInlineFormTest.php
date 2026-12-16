<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the shared feedback form component (x-feedback-form):
 * inline on the listing detail page and on the standalone / QR page; the
 * script (JSON) submission's success, validation errors, and rate limit;
 * the no-script fallback; the collapsed optional groups; and that only
 * one form markup remains. Turnstile is always faked.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\FeedbackAnalysisStatus;
use App\Http\Controllers\TouristFeedbackController;
use App\Models\Category;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\Municipality;
use App\Services\FeedbackSubmissionService;
use Database\Seeders\CategorySeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CategorySeeder::class);
    Bus::fake();
    Http::preventStrayRequests();
    $this->blnInlineTurnstilePasses = true;
    Http::fake(fn (HttpClientRequest $objRequest) => Http::response(['success' => test()->blnInlineTurnstilePasses]));
});

/**
 * A published destination that accepts feedback.
 */
function inlineFeedbackListing(array $arrOverrides = []): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objCategory = Category::query()->where('cat_name', 'Tourist Destinations')->firstOrFail();

    return Listing::query()->create(array_merge([
        'lst_slug' => 'inline-cove-'.Str::lower(Str::random(6)),
        'lst_name' => 'Inline Cove',
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Beach',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Dahican',
        'lst_status' => 'Active',
    ], $arrOverrides));
}

/**
 * A complete, valid submission with the optional fields filled.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function inlineFeedbackPayload(Listing $objListing, array $arrOverrides = []): array
{
    return array_merge([
        'listing' => $objListing->lst_slug,
        'rating' => 5,
        'feedback' => 'The cove was clean and the staff were kind',
        'aspects' => ['service' => 5, 'cleanliness' => 4],
        'would_recommend' => '1',
        'tourist_name' => 'Ana',
        'visit_date' => today()->toDateString(),
        'consent' => '1',
        'website' => '',
        'cf-turnstile-response' => 'turnstile-token',
    ], $arrOverrides);
}

test('the detail page keeps the Share link to the standalone form and holds the hidden inline form', function () {
    $objListing = inlineFeedbackListing();
    $strHtml = $this->get(route('listings.show', $objListing))->assertOk()->getContent();

    // No-script fallback: the button is still a real link to the standalone page.
    expect($strHtml)->toContain('href="'.e(route('feedback.create', ['listing' => $objListing->lst_slug])).'"')
        ->toContain('id="feedback"')
        ->toContain('scroll-mt-[63px]')
        ->toContain('lg:scroll-mt-[90px]')
        ->toContain('data-feedback-toggle aria-controls="feedback-panel"')
        ->toContain('data-feedback-close')
        ->toContain('data-feedback-mode="inline"')
        ->toContain('aria-live="polite"')
        ->and(preg_match('/<dialog id="feedback-panel" aria-labelledby="feedback-panel-heading"/', $strHtml))->toBe(1)
        // Turnstile is loaded by the script only when the form opens.
        ->and($strHtml)->not->toContain('challenges.cloudflare.com/turnstile')
        ->not->toContain('class="cf-turnstile"');
});

test('an inline (JSON) submission is stored exactly like a normal form post and answers with the thank-you message', function () {
    $objListing = inlineFeedbackListing();

    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing))
        ->assertOk()
        ->assertExactJson(['message' => TouristFeedbackController::THANK_YOU_MESSAGE]);
    $this->post(route('feedback.store'), inlineFeedbackPayload($objListing, ['feedback' => 'A second visit, just as lovely as before']))
        ->assertRedirect(route('feedback.thankYou'));

    [$objInline, $objPosted] = Feedback::query()->orderBy('fbk_id')->get()->all();
    $arrCompared = ['lst_id', 'fbk_rating', 'fbk_aspect_ratings', 'fbk_would_recommend', 'fbk_tourist_name', 'fbk_status'];

    expect(Feedback::query()->count())->toBe(2)
        ->and($objInline->only($arrCompared))->toEqual($objPosted->only($arrCompared))
        ->and($objInline->fbk_status)->toBe(FeedbackAnalysisStatus::Pending)
        ->and($objInline->fbk_rating)->toBe(5)
        ->and($objInline->fbk_original_text)->toBe('The cove was clean and the staff were kind');
});

test('duplicate and honeypot JSON submissions get the very same answer as a stored one', function () {
    $objListing = inlineFeedbackListing();
    $arrThankYou = ['message' => TouristFeedbackController::THANK_YOU_MESSAGE];

    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing))->assertOk()->assertExactJson($arrThankYou);
    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing))->assertOk()->assertExactJson($arrThankYou);
    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing, ['feedback' => 'Buy cheap things now', 'website' => 'spam']))
        ->assertOk()->assertExactJson($arrThankYou);

    expect(Feedback::query()->count())->toBe(2)
        ->and(Feedback::query()->where('fbk_failure_reason', FeedbackSubmissionService::REASON_HONEYPOT)->count())->toBe(1);
});

test('an inline submission with errors answers 422 with field errors and stores nothing', function () {
    $objListing = inlineFeedbackListing();

    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing, [
        'rating' => '',
        'aspects' => ['service' => 9],
        'feedback' => '',
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['rating', 'aspects.service', 'feedback']);

    $this->blnInlineTurnstilePasses = false;
    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['cf-turnstile-response']);

    expect(Feedback::query()->count())->toBe(0);
});

test('inline submissions use the same hourly limit as the standalone form and the sixth gets a JSON 429', function () {
    $objListing = inlineFeedbackListing();

    foreach (range(1, 3) as $intAttempt) {
        $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing, ['feedback' => "Inline visit number {$intAttempt} was great"]))->assertOk();
    }

    foreach (range(4, 5) as $intAttempt) {
        $this->post(route('feedback.store'), inlineFeedbackPayload($objListing, ['feedback' => "Page visit number {$intAttempt} was great"]))
            ->assertRedirect(route('feedback.thankYou'));
    }

    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing, ['feedback' => 'Inline visit number 6 was great']))
        ->assertStatus(429)
        ->assertJsonStructure(['message']);

    expect(Feedback::query()->count())->toBe(5);
});

test('rejected inline attempts do not use up the hourly limit', function () {
    $objListing = inlineFeedbackListing();

    foreach (range(1, 6) as $intAttempt) {
        $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing, ['rating' => '']))->assertStatus(422);
    }

    $this->postJson(route('feedback.store'), inlineFeedbackPayload($objListing))->assertOk();
});

test('the QR address is unchanged and opens the standalone page with the shared form ready', function () {
    config(['services.turnstile.site_key' => 'site-key-qr']);
    $objListing = inlineFeedbackListing(['lst_name' => 'QR Falls']);
    $strFormUrl = route('feedback.create', ['listing' => $objListing->lst_slug]);

    expect(route('feedback.form', $objListing->lst_uuid))->toBe(url('/feedback/'.$objListing->lst_uuid));

    $this->get(route('feedback.form', $objListing->lst_uuid))->assertRedirect($strFormUrl);
    $strHtml = $this->get($strFormUrl)->assertOk()->getContent();

    expect($strHtml)->toContain('data-feedback-mode="page"')
        ->toContain('name="listing" value="'.$objListing->lst_slug.'"')
        ->toContain('QR Falls')
        ->toContain('class="cf-turnstile" data-turnstile data-sitekey="site-key-qr"')
        ->toContain('challenges.cloudflare.com/turnstile/v0/api.js')
        ->toContain('action="'.route('feedback.store').'"')
        ->not->toContain('data-feedback-toggle')
        ->not->toContain('id="feedback-panel"');
});

test('a closed listing\'s QR still shows only the not-accepting notice, with no form', function () {
    $objListing = inlineFeedbackListing(['lst_status' => 'Archived']);

    $this->get(route('feedback.form', $objListing->lst_uuid))
        ->assertOk()
        ->assertSee('not accepting feedback')
        ->assertDontSee('<form', false);
});

test('the optional groups are collapsed by default and open after a failed post with their old input or errors', function () {
    $objListing = inlineFeedbackListing();
    $strFormUrl = route('feedback.create', ['listing' => $objListing->lst_slug]);
    $fnIsOpen = fn (string $strHtml, string $strGroup) => preg_match('/<details data-feedback-group="'.$strGroup.'"[^>]*\sopen[\s>]/', $strHtml) === 1;

    $strFresh = $this->get($strFormUrl)->getContent();
    expect($fnIsOpen($strFresh, 'aspects'))->toBeFalse()
        ->and($fnIsOpen($strFresh, 'visit'))->toBeFalse()
        ->and($strFresh)->toContain('Rate specific aspects and recommend')
        ->toContain('Add your name and visit date');

    // Old input in the optional groups (the star rating was missed).
    $this->from($strFormUrl)->post(route('feedback.store'), inlineFeedbackPayload($objListing, ['rating' => '']))->assertRedirect($strFormUrl);
    $strWithOldInput = $this->get($strFormUrl)->getContent();
    expect($fnIsOpen($strWithOldInput, 'aspects'))->toBeTrue()
        ->and($fnIsOpen($strWithOldInput, 'visit'))->toBeTrue();

    // An error inside a group, with nothing else typed there.
    $this->from($strFormUrl)->post(route('feedback.store'), inlineFeedbackPayload($objListing, [
        'aspects' => [], 'would_recommend' => '7', 'tourist_name' => '', 'visit_date' => '',
    ]))->assertRedirect($strFormUrl);
    $strWithError = $this->get($strFormUrl)->getContent();
    expect($fnIsOpen($strWithError, 'aspects'))->toBeTrue()
        ->and($fnIsOpen($strWithError, 'visit'))->toBeFalse();
});

test('there is one feedback form markup: the pages only use the shared component', function () {
    $strComponent = file_get_contents(resource_path('views/components/feedback-form.blade.php'));

    expect(substr_count($strComponent, '<form'))->toBe(1);

    foreach (['feedback/create.blade.php', 'feedback/form.blade.php', 'listing-detail.blade.php'] as $strView) {
        $strSource = file_get_contents(resource_path("views/{$strView}"));

        expect($strSource)->not->toContain('name="feedback"')
            ->not->toContain('name="rating"')
            ->not->toContain('name="comment"');
    }
});
