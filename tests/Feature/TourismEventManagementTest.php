<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — festival and event management (tbl_events): LGU
 * municipality scoping (including crafted direct requests), the review
 * workflow (Draft → Pending PTO Review → For Correction → Published →
 * Archived), PTO-only actions, Draft-only delete, validation, photo
 * upload, operation and security logging, and the dashboard navigation.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\TourismEvent;
use App\Models\User;
use App\Support\DashboardNavigation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function eventMunicipality(string $strName): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_name' => $strName], ['mun_code' => strtoupper(Str::random(6))]);
}

function eventPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

function eventLgu(string $strMunicipality): User
{
    $objMunicipality = eventMunicipality($strMunicipality);

    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_subtitle' => $strMunicipality,
        'mun_id' => $objMunicipality->mun_id,
    ]);
}

/**
 * An event saved directly with the given status and creator.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function makeEvent(string $strMunicipality, string $strStatus = TourismEvent::STATUS_DRAFT, ?User $objCreator = null, array $arrOverrides = []): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => $arrOverrides['evt_title'] ?? 'Sample Festival '.Str::random(4),
        'evt_description' => 'A sample description.',
        'evt_venue' => 'Municipal Plaza',
        'evt_start_date' => $arrOverrides['evt_start_date'] ?? today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => $arrOverrides['evt_end_date'] ?? today()->addDays(7)->format('Y-m-d'),
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($objEvent->evt_title).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = eventMunicipality($strMunicipality)->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->evt_created_by = $objCreator?->usr_id;
    $objEvent->save();

    return $objEvent->refresh();
}

/**
 * A valid create/edit form payload.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function eventPayload(array $arrOverrides = []): array
{
    return array_merge([
        'evt_title' => 'Sambuokan Festival',
        'evt_description' => 'A week of street dancing and trade fairs.',
        'evt_venue' => 'City Plaza',
        'evt_start_date' => today()->addDays(10)->format('Y-m-d'),
        'evt_end_date' => today()->addDays(12)->format('Y-m-d'),
        'evt_contact_info' => 'City Tourism Office',
        'lat' => '',
        'lng' => '',
        'photo_status' => 'own',
    ], $arrOverrides);
}

function deniedCount(User $objUser): int
{
    return SecurityLog::query()->where('usr_id', $objUser->usr_id)->where('sec_event_type', 'access_denied')->count();
}

// ---------------------------------------------------------------------
// LGU municipality scoping
// ---------------------------------------------------------------------

test('an LGU event is always saved as a Draft of the LGU own municipality, even when another mun_id is posted', function () {
    $objLgu = eventLgu('City of Mati');
    $objCateel = eventMunicipality('Cateel');

    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['mun_id' => $objCateel->mun_id, 'evt_status' => 'PUBLISHED']))
        ->assertRedirect();

    $objEvent = TourismEvent::query()->sole();
    expect($objEvent->mun_id)->toBe($objLgu->mun_id)
        ->and($objEvent->evt_status)->toBe(TourismEvent::STATUS_DRAFT)
        ->and($objEvent->evt_created_by)->toBe($objLgu->usr_id)
        ->and($objEvent->evt_slug)->toBe('sambuokan-festival')
        ->and(OperationLog::query()->where('opl_entity_type', 'event')->where('opl_action', 'create')->where('mun_id', $objLgu->mun_id)->exists())->toBeTrue();
});

test('the LGU list shows only its own municipality events', function () {
    $objLgu = eventLgu('City of Mati');
    makeEvent('City of Mati', TourismEvent::STATUS_DRAFT, null, ['evt_title' => 'Mati Own Event']);
    makeEvent('Cateel', TourismEvent::STATUS_PUBLISHED, null, ['evt_title' => 'Cateel Other Event']);

    test()->actingAs($objLgu)->get(route('lgu.events.index'))
        ->assertOk()
        ->assertSee('Mati Own Event')
        ->assertDontSee('Cateel Other Event');

    // Summary comment: a crafted municipality filter is ignored for an LGU.
    test()->actingAs($objLgu)->get(route('lgu.events.index', ['municipality' => eventMunicipality('Cateel')->mun_id]))
        ->assertOk()
        ->assertDontSee('Cateel Other Event');
});

test('an LGU gets 403 on every page and action of another municipality event, and each attempt is logged', function () {
    $objLgu = eventLgu('City of Mati');
    $objForeign = makeEvent('Cateel', TourismEvent::STATUS_DRAFT, null, ['evt_title' => 'Cateel Draft']);

    test()->actingAs($objLgu)->get(route('lgu.events.show', $objForeign))->assertForbidden();
    test()->actingAs($objLgu)->get(route('lgu.events.edit', $objForeign))->assertForbidden();
    test()->actingAs($objLgu)->put(route('lgu.events.update', $objForeign), eventPayload(['evt_title' => 'Hijacked']))->assertForbidden();
    test()->actingAs($objLgu)->patch(route('lgu.events.submit', $objForeign))->assertForbidden();
    test()->actingAs($objLgu)->patch(route('lgu.events.withdraw', $objForeign))->assertForbidden();

    $objForeign->refresh();
    expect($objForeign->evt_title)->toBe('Cateel Draft')
        ->and($objForeign->evt_status)->toBe(TourismEvent::STATUS_DRAFT)
        ->and(deniedCount($objLgu))->toBe(5)
        ->and(SecurityLog::query()->where('usr_id', $objLgu->usr_id)->first()->mun_id)->not->toBeNull();
});

test('an LGU edits only Draft and For Correction events; pending, published, and archived ones are refused', function () {
    $objLgu = eventLgu('City of Mati');

    foreach ([TourismEvent::STATUS_FOR_PTO_REVIEW, TourismEvent::STATUS_PUBLISHED, TourismEvent::STATUS_ARCHIVED] as $strStatus) {
        $objEvent = makeEvent('City of Mati', $strStatus, $objLgu, ['evt_title' => 'Locked '.$strStatus]);

        test()->actingAs($objLgu)->get(route('lgu.events.edit', $objEvent))->assertRedirect(route('lgu.events.show', $objEvent));
        test()->actingAs($objLgu)->put(route('lgu.events.update', $objEvent), eventPayload(['evt_title' => 'Changed']))->assertRedirect(route('lgu.events.show', $objEvent));

        expect($objEvent->refresh()->evt_title)->toBe('Locked '.$strStatus)
            ->and($objEvent->evt_status)->toBe($strStatus);
    }

    foreach ([TourismEvent::STATUS_DRAFT, TourismEvent::STATUS_FOR_CORRECTION] as $strStatus) {
        $objEvent = makeEvent('City of Mati', $strStatus, $objLgu);

        test()->actingAs($objLgu)->get(route('lgu.events.edit', $objEvent))->assertOk();
        test()->actingAs($objLgu)->put(route('lgu.events.update', $objEvent), eventPayload(['evt_title' => 'Edited '.$strStatus]))->assertRedirect(route('lgu.events.show', $objEvent));

        expect($objEvent->refresh()->evt_title)->toBe('Edited '.$strStatus)
            ->and($objEvent->evt_status)->toBe($strStatus);
    }

    // Summary comment: status refusals are friendly messages, not security denials.
    expect(deniedCount($objLgu))->toBe(0);
});

test('an LGU can never publish, return, archive, restore, or delete — every attempt is 403', function () {
    $objLgu = eventLgu('City of Mati');
    $objEvent = makeEvent('City of Mati', TourismEvent::STATUS_FOR_PTO_REVIEW, $objLgu);

    test()->actingAs($objLgu)->patch(route('pto.events.publish', $objEvent))->assertForbidden();
    test()->actingAs($objLgu)->patch(route('pto.events.return', $objEvent), ['remarks' => 'x'])->assertForbidden();
    test()->actingAs($objLgu)->patch(route('pto.events.archive', $objEvent))->assertForbidden();
    test()->actingAs($objLgu)->patch(route('pto.events.restore', $objEvent))->assertForbidden();
    test()->actingAs($objLgu)->delete(route('pto.events.destroy', $objEvent))->assertForbidden();

    // Summary comment: the LGU archive route always refuses, and the attempt is logged.
    test()->actingAs($objLgu)->patch(route('lgu.events.archive', $objEvent))->assertForbidden();

    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_FOR_PTO_REVIEW)
        ->and(SecurityLog::query()->where('usr_id', $objLgu->usr_id)->where('sec_event_type', 'access_denied')->get()->pluck('sec_details.ability')->all())->toContain('archive');
});

// ---------------------------------------------------------------------
// Workflow
// ---------------------------------------------------------------------

test('the full LGU → PTO workflow: submit, return with remarks, resubmit, publish, archive, restore', function () {
    $objLgu = eventLgu('City of Mati');
    $objPto = eventPto();
    $objEvent = makeEvent('City of Mati', TourismEvent::STATUS_DRAFT, $objLgu);

    // The PTO may not publish an LGU draft that was never sent for review.
    test()->actingAs($objPto)->patch(route('pto.events.publish', $objEvent))->assertRedirect();
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_DRAFT);

    test()->actingAs($objLgu)->patch(route('lgu.events.submit', $objEvent))->assertRedirect(route('lgu.events.show', $objEvent));
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_FOR_PTO_REVIEW);

    test()->actingAs($objPto)->patch(route('pto.events.return', $objEvent), ['remarks' => ''])->assertSessionHasErrors('remarks');
    test()->actingAs($objPto)->patch(route('pto.events.return', $objEvent), ['remarks' => 'Add the venue address.'])->assertRedirect(route('pto.events.show', $objEvent));
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_FOR_CORRECTION)
        ->and($objEvent->evt_review_remarks)->toBe('Add the venue address.');

    test()->actingAs($objLgu)->get(route('lgu.events.show', $objEvent))->assertOk()->assertSee('Add the venue address.')->assertSee('Resubmit to PTO');
    test()->actingAs($objLgu)->patch(route('lgu.events.submit', $objEvent))->assertRedirect();
    test()->actingAs($objPto)->patch(route('pto.events.publish', $objEvent))->assertRedirect(route('pto.events.show', $objEvent));
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_PUBLISHED)
        ->and($objEvent->evt_review_remarks)->toBeNull()
        ->and($objEvent->isPubliclyVisible())->toBeTrue();

    test()->actingAs($objPto)->patch(route('pto.events.archive', $objEvent))->assertRedirect();
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_ARCHIVED);

    test()->actingAs($objPto)->patch(route('pto.events.restore', $objEvent))->assertRedirect();
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_DRAFT);

    $arrActions = OperationLog::query()->where('opl_entity_type', 'event')->where('opl_entity_id', $objEvent->evt_id)->orderBy('opl_id')->pluck('opl_action')->all();
    expect($arrActions)->toBe(['submit', 'return', 'submit', 'publish', 'update', 'update'])
        ->and(OperationLog::query()->where('opl_entity_type', 'event')->whereNotNull('lst_id')->exists())->toBeFalse();
});

test('the LGU can withdraw its own pending or returned event to Draft, but not a published one', function () {
    $objLgu = eventLgu('City of Mati');

    foreach ([TourismEvent::STATUS_FOR_PTO_REVIEW, TourismEvent::STATUS_FOR_CORRECTION] as $strStatus) {
        $objEvent = makeEvent('City of Mati', $strStatus, $objLgu);
        test()->actingAs($objLgu)->patch(route('lgu.events.withdraw', $objEvent))->assertRedirect(route('lgu.events.show', $objEvent));
        expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_DRAFT);
    }

    $objPublished = makeEvent('City of Mati', TourismEvent::STATUS_PUBLISHED, $objLgu);
    test()->actingAs($objLgu)->patch(route('lgu.events.withdraw', $objPublished))->assertRedirect();
    expect($objPublished->refresh()->evt_status)->toBe(TourismEvent::STATUS_PUBLISHED);
});

test('the PTO creates events in any municipality and may publish its own draft directly', function () {
    $objPto = eventPto();
    $objCateel = eventMunicipality('Cateel');

    test()->actingAs($objPto)->post(route('pto.events.store'), eventPayload(['mun_id' => $objCateel->mun_id]))->assertRedirect();

    $objEvent = TourismEvent::query()->sole();
    expect($objEvent->mun_id)->toBe($objCateel->mun_id)
        ->and($objEvent->evt_status)->toBe(TourismEvent::STATUS_DRAFT);

    test()->actingAs($objPto)->patch(route('pto.events.publish', $objEvent))->assertRedirect(route('pto.events.show', $objEvent));
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_PUBLISHED);
});

test('the PTO sees and edits every municipality event, but not an archived one until it is restored', function () {
    $objPto = eventPto();
    makeEvent('City of Mati', TourismEvent::STATUS_DRAFT, null, ['evt_title' => 'Mati Event']);
    $objCateel = makeEvent('Cateel', TourismEvent::STATUS_PUBLISHED, null, ['evt_title' => 'Cateel Event']);

    test()->actingAs($objPto)->get(route('pto.events.index'))->assertOk()->assertSee('Mati Event')->assertSee('Cateel Event');
    test()->actingAs($objPto)->get(route('pto.events.index', ['municipality' => $objCateel->mun_id]))->assertOk()->assertDontSee('Mati Event');

    test()->actingAs($objPto)->put(route('pto.events.update', $objCateel), eventPayload(['mun_id' => $objCateel->mun_id, 'evt_title' => 'Cateel Event Renamed']))->assertRedirect();
    expect($objCateel->refresh()->evt_title)->toBe('Cateel Event Renamed')
        ->and($objCateel->evt_slug)->not->toBe('cateel-event-renamed');

    $objArchived = makeEvent('Cateel', TourismEvent::STATUS_ARCHIVED, null, ['evt_title' => 'Old Event']);
    test()->actingAs($objPto)->put(route('pto.events.update', $objArchived), eventPayload(['mun_id' => $objCateel->mun_id, 'evt_title' => 'Changed']))->assertRedirect();
    expect($objArchived->refresh()->evt_title)->toBe('Old Event');
});

test('the PTO hard-deletes Draft events only; archived events are kept', function () {
    $objPto = eventPto();
    $objDraft = makeEvent('City of Mati', TourismEvent::STATUS_DRAFT);
    $objArchived = makeEvent('City of Mati', TourismEvent::STATUS_ARCHIVED);
    $objPublished = makeEvent('City of Mati', TourismEvent::STATUS_PUBLISHED);

    test()->actingAs($objPto)->delete(route('pto.events.destroy', $objDraft))->assertRedirect(route('pto.events.index'));
    test()->actingAs($objPto)->delete(route('pto.events.destroy', $objArchived))->assertRedirect();
    test()->actingAs($objPto)->delete(route('pto.events.destroy', $objPublished))->assertRedirect();

    expect(TourismEvent::query()->whereKey($objDraft->evt_id)->exists())->toBeFalse()
        ->and(TourismEvent::query()->whereKey($objArchived->evt_id)->exists())->toBeTrue()
        ->and(TourismEvent::query()->whereKey($objPublished->evt_id)->exists())->toBeTrue()
        ->and(OperationLog::query()->where('opl_entity_type', 'event')->where('opl_action', 'delete')->where('opl_entity_id', $objDraft->evt_id)->exists())->toBeTrue();
});

// ---------------------------------------------------------------------
// Validation, photo, other roles
// ---------------------------------------------------------------------

test('required fields, lengths, the end date, coordinates, and the PTO municipality are validated', function () {
    $objLgu = eventLgu('City of Mati');
    $objPto = eventPto();

    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['evt_title' => '', 'evt_description' => '', 'evt_venue' => '', 'evt_start_date' => '']))
        ->assertSessionHasErrors(['evt_title', 'evt_description', 'evt_venue', 'evt_start_date']);
    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['evt_title' => str_repeat('a', 151)]))
        ->assertSessionHasErrors('evt_title');
    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload([
        'evt_start_date' => today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => today()->addDays(4)->format('Y-m-d'),
    ]))->assertSessionHasErrors('evt_end_date');
    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['lat' => '7.0', 'lng' => '']))
        ->assertSessionHasErrors();
    test()->actingAs($objPto)->post(route('pto.events.store'), eventPayload())->assertSessionHasErrors('mun_id');
    test()->actingAs($objPto)->post(route('pto.events.store'), eventPayload(['mun_id' => 999999]))->assertSessionHasErrors('mun_id');

    expect(TourismEvent::query()->count())->toBe(0);
});

test('a one-day event is valid and its coordinates are saved when both are inside Davao Oriental', function () {
    $objLgu = eventLgu('City of Mati');
    $strDay = today()->addDays(3)->format('Y-m-d');

    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['evt_start_date' => $strDay, 'evt_end_date' => $strDay, 'lat' => '6.9551', 'lng' => '126.2166']))
        ->assertSessionHasNoErrors();

    $objEvent = TourismEvent::query()->sole();
    expect($objEvent->hasCoordinates())->toBeTrue()
        ->and($objEvent->dateRangeLabel())->toBe(today()->addDays(3)->format('M j, Y'));
});

test('an event photo is stored under a random name in the event folder, and non-images are rejected', function () {
    Storage::fake('public');
    $objLgu = eventLgu('City of Mati');

    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['image' => UploadedFile::fake()->createWithContent('poster.jpg', '<?php echo 1;')]))
        ->assertSessionHasErrors('image');

    test()->actingAs($objLgu)->post(route('lgu.events.store'), eventPayload(['image' => UploadedFile::fake()->image('poster.jpg', 2400, 1600)]))
        ->assertSessionHasNoErrors();

    $objEvent = TourismEvent::query()->sole();
    expect($objEvent->evt_image)->toStartWith(TourismEvent::IMAGE_FOLDER.'/')
        ->and($objEvent->evt_image)->not->toContain('poster');
    Storage::disk('public')->assertExists($objEvent->evt_image);
});

test('establishment users get 403 on event pages and guests are sent to log in', function () {
    $objEstablishment = User::factory()->create(['usr_role' => UserRole::Establishment]);
    $objEvent = makeEvent('City of Mati');

    test()->actingAs($objEstablishment)->get(route('lgu.events.index'))->assertForbidden();
    test()->actingAs($objEstablishment)->get(route('pto.events.index'))->assertForbidden();
    test()->actingAs($objEstablishment)->get(route('pto.events.show', $objEvent))->assertForbidden();

    auth()->logout();
    test()->get(route('lgu.events.index'))->assertRedirect(route('login'));
    test()->get(route('pto.events.index'))->assertRedirect(route('login'));
});

test('the upcoming scope returns only published events that have not ended, soonest first', function () {
    makeEvent('City of Mati', TourismEvent::STATUS_PUBLISHED, null, ['evt_title' => 'Later', 'evt_start_date' => today()->addDays(20)->format('Y-m-d'), 'evt_end_date' => today()->addDays(21)->format('Y-m-d')]);
    makeEvent('City of Mati', TourismEvent::STATUS_PUBLISHED, null, ['evt_title' => 'Ongoing', 'evt_start_date' => today()->subDays(2)->format('Y-m-d'), 'evt_end_date' => today()->format('Y-m-d')]);
    makeEvent('City of Mati', TourismEvent::STATUS_PUBLISHED, null, ['evt_title' => 'Ended', 'evt_start_date' => today()->subDays(5)->format('Y-m-d'), 'evt_end_date' => today()->subDay()->format('Y-m-d')]);

    foreach ([TourismEvent::STATUS_DRAFT, TourismEvent::STATUS_FOR_PTO_REVIEW, TourismEvent::STATUS_FOR_CORRECTION, TourismEvent::STATUS_ARCHIVED] as $strStatus) {
        makeEvent('City of Mati', $strStatus, null, ['evt_title' => 'Hidden '.$strStatus]);
    }

    expect(TourismEvent::query()->upcoming()->pluck('evt_title')->all())->toBe(['Ongoing', 'Later']);
});

test('the dashboard shows Events to the PTO and the LGU, and Travel Tips to the PTO only', function () {
    $arrPtoLinks = collect(DashboardNavigation::sections(eventPto(), 'dashboard'))->flatten()->all();
    $arrLguLinks = collect(DashboardNavigation::sections(eventLgu('City of Mati'), 'dashboard'))->flatten()->all();

    expect($arrPtoLinks)->toContain(route('pto.events.index'))
        ->and($arrPtoLinks)->toContain(route('pto.travelTips.index'))
        ->and($arrLguLinks)->toContain(route('lgu.events.index'))
        ->and($arrLguLinks)->not->toContain(route('pto.travelTips.index'));
});
