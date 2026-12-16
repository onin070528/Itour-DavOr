<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — arrival recording.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ArrivalOriginScope;
use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Str;

function arrivalRecordingListingFixture(array $overrides = []): Listing
{
    $category = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create(array_merge([
        'lst_slug' => Str::slug('arrival-fixture-'.Str::random(6)),
        'lst_name' => 'Arrival Recording Fixture Resort',
        'lst_category' => 'accommodation',
        'cat_id' => $category->cat_id,
        'lst_municipality' => 'City of Mati',
        'lst_barangay' => 'Dahican',
        'lst_status' => 'PUBLISHED',
    ], $overrides));
}

/**
 * The establishment's account. An establishment with an active account
 * reports through Online iTOUR (Lgu\EstablishmentAdoptionController).
 */
function arrivalRecordingStaffUser(Listing $listing): User
{
    $listing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'usr_organization_name' => $listing->lst_name,
        'usr_organization_subtitle' => 'Brgy. Dahican, City of Mati',
        'lst_id' => $listing->lst_id,
    ]);
}

/**
 * A listing the public QR form accepts — Listing::isAcceptingRegistrations()
 * requires Online iTOUR reporting and a linked, active establishment account.
 */
function arrivalRecordingCheckinListingFixture(): Listing
{
    $listing = arrivalRecordingListingFixture();
    arrivalRecordingStaffUser($listing);

    return $listing;
}

/**
 * A valid DTA-1 shaped payload for either recording path.
 */
function arrivalRecordingPayload(array $overrides = []): array
{
    return array_merge([
        'visitType' => 'Daytour',
        'totalVisitors' => 1,
        'submissionKey' => (string) Str::uuid(),
    ], $overrides);
}

function arrivalRecordingQrPayload(array $overrides = []): array
{
    return arrivalRecordingPayload(array_merge(['visitorName' => 'Jane Doe', 'visitorContact' => '0912'], $overrides));
}

function arrivalRecordingStaffPayload(array $overrides = []): array
{
    return arrivalRecordingPayload(array_merge(['date' => now()->toDateString()], $overrides));
}

// --- Counting rule: the reported total is required and at least 1 (DOT DTA-1) ---

test('the public self-checkin form rejects a submission with a zero total', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    $response = test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload(['totalVisitors' => 0]));

    $response->assertStatus(422)->assertJsonValidationErrors('totalVisitors');
    expect(Arrival::query()->where('lst_id', $listing->lst_id)->count())->toBe(0);
});

test('the staff Record Arrival form rejects a submission with a zero total', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    $response = test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload(['totalVisitors' => 0]));

    $response->assertStatus(422)->assertJsonValidationErrors('totalVisitors');
    expect(Arrival::query()->where('lst_id', $listing->lst_id)->count())->toBe(0);
});

test('party_size is the reported total, not a sum of the breakdown, on both recording paths', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload([
        'totalVisitors' => 5,
        'residence' => ['this_mun' => ['male' => 2, 'female' => 1]],
    ]))->assertOk();

    $staffArrival = Arrival::query()->where('lst_id', $listing->lst_id)->first();
    expect($staffArrival->arr_party_size)->toBe(5)
        ->and($staffArrival->arr_party_male)->toBe(2)
        ->and($staffArrival->arr_party_female)->toBe(1);

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload([
        'totalVisitors' => 2,
    ]))->assertOk();

    $selfCheckinArrival = Arrival::query()->where('lst_id', $listing->lst_id)->where('arr_source', 'self_checkin')->first();
    expect($selfCheckinArrival->arr_party_size)->toBe(2);
});

// --- Breakdown validation ---

test('a residence group cannot have more males and females than its own total', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    $response = test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload([
        'totalVisitors' => 5,
        'residence' => ['other_prov' => ['male' => 2, 'female' => 2, 'total' => 3]],
    ]));

    $response->assertStatus(422)->assertJsonValidationErrors('residence.other_prov.total');
});

test('a home province is rejected when no Other Province visitors are counted', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    $response = test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload([
        'residence' => ['this_mun' => ['female' => 1]],
        'originProvince' => 'Davao del Sur',
    ]));

    $response->assertStatus(422)->assertJsonValidationErrors('originProvince');
});

test('foreignCountry is rejected when no Foreign Country visitors are counted', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    $response = test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload([
        'residence' => ['this_mun' => ['male' => 1]],
        'foreignCountry' => 'Japan',
    ]));

    $response->assertStatus(422)->assertJsonValidationErrors('foreignCountry');
});

// --- Origin names are saved on both recording paths ---

