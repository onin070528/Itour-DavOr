<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Answers Ori chatbot questions and fixed FAQ selections from the
 * predefined local knowledge base (config/chatbot.php) and the published
 * tourism directory. A typed tourism question the rules cannot answer may
 * go to the optional Gemini fallback (ChatbotGeminiService) when it is
 * enabled; otherwise, or when it fails, the configured apology is used.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Models\Activity;
use App\Models\Listing;
use App\Models\Municipality;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Safety rules:
 *  - Order: a FAQ selection is answered from config only; a typed message
 *    goes to the rules first; only when the rules cannot answer, the AI
 *    fallback is enabled, and the server's scope check finds it is about
 *    Davao Oriental tourism or iTOUR is Gemini asked. Unrelated tasks,
 *    subjects and places outside Davao Oriental are turned away before the
 *    rules (_rejectOutOfScope); unclear questions get the clarify reply;
 *    neither calls Gemini. Any AI failure keeps the rule-based reply.
 *  - Earlier exchanges from the browser count only with a valid server
 *    signature (historySignature); nothing about them is stored.
 *  - Listings are read through Listing::publiclyVisible() and only public
 *    fields are returned or sent to Gemini (never owner, QR UUID, internal
 *    ids, coordinates, contact, or workflow fields).
 *  - Links are always built here from listings the server chose; Gemini
 *    only returns refs, which must be in the context it was given.
 *  - The visitor's message and the earlier exchanges are used for this
 *    request only, never stored or logged, and every reply is plain text;
 *    the browser renders it with textContent.
 */
class ChatbotAnswerService
{
    /** @var array<string, true>|null Distinctive published-listing name words, read once. */
    private ?array $arrListingNameWords = null;

    public function __construct(private readonly ChatbotGeminiService $objAiService) {}

    /**
     * Builds the reply for one typed visitor message. $arrHistory holds the
     * earlier exchanges the browser kept (validated by the controller); it
     * is used only by the AI fallback, and only the exchanges whose
     * signature the server can verify.
     *
     * @param  array<int, array{role: string, text: string, signature?: string|null}>  $arrHistory
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    public function answer(string $strMessage, array $arrHistory = []): array
    {
        $strNormalized = $this->_normalize($strMessage);

        // Unrelated tasks and subjects, and places outside Davao Oriental,
        // are turned away first, with or without the AI fallback.
        $arrRejection = $this->_rejectOutOfScope($strNormalized);

        if ($arrRejection !== null) {
            return $arrRejection;
        }

        [$arrRuleReply, $strEntryId] = $this->_answerFromRules($strNormalized);

        $blnIsWeakEntry = in_array($strEntryId, (array) config('chatbot.ai.weak_entries'), true)
            && $this->_wordCount($strNormalized) > (int) config('chatbot.ai.weak_entry_max_words');
        $blnIsConfident = $arrRuleReply['in_scope'] && ! $blnIsWeakEntry;

        // A route question ("Davao City to Mati?") the rules could not
        // answer gets the verified directions answer, with or without AI.
        if (! $blnIsConfident && $this->_isRouteQuestion($strNormalized)) {
            return $this->_answerFromEntry((array) $this->_findKnowledgeEntry('directions'), $strNormalized);
        }

        if ($blnIsConfident || ! $this->objAiService->isEnabled()) {
            return $arrRuleReply;
        }

        // The server decides the scope before any Gemini call; Gemini's own
        // instructions are only a second check.
        $arrVerifiedHistory = $this->_verifiedHistory($arrHistory);

        if ($this->_isInScopeForAi($strNormalized, $arrVerifiedHistory)) {
            return $this->_answerWithAi($strMessage, $arrVerifiedHistory) ?? $arrRuleReply;
        }

        // A greeting or thanks with no question in it keeps its reply.
        return $arrRuleReply['in_scope'] ? $arrRuleReply : $this->_clarify();
    }

    /**
     * The fixed reply for a typed message that is clearly not about Davao
     * Oriental tourism or iTOUR, or null to go on:
     * - a request for unrelated creative or general-purpose work, or an
     *   attempt to override Ori's instructions (config 'task_terms'): the
     *   apology, even when a beach, town or listing is named;
     * - a place outside Davao Oriental ('outside_places'): the comparison
     *   reply when it is compared with a Davao Oriental town or listing;
     *   nothing (go on) for a route question to Davao Oriental; otherwise
     *   the apology;
     * - an unrelated subject ('off_topic_terms'): the apology, or the
     *   clarify reply when Davao Oriental, a town, a listing or iTOUR is named.
     *
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}|null
     */
    private function _rejectOutOfScope(string $strNormalized): ?array
    {
        if ($this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.task_terms'))) {
            return $this->_outOfScope();
        }

        $blnNamesOutsidePlace = $this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.outside_places'));

        if ($blnNamesOutsidePlace) {
            if ($this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.comparison_terms'))) {
                return $this->_comparisonReply($strNormalized) ?? $this->_outOfScope();
            }

            if (! $this->_isRouteQuestion($strNormalized)) {
                return $this->_outOfScope();
            }
        } // end if outside place

        if ($this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.off_topic_terms'))) {
            return $this->_hasScopeAnchor($strNormalized) ? $this->_clarify() : $this->_outOfScope();
        }

        return null;
    }

