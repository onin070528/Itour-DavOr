<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — Explore page sections (Phase 3): header strip with the
 * Near me button, municipality tiles (published counts, photo fallback,
 * "Coming soon"), upcoming events, curated rows, travel tips, category
 * chips with counts (the "Others" chip matching both `others` and
 * `local-delicacies`), card actions (Details / Directions / Call, no
 * booking), the card fallback photo, failure isolation with logging, and
 * a fixed query count.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Category;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\TourismEvent;
use App\Models\TravelTip;
use App\Support\TourismCatalog;
use Database\Seeders\CategorySeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A published listing (destination unless a category name is given).
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function showcaseListing(string $strName, array $arrOverrides = []): Listing
{
    if (! Category::query()->exists()) {
        test()->seed(CategorySeeder::class);
    }

    $strCategoryName = $arrOverrides['category_name'] ?? 'Tourist Destinations';
    unset($arrOverrides['category_name']);
    $objCategory = Category::query()->where('cat_name', $strCategoryName)->firstOrFail();

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => $objCategory->legacySlug(),
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_description' => "About {$strName}.",
        'lst_status' => $objCategory->isDestinationCategory() ? 'Active' : 'PUBLISHED',
    ], $arrOverrides));
}

/**
 * An event saved directly with the given status and dates.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function showcaseEvent(string $strTitle, string $strStatus = TourismEvent::STATUS_PUBLISHED, array $arrOverrides = []): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => $strTitle,
        'evt_description' => 'A sample description.',
        'evt_venue' => 'Plaza',
        'evt_start_date' => $arrOverrides['evt_start_date'] ?? today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => $arrOverrides['evt_end_date'] ?? today()->addDays(6)->format('Y-m-d'),
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($strTitle).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = Municipality::query()->firstOrCreate(['mun_name' => 'City of Mati'], ['mun_code' => 'MATI'])->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->save();

    return $objEvent;
}

function showcaseTip(string $strTitle, int $intOrder, bool $blnPublished = true, ?string $strRoute = null): TravelTip
{
    $objTip = new TravelTip(['tip_title' => $strTitle, 'tip_icon' => 'ti-route', 'tip_content' => "Content of {$strTitle}.", 'tip_link_route' => $strRoute, 'tip_sort_order' => $intOrder]);
    $objTip->tip_is_published = $blnPublished;
    $objTip->save();

    return $objTip;
}

/** The HTML of one section of the page (by its id), or '' when it is not rendered. */
function showcaseSection(TestResponse $objResponse, string $strId): string
{
    $strHtml = $objResponse->getContent();
    $intStart = strpos($strHtml, 'id="'.$strId.'"');

    if ($intStart === false) {
        return '';
    }

    $intEnd = strpos($strHtml, '</section>', $intStart);

    return substr($strHtml, $intStart, $intEnd - $intStart);
}

test('the header strip has the title, verified count, existing search form, and a Near me button to the existing panel', function () {
    showcaseListing('Strip Falls');

    $this->get(route('explore'))
        ->assertOk()
        ->assertSee('Explore Davao Oriental')
        ->assertSee('1 verified listing from the Provincial Tourism Office')
        ->assertSee('ti-shield-check', false)
        ->assertSee('id="explore-search"', false)
        ->assertSee('action="'.route('explore').'#all-listings"', false)
        ->assertSee('href="#explore-near-me" data-explore-near-me', false)
        ->assertSee('id="explore-near-me"', false)
        ->assertSee('Your exact location is not permanently stored.');
});

test('?q=, ?category=, and ?municipality= from Home still filter the directory', function () {
    showcaseListing('Mati Falls');
    showcaseListing('Cateel Falls', ['lst_municipality' => 'Cateel']);
    showcaseListing('Mati Resort', ['category_name' => 'Accommodation']);

    $this->get(route('explore', ['q' => 'cateel']))->assertSee('Cateel Falls')->assertDontSee('Mati Falls');
    $this->get(route('explore', ['category' => 'accommodation']))->assertSee('Mati Resort')->assertDontSee('Cateel Falls');
    $this->get(route('explore', ['municipality' => 'Cateel']))->assertSee('Cateel Falls')->assertDontSee('Mati Resort');
});

