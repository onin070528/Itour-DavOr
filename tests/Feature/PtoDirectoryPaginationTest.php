<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the PTO Tourism Directory list is filtered and paginated
 * on the server: stable pages, every filter, filters kept in the URL, a page
 * past the end sent to a valid page (also after an action), empty results,
 * map pins for every matching listing, province-wide counts, and PTO-only
 * access.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Str;

function ptoDirectoryAdmin(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

function ptoDirectoryMunicipality(string $strName, string $strCode): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

function ptoDirectoryCategory(string $strName, int $intSort = 1): Category
{
    return Category::query()->firstOrCreate(['cat_name' => $strName], ['cat_sort_order' => $intSort, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]);
}

/**
 * @param  array<string, mixed>  $arrOverrides
 */
function ptoDirectoryListing(string $strName, Municipality $objMunicipality, array $arrOverrides = []): Listing
{
    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => 'accommodation',
        'cat_id' => ptoDirectoryCategory('Accommodation')->cat_id,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
        'lst_owner_name' => "Owner of {$strName}",
        'lst_lat' => 6.95,
        'lst_lng' => 126.21,
    ], $arrOverrides));
}

/**
 * Listing names in the order the list shows them.
 *
 * @return array<int, string>
 */
function ptoDirectoryRowNames(string $strHtml): array
{
    preg_match_all('/<tr data-status="[^"]*"[^>]*>\s*<td[^>]*>([^<]+)<\/td>/', $strHtml, $arrMatches);

    return array_map(fn (string $strName) => html_entity_decode(trim($strName)), $arrMatches[1]);
}

test('the directory shows 10 listings per page in a stable name order, with no row on two pages', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    foreach (range(1, 12) as $intNumber) {
        ptoDirectoryListing(sprintf('Stay %02d', 13 - $intNumber), $objMati);
    }
    // Same name twice: the id breaks the tie, so both still appear exactly once.
    ptoDirectoryListing('Stay 05', $objMati);
    $objPto = ptoDirectoryAdmin();

    $arrPageOne = ptoDirectoryRowNames(test()->actingAs($objPto)->get(route('pto.directory.index'))->assertOk()->getContent());
    $strPageTwoHtml = test()->actingAs($objPto)->get(route('pto.directory.index', ['page' => 2]))->assertOk()->getContent();
    $arrPageTwo = ptoDirectoryRowNames($strPageTwoHtml);

    expect($arrPageOne)->toHaveCount(10);
    expect($arrPageOne[0])->toBe('Stay 01');
    expect($arrPageTwo)->toHaveCount(3);
    expect([...$arrPageOne, ...$arrPageTwo])->toBe(['Stay 01', 'Stay 02', 'Stay 03', 'Stay 04', 'Stay 05', 'Stay 05', 'Stay 06', 'Stay 07', 'Stay 08', 'Stay 09', 'Stay 10', 'Stay 11', 'Stay 12']);
    expect($strPageTwoHtml)->toContain('Showing 11–13 of 13');
});

test('search, municipality, status, and category filter on the server and combine', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    $objBaganga = ptoDirectoryMunicipality('Baganga', 'BAG');
    $objFood = ptoDirectoryCategory('Food & Dining', 2);
    ptoDirectoryListing('Blue Lagoon Inn', $objMati, ['lst_owner_name' => 'Rosa Dela Cruz']);
    ptoDirectoryListing('Seaside Grill', $objMati, ['cat_id' => $objFood->cat_id, 'lst_category' => 'food']);
    ptoDirectoryListing('Draft Cottage', $objBaganga, ['lst_status' => 'DRAFT']);
    ptoDirectoryListing('100% Fun Resort', $objBaganga);
    $objPto = ptoDirectoryAdmin();
    $fnNames = fn (array $arrQuery) => ptoDirectoryRowNames(test()->actingAs($objPto)->get(route('pto.directory.index', $arrQuery))->assertOk()->getContent());

    expect($fnNames(['q' => 'LAGOON']))->toBe(['Blue Lagoon Inn']);
    expect($fnNames(['q' => 'rosa dela']))->toBe(['Blue Lagoon Inn']);
    expect($fnNames(['q' => 'baganga']))->toBe(['100% Fun Resort', 'Draft Cottage']);
    // LIKE wildcards in the search are literal.
    expect($fnNames(['q' => '100%']))->toBe(['100% Fun Resort']);
    expect($fnNames(['q' => '%']))->toBe(['100% Fun Resort']);
    expect($fnNames(['municipality' => $objMati->mun_id]))->toBe(['Blue Lagoon Inn', 'Seaside Grill']);
    expect($fnNames(['status' => 'DRAFT']))->toBe(['Draft Cottage']);
    expect($fnNames(['category' => $objFood->cat_id]))->toBe(['Seaside Grill']);
    expect($fnNames(['municipality' => $objBaganga->mun_id, 'status' => 'PUBLISHED']))->toBe(['100% Fun Resort']);
});

