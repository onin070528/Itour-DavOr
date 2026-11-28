<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared, deterministic text normalization and tokenization for
 * tourist feedback analysis (Objective 4), plus the fixed negator list.
 * Used by the sentiment scoring and the issue detection so both count
 * and match words the same way. No HTTP calls, no AI.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use Illuminate\Support\Str;

class FeedbackTextTokenizer
{
    /**
     * Words that flip the polarity of the lexicon word they negate
     * ("not good" counts as negative, "not crowded" as positive). The
     * n't contractions are listed both with and without the apostrophe,
     * because reviews are often typed without it ("isnt clean"). "no" is
     * deliberately not a negator: "no parking" or "no signal" states a
     * problem, it does not negate one.
     *
     * @var array<int, string>
     */
    public const NEGATORS = [
        'not', 'never', 'cannot', 'hardly', 'barely', 'nor',
        "isn't", "wasn't", "aren't", "weren't", "don't", "doesn't", "didn't", "can't", "couldn't",
        "won't", "wouldn't", "shouldn't", "haven't", "hasn't", "hadn't", "ain't",
        'isnt', 'wasnt', 'arent', 'werent', 'dont', 'doesnt', 'didnt', 'cant', 'couldnt',
        'wont', 'wouldnt', 'shouldnt', 'havent', 'hasnt', 'hadnt', 'aint',
    ];

    /**
     * Degree words that may stand between a negator and the word it
     * negates without breaking the negation: "not very clean" and "not so
     * friendly" are negative, as "not clean" is. They carry no polarity of
     * their own and still count toward T.
     *
     * @var array<int, string>
     */
    public const INTENSIFIERS = ['very', 'so', 'too', 'really', 'that', 'quite', 'extremely', 'particularly', 'especially', 'super', 'overly', 'all'];

    /**
     * How many intensifiers may sit between a negator and the word it
     * negates ("not really that clean").
     */
    public const MAX_INTENSIFIERS_BETWEEN = 2;

    /**
     * Typographic apostrophes and look-alikes, normalized to a plain
     * apostrophe so "isn’t" and "isn't" are the same token.
     *
     * @var array<int, string>
     */
    private const APOSTROPHES = ["\u{2019}", "\u{2018}", "\u{02BC}", '`'];

    /**
     * Normalize -> lowercase -> tokenize.
     *
     * A token is a run of letters or digits, optionally joined by inner
     * apostrophes ("isn't", "beach's"). Punctuation, symbols, and emoji are
     * separators, and a hyphen splits words ("well-kept" is two tokens).
     * Text that is not valid UTF-8 yields no tokens.
     *
     * @return array<int, string>
     */
    public function tokenize(string $strText): array
    {
        $strNormalized = Str::lower(str_replace(self::APOSTROPHES, "'", $strText));
        $arrMatches = [];
        $mixMatchCount = preg_match_all("/[\p{L}\p{N}]+(?:'[\p{L}\p{N}]+)*/u", $strNormalized, $arrMatches);

        if ($mixMatchCount === false) {
            return [];
        }

        return $arrMatches[0];
    }

    /**
     * Whether a (lowercase) token is one of the fixed negators.
     */
    public function isNegator(string $strToken): bool
    {
        return in_array($strToken, self::NEGATORS, true);
    }

    /**
     * Whether a (lowercase) token is one of the fixed intensifiers.
     */
    public function isIntensifier(string $strToken): bool
    {
        return in_array($strToken, self::INTENSIFIERS, true);
    }

    /**
     * The position of the negator that negates the token at $intIndex, or
     * null. The negator is the token right before it, or comes right before
     * up to MAX_INTENSIFIERS_BETWEEN intensifiers ("not very clean").
     *
     * @param  array<int, string>  $arrTokens
     */
    public function negatorPositionFor(array $arrTokens, int $intIndex): ?int
    {
        $intPosition = $intIndex - 1;
        $intSkipped = 0;

        // Summary comment: step back over at most two intensifiers, then
        // check whether the token reached is a negator.
        while ($intPosition >= 0 && $intSkipped < self::MAX_INTENSIFIERS_BETWEEN && $this->isIntensifier($arrTokens[$intPosition])) {
            $intPosition--;
            $intSkipped++;
        } // end while skipping intensifiers

        if ($intPosition < 0 || ! $this->isNegator($arrTokens[$intPosition])) {
            return null;
        }

        return $intPosition;
    }
}