test('home province and country are saved on the self-checkin path', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload([
        'totalVisitors' => 2,
        'residence' => ['other_prov' => ['male' => 1], 'foreign' => ['female' => 1]],
        'originProvince' => 'Davao del Sur',
        'foreignCountry' => 'Japan',
    ]))->assertOk();

    $arrival = Arrival::query()->where('lst_id', $listing->lst_id)->first();
    expect($arrival->arr_local_origin_scope)->toBe(ArrivalOriginScope::OutsideProvince);
    expect($arrival->arr_local_origin_place)->toBe('Davao del Sur');
    expect($arrival->arr_foreign_country)->toBe('Japan');
});

test('the DTA-1 residence grid and its derived totals are saved on the staff recording path', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload([
        'totalVisitors' => 6,
        'residence' => [
            'this_mun' => ['male' => 1, 'female' => 1],
            'other_mun' => ['total' => 2],
            'foreign' => ['male' => 1, 'female' => 0, 'total' => 1],
        ],
        'foreignCountry' => 'South Korea',
    ]))->assertOk();

    $arrival = Arrival::query()->where('lst_id', $listing->lst_id)->first();
    expect($arrival->arr_res_this_mun_total)->toBe(2)
        ->and($arrival->arr_res_other_mun_male)->toBeNull()
        ->and($arrival->arr_res_other_mun_total)->toBe(2)
        ->and($arrival->arr_res_other_prov_total)->toBeNull()
        ->and($arrival->arr_party_local)->toBe(4)
        ->and($arrival->arr_party_foreign)->toBe(1)
        ->and($arrival->arr_party_male)->toBe(2)
        ->and($arrival->arr_party_female)->toBe(1)
        ->and($arrival->arr_local_origin_place)->toBeNull()
        ->and($arrival->arr_foreign_country)->toBe('South Korea');
});

// --- Encoder: every arrival keeps who encoded it (CLAUDE.md 2.4.4) ---

test('the staff recording path stores the encoding user, while self-checkin leaves it null', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload())->assertOk();

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload())->assertOk();

    $staffArrival = Arrival::query()->where('lst_id', $listing->lst_id)->where('arr_source', 'staff')->sole();
    $selfCheckinArrival = Arrival::query()->where('lst_id', $listing->lst_id)->where('arr_source', 'self_checkin')->sole();

    expect($staffArrival->recorded_by)->toBe($user->usr_id);
    expect($staffArrival->recorder->is($user))->toBeTrue();
    expect($selfCheckinArrival->recorded_by)->toBeNull();
});

test('an establishment staff user cannot record an arrival for another establishment through forged ids', function () {
    $ownListing = arrivalRecordingListingFixture(['lst_name' => 'Own Resort']);
    $otherListing = arrivalRecordingListingFixture(['lst_name' => 'Other Resort']);
    $owner = arrivalRecordingStaffUser($ownListing);

    test()->actingAs($owner)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload([
        'listing_id' => $otherListing->lst_id,
        'lst_id' => $otherListing->lst_id,
        'municipality_id' => $otherListing->mun_id,
        'establishment_id' => $otherListing->lst_id,
        'arr_status' => 'Approved',
        'arr_source' => 'self_checkin',
    ]))->assertOk();

    $arrival = Arrival::query()->sole();

    expect($arrival->lst_id)->toBe($ownListing->lst_id)
        ->and($arrival->lst_id)->not->toBe($otherListing->lst_id)
        ->and($arrival->recorded_by)->toBe($owner->usr_id)
        ->and($arrival->arr_source->value)->toBe('staff')
        ->and($arrival->arr_status->value)->toBe('Recorded');
});

// --- Within Davao Oriental: This / Other City/Municipality ---

test('This and Other City/Municipality counts roll up into Philippine residents on both recording paths', function () {
    Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload([
        'totalVisitors' => 3, 'residence' => ['this_mun' => ['male' => 1], 'other_mun' => ['female' => 2]],
    ]))->assertOk();

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload([
        'visitType' => 'Overnight', 'totalVisitors' => 1, 'residence' => ['other_mun' => ['female' => 1]],
    ]))->assertOk();

    expect(Arrival::query()->where('lst_id', $listing->lst_id)->orderBy('arr_id')->pluck('arr_party_local')->all())
        ->toBe([3, 1]);
});

test('a group with no breakdown at all is accepted, and its breakdown stays not specified rather than zero', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload(['totalVisitors' => 4]))->assertOk();

    $arrival = Arrival::query()->where('lst_id', $listing->lst_id)->sole();
    expect($arrival->arr_party_size)->toBe(4)
        ->and($arrival->arr_party_male)->toBeNull()
        ->and($arrival->arr_party_local)->toBeNull()
        ->and(array_key_exists('arr_party_adults', $arrival->getAttributes()))->toBeFalse()
        ->and($arrival->arr_res_this_mun_total)->toBeNull()
        ->and($arrival->arr_local_origin_place)->toBeNull();
});

