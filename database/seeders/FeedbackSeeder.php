<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds demo tourist feedback (tbl_feedbacks) for the published
 * destinations and establishments, analyzed through the real Objective 4
 * pipeline so the Tourist Feedback and Sentiment Analytics screens have
 * reviews, sentiment, trends, and recurring issues to show.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\FeedbackAnalysisStatus;
use App\Exceptions\TranslationFailedException;
use App\Models\Feedback;
use App\Models\Listing;
use App\Services\FeedbackAnalysisService;
use App\Services\FeedbackSubmissionService;
use App\Services\TranslationService;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\RefusesProduction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Demo data only, and create-only: a listing that already has feedback is
 * skipped, so real tourist feedback is never duplicated or overwritten.
 *
 * The rows go through App\Services\FeedbackAnalysisService, the same
 * pipeline a public submission uses, so the sentiment score, matched terms
 * and issue rows are produced by the lexicon and never invented here. The
 * non-English reviews are translated by a local, in-seeder
 * TranslationService that only looks up the English text stored beside
 * each review: seeding therefore never calls OpenAI or Gemini, costs
 * nothing, and works offline.
 *
 * The mix is deliberate, so every part of the screens has something to
 * show: mostly positive feedback, one deliberately negative-dominant
 * destination (Pusan Point) that reaches the minimum sample for Suggested
 * Improvements, plus a few Pending rows, one Failed row (translation
 * failure) and one Rejected row (honeypot) for the status tiles.
 */
class FeedbackSeeder extends Seeder
{
    use RefusesProduction;

    /** Demo year the reviews are spread over, matching DemoMonthlyReportSeeder. */
    private const YEAR = 2026;