    /**
     * Whether the message asks how to travel to Davao Oriental: a route
     * word (config 'route_terms'), Davao Oriental or one of its towns or
     * published listings, and a starting point outside the province (an
     * 'outside_places' name, "Davao" on its own, or "airport"), as in
     * "Davao City to Mati?" or "Pila ang pamasahe gikan Davao padulong Mati?".
     */
    private function _isRouteQuestion(string $strNormalized): bool
    {
        if (! $this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.route_terms'))) {
            return false;
        }

        // "Davao" on its own is a starting point; "Davao Oriental" is not.
        $strWithoutProvince = (string) preg_replace('/(?<![\p{L}\p{N}])davao oriental(?![\p{L}\p{N}])/u', ' ', $strNormalized);
        $blnHasStart = $this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.outside_places'))
            || $this->_containsAnyPhrase($strWithoutProvince, ['davao', 'airport']);

        if (! $blnHasStart) {
            return false;
        }

        return $this->_containsPhrase($strNormalized, 'davao oriental')
            || $this->_findMunicipalityName($strNormalized) !== null
            || $this->_mentionsListingWord($strNormalized);
    }

    /**
     * The fixed reply for a question comparing a Davao Oriental listing or
     * town with a place outside the province ("Is Dahican Beach better than
     * Boracay?"): Ori cannot compare, but offers the Davao Oriental place,
     * with links to the listings named. Null when no Davao Oriental place is
     * named.
     *
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}|null
     */
    private function _comparisonReply(string $strNormalized): ?array
    {
        $objListings = $this->_findNamedListings($strNormalized);

        if ($objListings->isEmpty()) {
            $objListings = $this->_listingsNamedByWord($strNormalized);
        }

        $strPlace = $objListings->isNotEmpty()
            ? $objListings->pluck('lst_name')->implode(', ')
            : (string) $this->_findMunicipalityName($strNormalized);

        if ($strPlace === '') {
            return null;
        }

        $strReply = str_replace(':place', $strPlace, (string) config('chatbot.comparison'));

        return ['reply' => $strReply, 'in_scope' => true, 'links' => $this->_listingLinks($objListings)];
    }

    /**
     * Published listings with a distinctive name word in the message
     * ("Dahican" for Dahican Beach). Generic travel words such as "beach"
     * or "resort" do not count here.
     *
     * @return Collection<int, Listing>
     */
    private function _listingsNamedByWord(string $strNormalized): Collection
    {
        $arrGenericWords = array_flip([...(array) config('chatbot.ai.tourism_terms'), ...(array) config('chatbot.ai.context_terms')]);
        $arrMessageWords = array_diff_key(array_flip(explode(' ', $strNormalized)), $arrGenericWords);

        return Listing::query()
            ->publiclyVisible()
            ->orderBy('lst_name')
            ->get(['lst_slug', 'lst_name'])
            ->filter(fn (Listing $objListing): bool => array_intersect_key($this->_distinctiveWords((string) $objListing->lst_name), $arrMessageWords) !== [])
            ->take((int) config('chatbot.max_listing_results'))
            ->values();
    }

    /**
     * Whether a typed message the rules could not answer confidently may go
     * to Gemini: it names Davao Oriental, a municipality, a published
     * listing, or an iTOUR feature, or has a clear tourism word; or it has a
     * follow-up cue or context word and continues a verified tourism
     * conversation. Anything else gets the clarify reply.
     *
     * @param  array<int, array{role: string, text: string}>  $arrVerifiedHistory
     */
    private function _isInScopeForAi(string $strNormalized, array $arrVerifiedHistory): bool
    {
        if ($this->_isTourismText($strNormalized)) {
            return true;
        }

        $arrFollowUpWords = [...(array) config('chatbot.ai.context_terms'), ...(array) config('chatbot.ai.follow_up_cues')];

        return $this->_containsAnyPhrase($strNormalized, $arrFollowUpWords)
            && $this->_hasTourismConversation($arrVerifiedHistory);
    }

    /**
     * Whether a message (already past _rejectOutOfScope) is about Davao
     * Oriental tourism or iTOUR on its own: an anchor or a clear tourism word.
     */
    private function _isTourismText(string $strNormalized): bool
    {
        return $this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.tourism_terms'))
            || $this->_hasScopeAnchor($strNormalized);
    }

    /**
     * Whether the message names Davao Oriental, iTOUR or one of its
     * features, a municipality, or a published listing.
     */
    private function _hasScopeAnchor(string $strNormalized): bool
    {
        return $this->_containsAnyPhrase($strNormalized, (array) config('chatbot.ai.scope_anchors'))
            || $this->_findMunicipalityName($strNormalized) !== null
            || $this->_mentionsListingWord($strNormalized);
    }