test('filters stay in the URL of every page, category, and form link, and a stale filter value is ignored', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    foreach (range(1, 14) as $intNumber) {
        ptoDirectoryListing(sprintf('Mati Stay %02d', $intNumber), $objMati);
    }
    $objPto = ptoDirectoryAdmin();

    $strHtml = test()->actingAs($objPto)->get(route('pto.directory.index', ['q' => 'mati stay', 'municipality' => $objMati->mun_id, 'status' => 'PUBLISHED']))->assertOk()->getContent();

    // The page-2 link carries every filter.
    expect($strHtml)->toMatch('/href="[^"]*q=mati(%20|\+)stay[^"]*page=2"/');
    expect($strHtml)->toContain('municipality='.$objMati->mun_id);
    // The form shows the active values; a category link keeps the others and starts at page 1.
    expect($strHtml)->toContain('value="mati stay"');
    expect($strHtml)->toMatch('/<option value="'.$objMati->mun_id.'" selected>/');
    expect($strHtml)->toMatch('/<option value="PUBLISHED" selected>/');
    expect($strHtml)->toMatch('/href="[^"]*category=\d+[^"]*"/');
    expect($strHtml)->not->toMatch('/href="[^"]*category=\d+[^"]*page=\d[^"]*"/');

    // A hand-edited or stale value is treated as "All" instead of failing.
    $strStale = test()->actingAs($objPto)->get(route('pto.directory.index', ['status' => 'BOGUS', 'municipality' => 999999, 'category' => 'x']))->assertOk()->getContent();
    expect(ptoDirectoryRowNames($strStale))->toHaveCount(10);
});

test('a page past the end goes to the last valid page with its filters, and no results show an empty state', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    foreach (range(1, 12) as $intNumber) {
        ptoDirectoryListing(sprintf('Stay %02d', $intNumber), $objMati);
    }
    $objPto = ptoDirectoryAdmin();

    test()->actingAs($objPto)->get(route('pto.directory.index', ['status' => 'PUBLISHED', 'page' => 9]))
        ->assertRedirect(route('pto.directory.index', ['status' => 'PUBLISHED', 'page' => 2]));

    test()->actingAs($objPto)->get(route('pto.directory.index', ['q' => 'nothing like this', 'page' => 3]))
        ->assertRedirect(route('pto.directory.index', ['q' => 'nothing like this', 'page' => 1]));

    test()->actingAs($objPto)->get(route('pto.directory.index', ['q' => 'nothing like this']))
        ->assertOk()
        ->assertSee('No listings match your filters')
        ->assertSee('Clear all filters')
        ->assertSee('0 matching listings of 12');
});

test('after an action the PTO returns to the same filtered page, which moves to a valid page when that row left the filter', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    foreach (range(1, 11) as $intNumber) {
        ptoDirectoryListing(sprintf('Stay %02d', $intNumber), $objMati);
    }
    $objLast = Listing::query()->where('lst_name', 'Stay 11')->sole();
    $objPto = ptoDirectoryAdmin();
    $strPageTwo = route('pto.directory.index', ['status' => 'PUBLISHED', 'page' => 2]);

    test()->actingAs($objPto)->get($strPageTwo)->assertOk()->assertSee('Stay 11');

    // Unpublishing the only row on page 2 returns to the same URL…
    test()->actingAs($objPto)->from($strPageTwo)
        ->patch(route('pto.directory.unpublish', $objLast), ['reason' => 'Closed for renovation.'])
        ->assertRedirect($strPageTwo);
    expect($objLast->fresh()->lst_status)->toBe('UNPUBLISHED');

    // …which now has no page 2, so it lands on page 1 with the filter kept.
    test()->actingAs($objPto)->get($strPageTwo)
        ->assertRedirect(route('pto.directory.index', ['status' => 'PUBLISHED', 'page' => 1]));
});