    /**
     * The review bank, by intended sentiment. Each entry: the tourist's own
     * text, its language, the English text for a non-English review (null
     * when the review is already English), the star rating, the optional
     * 1-5 aspect ratings (config('tourist_feedback.rating_aspects') keys)
     * and whether the tourist would recommend the place.
     *
     * @var array<string, array<int, array{text: string, lang: string, english: ?string, rating: int, aspects: array<string, int>, recommend: bool}>>
     */
    private const REVIEWS = [
        'positive' => [
            [
                'text' => 'The beach was clean and the sunrise view was breathtaking. The staff at the entrance were friendly and helpful.',
                'lang' => 'en', 'english' => null, 'rating' => 5,
                'aspects' => ['service' => 5, 'cleanliness' => 5, 'value' => 4, 'facilities' => 4, 'safety' => 5], 'recommend' => true,
            ],
            [
                'text' => 'Very peaceful and relaxing. Worth the long drive, and the entrance fee was affordable.',
                'lang' => 'en', 'english' => null, 'rating' => 5,
                'aspects' => ['service' => 4, 'cleanliness' => 4, 'value' => 5, 'facilities' => 4, 'safety' => 4], 'recommend' => true,
            ],
            [
                'text' => 'Beautiful scenery and our guide was knowledgeable and polite. We enjoyed the whole trip.',
                'lang' => 'en', 'english' => null, 'rating' => 5,
                'aspects' => ['service' => 5, 'cleanliness' => 4, 'value' => 4, 'facilities' => 3, 'safety' => 4], 'recommend' => true,
            ],
            [
                'text' => 'Great experience with the family. The place was well organized and the comfort rooms were clean.',
                'lang' => 'en', 'english' => null, 'rating' => 4,
                'aspects' => ['service' => 4, 'cleanliness' => 5, 'value' => 4, 'facilities' => 4, 'safety' => 4], 'recommend' => true,
            ],
            [
                'text' => 'Amazing views and very accommodating staff. We loved every minute and recommend it to friends.',
                'lang' => 'en', 'english' => null, 'rating' => 5,
                'aspects' => ['service' => 5, 'cleanliness' => 4, 'value' => 4, 'facilities' => 4, 'safety' => 5], 'recommend' => true,
            ],
            [
                'text' => 'Nindot kaayo ang dagat ug limpyo ang palibot. Buotan pud ang mga staff.',
                'lang' => 'ceb', 'english' => 'The sea is very beautiful and the surroundings are clean. The staff are also kind.', 'rating' => 5,
                'aspects' => ['service' => 5, 'cleanliness' => 5, 'value' => 4, 'facilities' => 3, 'safety' => 4], 'recommend' => true,
            ],
            [
                'text' => 'Comfortable and quiet, perfect for a weekend rest. Check in was smooth and convenient.',
                'lang' => 'en', 'english' => null, 'rating' => 5,
                'aspects' => ['service' => 5, 'cleanliness' => 5, 'value' => 4, 'facilities' => 5, 'safety' => 5], 'recommend' => true,
            ],
            [
                'text' => 'Napakaganda ng tanawin at malinis ang paligid. Mabait at matulungin ang mga tauhan.',
                'lang' => 'tl', 'english' => 'The view is very beautiful and the surroundings are clean. The staff are kind and helpful.', 'rating' => 5,
                'aspects' => ['service' => 5, 'cleanliness' => 5, 'value' => 4, 'facilities' => 4, 'safety' => 4], 'recommend' => true,
            ],
            [
                'text' => 'Delicious food and courteous service. The serving was generous and the price was cheap for the quality.',
                'lang' => 'en', 'english' => null, 'rating' => 4,
                'aspects' => ['service' => 5, 'cleanliness' => 4, 'value' => 5, 'facilities' => 3, 'safety' => 4], 'recommend' => true,
            ],
            [
                'text' => 'Pristine water and a safe swimming area for kids. A memorable day for the whole family.',
                'lang' => 'en', 'english' => null, 'rating' => 5,
                'aspects' => ['service' => 4, 'cleanliness' => 5, 'value' => 4, 'facilities' => 4, 'safety' => 5], 'recommend' => true,
            ],
        ],
        'neutral' => [
            [
                'text' => 'We visited on a weekday. The trip took about two hours from the city proper.',
                'lang' => 'en', 'english' => null, 'rating' => 3,
                'aspects' => ['service' => 3, 'cleanliness' => 3, 'value' => 3, 'facilities' => 3, 'safety' => 3], 'recommend' => true,
            ],
            [
                'text' => 'Entrance fee is fifty pesos per person. There is parking space near the gate.',
                'lang' => 'en', 'english' => null, 'rating' => 3,
                'aspects' => ['value' => 3, 'facilities' => 3], 'recommend' => true,
            ],
            [
                'text' => 'The view was nice but the walk going down was difficult.',
                'lang' => 'en', 'english' => null, 'rating' => 3,
                'aspects' => ['facilities' => 2, 'safety' => 3], 'recommend' => true,
            ],
            [
                'text' => 'Rooms were comfortable but the internet was slow.',
                'lang' => 'en', 'english' => null, 'rating' => 3,
                'aspects' => ['service' => 3, 'cleanliness' => 4, 'value' => 3, 'facilities' => 3], 'recommend' => false,
            ],
            [
                'text' => 'Lisud ang dalan padulong diri pero nindot ang view.',
                'lang' => 'ceb', 'english' => 'The road going here is difficult but the view is beautiful.', 'rating' => 3,
                'aspects' => ['value' => 3, 'facilities' => 2], 'recommend' => true,
            ],
        ],
        'negative' => [
            [
                'text' => 'The comfort rooms were dirty and there was trash near the shoreline.',
                'lang' => 'en', 'english' => null, 'rating' => 2,
                'aspects' => ['service' => 3, 'cleanliness' => 1, 'value' => 2, 'facilities' => 2, 'safety' => 3], 'recommend' => false,
            ],
            [
                'text' => 'Too crowded during the holiday and the parking area was disorganized.',
                'lang' => 'en', 'english' => null, 'rating' => 2,
                'aspects' => ['service' => 2, 'cleanliness' => 3, 'value' => 2, 'facilities' => 2, 'safety' => 2], 'recommend' => false,
            ],
            [
                'text' => 'Bad road going there and no signage along the way, so we got lost.',
                'lang' => 'en', 'english' => null, 'rating' => 2,
                'aspects' => ['facilities' => 2, 'safety' => 2], 'recommend' => false,
            ],
            [
                'text' => 'Overpriced entrance fee for what you get, and the staff at the counter were rude.',
                'lang' => 'en', 'english' => null, 'rating' => 1,
                'aspects' => ['service' => 1, 'cleanliness' => 3, 'value' => 1, 'facilities' => 2, 'safety' => 3], 'recommend' => false,
            ],
            [
                'text' => 'Facilities are broken and poorly maintained. The shower had no water.',
                'lang' => 'en', 'english' => null, 'rating' => 2,
                'aspects' => ['service' => 2, 'cleanliness' => 2, 'value' => 2, 'facilities' => 1, 'safety' => 2], 'recommend' => false,
            ],
            [
                'text' => 'Slippery steps and no life vest for rent, so it felt unsafe for the children.',
                'lang' => 'en', 'english' => null, 'rating' => 2,
                'aspects' => ['service' => 3, 'cleanliness' => 3, 'value' => 2, 'facilities' => 2, 'safety' => 1], 'recommend' => false,
            ],
            [
                'text' => 'Hugaw ang kasilyas ug daghan kaayo tao. Mahal pa ang bayad.',
                'lang' => 'ceb', 'english' => 'The restroom was dirty and it was very crowded. The fee is also expensive.', 'rating' => 2,
                'aspects' => ['service' => 2, 'cleanliness' => 1, 'value' => 2, 'facilities' => 2, 'safety' => 3], 'recommend' => false,
            ],
            [
                'text' => 'There is no restroom near the viewing deck and the area was littered with plastic waste.',
                'lang' => 'en', 'english' => null, 'rating' => 2,
                'aspects' => ['cleanliness' => 1, 'value' => 2, 'facilities' => 1], 'recommend' => false,
            ],
        ],
    ];