    /**
     * Whether an earlier visitor question in the verified history was about
     * tourism or iTOUR: not turned away by _rejectOutOfScope, and either a
     * tourism question on its own or one that a knowledge entry (other than
     * a greeting or thanks) matches.
     *
     * @param  array<int, array{role: string, text: string}>  $arrVerifiedHistory
     */
    private function _hasTourismConversation(array $arrVerifiedHistory): bool
    {
        $arrWeakEntries = (array) config('chatbot.ai.weak_entries');

        foreach ($arrVerifiedHistory as $arrItem) {
            if ($arrItem['role'] !== 'user') {
                continue;
            }

            $strEarlier = $this->_normalize($arrItem['text']);

            if ($this->_rejectOutOfScope($strEarlier) !== null) {
                continue;
            }

            $arrEntry = $this->_findBestEntry($strEarlier);
            $blnMatchesEntry = $arrEntry !== null && ! in_array($arrEntry['id'] ?? null, $arrWeakEntries, true);

            if ($blnMatchesEntry || $this->_isTourismText($strEarlier)) {
                return true;
            }
        } // end foreach history item

        return false;
    }

    /**
     * Signature for one exchange (a question and Ori's reply), sent to the
     * browser in the X-Ori-Context header and sent back with the history.
     * It proves the exchange came from this server within the last
     * config('chatbot.ai.history_signature_minutes') minutes, so the
     * browser cannot invent conversation context. Nothing is stored: it is
     * an HMAC with the application key over the texts as the browser will
     * send them back (cut to history_text_length and trimmed).
     */
    public function historySignature(string $strQuestion, string $strReply, ?int $intExpiresAt = null): string
    {
        $intExpiresAt ??= now()->addMinutes((int) config('chatbot.ai.history_signature_minutes'))->getTimestamp();
        $strPayload = json_encode(['ori-history-v1', $intExpiresAt, $this->_historyText($strQuestion), $this->_historyText($strReply)]);

        return $intExpiresAt.'.'.hash_hmac('sha256', (string) $strPayload, (string) config('app.key'));
    }

    /**
     * The exchanges of the browser's history whose signature is valid and
     * not expired, as question/reply pairs without the signature. Anything
     * else is ignored: it is neither conversation context nor sent to Gemini.
     *
     * @param  array<int, array{role: string, text: string, signature?: string|null}>  $arrHistory
     * @return array<int, array{role: string, text: string}>
     */
    private function _verifiedHistory(array $arrHistory): array
    {
        $arrVerified = [];
        $intCount = count($arrHistory);

        for ($intIndex = 0; $intIndex < $intCount - 1; $intIndex++) {
            $arrQuestion = $arrHistory[$intIndex];
            $arrReply = $arrHistory[$intIndex + 1];
            $blnIsPair = $arrQuestion['role'] === 'user' && $arrReply['role'] === 'ori';

            if ($blnIsPair && $this->_isValidSignature($arrQuestion['text'], $arrReply['text'], $arrReply['signature'] ?? null)) {
                $arrVerified[] = ['role' => 'user', 'text' => $arrQuestion['text']];
                $arrVerified[] = ['role' => 'ori', 'text' => $arrReply['text']];
                $intIndex++;
            }
        } // end for history item

        return $arrVerified;
    }

    /**
     * Whether a signature from the browser matches the exchange and has
     * not expired.
     */
    private function _isValidSignature(string $strQuestion, string $strReply, ?string $strSignature): bool
    {
        if ($strSignature === null || preg_match('/^(\d{1,12})\.[0-9a-f]{64}$/', $strSignature, $arrParts) !== 1) {
            return false;
        }

        $intExpiresAt = (int) $arrParts[1];

        return $intExpiresAt >= now()->getTimestamp()
            && hash_equals($this->historySignature($strQuestion, $strReply, $intExpiresAt), $strSignature);
    }

    /**
     * A history text as the browser sends it back: cut to the configured
     * length in characters (code points), then trimmed like all request input.
     */
    private function _historyText(string $strText): string
    {
        return Str::trim(mb_substr($strText, 0, (int) config('chatbot.ai.history_text_length')));
    }

    /**
     * Whether the message contains any of the phrases as whole words.
     *
     * @param  array<int, mixed>  $arrPhrases
     */
    private function _containsAnyPhrase(string $strNormalized, array $arrPhrases): bool
    {
        foreach ($arrPhrases as $strPhrase) {
            if ($this->_containsPhrase($strNormalized, (string) $strPhrase)) {
                return true;
            }
        } // end foreach phrase

        return false;
    }

