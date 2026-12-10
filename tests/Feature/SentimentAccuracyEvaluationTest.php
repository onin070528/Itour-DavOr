<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Objective 4 accuracy check — runs the hand-labeled sample in
 * tests/Fixtures/sentiment_accuracy_sample.json through the real feedback
 * pipeline (FeedbackAnalysisService::process(): English check, real
 * translation provider, lexicon scoring) and writes every prediction to
 * storage/app/sentiment_eval/ (results.json by default). It measures only; it asserts no
 * accuracy target and changes no scoring logic.
 *
 * Skipped unless SENTIMENT_EVAL=1, because it calls the real translation
 * provider (network, API quota). Runs on the disposable test database only.
 *   SENTIMENT_EVAL=1 php artisan test --filter=SentimentAccuracyEvaluationTest
 * Options: SENTIMENT_EVAL_PROVIDER=gemini|openai (default gemini, the
 * provider the application is configured with), SENTIMENT_EVAL_DELAY_MS
 * (pause after each provider call, default 4500, for free-tier rate limits),
 * SENTIMENT_EVAL_SUBTYPE (run only the entries with that subtype, e.g.
 * english_with_local_word), SENTIMENT_EVAL_OUTPUT (results file name in
 * storage/app/sentiment_eval, default results.json).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\FeedbackAnalysisStatus;
use App\Models\Feedback;
use App\Models\SentimentLexicon;
use App\Services\FeedbackAnalysisService;
use App\Services\GeminiTranslationService;
use App\Services\OpenAiTranslationService;
use App\Services\TranslationService;
use App\Support\EnglishTextDetector;
use Database\Seeders\FeedbackIssueLexiconSeeder;
use Database\Seeders\SentimentLexiconSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// makeEstablishmentListing() comes from tests/Feature/Rbac/EstablishmentScopingTest.php.

test('the labeled feedback sample is run through the real pipeline and every prediction is recorded', function () {
    $strProvider = getenv('SENTIMENT_EVAL_PROVIDER') ?: 'gemini';
    $intDelayMs = (int) (getenv('SENTIMENT_EVAL_DELAY_MS') ?: 4500);
    $strSubtype = getenv('SENTIMENT_EVAL_SUBTYPE') ?: null;
    $strOutput = basename(getenv('SENTIMENT_EVAL_OUTPUT') ?: 'results.json');

    // phpunit.xml pins TRANSLATION_PROVIDER=openai; bind the provider under test explicitly.
    app()->bind(TranslationService::class, $strProvider === 'openai' ? OpenAiTranslationService::class : GeminiTranslationService::class);
    config(['tourist_feedback.translation.provider' => $strProvider]);

    test()->seed([SentimentLexiconSeeder::class, FeedbackIssueLexiconSeeder::class]);

    $arrSample = json_decode(File::get(base_path('tests/Fixtures/sentiment_accuracy_sample.json')), true, flags: JSON_THROW_ON_ERROR);

    if ($strSubtype !== null) {
        $arrSample['entries'] = array_values(array_filter($arrSample['entries'], fn (array $arrEntry) => ($arrEntry['subtype'] ?? null) === $strSubtype));
    }
    $objListing = makeEstablishmentListing('Evaluation Town', 'EVAL', 'Evaluation Resort');
    $objDetector = app(EnglishTextDetector::class);
    $objPipeline = app(FeedbackAnalysisService::class);

    // Summary comment: one stored feedback row per sample entry, processed
    // exactly as a public submission would be, paced for the provider.
    $arrRows = [];

    foreach ($arrSample['entries'] as $arrEntry) {
        $objFeedback = $objListing->feedbacks()->make(['fbk_original_text' => $arrEntry['text']]);
        $objFeedback->forceFill([
            'fbk_consent_at' => now(),
            'fbk_content_hash' => hash('sha256', $arrEntry['id'].Str::random(8)),
        ])->save();

        $blnUsesProvider = ! $objDetector->isClearlyEnglish($arrEntry['text']);
        $objPipeline->process($objFeedback);

        $arrRows[$arrEntry['id']] = ['entry' => $arrEntry, 'feedback' => $objFeedback, 'usesProvider' => $blnUsesProvider, 'firstPassStatus' => $objFeedback->fresh()->fbk_status->value];

        if ($blnUsesProvider) {
            usleep($intDelayMs * 1000);
        }
    } // end foreach entry

    // One recovery pass for provider failures, as feedback:reprocess would do.
    $arrFailedIds = collect($arrRows)->filter(fn (array $arrRow) => $arrRow['feedback']->fresh()->fbk_status === FeedbackAnalysisStatus::Failed)->keys();

    if ($arrFailedIds->isNotEmpty()) {
        sleep(30);

        foreach ($arrFailedIds as $strId) {
            $objPipeline->process($arrRows[$strId]['feedback']->fresh());
            usleep($intDelayMs * 1000);
        }
    }

    $arrLexicon = SentimentLexicon::query()->orderBy('slx_word')->get(['slx_word', 'slx_polarity', 'slx_weight'])
        ->map(fn (SentimentLexicon $objRow) => $objRow->slx_word.'|'.$objRow->slx_polarity.'|'.$objRow->slx_weight)->all();

    $arrResults = collect($arrRows)->map(function (array $arrRow) {
        $objFeedback = $arrRow['feedback']->fresh();

        return [
            'id' => $arrRow['entry']['id'],
            'category' => $arrRow['entry']['category'],
            'subtype' => $arrRow['entry']['subtype'] ?? null,
            'label' => $arrRow['entry']['label'],
            'text' => $arrRow['entry']['text'],
            'route' => $arrRow['usesProvider'] ? 'provider' : 'local_english',
            'first_pass_status' => $arrRow['firstPassStatus'],
            'status' => $objFeedback->fbk_status->value,
            'predicted' => $objFeedback->fbk_sentiment?->value,
            'detected_language' => $objFeedback->fbk_detected_language,
            'translated_text' => $objFeedback->fbk_translated_text,
            'score' => $objFeedback->fbk_sentiment_score !== null ? (float) $objFeedback->fbk_sentiment_score : null,
            'matched_terms' => $objFeedback->fbk_matched_terms,
            'failure_reason' => $objFeedback->fbk_failure_reason,
        ];
    })->values()->all();

    File::ensureDirectoryExists(storage_path('app/sentiment_eval'));
    File::put(storage_path('app/sentiment_eval/'.$strOutput), json_encode([
        'run_at' => now()->toIso8601String(),
        'subtype_filter' => $strSubtype,
        'provider' => $strProvider,
        'translation_model' => config("services.{$strProvider}.translation_model"),
        'english_word_ratio' => config('tourist_feedback.translation.english_word_ratio'),
        'lexicon_rows' => count($arrLexicon),
        'lexicon_fingerprint' => md5(implode(',', $arrLexicon)),
        'results' => $arrResults,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    expect($arrResults)->toHaveCount(count($arrSample['entries']));
})->skip(getenv('SENTIMENT_EVAL') !== '1', 'Calls the real translation provider; run with SENTIMENT_EVAL=1.');
