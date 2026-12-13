<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the landing page "Things to do" activities: visibility
 * rules, the Explore ?activity= filter, the single-signature rule, the
 * water advisory tag, PTO-only management, photo upload, and logging.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Listing;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\User;
use App\Services\ThingsToDoShowcase;
use App\Support\DashboardNavigation;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A listing with tags; destinations are public when Active, others when PUBLISHED.
 *
 * @param  array<int, string>  $arrTags
 */
function activityListing(string $strName, array $arrTags, string $strMunicipality = 'City of Mati', string $strStatus = 'Active', string $strCategory = 'destinations'): Listing
{
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_name' => $strMunicipality], ['mun_code' => strtoupper(Str::random(6))]);

    return Listing::query()->create([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_barangay' => 'Poblacion',
        'lst_category' => $strCategory,
        'lst_municipality' => $strMunicipality,
        'mun_id' => $objMunicipality->mun_id,
        'lst_status' => $strStatus,
        'lst_tags' => $arrTags,
    ]);
}

/**
 * An activity saved directly (publication and signature set the way the
 * service sets them), with its tags.
 *
 * @param  array<int, string>  $arrTags
 * @param  array<string, mixed>  $arrOverrides
 */
// Activity photos are checked on disk (a missing file hides the tile), so
// every test here works on a fake public disk.
beforeEach(function () {
    Storage::fake('public');
});

function makeActivity(string $strName, array $arrTags, array $arrOverrides = []): Activity
{
    $objActivity = new Activity([
        'act_name' => $strName,
        'act_slug' => $arrOverrides['act_slug'] ?? Str::slug($strName),
        'act_summary' => $arrOverrides['act_summary'] ?? "Summary of {$strName}.",
        'act_tip' => $arrOverrides['act_tip'] ?? null,
        'act_photo_status' => $arrOverrides['act_photo_status'] ?? 'own',
        'act_photo_credit' => $arrOverrides['act_photo_credit'] ?? null,
        'act_photo_credit_short' => $arrOverrides['act_photo_credit_short'] ?? null,
        'act_photo_source_url' => $arrOverrides['act_photo_source_url'] ?? null,
        'act_water_based' => $arrOverrides['act_water_based'] ?? false,
        'act_sort_order' => $arrOverrides['act_sort_order'] ?? 0,
    ]);
    $objActivity->act_is_published = $arrOverrides['act_is_published'] ?? true;
    $objActivity->act_is_signature = $arrOverrides['act_is_signature'] ?? false;
    $objActivity->act_image = array_key_exists('act_image', $arrOverrides) ? $arrOverrides['act_image'] : 'activity-images/'.Str::random(10).'.jpg';
    $objActivity->save();

    if ($objActivity->act_image !== null) {
        Storage::disk('public')->put($objActivity->act_image, 'photo-bytes');
    }

    foreach ($arrTags as $strTag) {
        $objActivity->tags()->create(['atg_tag' => $strTag]);
    }

    return $objActivity;
}

function activityUser(UserRole $objRole): User
{
    return User::factory()->create(['usr_role' => $objRole]);
}