    /**
     * How many positive, neutral and negative reviews each published
     * listing gets, by its existing lst_slug. Pusan Point is deliberately
     * negative-dominant and above config('tourist_feedback.minimum_sample'),
     * so the Suggested Improvements block has a listing to appear for.
     *
     * @var array<string, array{0: int, 1: int, 2: int}>
     */
    private const PROFILES = [
        'dahican-beach' => [5, 2, 2],
        'aliwagwag-falls' => [5, 1, 1],
        'hamiguitan' => [4, 2, 1],
        'pusan-point' => [1, 1, 5],
        'cape-san-agustin' => [3, 2, 1],
        'sleeping-dinosaur-island' => [4, 1, 1],
        'pujada-bay' => [5, 1, 1],
        'subangan-museum' => [4, 2, 0],
        'botanika-nature-resort' => [5, 1, 2],
        'badjao-seafront' => [4, 2, 1],
        'pasalubong-center' => [3, 2, 1],
    ];

    /**
     * Tourist names shown on the reviews; null stays anonymous, which the
     * public form allows.
     *
     * @var array<int, ?string>
     */
    private const TOURIST_NAMES = [
        'Maria L.', 'Jonalyn R.', 'Rico D.', null, 'Althea M.', 'Dennis P.', 'Shaira T.', null,
        'Paulo G.', 'Trisha V.', 'Enzo B.', 'Grace A.', null, 'Nico S.', 'Hannah C.', 'Miguel F.',
    ];

    /**
     * Recent reviews left waiting to be analyzed, so the Pending tile is
     * not zero: listing slug, text, rating, days before today.
     *
     * @var array<int, array{0: string, 1: string, 2: int, 3: int}>
     */
    private const PENDING_REVIEWS = [
        ['dahican-beach', 'Nice waves this morning and the shore was clean. Will come back next week.', 5, 2],
        ['botanika-nature-resort', 'Quiet and comfortable stay, the staff were attentive.', 5, 4],
        ['pujada-bay', 'The boat ride was enjoyable and the water was calm.', 4, 6],
    ];