test('municipality tiles show all 11 municipalities with published counts, a photo fallback, and Coming soon', function () {
    showcaseListing('No Photo Spot');
    showcaseListing('Photo Spot', ['lst_image' => 'dahican.jpg']);
    showcaseListing('Draft Spot', ['lst_status' => 'DRAFT', 'lst_municipality' => 'Boston', 'lst_image' => 'boston.jpg']);
    showcaseListing('Cateel Spot', ['lst_municipality' => 'Cateel']);

    $strTiles = showcaseSection($this->get(route('explore'))->assertOk(), 'explore-municipalities');

    expect(substr_count($strTiles, 'data-municipality-tile='))->toBe(11);
    expect($strTiles)
        ->toContain('2 listings')
        ->toContain('1 listing')
        ->toContain('href="'.e(route('explore', ['municipality' => 'City of Mati']).'#all-listings').'"')
        ->toContain(asset('storage/itour-images/dahican.jpg'))
        ->not->toContain('boston.jpg')
        ->toContain('Coming soon');

    // Summary comment: a municipality with no published listing is not a link.
    expect($strTiles)->not->toContain(e(route('explore', ['municipality' => 'Boston'])));
    // Summary comment: Cateel has a listing but no photo — the branded placeholder.
    preg_match('#data-municipality-tile="Cateel">(.*?)</li>#s', $strTiles, $arrCateel);
    expect($arrCateel[1])->toContain('ti-map-2')->not->toContain('<img');
});

test('upcoming events show published, not-ended events only, with View all events; the section hides when there are none', function () {
    $this->get(route('explore'))->assertOk()->assertDontSee('id="explore-events"', false);

    showcaseEvent('Draft Fest', TourismEvent::STATUS_DRAFT);
    showcaseEvent('Past Fest', TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->subDays(5)->format('Y-m-d'), 'evt_end_date' => today()->subDay()->format('Y-m-d')]);
    $this->get(route('explore'))->assertOk()->assertDontSee('id="explore-events"', false)->assertDontSee('Past Fest')->assertDontSee('Draft Fest');

    foreach (range(1, 8) as $intIndex) {
        showcaseEvent(sprintf('Fest %02d', $intIndex), TourismEvent::STATUS_PUBLISHED, ['evt_start_date' => today()->addDays($intIndex)->format('Y-m-d'), 'evt_end_date' => today()->addDays($intIndex)->format('Y-m-d')]);
    } // end foreach event

    $strEvents = showcaseSection($this->get(route('explore'))->assertOk(), 'explore-events');

    expect($strEvents)->toContain('Fest 01')->toContain('Fest 06')->not->toContain('Fest 07')
        ->toContain('href="'.route('events.index').'"')
        ->not->toContain('Past Fest');
    expect(config('tourism_directory.explore.events_limit'))->toBe(6);
});

test('curated rows: top-rated by rating, limit 8, rows under 3 listings hidden, waterfalls only with 3 or more', function () {
    // Real tourist ratings (the seeded lst_rating is not used): two each,
    // averaging 1.0, 1.5, ... 5.0 so "Rated 9" is highest.
    foreach (range(1, 9) as $intIndex) {
        $objRated = showcaseListing("Rated {$intIndex}");
        $intFirstRating = intdiv($intIndex + 1, 2);
        foreach ([$intFirstRating, $intIndex + 1 - $intFirstRating] as $intRating) {
            Feedback::query()->forceCreate([
                'lst_id' => $objRated->lst_id,
                'fbk_original_text' => 'A lovely place',
                'fbk_consent_at' => now(),
                'fbk_content_hash' => hash('sha256', Str::random(16)),
                'fbk_rating' => $intRating,
                'fbk_status' => 'analyzed',
            ]);
        } // end foreach rating
    } // end foreach rated listing
    showcaseListing('Lone Resort', ['category_name' => 'Accommodation']);
    showcaseListing('Second Resort', ['category_name' => 'Accommodation']);
    showcaseListing('Falls One', ['lst_type' => 'Waterfall']);
    showcaseListing('Falls Two', ['lst_type' => 'Waterfall']);

    $objResponse = $this->get(route('explore'))->assertOk();
    $strTopRated = showcaseSection($objResponse, 'explore-row-top-rated');

    expect($objResponse->getContent())->toContain('data-curated-row="top-rated"')->toContain('data-curated-row="destinations"')
        ->not->toContain('data-curated-row="accommodation"')
        ->not->toContain('data-curated-row="waterfalls"');
    // Summary comment: highest first, eight at most, no "See all" (there is no rating filter).
    expect(strpos($strTopRated, 'Rated 9'))->toBeLessThan(strpos($strTopRated, 'Rated 8'));
    expect($strTopRated)->not->toContain('Rated 1<')->not->toContain('See all');

    showcaseListing('Falls Three', ['lst_type' => 'Waterfall']);
    $objResponse = $this->get(route('explore'))->assertOk()->assertSee('Must-see waterfalls');
    expect($objResponse->getContent())
        ->toContain('data-curated-row="waterfalls"')
        ->toContain('href="'.e(route('explore', ['type' => 'Waterfall']).'#all-listings').'"');
});