    /**
     * Fixed reply asking the visitor to say which destination, town, or
     * iTOUR feature the question is about. Never calls Gemini.
     *
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    private function _clarify(): array
    {
        return ['reply' => (string) config('chatbot.clarify'), 'in_scope' => false, 'links' => []];
    }

    /**
     * The rule-based reply and the id of the knowledge entry that produced
     * it (null for a named listing or the apology).
     *
     * @return array{0: array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}, 1: ?string}
     */
    private function _answerFromRules(string $strNormalized): array
    {
        $objNamedListings = $this->_findNamedListings($strNormalized);

        if ($objNamedListings->isNotEmpty()) {
            return [$this->_describeListings($objNamedListings), null];
        }

        $arrEntry = $this->_findBestEntry($strNormalized);

        if ($arrEntry === null) {
            return [$this->_outOfScope(), null];
        }

        return [$this->_answerFromEntry($arrEntry, $strNormalized), (string) ($arrEntry['id'] ?? '')];
    }

    /**
     * The Gemini fallback for a typed question the rules could not answer:
     * only for a tourism-related message, with public listing context
     * chosen here. Null when not eligible or when the AI call fails.
     *
     * @param  array<int, array{role: string, text: string}>  $arrHistory  verified exchanges only
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}|null
     */
    private function _answerWithAi(string $strMessage, array $arrHistory): ?array
    {
        // The visitor's earlier questions help pick listings for a
        // follow-up ("is it open on Sundays?").
        $arrEarlierQuestions = array_column(array_filter($arrHistory, fn (array $arrItem): bool => $arrItem['role'] === 'user'), 'text');
        $strSearchText = $this->_normalize(implode(' ', [...$arrEarlierQuestions, $strMessage]));
        $objListings = $this->_aiContextListings($strSearchText)->values();

        $arrContext = [];
        $arrListingsByRef = [];

        foreach ($objListings as $intIndex => $objListing) {
            $strRef = 'L'.($intIndex + 1);
            $arrContext[] = $this->_aiListingFields($strRef, $objListing);
            $arrListingsByRef[$strRef] = $objListing;
        } // end foreach context listing

        $arrResult = $this->objAiService->answer($strMessage, $this->_aiConversation($arrHistory), $arrContext);

        if ($arrResult === null) {
            return null;
        }

        if (! $arrResult['in_scope']) {
            return $this->_outOfScope();
        }

        // Links only for listings that were in the context: the refs Gemini
        // returned, plus any context listing whose full name the reply uses.
        $arrCitedRefs = $arrResult['listing_refs'];
        $strReplyLower = Str::lower($arrResult['reply']);

        foreach ($arrListingsByRef as $strRef => $objListing) {
            if (str_contains($strReplyLower, Str::lower((string) $objListing->lst_name))) {
                $arrCitedRefs[] = $strRef;
            }
        } // end foreach context listing named in the reply

        $objCited = new Collection(array_values(array_intersect_key($arrListingsByRef, array_flip($arrCitedRefs))));
        $strReply = $arrResult['reply']."\n\n".(string) config('chatbot.ai.notice');

        return ['reply' => $strReply, 'in_scope' => true, 'links' => $this->_listingLinks($objCited)];
    }

    /**
     * Whether the message contains a distinctive word (five letters or
     * more, not a stop word) from a published listing name, such as
     * "Botanika" or "Aliwagwag".
     */
    private function _mentionsListingWord(string $strNormalized): bool
    {
        $arrMessageWords = explode(' ', $strNormalized);

        return array_intersect($arrMessageWords, array_keys($this->_listingNameWords())) !== [];
    }

    /**
     * Distinctive words of published listing names (as array keys), read
     * once per request because the scope check may ask several times.
     *
     * @return array<string, true>
     */
    private function _listingNameWords(): array
    {
        if ($this->arrListingNameWords !== null) {
            return $this->arrListingNameWords;
        }

        $arrWords = [];

        foreach (Listing::query()->publiclyVisible()->pluck('lst_name') as $strName) {
            $arrWords += $this->_distinctiveWords((string) $strName);
        } // end foreach listing name

        $this->arrListingNameWords = $arrWords;

        return $arrWords;
    }

    /**
     * The distinctive words of one listing name (five letters or more, not
     * a stop word), as array keys.
     *
     * @return array<string, true>
     */
    private function _distinctiveWords(string $strName): array
    {
        $arrStopWords = array_flip((array) config('chatbot.stop_words'));
        $arrWords = [];

        foreach (explode(' ', $this->_normalize($strName)) as $strWord) {
            $blnIsDistinctive = mb_strlen($strWord) >= 5 && ! isset($arrStopWords[$strWord]);

            if ($blnIsDistinctive) {
                $arrWords[$strWord] = true;
            }
        } // end foreach name word

        return $arrWords;
    }

