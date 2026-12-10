<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the rating on directory cards comes from real tourist
 * ratings (Listing::publicRating()), so a rated listing never shows "New".
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\FeedbackAnalysisStatus;
use App\Models\Category;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\Municipality;
use App\Services\ExploreShowcase;
use App\Support\TourismCatalog;
use Database\Seeders\CategorySeeder;
use Database\Seeders\FeedbackIssueLexiconSeeder;
use Database\Seeders\SentimentLexiconSeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
 * Cards used to read only the seeded lst_rating column, which tourist
 * ratings never update, so a listing with four real ratings still showed
 * "New". A qualifying rating is any stored tourist star rating from 1 to
 * 5 whose feedback was not Rejected (spam or invalid text): sentiment
 * analysis and translation are separate from the rating, so Pending and
 * Failed feedback still count. The seeded demo lst_rating is never shown.
 */

beforeEach(function () {
    $this->seed(CategorySeeder::class);
});

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function ratingListing(string $strName = "Pilot's View Resort", array $arrOverrides = []): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'BAGANGA'], ['mun_name' => 'Baganga']);
    $objCategory = Category::query()->where('cat_name', 'Accommodation')->firstOrFail();

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_type' => 'Resort',
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ], $arrOverrides));
}

function addRating(Listing $objListing, ?int $intRating, FeedbackAnalysisStatus $objStatus = FeedbackAnalysisStatus::Analyzed): Feedback
{
    return Feedback::query()->forceCreate([
        'lst_id' => $objListing->lst_id,
        'fbk_original_text' => 'A lovely place to stay',
        'fbk_consent_at' => now(),
        'fbk_content_hash' => hash('sha256', Str::random(16)),
        'fbk_rating' => $intRating,
        'fbk_status' => $objStatus->value,
    ]);
}

/**
 * The rating label on the listing's Explore card, e.g. "4.3" or "New".
 */
function exploreCardRatingLabel(Listing $objListing): string
{
    $strHtml = test()->get(route('explore', ['q' => $objListing->lst_name]))->assertOk()->getContent();
    $strPattern = '/'.preg_quote(e($objListing->lst_name), '/').'<\/a>\s*<\/h3>\s*<span[^>]*>\s*<i class="ti ti-star[^"]*"[^>]*><\/i>\s*([^<]+?)\s*<\/span>/';

    expect(preg_match($strPattern, $strHtml, $arrMatch))->toBe(1, 'The listing card was not found on Explore.');

    return $arrMatch[1];
}

/**
 * The rating label in the listing detail page header, e.g. "4.3" or "New".
 */
function detailRatingLabel(Listing $objListing): string
{
    $strHtml = test()->get(route('listings.show', $objListing->lst_slug))->assertOk()->getContent();
    $strPattern = '/<span[^>]*data-listing-rating[^>]*>\s*<i class="ti ti-star[^"]*"[^>]*><\/i>\s*([^<]+?)\s*<\/span>/';

    expect(preg_match($strPattern, $strHtml, $arrMatch))->toBe(1, 'The rating was not found on the detail page.');

    return $arrMatch[1];
}

test('a listing with zero qualifying ratings shows "New"', function () {
    $objListing = ratingListing();

    expect(exploreCardRatingLabel($objListing))->toBe('New');
    expect(TourismCatalog::catalogEntry($objListing)['rating'])->toBeNull();
    expect(detailRatingLabel($objListing))->toBe('New');
});

test('a listing with one qualifying rating shows that rating, not "New"', function () {
    $objListing = ratingListing();
    addRating($objListing, 5);

    expect(exploreCardRatingLabel($objListing))->toBe('5.0');
});

test('a listing with four qualifying ratings shows their average, not "New"', function () {
    $objListing = ratingListing();
    foreach ([5, 4, 5, 3] as $intRating) {
        addRating($objListing, $intRating);
    }

    expect(exploreCardRatingLabel($objListing))->toBe('4.3');
});

test('Pilot\'s View Resort with six ratings, two of them failed analysis, shows 4.3', function () {
    $objListing = ratingListing();
    foreach ([5, 4, 5, 3] as $intRating) {
        addRating($objListing, $intRating);
    }
    addRating($objListing, 5, FeedbackAnalysisStatus::Failed);
    addRating($objListing, 4, FeedbackAnalysisStatus::Failed);

    // (5 + 4 + 5 + 3 + 5 + 4) / 6 = 4.33, shown as 4.3.
    expect($objListing->fresh()->publicRating())->toBe(4.3);
    expect(exploreCardRatingLabel($objListing))->toBe('4.3');
});

test('ratings still count when analysis or translation failed or has not run yet', function (FeedbackAnalysisStatus $objStatus) {
    $objListing = ratingListing();
    addRating($objListing, 4, $objStatus);

    expect(exploreCardRatingLabel($objListing))->toBe('4.0');
})->with([
    'failed (analysis or translation error)' => [FeedbackAnalysisStatus::Failed],
    'pending (analysis not finished)' => [FeedbackAnalysisStatus::Pending],
]);