    /**
     * The review whose translation fails, so the Failed tile shows the real
     * outcome of a translation failure (nothing is scored or counted).
     */
    private const FAILED_REVIEW = ['aliwagwag-falls', 'Maganda sana kaso sobrang init at walang masilungan sa itaas.', 3, 9];

    /** A bot submission caught by the honeypot: stored, never analyzed. */
    private const REJECTED_REVIEW = ['pasalubong-center', 'Visit my-cheap-deals online shop for discount vouchers.', 5, 11];

    /**
     * Seeds the review bank for every published listing in PROFILES that
     * has no feedback yet, then the Pending, Failed and Rejected rows.
     */
    public function run(): void
    {
        if ($this->isRefusedInProduction('demo tourist feedback')) {
            return;
        }

        $objListings = Listing::query()->whereIn('lst_slug', array_keys(self::PROFILES))->get()->keyBy('lst_slug');
        $objAnalysis = $this->_analysisWithLocalTranslator();
        $objSubmission = app(FeedbackSubmissionService::class);
        $intCreated = 0;

        foreach (self::PROFILES as $strSlug => $arrMix) {
            $objListing = $objListings->get($strSlug);

            // Create-only: a listing that already carries feedback (demo or
            // real) is left exactly as it is.
            if (! $objListing || $objListing->feedbacks()->exists()) {
                continue;
            }

            $intCreated += $this->_seedListing($objListing, $arrMix, $objAnalysis, $objSubmission);
        } // end foreach profile

        $intCreated += $this->_seedOutcomeRows($objListings, $objAnalysis, $objSubmission);

        app()->forgetInstance(TranslationService::class);
        $this->command?->info("FeedbackSeeder: {$intCreated} demo tourist feedback rows created.");
    }

    /**
     * One listing's reviews, drawn from the bank at an offset derived from
     * its id so two listings never show the same sequence, and spread over
     * the demo year so the monthly trend has a shape.
     *
     * @param  array{0: int, 1: int, 2: int}  $arrMix  positive, neutral and negative counts
     */
    private function _seedListing(Listing $objListing, array $arrMix, FeedbackAnalysisService $objAnalysis, FeedbackSubmissionService $objSubmission): int
    {
        $arrPlanned = [];

        foreach (['positive' => $arrMix[0], 'neutral' => $arrMix[1], 'negative' => $arrMix[2]] as $strPool => $intCount) {
            $arrPool = self::REVIEWS[$strPool];

            for ($intPick = 0; $intPick < $intCount; $intPick++) {
                $arrPlanned[] = $arrPool[($objListing->lst_id + $intPick * 3) % count($arrPool)];
            } // end for pick
        } // end foreach pool

        foreach ($arrPlanned as $intIndex => $arrReview) {
            $dtmSubmitted = $this->_submissionDate($objListing->lst_id, $intIndex);
            $objFeedback = $this->_createFeedback($objListing, $arrReview, $dtmSubmitted, $objSubmission);
            $objAnalysis->process($objFeedback);
            $this->_stampDates($objFeedback, $dtmSubmitted);
        } // end foreach planned review

        return count($arrPlanned);
    }