test('travel tips show published tips in sort order, the hotlines tip opens the existing page, and the section hides when empty', function () {
    $this->get(route('explore'))->assertOk()->assertDontSee('id="explore-tips"', false);

    showcaseTip('Second Tip', 2);
    showcaseTip('First Tip', 1);
    showcaseTip('Hidden Tip', 3, false);
    showcaseTip('Hotlines Tip', 4, true, 'hotlines');

    $strTips = showcaseSection($this->get(route('explore'))->assertOk(), 'explore-tips');

    expect($strTips)->toContain('First Tip')->toContain('Second Tip')->not->toContain('Hidden Tip')
        ->toContain('href="'.route('hotlines').'"');
    expect(strpos($strTips, 'First Tip'))->toBeLessThan(strpos($strTips, 'Second Tip'));
});

test('the sections above the directory show only on the unfiltered first page', function () {
    showcaseEvent('Filter Fest');
    showcaseTip('Filter Tip', 1);
    showcaseListing('Filter Falls');

    $this->get(route('explore'))->assertSee('id="explore-municipalities"', false)->assertSee('Filter Fest')->assertSee('Filter Tip');

    foreach ([['q' => 'falls'], ['municipality' => 'City of Mati'], ['category' => 'destinations'], ['type' => 'Beach'], ['page' => 2]] as $arrQuery) {
        $this->get(route('explore', $arrQuery))->assertOk()
            ->assertDontSee('id="explore-municipalities"', false)
            ->assertDontSee('Filter Fest')
            ->assertDontSee('Filter Tip')
            ->assertSee('id="all-listings"', false);
    } // end foreach filtered request
});

test('category chips show counts, the Others chip covers both others and local-delicacies, and empty chips are disabled', function () {
    showcaseListing('Pasalubong Shop', ['category_name' => 'Accommodation', 'lst_category' => 'local-delicacies']);
    showcaseListing('Other Shop', ['category_name' => 'Accommodation', 'lst_category' => 'others']);
    showcaseListing('Seaside Grill', ['category_name' => 'Food & Dining']);
    showcaseListing('Chip Falls');

    $objResponse = $this->get(route('explore'))->assertOk();
    $strChips = showcaseSection($objResponse, 'all-listings');

    expect($strChips)
        ->toMatch('#data-category-chip="local-delicacies"[^>]*>.*?Others.*?>2</span>#s')
        ->toMatch('#data-category-all[^>]*>.*?All listings.*?>4</span>#s')
        ->toMatch('#<span data-category-chip="wellness-spa"[^>]*aria-disabled="true"#');

    // Summary comment: the Others chip filters both slugs; badges use the chip labels.
    $this->get(route('explore', ['category' => 'local-delicacies']))
        ->assertSee('Pasalubong Shop')->assertSee('Other Shop')->assertDontSee('Seaside Grill')->assertDontSee('Chip Falls');
    expect($objResponse->getContent())->toMatch('#relative m-3 inline-block[^>]*>\s*Food &amp; Dining\s*</span>#')->not->toContain('Restaurants');
    // Summary comment: the chip and both shop cards read "Others" (Find Near Me's own category list adds
    // one more); the raw slug never shows as a label.
    expect(preg_match_all('#>\s*Others\s*<#', $objResponse->getContent()))->toBeGreaterThanOrEqual(3);
    expect($objResponse->getContent())->not->toMatch('#>\s*others\s*<#');
});