    /**
     * Published listings for the AI context, most relevant first: named in
     * the text, then matching its distinctive words, then in a municipality
     * it names, then a default mix — de-duplicated and capped.
     *
     * @return Collection<int, Listing>
     */
    private function _aiContextListings(string $strSearchText): Collection
    {
        $intMax = (int) config('chatbot.ai.max_context_listings');
        $arrColumns = ['lst_slug', 'lst_name', 'lst_type', 'lst_category', 'cat_id', 'lst_municipality', 'lst_barangay', 'lst_description', 'lst_entrance_fee'];
        $fnBase = fn () => Listing::query()->publiclyVisible()->with('categoryRecord:cat_id,cat_name')->orderBy('lst_name')->limit($intMax);

        $objResult = new Collection;

        if (mb_strlen($strSearchText) >= 4) {
            $objResult = $objResult->merge($fnBase()
                ->whereRaw("LENGTH(lst_name) >= 4 AND ? LIKE '%' || LOWER(lst_name) || '%'", [$strSearchText])
                ->get($arrColumns));
        }

        $arrStopWords = array_flip((array) config('chatbot.stop_words'));
        $arrWords = array_slice(array_values(array_unique(array_filter(
            explode(' ', $strSearchText),
            fn (string $strWord): bool => mb_strlen($strWord) >= 4 && ! isset($arrStopWords[$strWord])
        ))), 0, 6);

        if ($arrWords !== []) {
            $objResult = $objResult->merge($fnBase()
                ->where(function ($objAny) use ($arrWords): void {
                    foreach ($arrWords as $strWord) {
                        $objAny->orWhere(fn ($objWord) => $objWord->matchingPublicSearch($strWord));
                    } // end foreach word
                })
                ->get($arrColumns));
        }

        $strMunicipality = $this->_findMunicipalityName($strSearchText);

        if ($strMunicipality !== null) {
            $objResult = $objResult->merge($fnBase()
                ->whereRaw('LOWER(lst_municipality) = ?', [Str::lower($strMunicipality)])
                ->get($arrColumns));
        }

        if ($objResult->count() < $intMax) {
            // Default mix: destinations first, then other categories.
            $objResult = $objResult->merge($fnBase()
                ->reorder()
                ->orderByRaw("CASE WHEN lst_category = 'destinations' THEN 0 ELSE 1 END")
                ->orderBy('lst_name')
                ->get($arrColumns));
        }

        return $objResult->unique('lst_slug')->take($intMax)->values();
    }

    /**
     * The only listing fields Gemini ever receives: public directory text
     * and a server-made ref (never the slug, ids, owner, contact,
     * coordinates, or workflow fields).
     *
     * @return array<string, string>
     */
    private function _aiListingFields(string $strRef, Listing $objListing): array
    {
        $arrFields = [
            'ref' => $strRef,
            'name' => (string) $objListing->lst_name,
            'type' => (string) $objListing->lst_type,
            'category' => (string) ($objListing->categoryRecord?->cat_name ?? Str::headline((string) $objListing->lst_category)),
            'municipality' => (string) $objListing->lst_municipality,
            'barangay' => (string) $objListing->lst_barangay,
            'description' => Str::limit(trim(strip_tags((string) $objListing->lst_description)), (int) config('chatbot.ai.description_length')),
        ];

        if ($objListing->lst_category === 'destinations' && filled($objListing->lst_entrance_fee)) {
            $arrFields['entrance_fee'] = (string) $objListing->lst_entrance_fee;
        }

        return array_filter($arrFields, fn (string $strValue): bool => $strValue !== '');
    }

    /**
     * The earlier exchanges in the shape Gemini receives, newest last,
     * capped in count and length.
     *
     * @param  array<int, array{role: string, text: string}>  $arrHistory
     * @return array<int, array{speaker: string, text: string}>
     */
    private function _aiConversation(array $arrHistory): array
    {
        $arrRecent = array_slice($arrHistory, -1 * (int) config('chatbot.ai.history_items'));

        return array_map(fn (array $arrItem): array => [
            'speaker' => $arrItem['role'] === 'user' ? 'visitor' : 'ori',
            'text' => Str::limit($arrItem['text'], (int) config('chatbot.ai.history_text_length')),
        ], $arrRecent);
    }