test('the Top Origin Provinces breakdown never lists a within-province municipality', function () {
    $report = new MonthlyArrivalReport;
    $report->setRelation('arrivals', collect([
        new Arrival(['arr_party_local' => 3, 'arr_local_origin_scope' => 'outside_province', 'arr_local_origin_place' => 'Davao del Sur']),
        new Arrival(['arr_party_local' => 5, 'arr_local_origin_scope' => 'within_province', 'arr_local_origin_place' => 'City of Mati']),
    ]));

    $arrBreakdown = $report->originBreakdown();

    expect($arrBreakdown['topOriginPlaces']->all())->toBe(['Davao del Sur' => 3]);
    expect($arrBreakdown['withinProvince'])->toBe(5);
    expect($arrBreakdown['outsideProvince'])->toBe(3);
});

test('a count above the per-field maximum is rejected on both paths', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload(['totalVisitors' => 1000]))
        ->assertJsonValidationErrors('totalVisitors');

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload(['residence' => ['this_mun' => ['male' => 1000]]]))
        ->assertJsonValidationErrors('residence.this_mun.male');

    expect(Arrival::query()->where('lst_id', $listing->lst_id)->count())->toBe(0);
});

// --- Name and contact are not required; Arrival Records stays current ---

test('a public check-in without a name or contact number is saved', function () {
    $listing = arrivalRecordingCheckinListingFixture();

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingPayload(['totalVisitors' => 3]))->assertOk();

    $arrival = Arrival::query()->where('lst_id', $listing->lst_id)->sole();
    expect($arrival->arr_party_size)->toBe(3)
        ->and($arrival->arr_visitor_name)->toBeNull()
        ->and($arrival->arr_visitor_contact)->toBeNull();
});

test('the public form and Record Arrival show no required mark or optional label on name and contact', function () {
    $listing = arrivalRecordingCheckinListingFixture();
    $user = User::query()->where('lst_id', $listing->lst_id)->sole();

    test()->get(route('lgu.establishmentQr', ['establishment' => $listing->lst_uuid]))
        ->assertOk()
        ->assertSee('>Full Name</label>', false)
        ->assertSee('>Contact Number</label>', false);

    test()->actingAs($user)->get(route('establishment.arrivals.record'))
        ->assertOk()
        ->assertSee('>Lead Visitor Name</label>', false)
        ->assertSee('>Contact Number</label>', false)
        ->assertDontSee('(optional)', false);
});

test('a saved staff arrival sends the form to Arrival Records with a toast', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload(), ['X-Itour-Record-Form' => '1'])
        ->assertOk()
        ->assertJson(['message' => 'Arrival recorded.', 'redirect' => route('establishment.arrivals.index')])
        ->assertSessionHas('toast', 'Arrival recorded.');
});

test('an arrival sent later by the offline queue gets no redirect and leaves no toast', function () {
    $listing = arrivalRecordingListingFixture();
    $user = arrivalRecordingStaffUser($listing);

    test()->actingAs($user)->postJson(route('establishment.arrivals.store'), arrivalRecordingStaffPayload())
        ->assertOk()
        ->assertJsonMissingPath('redirect')
        ->assertSessionMissing('toast');
});

test('the Arrival Records change check moves on a new QR check-in and counts only the own establishment', function () {
    $listing = arrivalRecordingCheckinListingFixture();
    $user = User::query()->where('lst_id', $listing->lst_id)->sole();
    $other = arrivalRecordingCheckinListingFixture();

    $before = test()->actingAs($user)->getJson(route('establishment.arrivals.changes'))->assertOk()->json('version');

    test()->postJson(route('checkin.store', $other->lst_uuid), arrivalRecordingQrPayload())->assertOk();
    expect(test()->actingAs($user)->getJson(route('establishment.arrivals.changes'))->json('version'))->toBe($before);

    test()->postJson(route('checkin.store', $listing->lst_uuid), arrivalRecordingQrPayload())->assertOk();
    $after = test()->actingAs($user)->getJson(route('establishment.arrivals.changes'))->assertOk()->json('version');

    expect($after)->not->toBe($before)
        ->and(array_keys(test()->actingAs($user)->getJson(route('establishment.arrivals.changes'))->json()))->toBe(['version']);

    test()->actingAs($user)->get(route('establishment.arrivals.index'))
        ->assertOk()
        ->assertSee('data-version="'.$after.'"', false);
});