/**
 * A valid create/edit form payload.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function activityPayload(array $arrOverrides = []): array
{
    return array_merge([
        'act_name' => 'Chase waterfalls',
        'act_slug' => '',
        'act_summary' => 'Follow the cascades of Aliwagwag Falls in Cateel.',
        'act_tip' => '',
        'tags' => ['Waterfalls'],
        'photo_status' => 'own',
        'act_is_signature' => '0',
        'act_water_based' => '0',
        'act_is_published' => '0',
        'act_sort_order' => '10',
    ], $arrOverrides);
}

function waterAdvisory(array $arrOverrides = []): Announcement
{
    return Announcement::query()->create(array_merge([
        'ann_title' => 'Temporary suspension of water-based activities',
        'ann_body' => 'Gale warning over the eastern seaboard.',
        'ann_type' => Announcement::TYPE_ADVISORY,
        'ann_level' => Announcement::LEVEL_URGENT,
        'ann_short_text' => 'Water-based activities are temporarily suspended',
        'ann_affects_water' => true,
        'ann_is_published' => true,
    ], $arrOverrides));
}

// ---------------------------------------------------------------- Explore filter

test('?activity= shows only public listings that have any of the activity tags', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls', 'Eco-park'], 'Cateel');
    activityListing('Hidden Falls', ['Waterfalls'], 'Baganga');
    activityListing('Draft Falls', ['Waterfalls'], 'Cateel', 'DRAFT');
    activityListing('Dahican Beach', ['Beach', 'Surfing']);
    makeActivity('Chase waterfalls', ['Waterfalls', 'Cascades']);

    test()->get(route('explore', ['activity' => 'chase-waterfalls']))
        ->assertOk()
        ->assertSee('Aliwagwag Falls')
        ->assertSee('Hidden Falls')
        ->assertDontSee('Draft Falls')
        ->assertDontSee('Dahican Beach')
        ->assertSee('data-activity-chip="chase-waterfalls"', false)
        ->assertSee('name="activity" value="chase-waterfalls"', false);
});

test('the activity filter combines with the municipality filter', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    activityListing('Hidden Falls', ['Waterfalls'], 'Baganga');
    makeActivity('Chase waterfalls', ['Waterfalls']);

    $objResponse = test()->get(route('explore', ['activity' => 'chase-waterfalls', 'municipality' => 'Cateel']))->assertOk();

    expect(collect($objResponse->viewData('listings')->items())->pluck('lst_name')->all())->toBe(['Aliwagwag Falls']);
});

test('an unknown or unpublished activity slug is ignored and shows all results without an error', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    activityListing('Dahican Beach', ['Beach']);
    makeActivity('Draft activity', ['Waterfalls'], ['act_is_published' => false]);

    foreach (['no-such-activity', 'draft-activity'] as $strSlug) {
        test()->get(route('explore', ['activity' => $strSlug]))
            ->assertOk()
            ->assertSee('Aliwagwag Falls')
            ->assertSee('Dahican Beach')
            ->assertDontSee('data-activity-chip', false);
    }
});

test('removing the chip keeps the other filters', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    makeActivity('Chase waterfalls', ['Waterfalls']);

    test()->get(route('explore', ['activity' => 'chase-waterfalls', 'municipality' => 'Cateel']))
        ->assertSee('href="'.e(route('explore', ['municipality' => 'Cateel'])).'" data-activity-chip', false);
});

// ---------------------------------------------------------------- Landing visibility

test('only published activities with a photo and a matching public listing appear, with counts matching Explore', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    activityListing('Hidden Falls', ['Waterfalls'], 'Baganga');
    activityListing('Draft Museum', ['Museum'], 'City of Mati', 'DRAFT');
    makeActivity('Chase waterfalls', ['Waterfalls']);
    makeActivity('Unpublished falls', ['Waterfalls'], ['act_is_published' => false]);
    makeActivity('Photoless falls', ['Waterfalls'], ['act_image' => null]);
    makeActivity('Museum visit', ['Museum']);

    $objLanding = test()->get(route('home'))->assertOk()
        ->assertSee('Top experiences in Davao Oriental')
        ->assertSee('Chase waterfalls')
        ->assertSee('2 places')
        ->assertSee('href="'.e(route('explore', ['activity' => 'chase-waterfalls'])).'"', false)
        ->assertDontSee('Unpublished falls')
        ->assertDontSee('Photoless falls')
        ->assertDontSee('Museum visit');

    $intExploreTotal = test()->get(route('explore', ['activity' => 'chase-waterfalls']))->viewData('listings')->total();
    expect($intExploreTotal)->toBe(2);
    expect($objLanding->viewData('thingsToDo')['rest'][0]['placeCount'])->toBe($intExploreTotal);
});

test('the section is hidden when no activity qualifies, and the landing page shows no star ratings', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    makeActivity('Unpublished falls', ['Waterfalls'], ['act_is_published' => false]);

    test()->get(route('home'))->assertOk()
        ->assertDontSee('Top experiences in Davao Oriental')
        ->assertDontSee('id="things-to-do"', false)
        ->assertDontSee('Featured Destinations')
        ->assertDontSee('ti-star', false);
});

test('the signature card leads, then a 2x2 grid and the rest, at most nine, with a single leftover stretched', function () {
    activityListing('Everywhere', ['All']);

    foreach (range(1, 11) as $intIndex) {
        makeActivity("Activity {$intIndex}", ['All'], ['act_sort_order' => $intIndex, 'act_is_signature' => $intIndex === 7]);
    }

    $arrShowcase = test()->get(route('home'))->viewData('thingsToDo');

    expect($arrShowcase['signature']['name'])->toBe('Activity 7');
    expect(array_column($arrShowcase['grid'], 'name'))->toBe(['Activity 1', 'Activity 2', 'Activity 3', 'Activity 4']);
    expect(array_column($arrShowcase['rest'], 'name'))->toBe(['Activity 5', 'Activity 6', 'Activity 8', 'Activity 9']);

    $arrOdd = ThingsToDoShowcase::layout(array_slice([$arrShowcase['signature'], ...$arrShowcase['grid'], ...$arrShowcase['rest']], 0, 6));
    expect($arrOdd['rest'])->toHaveCount(1);

    // Summary comment: signature + 5 others leaves one tile below the grid, which spans both columns.
    Activity::query()->where('act_sort_order', '>', 5)->where('act_is_signature', false)->delete();
    ThingsToDoShowcase::forget(); // a bulk query delete fires no model events
    $arrSmall = test()->get(route('home'))->assertSee('h-48 sm:h-56 col-span-2', false)->viewData('thingsToDo');
    expect(array_column($arrSmall['rest'], 'name'))->toBe(['Activity 5']);
});

test('without a signature activity the section is one even grid', function () {
    activityListing('Everywhere', ['All']);
    makeActivity('First', ['All'], ['act_sort_order' => 1]);
    makeActivity('Second', ['All'], ['act_sort_order' => 2]);

    $arrShowcase = test()->get(route('home'))->viewData('thingsToDo');

    expect($arrShowcase['signature'])->toBeNull();
    expect(array_column($arrShowcase['rest'], 'name'))->toBe(['First', 'Second']);
});

test('tiles are single links: the credit badge is a span with the full credit, and own photos have no badge', function () {
    activityListing('Everywhere', ['All']);
    makeActivity('Sourced photo', ['All'], ['act_photo_status' => 'sourced', 'act_photo_credit' => 'Department of Tourism (tourism.gov.ph)', 'act_photo_credit_short' => 'DOT', 'act_photo_source_url' => 'https://www.tourism.gov.ph/']);
    makeActivity('Own photo', ['All']);

    $strHtml = test()->get(route('home'))->assertOk()->getContent();
    $strSection = Str::between($strHtml, 'id="things-to-do"', '</section>');

    expect($strSection)->toContain('title="Photo: Department of Tourism (tourism.gov.ph)"');
    expect($strSection)->toContain('>Photo: DOT</span>');
    expect($strSection)->not->toContain('https://www.tourism.gov.ph/');
    expect(substr_count($strSection, '<a '))->toBe(3); // two tiles + "Explore all places"
    expect(substr_count($strSection, 'Photo: '))->toBe(2); // one badge (title + text)
    expect($strSection)->toContain('alt="Own photo"');
    expect($strSection)->toContain('loading="lazy"');
    expect($strSection)->toContain('width="1600"');
    expect($strSection)->toContain('height="1067"');
});

test('the landing section uses a fixed number of queries however many activities there are', function () {
    activityListing('Everywhere', ['All', 'Other']);
    makeActivity('One', ['All']);

    DB::enableQueryLog();
    ThingsToDoShowcase::forget();
    ThingsToDoShowcase::forLanding();
    $intFewQueries = count(DB::getQueryLog());

    foreach (range(2, 8) as $intIndex) {
        makeActivity("Activity {$intIndex}", ['All', 'Other']);
    }

    DB::flushQueryLog();
    ThingsToDoShowcase::forget();
    ThingsToDoShowcase::forLanding();
    $intManyQueries = count(DB::getQueryLog());

    expect($intManyQueries)->toBe($intFewQueries)->toBe(1);
});

test('the cached section is cleared when a listing, an activity, or an announcement changes', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    makeActivity('Chase waterfalls', ['Waterfalls']);
    expect(ThingsToDoShowcase::forLanding()['rest'][0]['placeCount'])->toBe(1);

    activityListing('Hidden Falls', ['Waterfalls'], 'Baganga');
    expect(ThingsToDoShowcase::forLanding()['rest'][0]['placeCount'])->toBe(2);

    Activity::query()->first()->update(['act_name' => 'Chase the falls']);
    expect(ThingsToDoShowcase::forLanding()['rest'][0]['name'])->toBe('Chase the falls');

    ThingsToDoShowcase::forLanding();
    expect(cache()->has(ThingsToDoShowcase::CACHE_KEY))->toBeTrue();
    waterAdvisory();
    expect(cache()->has(ThingsToDoShowcase::CACHE_KEY))->toBeFalse();
});

// ---------------------------------------------------------------- Water advisory

test('with an active water advisory, water-based tiles show Suspended and Explore shows the advisory notice', function () {
    activityListing('Dahican Beach', ['Surfing']);
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    makeActivity('Surf and skimboard', ['Surfing'], ['act_water_based' => true]);
    makeActivity('Chase waterfalls', ['Waterfalls']);
    waterAdvisory();

    $strSection = Str::between(test()->get(route('home'))->getContent(), 'id="things-to-do"', '</section>');
    expect(substr_count($strSection, 'aria-label="Activity suspended due to an active advisory"'))->toBe(1);

    test()->get(route('explore', ['activity' => 'surf-and-skimboard']))
        ->assertSee('data-activity-advisory', false)
        ->assertSee('Water-based activities are temporarily suspended');
    test()->get(route('explore', ['activity' => 'chase-waterfalls']))
        ->assertDontSee('data-activity-advisory', false);
});

test('without an active water advisory neither the Suspended tag nor the notice appears', function () {
    activityListing('Dahican Beach', ['Surfing']);
    makeActivity('Surf and skimboard', ['Surfing'], ['act_water_based' => true]);
    waterAdvisory(['ann_affects_water' => false]);
    waterAdvisory(['ann_end_date' => now()->subDay()]);

    test()->get(route('home'))->assertDontSee('Activity suspended due to an active advisory');
    test()->get(route('explore', ['activity' => 'surf-and-skimboard']))->assertDontSee('data-activity-advisory', false);
});

// ---------------------------------------------------------------- Signature rule

test('making an activity the signature clears the flag on the previous one', function () {
    Storage::fake('public');
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    $objOld = makeActivity('Old signature', ['Waterfalls'], ['act_is_signature' => true]);
    $objPto = activityUser(UserRole::PtoAdministrator);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['act_is_signature' => '1']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('pto.activities.index'));

    expect($objOld->fresh()->act_is_signature)->toBeFalse();
    expect(Activity::query()->where('act_is_signature', true)->pluck('act_slug')->all())->toBe(['chase-waterfalls']);
    expect(OperationLog::query()->where('opl_entity_type', 'activity')->where('opl_entity_id', $objOld->act_id)->where('opl_action', 'update')->exists())->toBeTrue();
});

test('the database refuses a second signature activity', function () {
    makeActivity('First signature', ['A'], ['act_is_signature' => true]);

    expect(fn () => makeActivity('Second signature', ['A'], ['act_is_signature' => true]))->toThrow(QueryException::class);
});

// ---------------------------------------------------------------- Admin and authorization

test('a PTO administrator can create, edit, publish, and delete an activity, and each step is logged', function () {
    Storage::fake('public');
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    $objPto = activityUser(UserRole::PtoAdministrator);

    test()->actingAs($objPto)->get(route('pto.activities.index'))->assertOk()->assertSee('Activities');
    test()->actingAs($objPto)->get(route('pto.activities.create'))->assertOk()->assertSee('Waterfalls');

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload([
        'image' => UploadedFile::fake()->image('falls.jpg', 2400, 1600),
    ]))->assertSessionHasNoErrors();

    $objActivity = Activity::query()->firstOrFail();
    expect($objActivity->act_slug)->toBe('chase-waterfalls');
    expect($objActivity->act_is_published)->toBeFalse();
    expect($objActivity->act_created_by)->toBe($objPto->usr_id);
    expect($objActivity->tagNames())->toBe(['Waterfalls']);
    expect($objActivity->act_image)->toStartWith('activity-images/')->toEndWith('.jpg');
    Storage::disk('public')->assertExists($objActivity->act_image);
    expect(getimagesizefromstring(Storage::disk('public')->get($objActivity->act_image))[0])->toBe(1600);

    test()->actingAs($objPto)->get(route('pto.activities.edit', $objActivity))->assertOk()->assertSee('Chase waterfalls');
    test()->actingAs($objPto)->put(route('pto.activities.update', $objActivity), activityPayload([
        'act_slug' => 'chase-waterfalls',
        'act_is_published' => '1',
    ]))->assertSessionHasNoErrors();
    expect($objActivity->fresh()->act_is_published)->toBeTrue();

    $strImage = $objActivity->act_image;
    test()->actingAs($objPto)->delete(route('pto.activities.destroy', $objActivity))->assertRedirect(route('pto.activities.index'));
    expect(Activity::query()->count())->toBe(0);
    expect(DB::table('tbl_activity_tags')->count())->toBe(0);
    Storage::disk('public')->assertMissing($strImage);

    $arrActions = OperationLog::query()->where('opl_entity_type', 'activity')->orderBy('opl_id')->pluck('opl_action')->all();
    expect($arrActions)->toBe(['create', 'update', 'delete']);
    $objDeleteLog = OperationLog::query()->where('opl_action', 'delete')->firstOrFail();
    expect($objDeleteLog->opl_old_values['act_name'])->toBe('Chase waterfalls');
    expect($objDeleteLog->opl_old_values['tags'])->toBe(['Waterfalls']);
});

test('LGU and establishment users get 403 on every activity route, and guests are sent to log in', function () {
    $objActivity = makeActivity('Chase waterfalls', ['Waterfalls']);

    foreach ([UserRole::Lgu, UserRole::Establishment] as $objRole) {
        $objUser = activityUser($objRole);

        test()->actingAs($objUser)->get(route('pto.activities.index'))->assertForbidden();
        test()->actingAs($objUser)->get(route('pto.activities.create'))->assertForbidden();
        test()->actingAs($objUser)->post(route('pto.activities.store'), activityPayload())->assertForbidden();
        test()->actingAs($objUser)->get(route('pto.activities.edit', $objActivity))->assertForbidden();
        test()->actingAs($objUser)->put(route('pto.activities.update', $objActivity), activityPayload())->assertForbidden();
        test()->actingAs($objUser)->delete(route('pto.activities.destroy', $objActivity))->assertForbidden();
    }

    auth()->logout();
    test()->get(route('pto.activities.index'))->assertRedirect(route('login'));
    expect(Activity::query()->count())->toBe(1);
});

test('name, summary, and at least one known tag are required; a photo is required to publish', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    $objPto = activityUser(UserRole::PtoAdministrator);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['act_name' => '', 'act_summary' => '', 'tags' => []]))
        ->assertSessionHasErrors(['act_name', 'act_summary', 'tags']);
    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['tags' => ['Not a listing tag']]))
        ->assertSessionHasErrors(['tags.0']);
    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['act_is_published' => '1']))
        ->assertSessionHasErrors(['image']);
    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['act_summary' => str_repeat('a', 161), 'act_tip' => str_repeat('b', 81)]))
        ->assertSessionHasErrors(['act_summary', 'act_tip']);

    expect(Activity::query()->count())->toBe(0);
});

test('a photo credit is required unless the photo is our own', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    $objPto = activityUser(UserRole::PtoAdministrator);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['photo_status' => 'sourced']))
        ->assertSessionHasErrors(['credit']);
    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['photo_status' => 'sourced', 'credit' => 'Juan dela Cruz']))
        ->assertSessionHasNoErrors();
});

test('the photo upload rejects non-images, files over 5 MB, and taken slugs', function () {
    Storage::fake('public');
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    // No fixture photo, so the folder check below sees only rejected uploads.
    makeActivity('Existing', ['Waterfalls'], ['act_slug' => 'taken-slug', 'act_image' => null]);
    $objPto = activityUser(UserRole::PtoAdministrator);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload([
        'image' => UploadedFile::fake()->createWithContent('falls.jpg', '<?php echo "not a photo";'),
    ]))->assertSessionHasErrors(['image']);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload([
        'image' => UploadedFile::fake()->image('falls.jpg', 1600, 1000)->size(5121),
    ]))->assertSessionHasErrors(['image']);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload(['act_slug' => 'taken-slug']))
        ->assertSessionHasErrors(['act_slug']);

    expect(Activity::query()->count())->toBe(1);
    expect(Storage::disk('public')->allFiles('activity-images'))->toBe([]);
});

test('a slug made from the name is unique and stays when the activity is renamed', function () {
    activityListing('Aliwagwag Falls', ['Waterfalls'], 'Cateel');
    makeActivity('Chase waterfalls', ['Waterfalls']);
    $objPto = activityUser(UserRole::PtoAdministrator);

    test()->actingAs($objPto)->post(route('pto.activities.store'), activityPayload())->assertSessionHasNoErrors();
    $objSecond = Activity::query()->where('act_slug', 'chase-waterfalls-2')->firstOrFail();

    test()->actingAs($objPto)->put(route('pto.activities.update', $objSecond), activityPayload(['act_name' => 'Renamed']))->assertSessionHasNoErrors();
    expect($objSecond->fresh()->act_slug)->toBe('chase-waterfalls-2');
});

test('the PTO sidebar lists Activities and the LGU sidebar does not', function () {
    test()->actingAs(activityUser(UserRole::PtoAdministrator))->get(route('pto.activities.index'))
        ->assertSee(route('pto.activities.index'), false);

    $objLgu = activityUser(UserRole::Lgu);
    expect(collect(DashboardNavigation::sections($objLgu, 'dashboard'))->flatten()->containsStrict(route('pto.activities.index')))->toBeFalse();
});