    /**
     * Whether the normalized text contains the phrase as whole words.
     */
    private function _containsPhrase(string $strNormalized, string $strPhrase): bool
    {
        $strNormalizedPhrase = $this->_normalize($strPhrase);

        return $strNormalizedPhrase !== ''
            && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($strNormalizedPhrase, '/').'(?![\p{L}\p{N}])/u', $strNormalized) === 1;
    }

    /**
     * Number of words in a normalized message.
     */
    private function _wordCount(string $strNormalized): int
    {
        return $strNormalized === '' ? 0 : count(explode(' ', $strNormalized));
    }

    /**
     * Builds the reply for one fixed FAQ question (config('chatbot.faq')),
     * chosen from the topic buttons. Never calls an outside service. The
     * id is validated by the controller against faqQuestionIds(); an
     * unknown id still gets the apology rather than an error.
     *
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    public function answerFaq(string $strFaqId): array
    {
        $arrQuestion = $this->_findFaqQuestion($strFaqId);

        if ($arrQuestion === null) {
            return $this->_outOfScope();
        }

        if (isset($arrQuestion['entry'])) {
            $arrEntry = $this->_findKnowledgeEntry((string) $arrQuestion['entry']);

            // No message text: no municipality filter, all search terms.
            return $arrEntry === null ? $this->_outOfScope() : $this->_answerFromEntry($arrEntry, '');
        }

        $strReply = (string) ($arrQuestion['answer'] ?? '');
        $arrLinks = [];
        $strSource = $arrQuestion['source'] ?? null;

        switch ($strSource) {
            case 'municipalities':
                $strReply .= "\n".$this->_municipalityList();
                break;
            case 'activities':
                [$strReply, $arrLinks] = $this->_appendActivities($strReply);
                break;
            default:
                break;
        } // end switch live-list source

        $arrLink = $arrQuestion['link'] ?? null;

        if (is_array($arrLink)) {
            $arrLinks[] = ['label' => (string) $arrLink['label'], 'url' => route($arrLink['route'])];
        }

        return ['reply' => $strReply, 'in_scope' => true, 'links' => $arrLinks];
    }

    /**
     * Every fixed FAQ question id, for request validation.
     *
     * @return array<int, string>
     */
    public function faqQuestionIds(): array
    {
        $arrIds = [];

        foreach ((array) config('chatbot.faq') as $arrCategory) {
            foreach ((array) ($arrCategory['questions'] ?? []) as $arrQuestion) {
                $arrIds[] = (string) $arrQuestion['id'];
            } // end foreach question
        } // end foreach category

        return $arrIds;
    }

    /**
     * The question text the FAQ menu shows (and the browser keeps in its
     * history) for a FAQ question id; empty for an unknown id.
     */
    public function faqQuestionText(string $strFaqId): string
    {
        return (string) ($this->_findFaqQuestion($strFaqId)['question'] ?? '');
    }

    /**
     * The FAQ question with this id, or null.
     *
     * @return array<string, mixed>|null
     */
    private function _findFaqQuestion(string $strFaqId): ?array
    {
        foreach ((array) config('chatbot.faq') as $arrCategory) {
            foreach ((array) ($arrCategory['questions'] ?? []) as $arrQuestion) {
                if (($arrQuestion['id'] ?? null) === $strFaqId) {
                    return $arrQuestion;
                }
            } // end foreach question
        } // end foreach category

        return null;
    }

    /**
     * The knowledge entry with this id, or null.
     *
     * @return array<string, mixed>|null
     */
    private function _findKnowledgeEntry(string $strEntryId): ?array
    {
        foreach ((array) config('chatbot.knowledge') as $arrEntry) {
            if (($arrEntry['id'] ?? null) === $strEntryId) {
                return $arrEntry;
            }
        } // end foreach knowledge entry

        return null;
    }

    /**
     * Bullet list of the stored municipality names.
     */
    private function _municipalityList(): string
    {
        return Municipality::query()->orderBy('mun_name')->pluck('mun_name')
            ->map(fn (string $strName): string => '• '.$strName)
            ->implode("\n");
    }

    /**
     * Adds the published "Things to do" activities, each linked to Explore
     * filtered by that activity. With none published, the reply points to
     * Explore instead.
     *
     * @return array{0: string, 1: array<int, array{label: string, url: string}>}
     */
    private function _appendActivities(string $strReply): array
    {
        $objActivities = Activity::query()->published()
            ->orderBy('act_sort_order')
            ->orderBy('act_name')
            ->get(['act_name', 'act_slug']);

        if ($objActivities->isEmpty()) {
            return ['Things to do are not available yet. You can still browse places on Explore.', [['label' => 'Open Explore', 'url' => route('explore')]]];
        }

        $strList = $objActivities->map(fn (Activity $objActivity): string => '• '.$objActivity->act_name)->implode("\n");
        $arrLinks = $objActivities->map(fn (Activity $objActivity): array => [
            'label' => $objActivity->act_name,
            'url' => route('explore', ['activity' => $objActivity->act_slug]),
        ])->all();

        return [$strReply."\n".$strList, $arrLinks];
    }

    /**
     * Lower-cases the message and turns punctuation into single spaces.
     */
    private function _normalize(string $strMessage): string
    {
        $strLower = Str::lower($strMessage);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $strLower));
    }

    /**
     * Picks the knowledge entry with the highest keyword score, or null when
     * nothing matches. A multi-word keyword counts for more than a single
     * word, and ties go to the entry listed first.
     *
     * @return array<string, mixed>|null
     */
    private function _findBestEntry(string $strNormalized): ?array
    {
        $arrBestEntry = null;
        $intBestScore = 0;

        foreach ((array) config('chatbot.knowledge') as $arrEntry) {
            $intScore = $this->_scoreEntry($arrEntry, $strNormalized);

            if ($intScore > $intBestScore) {
                $intBestScore = $intScore;
                $arrBestEntry = $arrEntry;
            }
        } // end foreach knowledge entry

        return $arrBestEntry;
    }

    /**
     * Sum of keyword weights found in the message as whole words or phrases.
     *
     * @param  array<string, mixed>  $arrEntry
     */
    private function _scoreEntry(array $arrEntry, string $strNormalized): int
    {
        $intScore = 0;

        foreach ((array) ($arrEntry['keywords'] ?? []) as $strKeyword) {
            $strPhrase = $this->_normalize((string) $strKeyword);
            $blnIsFound = $strPhrase !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($strPhrase, '/').'(?![\p{L}\p{N}])/u', $strNormalized) === 1;

            if ($blnIsFound) {
                $intScore += substr_count($strPhrase, ' ') + 1;
            }
        } // end foreach keyword

        return $intScore;
    }

    /**
     * Turns a matched knowledge entry into a reply, adding live published
     * listings when the entry is tied to a listing category.
     *
     * @param  array<string, mixed>  $arrEntry
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    private function _answerFromEntry(array $arrEntry, string $strNormalized): array
    {
        $strReply = (string) $arrEntry['answer'];
        $arrLinks = [];
        $strCategory = $arrEntry['category'] ?? null;
        $arrSearchTerms = (array) ($arrEntry['search_terms'] ?? []);

        if (! empty($arrEntry['recommend']) || $arrSearchTerms !== []) {
            $strMunicipality = $this->_findMunicipalityName($strNormalized);
            $objListings = ! empty($arrEntry['recommend'])
                ? $this->_recommendedListings($strMunicipality)
                : $this->_listingsMatchingTerms($this->_termsInMessage($arrSearchTerms, $strNormalized), $strMunicipality);

            if ($objListings->isNotEmpty()) {
                $strReply .= ($strMunicipality !== null ? " (in {$strMunicipality})" : '')."\n".$this->_bulletList($objListings);
                $arrLinks = $this->_listingLinks($objListings);
            }
        } // end if recommendation or activity entry

        if ($strCategory !== null) {
            $strMunicipality = $this->_findMunicipalityName($strNormalized);
            $objListings = $this->_publicListings($strCategory, $strMunicipality);

            if ($objListings->isEmpty()) {
                $strReply = 'I could not find published listings for that yet'.($strMunicipality !== null ? " in {$strMunicipality}" : '').'. You can still browse the full directory.';
            } else {
                $strReply .= ($strMunicipality !== null ? " (in {$strMunicipality})" : '')."\n".$this->_bulletList($objListings);
                $arrLinks = $this->_listingLinks($objListings);
            }
        } // end if category-based entry

        $arrLink = $arrEntry['link'] ?? null;

        if (is_array($arrLink)) {
            $arrLinks[] = ['label' => (string) $arrLink['label'], 'url' => route($arrLink['route'])];
        }

        return ['reply' => $strReply, 'in_scope' => true, 'links' => $arrLinks];
    }

    /**
     * Published listings whose name appears in the message. The message is
     * bound as a value; the name comparison runs in the database.
     *
     * @return Collection<int, Listing>
     */
    private function _findNamedListings(string $strNormalized): Collection
    {
        if (mb_strlen($strNormalized) < 4) {
            return new Collection;
        }

        return Listing::query()
            ->publiclyVisible()
            ->whereRaw("LENGTH(lst_name) >= 4 AND ? LIKE '%' || LOWER(lst_name) || '%'", [$strNormalized])
            ->orderBy('lst_name')
            ->limit((int) config('chatbot.max_listing_results'))
            ->get(['lst_slug', 'lst_name', 'lst_type', 'lst_municipality', 'lst_barangay', 'lst_description', 'lst_entrance_fee', 'lst_visitor_information', 'lst_category']);
    }

    /**
     * Describes the named listing(s) using public fields only.
     *
     * @param  Collection<int, Listing>  $objListings
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    private function _describeListings(Collection $objListings): array
    {
        $arrParagraphs = [];

        foreach ($objListings as $objListing) {
            $strWhere = collect([$objListing->lst_barangay, $objListing->lst_municipality])->filter()->implode(', ');
            $strHeading = $objListing->lst_name.($objListing->lst_type ? " ({$objListing->lst_type})" : '').($strWhere !== '' ? " — {$strWhere}" : '');
            $arrLines = [$strHeading];

            if (filled($objListing->lst_description)) {
                $arrLines[] = Str::limit(trim(strip_tags((string) $objListing->lst_description)), (int) config('chatbot.description_length'));
            }

            if ($objListing->lst_category === 'destinations' && filled($objListing->lst_entrance_fee)) {
                $arrLines[] = 'Entrance fee: '.$objListing->lst_entrance_fee;
            }

            $arrParagraphs[] = implode("\n", $arrLines);
        } // end foreach named listing

        return [
            'reply' => implode("\n\n", $arrParagraphs),
            'in_scope' => true,
            'links' => $this->_listingLinks($objListings),
        ];
    }

    /**
     * Published listings of one category, optionally within a municipality.
     *
     * @return Collection<int, Listing>
     */
    private function _publicListings(string $strCategory, ?string $strMunicipality): Collection
    {
        $objQuery = Listing::query()->publiclyVisible()->where('lst_category', $strCategory);

        if ($strMunicipality !== null) {
            $objQuery->whereRaw('LOWER(lst_municipality) = ?', [Str::lower($strMunicipality)]);
        }

        return $objQuery->orderBy('lst_name')
            ->limit((int) config('chatbot.max_listing_results'))
            ->get(['lst_slug', 'lst_name', 'lst_type', 'lst_municipality']);
    }

    /**
     * The entry's search terms that the visitor actually mentioned (matched
     * as word prefixes, so "surf" finds "surfing"); all of them when none.
     *
     * @param  array<int, string>  $arrTerms
     * @return array<int, string>
     */
    private function _termsInMessage(array $arrTerms, string $strNormalized): array
    {
        $arrMentioned = array_values(array_filter(
            $arrTerms,
            fn (string $strTerm): bool => preg_match('/(?<![\p{L}\p{N}])'.preg_quote($this->_normalize($strTerm), '/').'/u', $strNormalized) === 1
        ));

        return $arrMentioned !== [] ? $arrMentioned : $arrTerms;
    }

    /**
     * Published listings whose name, type, or description mentions any term.
     * Terms come from config, never from the visitor, and are bound as values.
     *
     * @param  array<int, string>  $arrTerms
     * @return Collection<int, Listing>
     */
    private function _listingsMatchingTerms(array $arrTerms, ?string $strMunicipality): Collection
    {
        $objQuery = Listing::query()->publiclyVisible()->where(function ($objGroup) use ($arrTerms): void {
            foreach ($arrTerms as $strTerm) {
                $strLike = '%'.Str::lower($strTerm).'%';
                $objGroup->orWhereRaw('LOWER(lst_name) LIKE ?', [$strLike])
                    ->orWhereRaw('LOWER(lst_type) LIKE ?', [$strLike])
                    ->orWhereRaw("LOWER(COALESCE(lst_description, '')) LIKE ?", [$strLike]);
            } // end foreach term
        });

        if ($strMunicipality !== null) {
            $objQuery->whereRaw('LOWER(lst_municipality) = ?', [Str::lower($strMunicipality)]);
        }

        return $objQuery->orderBy('lst_name')
            ->limit((int) config('chatbot.max_listing_results'))
            ->get(['lst_slug', 'lst_name', 'lst_type', 'lst_municipality']);
    }

    /**
     * A short mixed recommendation: a few destinations, then one published
     * place from each of the main visitor categories.
     *
     * @return Collection<int, Listing>
     */
    private function _recommendedListings(?string $strMunicipality): Collection
    {
        $arrResult = $this->_publicListings('destinations', $strMunicipality)->take(3)->all();

        foreach (['accommodation', 'restaurants', 'recreation-activities'] as $strCategory) {
            // Plain arrays: these partial rows carry no primary key to merge on.
            $arrResult = array_merge($arrResult, $this->_publicListings($strCategory, $strMunicipality)->take(1)->all());
        } // end foreach category

        return new Collection($arrResult);
    }

    /**
     * The stored municipality name mentioned in the message ("Mati" finds
     * "City of Mati"), or null.
     */
    private function _findMunicipalityName(string $strNormalized): ?string
    {
        $arrNames = Municipality::query()->pluck('mun_name');

        foreach ($arrNames as $strName) {
            $strShortName = $this->_normalize((string) preg_replace('/^city of\s+/i', '', (string) $strName));
            $blnIsMentioned = $strShortName !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($strShortName, '/').'(?![\p{L}\p{N}])/u', $strNormalized) === 1;

            if ($blnIsMentioned) {
                return (string) $strName;
            }
        } // end foreach municipality

        return null;
    }

    /**
     * @param  Collection<int, Listing>  $objListings
     */
    private function _bulletList(Collection $objListings): string
    {
        return $objListings->map(function (Listing $objListing): string {
            $strDetail = collect([$objListing->lst_type, $objListing->lst_municipality])->filter()->implode(', ');

            return '• '.$objListing->lst_name.($strDetail !== '' ? " ({$strDetail})" : '');
        })->implode("\n");
    }

    /**
     * @param  Collection<int, Listing>  $objListings
     * @return array<int, array{label: string, url: string}>
     */
    private function _listingLinks(Collection $objListings): array
    {
        return $objListings->map(fn (Listing $objListing): array => [
            'label' => $objListing->lst_name,
            'url' => route('listings.show', $objListing),
        ])->all();
    }

    /**
     * The fixed apology for anything outside the knowledge base.
     *
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    private function _outOfScope(): array
    {
        return ['reply' => (string) config('chatbot.apology'), 'in_scope' => false, 'links' => []];
    }
}