test('rejected, unrated, out-of-range, and deleted feedback does not count as a rating', function () {
    $objListing = ratingListing();
    addRating($objListing, 1, FeedbackAnalysisStatus::Rejected);
    addRating($objListing, null);
    addRating($objListing, 0);
    addRating($objListing, 9);
    addRating($objListing, 2)->delete();

    expect(exploreCardRatingLabel($objListing))->toBe('New');

    addRating($objListing, 5);

    // Only the one valid rating counts; nothing above is averaged in.
    expect(exploreCardRatingLabel($objListing))->toBe('5.0');
});

test('each rating is counted once, whatever its analysis status', function () {
    $objListing = ratingListing();
    addRating($objListing, 5, FeedbackAnalysisStatus::Analyzed);
    addRating($objListing, 2, FeedbackAnalysisStatus::Failed);
    addRating($objListing, 2, FeedbackAnalysisStatus::Pending);

    $objFresh = Listing::query()->withRatingSummary()->findOrFail($objListing->lst_id);

    expect((int) $objFresh->qualifying_ratings_count)->toBe(3);
    expect($objFresh->publicRating())->toBe(3.0);
});

test('the rating changes as soon as another rating arrives (no stale cached value)', function () {
    $objListing = ratingListing();
    addRating($objListing, 5);
    expect(exploreCardRatingLabel($objListing))->toBe('5.0');

    addRating($objListing, 3);

    expect(exploreCardRatingLabel($objListing))->toBe('4.0');
});

test('the seeded demo lst_rating is never shown: without real ratings the card shows "New"', function () {
    $objListing = ratingListing('Seeded Rating Resort', ['lst_rating' => 4.7]);
    expect(exploreCardRatingLabel($objListing))->toBe('New');
    expect(detailRatingLabel($objListing))->toBe('New');
    expect(TourismCatalog::catalogEntry($objListing)['rating'])->toBeNull();

    addRating($objListing, 3);

    expect(exploreCardRatingLabel($objListing))->toBe('3.0');
    // The stored demo value itself is left untouched.
    expect((float) $objListing->fresh()->lst_rating)->toBe(4.7);
});

test('the Top-rated row uses the same rating as the cards and skips demo-only ratings', function () {
    config(['tourism_directory.explore.row_min_listings' => 1]);

    $objPilots = ratingListing("Pilot's View Resort");
    foreach ([5, 4, 5, 3] as $intRating) {
        addRating($objPilots, $intRating);
    }
    addRating($objPilots, 5, FeedbackAnalysisStatus::Failed);
    addRating($objPilots, 4, FeedbackAnalysisStatus::Failed);
    $objBest = ratingListing('Five Star Lodge');
    addRating($objBest, 5, FeedbackAnalysisStatus::Pending);
    ratingListing('Demo Only Resort', ['lst_rating' => 4.9]);

    $arrTopRated = collect(app(ExploreShowcase::class)->curatedRows())->firstWhere('key', 'top-rated');

    expect($arrTopRated)->not->toBeNull();
    expect(array_column($arrTopRated['entries'], 'rating', 'name'))
        ->toBe(['Five Star Lodge' => 5.0, "Pilot's View Resort" => 4.3]);

    // The card and the detail page show that same value.
    expect(exploreCardRatingLabel($objPilots))->toBe('4.3');
    expect(detailRatingLabel($objPilots))->toBe('4.3');
});

test('the listing detail page shows the same rating as the card', function () {
    $objListing = ratingListing();
    foreach ([5, 4, 5, 3] as $intRating) {
        addRating($objListing, $intRating);
    }
    expect(exploreCardRatingLabel($objListing))->toBe('4.3');
    expect(detailRatingLabel($objListing))->toBe('4.3');
});

test('card ratings are loaded in one query for the whole page, not one per card', function () {
    $fnQueryCount = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get(route('explore', ['q' => 'Rating Count']))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    addRating(ratingListing('Rating Count One'), 5);
    $intOneListingQueries = $fnQueryCount();

    foreach (['Two', 'Three', 'Four'] as $strSuffix) {
        addRating(ratingListing("Rating Count {$strSuffix}"), 4);
    }

    expect($fnQueryCount())->toBe($intOneListingQueries);
});

test('a listing receiving its first rating through the feedback form stops showing "New"', function () {
    $this->seed(SentimentLexiconSeeder::class);
    $this->seed(FeedbackIssueLexiconSeeder::class);
    Http::preventStrayRequests();
    Http::fake(fn (HttpClientRequest $objRequest) => Http::response(['success' => true]));

    $objListing = ratingListing();
    expect(exploreCardRatingLabel($objListing))->toBe('New');

    test()->post(route('feedback.store'), [
        'listing' => $objListing->lst_slug,
        'feedback' => 'The rooms are clean and the staff are friendly',
        'tourist_name' => '',
        'visit_date' => '',
        'consent' => '1',
        'rating' => 4,
        'website' => '',
        'cf-turnstile-response' => 'turnstile-token',
    ])->assertRedirect(route('feedback.thankYou'));

    // The after-response analysis job has run, so the rating now qualifies.
    expect(Feedback::query()->sole()->fbk_status)->toBe(FeedbackAnalysisStatus::Analyzed);
    expect(exploreCardRatingLabel($objListing))->toBe('4.0');
});