test('grid cards: Directions only with a valid location (opens the Mapbox details modal), Call only with a phone, never a booking action', function () {
    $objMapped = showcaseListing('Mapped Falls', ['lst_lat' => 6.95, 'lst_lng' => 126.21, 'lst_contact_phone' => '0917 123 4567']);
    $objBad = showcaseListing('Bad Pin Falls', ['lst_lat' => 95.0, 'lst_lng' => 126.2]);
    showcaseListing('Plain Falls');

    $objResponse = $this->get(route('explore'))->assertOk();
    $strHtml = $objResponse->getContent();

    expect($strHtml)
        ->toContain('data-listing-details="'.$objMapped->lst_slug.'" data-open-map')
        ->not->toContain('data-listing-details="'.$objBad->lst_slug.'"')
        ->toContain('href="tel:09171234567"')
        ->not->toContain('google.com/maps')
        ->not->toMatch('/\b(Book|Reserve)\b/');
    expect(substr_count($strHtml, 'href="tel:'))->toBe(1);

    preg_match('#id="listing-details-data">(.*?)</script>#s', $strHtml, $arrMatch);
    $arrModal = json_decode($arrMatch[1], true);
    expect(array_keys($arrModal))->toBe([$objMapped->lst_slug]);
    expect(array_keys($arrModal[$objMapped->lst_slug]))->toBe([...TourismCatalog::PUBLIC_MODAL_FIELDS, 'categoryLabel']);
});

test('a card without a photo shows its municipality photo labelled "Representative photo", otherwise the category placeholder', function () {
    showcaseListing('Photogenic Falls', ['lst_image' => 'dahican.jpg']);
    showcaseListing('Unpictured Falls');
    showcaseListing('Lonely Falls', ['lst_municipality' => 'Boston']);

    $strHtml = $this->get(route('explore', ['q' => 'unpictured']))->assertOk()->getContent();
    expect($strHtml)->toContain('data-photo-fallback')->toContain(asset('storage/itour-images/dahican.jpg'))
        ->toMatch('#data-representative-photo[^>]*>\s*Representative photo · City of Mati\s*</span>#u');

    // Summary comment: no label on a card with its own photo, nor on the category placeholder.
    $strHtml = $this->get(route('explore', ['q' => 'photogenic']))->assertOk()->getContent();
    expect($strHtml)->toContain('Photogenic Falls')->not->toContain('Unpictured Falls')->not->toContain('data-representative-photo');

    $strHtml = $this->get(route('explore', ['q' => 'lonely']))->assertOk()->getContent();
    expect($strHtml)->not->toContain('data-photo-fallback')->not->toContain('data-representative-photo')->toContain('ti-map-pin text-4xl');
});

test('a failing section is hidden and its error is logged, while the rest of Explore still works', function () {
    Exceptions::fake();
    showcaseListing('Sturdy Falls');
    showcaseEvent('Sturdy Fest');
    showcaseTip('Sturdy Tip', 1);

    // Summary comment: the tips query throws before it reaches the database, so the
    // test transaction stays usable on PostgreSQL too (a failed statement there
    // aborts the whole RefreshDatabase transaction; a normal request has none).
    TravelTip::addGlobalScope('unavailable', function () {
        throw new RuntimeException('Travel tips are unavailable.');
    });

    try {
        $this->get(route('explore'))
            ->assertOk()
            ->assertDontSee('id="explore-tips"', false)
            ->assertDontSee('Sturdy Tip')
            ->assertSee('Sturdy Fest')
            ->assertSee('Sturdy Falls');
    } finally {
        Model::clearBootedModels();
    }

    Exceptions::assertReported(fn (RuntimeException $errReported) => $errReported->getMessage() === 'Travel tips are unavailable.');
});

test('Explore runs a fixed number of queries with every section shown, however many listings, events, and tips exist', function () {
    $fnQueryCount = function (): int {
        $intQueries = 0;
        DB::listen(function () use (&$intQueries) {
            $intQueries++;
        });
        $this->get(route('explore'))->assertOk();

        return $intQueries;
    };

    foreach (range(1, 4) as $intIndex) {
        showcaseListing("Few {$intIndex}", ['lst_rating' => 4, 'lst_lat' => 6.95, 'lst_lng' => 126.21, 'lst_image' => 'dahican.jpg']);
    } // end foreach few
    showcaseEvent('Few Fest');
    showcaseTip('Few Tip', 1);
    $intFewQueries = $fnQueryCount();

    foreach (range(1, 16) as $intIndex) {
        showcaseListing("Many {$intIndex}", ['lst_rating' => 3, 'category_name' => $intIndex % 2 ? 'Accommodation' : 'Food & Dining', 'lst_municipality' => $intIndex % 3 ? 'Cateel' : 'Lupon', 'lst_image' => 'resort.jpg']);
        showcaseEvent("Many Fest {$intIndex}");
        showcaseTip("Many Tip {$intIndex}", $intIndex + 1);
    } // end foreach many
    $intManyQueries = $fnQueryCount();

    expect($intManyQueries)->toBe($intFewQueries);
});
