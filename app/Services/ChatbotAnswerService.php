<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Answers Ori chatbot questions from the predefined local knowledge
 * base (config/chatbot.php) and the published tourism directory only. A
 * question that matches neither gets the configured apology.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Models\Listing;
use App\Models\Municipality;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Safety rules:
 *  - No external AI or network call: replies are built only from the local
 *    knowledge base and publicly visible listings, so Ori cannot invent
 *    facts or answer off-topic questions.
 *  - Listings are read through Listing::publiclyVisible() and only public
 *    fields are returned (never owner, QR UUID, coordinates, or workflow
 *    fields).
 *  - The visitor's message is matched, never stored or logged, and every
 *    reply is plain text; the browser renders it with textContent.
 */
class ChatbotAnswerService
{
    /**
     * Builds the reply for one visitor message.
     *
     * @return array{reply: string, in_scope: bool, links: array<int, array{label: string, url: string}>}
     */
    public function answer(string $strMessage): array
    {
        $strNormalized = $this->_normalize($strMessage);
        $objNamedListings = $this->_findNamedListings($strNormalized);

        if ($objNamedListings->isNotEmpty()) {
            return $this->_describeListings($objNamedListings);
        }

        $arrEntry = $this->_findBestEntry($strNormalized);

        if ($arrEntry === null) {
            return $this->_outOfScope();
        }

        return $this->_answerFromEntry($arrEntry, $strNormalized);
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