test('the map gets pins for every listing matching the filters on all pages, separately from the list page', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    $objBaganga = ptoDirectoryMunicipality('Baganga', 'BAG');
    foreach (range(1, 12) as $intNumber) {
        ptoDirectoryListing(sprintf('Mapped %02d', $intNumber), $objMati);
    }
    ptoDirectoryListing('No Coordinates Inn', $objMati, ['lst_lat' => null, 'lst_lng' => null]);
    ptoDirectoryListing('Guide Juan', $objMati, ['lst_type' => config('establishment_categories.tour_guide_type')]);
    ptoDirectoryListing('Sleeping Dinosaur', $objMati, ['lst_category' => 'destinations', 'lst_status' => 'Active']);
    ptoDirectoryListing('Baganga Pin', $objBaganga);
    $objPto = ptoDirectoryAdmin();

    $fnPins = function (array $arrQuery) use ($objPto) {
        $strHtml = test()->actingAs($objPto)->get(route('pto.directory.index', $arrQuery))->assertOk()->getContent();
        preg_match('/<script type="application\/json" id="tourism-map-data">(.*?)<\/script>/s', $strHtml, $arrMatch);

        return [collect(json_decode($arrMatch[1], true)), $strHtml];
    };

    [$objPins, $strHtml] = $fnPins(['municipality' => $objMati->mun_id]);
    // 13 plottable Mati listings although the list page shows 10; no guide, no coordinate-less row, no Baganga.
    expect($objPins)->toHaveCount(13);
    expect($objPins->pluck('name'))->not->toContain('Guide Juan')->not->toContain('No Coordinates Inn')->not->toContain('Baganga Pin');
    expect($objPins->firstWhere('name', 'Sleeping Dinosaur')['isDestination'])->toBeTrue();
    expect($objPins->firstWhere('name', 'Mapped 01'))->toMatchArray(['isDestination' => false, 'categoryLabel' => 'Accommodation', 'lat' => 6.95, 'lng' => 126.21]);
    expect($strHtml)->toContain('2 listings without coordinates');

    [$objFiltered] = $fnPins(['q' => 'baganga pin']);
    expect($objFiltered->pluck('name')->all())->toBe(['Baganga Pin']);
});

test('category counts and the review banner stay province-wide whatever the filter, and row dialogs are rendered for the shown page only', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    $objFood = ptoDirectoryCategory('Food & Dining', 2);
    foreach (range(1, 11) as $intNumber) {
        ptoDirectoryListing(sprintf('Stay %02d', $intNumber), $objMati);
    }
    ptoDirectoryListing('Seaside Grill', $objMati, ['cat_id' => $objFood->cat_id, 'lst_category' => 'food', 'lst_status' => 'FOR_PTO_REVIEW']);
    $objPto = ptoDirectoryAdmin();
    $objPageTwoListing = Listing::query()->where('lst_name', 'Stay 11')->sole();

    $strHtml = test()->actingAs($objPto)->get(route('pto.directory.index', ['category' => $objFood->cat_id]))->assertOk()->getContent();

    expect($strHtml)->toMatch('/<span>All<\/span>\s*<span[^>]*>12<\/span>/');
    expect($strHtml)->toMatch('/<span>Accommodation<\/span>\s*<span[^>]*>11<\/span>/');
    expect($strHtml)->toContain('1 destination listing waiting for your review.');
    expect(ptoDirectoryRowNames($strHtml))->toBe(['Seaside Grill']);

    $strPageOne = test()->actingAs($objPto)->get(route('pto.directory.index'))->assertOk()->getContent();
    expect($strPageOne)->toContain('listing-view-'.Listing::query()->where('lst_name', 'Seaside Grill')->value('lst_id'));
    expect($strPageOne)->not->toContain('id="listing-view-'.$objPageTwoListing->lst_id.'"');
});

test('only the PTO can open the directory list', function () {
    $objMati = ptoDirectoryMunicipality('City of Mati', 'MATI');
    $objListing = ptoDirectoryListing('Private Inn', $objMati);

    test()->get(route('pto.directory.index'))->assertRedirect(route('login'));
    test()->actingAs(User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMati->mun_id]))
        ->get(route('pto.directory.index'))->assertForbidden();
    test()->actingAs(User::factory()->create(['usr_role' => UserRole::Establishment, 'mun_id' => $objMati->mun_id, 'lst_id' => $objListing->lst_id]))
        ->get(route('pto.directory.index', ['q' => 'private']))->assertForbidden();
    test()->actingAs(ptoDirectoryAdmin())->get(route('pto.directory.index'))->assertOk()->assertSee('Private Inn');
});