    /**
     * The Pending, Failed and Rejected rows. Each is skipped when its
     * listing is missing or already carries a row with the same text.
     *
     * @param  Collection<string, Listing>  $objListings
     */
    private function _seedOutcomeRows(Collection $objListings, FeedbackAnalysisService $objAnalysis, FeedbackSubmissionService $objSubmission): int
    {
        $intCreated = 0;

        foreach (self::PENDING_REVIEWS as [$strSlug, $strText, $intRating, $intDaysAgo]) {
            $objListing = $objListings->get($strSlug);

            if (! $objListing || $this->_hasText($objListing, $strText)) {
                continue;
            }

            // Left pending on purpose: never handed to the pipeline.
            $dtmSubmitted = CarbonImmutable::now()->subDays($intDaysAgo)->setTime(9, 20);
            $objFeedback = $this->_createFeedback($objListing, $this->_plainReview($strText, $intRating), $dtmSubmitted, $objSubmission);
            $this->_stampDates($objFeedback, $dtmSubmitted);
            $intCreated++;
        } // end foreach pending review

        [$strFailedSlug, $strFailedText, $intFailedRating, $intFailedDaysAgo] = self::FAILED_REVIEW;
        $objFailedListing = $objListings->get($strFailedSlug);

        if ($objFailedListing && ! $this->_hasText($objFailedListing, $strFailedText)) {
            $dtmSubmitted = CarbonImmutable::now()->subDays($intFailedDaysAgo)->setTime(14, 5);
            $objFeedback = $this->_createFeedback($objFailedListing, $this->_plainReview($strFailedText, $intFailedRating, 'tl'), $dtmSubmitted, $objSubmission);
            $objAnalysis->process($objFeedback);
            $this->_stampDates($objFeedback, $dtmSubmitted);
            $intCreated++;
        }

        [$strRejectedSlug, $strRejectedText, $intRejectedRating, $intRejectedDaysAgo] = self::REJECTED_REVIEW;
        $objRejectedListing = $objListings->get($strRejectedSlug);

        if ($objRejectedListing && ! $this->_hasText($objRejectedListing, $strRejectedText)) {
            $dtmSubmitted = CarbonImmutable::now()->subDays($intRejectedDaysAgo)->setTime(3, 40);
            $objFeedback = $this->_createFeedback($objRejectedListing, $this->_plainReview($strRejectedText, $intRejectedRating), $dtmSubmitted, $objSubmission);
            $objFeedback->forceFill([
                'fbk_status' => FeedbackAnalysisStatus::Rejected,
                'fbk_failure_reason' => FeedbackSubmissionService::REASON_HONEYPOT,
            ])->save();
            $this->_stampDates($objFeedback, $dtmSubmitted);
            $intCreated++;
        }

        return $intCreated;
    }

    /**
     * Stores one feedback row the way FeedbackSubmissionService does: only
     * the tourist's own fields are fillable, and consent, content hash,
     * rating, aspects and recommendation are set by application logic. The
     * content hash comes from the submission service itself, so demo rows
     * follow the same duplicate rule as real ones.
     *
     * @param  array{text: string, lang: string, english: ?string, rating: int, aspects: array<string, int>, recommend: bool}  $arrReview
     */
    private function _createFeedback(Listing $objListing, array $arrReview, CarbonImmutable $dtmSubmitted, FeedbackSubmissionService $objSubmission): Feedback
    {
        $objFeedback = $objListing->feedbacks()->make([
            'fbk_original_text' => $arrReview['text'],
            'fbk_tourist_name' => self::TOURIST_NAMES[($objListing->lst_id * 5 + $dtmSubmitted->day) % count(self::TOURIST_NAMES)],
            'fbk_visit_date' => $dtmSubmitted->subDays(1)->toDateString(),
        ]);

        $objFeedback->forceFill([
            'fbk_consent_at' => $dtmSubmitted,
            'fbk_content_hash' => $objSubmission->contentHash($objListing, $arrReview['text']),
            'fbk_rating' => $arrReview['rating'],
            'fbk_aspect_ratings' => $arrReview['aspects'] ?: null,
            'fbk_would_recommend' => $arrReview['recommend'],
        ])->save();

        return $objFeedback;
    }

