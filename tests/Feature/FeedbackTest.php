<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — public tourist feedback submission and the LGU feedback pages.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\FeedbackAnalysisStatus;
use App\Enums\SentimentClassification;
use App\Enums\UserRole;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\QrFeedback;
use App\Models\User;
use Illuminate\Support\Str;

function feedbackListingFixture(string $strMunicipality = 'City of Mati', string $strCode = 'MATI', array $arrOverrides = []): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strMunicipality]);

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug('feedback-fixture-'.Str::random(6)),
        'lst_name' => 'Feedback Fixture Resort',
        'lst_barangay' => 'Brgy. Dahican',
        'lst_category' => 'accommodation',
        'lst_municipality' => $strMunicipality,
        'mun_id' => $objMunicipality->mun_id,
        'lst_status' => 'PUBLISHED',
    ], $arrOverrides));
}

function feedbackLguFixture(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_subtitle' => $objListing->lst_municipality,
        'mun_id' => $objListing->mun_id,
    ]);
}

test('the old listing feedback address saves nothing and sends the tourist to the one feedback form', function () {
    $objListing = feedbackListingFixture();

    test()->post(route('listings.feedback.store', $objListing), ['rating' => 5, 'comment' => 'Amazing place'])
        ->assertRedirect(route('feedback.create', ['listing' => $objListing->lst_slug]));

    expect(QrFeedback::query()->count())->toBe(0)
        ->and(Feedback::query()->count())->toBe(0);
});

test('feedback cannot be left on a listing that is not public', function () {
    $objListing = feedbackListingFixture(arrOverrides: ['lst_status' => 'DRAFT']);

    test()->post(route('listings.feedback.store', $objListing), ['rating' => 5, 'comment' => 'Lovely place'])
        ->assertNotFound();
});

test('the public listing page links to the feedback form and holds the shared inline form, posting to the one feedback route', function () {
    $objListing = feedbackListingFixture();

    test()->get(route('listings.show', $objListing))
        ->assertOk()
        ->assertSee(route('feedback.create', ['listing' => $objListing->lst_slug]), false)
        ->assertSee('data-feedback-mode="inline"', false)
        ->assertSee('action="'.route('feedback.store').'"', false)
        ->assertDontSee(route('listings.feedback.store', $objListing), false);
});

test("the LGU feedback pages show only its own municipality's feedback with the analyzed sentiment", function () {
    $objMatiListing = feedbackListingFixture('City of Mati', 'MATI');
    $objBagangaListing = feedbackListingFixture('Baganga', 'BAG', ['lst_name' => 'Baganga Only Resort']);
    $objLgu = feedbackLguFixture($objMatiListing);

    // The LGU pages read the Objective 4 feedback (App\Models\Feedback via
    // FeedbackAnalyticsService) since 755a4c6, not the older QrFeedback rows.
    feedbackAnalyzedFixture($objMatiListing, 'Mati visitor loved it', SentimentClassification::Positive);
    feedbackAnalyzedFixture($objMatiListing, 'Mati visitor hated it', SentimentClassification::Negative);
    feedbackAnalyzedFixture($objBagangaListing, 'Baganga visitor comment', SentimentClassification::Positive);

    test()->actingAs($objLgu)->get(route('lgu.feedback.index'))
        ->assertOk()
        ->assertSee('Mati visitor loved it')
        ->assertSee('Mati visitor hated it')
        ->assertDontSee('Baganga visitor comment');

    test()->actingAs($objLgu)->get(route('lgu.feedback.analytics'))
        ->assertOk()
        ->assertSee('2 analyzed reviews')
        ->assertDontSee('Baganga Only Resort');
});

test('with no feedback the LGU pages show their empty states', function () {
    $objLgu = feedbackLguFixture(feedbackListingFixture());

    test()->actingAs($objLgu)->get(route('lgu.feedback.index'))->assertOk()->assertSee('No feedback found');
    test()->actingAs($objLgu)->get(route('lgu.feedback.analytics'))->assertOk()->assertSee('No feedback in this period');
});

/**
 * An analyzed Objective 4 feedback entry on $objListing.
 */
function feedbackAnalyzedFixture(Listing $objListing, string $strText, SentimentClassification $objClass): Feedback
{
    $objFeedback = $objListing->feedbacks()->make(['fbk_original_text' => $strText]);
    $objFeedback->forceFill([
        'fbk_consent_at' => now(),
        'fbk_content_hash' => hash('sha256', $strText.Str::random(4)),
        'fbk_status' => FeedbackAnalysisStatus::Analyzed,
        'fbk_sentiment' => $objClass,
        'fbk_sentiment_score' => $objClass === SentimentClassification::Negative ? -0.6 : 0.6,
        'fbk_translated_text' => $strText,
        'fbk_detected_language' => 'en',
        'fbk_analyzed_at' => now(),
    ])->save();

    return $objFeedback;
}