    /**
     * Moves a seeded row's timestamps back to its demo submission date, so
     * the monthly trend and the reporting-period filters have history
     * instead of everything landing on the day the seeder ran.
     */
    private function _stampDates(Feedback $objFeedback, CarbonImmutable $dtmSubmitted): void
    {
        $blnIsAnalyzed = $objFeedback->fbk_status === FeedbackAnalysisStatus::Analyzed;

        DB::table('tbl_feedbacks')->where('fbk_id', $objFeedback->fbk_id)->update([
            'fbk_created_at' => $dtmSubmitted,
            'fbk_updated_at' => $dtmSubmitted,
            'fbk_consent_at' => $dtmSubmitted,
            'fbk_analyzed_at' => $blnIsAnalyzed ? $dtmSubmitted->addMinutes(2) : null,
        ]);

        DB::table('tbl_feedback_issues')->where('fbk_id', $objFeedback->fbk_id)->update(['fbi_created_at' => $dtmSubmitted->addMinutes(2)]);
    }

    /**
     * A bank entry for a one-off review that carries no aspect ratings.
     *
     * @return array{text: string, lang: string, english: ?string, rating: int, aspects: array<string, int>, recommend: bool}
     */
    private function _plainReview(string $strText, int $intRating, string $strLanguage = 'en'): array
    {
        return ['text' => $strText, 'lang' => $strLanguage, 'english' => null, 'rating' => $intRating, 'aspects' => [], 'recommend' => $intRating >= 4];
    }

    /**
     * Whether this listing already carries a feedback row with this text.
     */
    private function _hasText(Listing $objListing, string $strText): bool
    {
        return $objListing->feedbacks()->where('fbk_original_text', $strText)->exists();
    }

    /**
     * A submission date inside the demo year, derived from the listing id
     * and the review's position so every run produces the same dates. The
     * December days stay early in the month, so no review is dated in the
     * future of a demo run made during that month.
     */
    private function _submissionDate(int $intListingId, int $intIndex): CarbonImmutable
    {
        $intMonth = 1 + (($intIndex * 3 + $intListingId) % 12);
        $intDay = 2 + (($intListingId * 7 + $intIndex * 5) % ($intMonth === 12 ? 10 : 25));

        return CarbonImmutable::create(self::YEAR, $intMonth, $intDay, 8 + ($intIndex % 10), 15, 0);
    }

    /**
     * The analysis pipeline with a local translator bound in place of the
     * configured provider: the non-English demo reviews carry their own
     * English text, so seeding never makes an external API call. The
     * binding is dropped again at the end of run().
     */
    private function _analysisWithLocalTranslator(): FeedbackAnalysisService
    {
        app()->instance(TranslationService::class, $this->_localTranslator());

        return app(FeedbackAnalysisService::class);
    }

    /**
     * Translates only the seeded non-English reviews, from the English text
     * stored next to each one. Anything it does not know is reported as
     * English, so it is analyzed as written; FAILED_REVIEW is known but has
     * no translation, which is how the demo Failed row comes about.
     */
    private function _localTranslator(): TranslationService
    {
        $arrMap = [];

        foreach (self::REVIEWS as $arrPool) {
            foreach ($arrPool as $arrReview) {
                if ($arrReview['english'] !== null) {
                    $arrMap[$arrReview['text']] = ['language' => $arrReview['lang'], 'translated_text' => $arrReview['english']];
                }
            } // end foreach review
        } // end foreach pool

        $arrMap[self::FAILED_REVIEW[1]] = ['language' => 'tl', 'translated_text' => null];

        return new class($arrMap) implements TranslationService
        {
            /**
             * @param  array<string, array{language: string, translated_text: ?string}>  $arrMap
             */
            public function __construct(private readonly array $arrMap) {}

            public function detectLanguage(string $strText): string
            {
                return $this->arrMap[$strText]['language'] ?? 'en';
            }

            /**
             * @return array{language: string, translated_text: string}
             */
            public function translateToEnglish(string $strText): array
            {
                $arrEntry = $this->arrMap[$strText] ?? null;

                if ($arrEntry === null || $arrEntry['translated_text'] === null) {
                    throw new TranslationFailedException(TranslationFailedException::REQUEST_FAILED);
                }

                return ['language' => $arrEntry['language'], 'translated_text' => $arrEntry['translated_text']];
            }
        };
    }
}
