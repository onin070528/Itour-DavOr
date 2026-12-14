<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the event form's combined actions ("Save and publish",
 * "Save and submit for review", "Save and resubmit", "Save as draft"), the
 * role checks on them (a forged LGU publish is 403 and logged), the
 * guidance panel (live preview, "After you save" steps, checklist), the
 * collapsed map section, and the travel tip form's save buttons.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\UserRole;
use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\SecurityLog;
use App\Models\TourismEvent;
use App\Models\TravelTip;
use App\Models\User;
use App\Notifications\TourismEventPublished;
use App\Notifications\TourismEventSubmittedForReview;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

function formActionsMunicipality(string $strName): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_name' => $strName], ['mun_code' => strtoupper(Str::random(6))]);
}

function formActionsPto(): User
{
    return User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
}

function formActionsLgu(string $strMunicipality = 'City of Mati'): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Lgu,
        'usr_organization_subtitle' => $strMunicipality,
        'mun_id' => formActionsMunicipality($strMunicipality)->mun_id,
    ]);
}

/**
 * An event saved directly with the given status and creator.
 *
 * @param  array<string, mixed>  $arrOverrides
 */
function formActionsEvent(string $strStatus, ?User $objCreator, array $arrOverrides = []): TourismEvent
{
    $objEvent = new TourismEvent([
        'evt_title' => $arrOverrides['evt_title'] ?? 'Form Festival '.Str::random(4),
        'evt_description' => 'A sample description.',
        'evt_venue' => 'Municipal Plaza',
        'evt_lat' => $arrOverrides['evt_lat'] ?? null,
        'evt_lng' => $arrOverrides['evt_lng'] ?? null,
        'evt_start_date' => today()->addDays(5)->format('Y-m-d'),
        'evt_end_date' => today()->addDays(7)->format('Y-m-d'),
        'evt_photo_status' => 'own',
    ]);
    $objEvent->evt_slug = Str::slug($objEvent->evt_title).'-'.Str::lower(Str::random(5));
    $objEvent->mun_id = formActionsMunicipality($arrOverrides['municipality'] ?? 'City of Mati')->mun_id;
    $objEvent->evt_status = $strStatus;
    $objEvent->evt_review_remarks = $arrOverrides['evt_review_remarks'] ?? null;
    $objEvent->evt_created_by = $objCreator?->usr_id;
    $objEvent->save();

    return $objEvent->refresh();
}

/**
 * A valid form payload with the chosen save action.
 *
 * @param  array<string, mixed>  $arrOverrides
 * @return array<string, mixed>
 */
function formActionsPayload(string $strAfterSave, array $arrOverrides = []): array
{
    return array_merge([
        'evt_title' => 'Sambuokan Festival',
        'evt_description' => 'A week of street dancing and trade fairs.',
        'evt_venue' => '',
        'evt_start_date' => today()->addDays(10)->format('Y-m-d'),
        'evt_end_date' => today()->addDays(12)->format('Y-m-d'),
        'lat' => '',
        'lng' => '',
        'photo_status' => 'own',
        'after_save' => $strAfterSave,
    ], $arrOverrides);
}

/**
 * The operation-log actions of one event, oldest first.
 *
 * @return list<string>
 */
function formActionsLog(TourismEvent $objEvent): array
{
    return OperationLog::query()
        ->where('opl_entity_type', 'event')
        ->where('opl_entity_id', $objEvent->evt_id)
        ->orderBy('opl_id')
        ->pluck('opl_action')
        ->all();
}

function formActionsDenied(User $objUser): int
{
    return SecurityLog::query()->where('usr_id', $objUser->usr_id)->where('sec_event_type', 'access_denied')->count();
}

// ---------------------------------------------------------------------
// Combined actions
// ---------------------------------------------------------------------

test('PTO "Save and publish" creates a published event in one request, logs both steps, and notifies no LGU', function () {
    Notification::fake();
    $objPto = formActionsPto();
    $objLgu = formActionsLgu('Cateel');

    $objResponse = test()->actingAs($objPto)->post(route('pto.events.store'), formActionsPayload('publish', ['mun_id' => $objLgu->mun_id]));

    $objEvent = TourismEvent::query()->sole();
    $objResponse->assertRedirect(route('pto.events.show', $objEvent))
        ->assertSessionHas('toast', 'Sambuokan Festival was saved and published. It appears on Explore until it ends.');
    expect($objEvent->evt_status)->toBe(TourismEvent::STATUS_PUBLISHED)
        ->and($objEvent->isPubliclyVisible())->toBeTrue()
        ->and(formActionsLog($objEvent))->toBe(['create', 'publish']);
    Notification::assertNothingSentTo($objLgu);
});

test('LGU "Save and submit for review" sends the event to the PTO in one request and notifies active PTO users', function () {
    Notification::fake();
    $objLgu = formActionsLgu();
    $objPto = formActionsPto();
    $objInactivePto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator, 'usr_status' => 'Inactive']);

    $objResponse = test()->actingAs($objLgu)->post(route('lgu.events.store'), formActionsPayload('submit'));

    $objEvent = TourismEvent::query()->sole();
    $objResponse->assertRedirect(route('lgu.events.show', $objEvent))
        ->assertSessionHas('toast', 'Sambuokan Festival was saved and submitted for PTO review. It is not public until the PTO publishes it.');
    expect($objEvent->evt_status)->toBe(TourismEvent::STATUS_FOR_PTO_REVIEW)
        ->and($objEvent->mun_id)->toBe($objLgu->mun_id)
        ->and(formActionsLog($objEvent))->toBe(['create', 'submit']);
    Notification::assertSentTo($objPto, TourismEventSubmittedForReview::class);
    Notification::assertNotSentTo($objInactivePto, TourismEventSubmittedForReview::class);
});

test('LGU "Save and resubmit" saves the corrections of a returned event and sends it back for review', function () {
    Notification::fake();
    $objLgu = formActionsLgu();
    $objPto = formActionsPto();
    $objEvent = formActionsEvent(TourismEvent::STATUS_FOR_CORRECTION, $objLgu, ['evt_review_remarks' => 'Add the venue.']);

    test()->actingAs($objLgu)->put(route('lgu.events.update', $objEvent), formActionsPayload('submit', ['evt_title' => 'Corrected Festival', 'evt_venue' => 'City Plaza']))
        ->assertRedirect(route('lgu.events.show', $objEvent))
        ->assertSessionHas('toast', 'Corrected Festival was saved and resubmitted for PTO review. It is not public until the PTO publishes it.');

    $objEvent->refresh();
    expect($objEvent->evt_status)->toBe(TourismEvent::STATUS_FOR_PTO_REVIEW)
        ->and($objEvent->evt_title)->toBe('Corrected Festival')
        ->and($objEvent->evt_venue)->toBe('City Plaza')
        ->and(formActionsLog($objEvent))->toBe(['update', 'submit']);
    Notification::assertSentTo($objPto, TourismEventSubmittedForReview::class);
});

test('an event sent for review is not published from the edit form: the save is kept, and Publish on the event page publishes it and notifies that municipality LGU', function () {
    Notification::fake();
    $objLgu = formActionsLgu();
    $objOtherLgu = formActionsLgu('Cateel');
    $objPto = formActionsPto();
    $objEvent = formActionsEvent(TourismEvent::STATUS_FOR_PTO_REVIEW, $objLgu);

    // A forged "Save and publish" on the form saves the edit but does not publish.
    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), formActionsPayload('publish', ['evt_title' => 'Reviewed Title', 'mun_id' => $objEvent->mun_id]))
        ->assertRedirect(route('pto.events.show', $objEvent))
        ->assertSessionHas('toast_tone', 'danger');
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_FOR_PTO_REVIEW)
        ->and($objEvent->evt_title)->toBe('Reviewed Title');
    expect(session('toast'))->toContain('Publishing this event is a separate step');
    Notification::assertNothingSent();

    // Publishing stays its own action on the event page.
    test()->actingAs($objPto)->patch(route('pto.events.publish', $objEvent))->assertRedirect();
    expect($objEvent->refresh()->evt_status)->toBe(TourismEvent::STATUS_PUBLISHED);
    Notification::assertSentTo($objLgu, TourismEventPublished::class);
    Notification::assertNotSentTo($objOtherLgu, TourismEventPublished::class);
});

test('a forged LGU publish (new or edit) is 403, saves nothing, and is logged as an access denial', function () {
    $objLgu = formActionsLgu();
    $objEvent = formActionsEvent(TourismEvent::STATUS_DRAFT, $objLgu, ['evt_title' => 'Original Title']);

    test()->actingAs($objLgu)->post(route('lgu.events.store'), formActionsPayload('publish'))->assertForbidden();
    expect(TourismEvent::query()->count())->toBe(1)
        ->and(formActionsDenied($objLgu))->toBe(1);

    test()->actingAs($objLgu)->put(route('lgu.events.update', $objEvent), formActionsPayload('publish', ['evt_title' => 'Forged Title']))->assertForbidden();
    $objEvent->refresh();
    expect($objEvent->evt_status)->toBe(TourismEvent::STATUS_DRAFT)
        ->and($objEvent->evt_title)->toBe('Original Title')
        ->and(formActionsDenied($objLgu))->toBe(2)
        ->and(SecurityLog::query()->where('usr_id', $objLgu->usr_id)->latest('sec_id')->value('sec_details'))->not->toContain('password');
});

test('an LGU cannot submit another municipality event through the form: 403 and logged', function () {
    $objLgu = formActionsLgu();
    $objForeign = formActionsEvent(TourismEvent::STATUS_DRAFT, null, ['municipality' => 'Cateel', 'evt_title' => 'Cateel Draft']);

    test()->actingAs($objLgu)->put(route('lgu.events.update', $objForeign), formActionsPayload('submit'))->assertForbidden();

    expect($objForeign->refresh()->evt_status)->toBe(TourismEvent::STATUS_DRAFT)
        ->and($objForeign->evt_title)->toBe('Cateel Draft')
        ->and(formActionsDenied($objLgu))->toBeGreaterThanOrEqual(1);
});

test('"Save as draft" saves without changing the status, for the PTO and the LGU', function () {
    Notification::fake();
    $objPto = formActionsPto();
    $objLgu = formActionsLgu();

    test()->actingAs($objPto)->post(route('pto.events.store'), formActionsPayload('draft', ['evt_title' => 'PTO Draft', 'mun_id' => $objLgu->mun_id]))
        ->assertSessionHas('toast', 'PTO Draft was saved as a draft. It is not public until it is published.');
    test()->actingAs($objLgu)->post(route('lgu.events.store'), formActionsPayload('draft', ['evt_title' => 'LGU Draft']))
        ->assertSessionHas('toast', 'LGU Draft was saved as a draft. It is not public until it is published.');

    expect(TourismEvent::query()->where('evt_status', TourismEvent::STATUS_DRAFT)->count())->toBe(2)
        ->and(OperationLog::query()->where('opl_entity_type', 'event')->whereIn('opl_action', ['submit', 'publish'])->exists())->toBeFalse();
    Notification::assertNothingSent();

    // Summary comment: a returned event saved as a draft keeps its For correction status and remarks.
    $objReturned = formActionsEvent(TourismEvent::STATUS_FOR_CORRECTION, $objLgu, ['evt_review_remarks' => 'Fix the dates.']);
    test()->actingAs($objLgu)->put(route('lgu.events.update', $objReturned), formActionsPayload('draft'))->assertRedirect();
    expect($objReturned->refresh()->evt_status)->toBe(TourismEvent::STATUS_FOR_CORRECTION);
});

test('an unknown save action is rejected by validation', function () {
    $objLgu = formActionsLgu();

    test()->actingAs($objLgu)->post(route('lgu.events.store'), formActionsPayload('archive'))->assertSessionHasErrors('after_save');

    expect(TourismEvent::query()->count())->toBe(0);
});

test('a refused step keeps the save and says so: the PTO cannot publish an LGU draft that was never sent for review', function () {
    $objLgu = formActionsLgu();
    $objPto = formActionsPto();
    $objEvent = formActionsEvent(TourismEvent::STATUS_DRAFT, $objLgu);

    test()->actingAs($objPto)->put(route('pto.events.update', $objEvent), formActionsPayload('publish', ['evt_title' => 'Edited By PTO', 'mun_id' => $objEvent->mun_id]))
        ->assertRedirect(route('pto.events.show', $objEvent))
        ->assertSessionHas('toast_tone', 'danger');

    $objEvent->refresh();
    expect($objEvent->evt_status)->toBe(TourismEvent::STATUS_DRAFT)
        ->and($objEvent->evt_title)->toBe('Edited By PTO');
    expect(session('toast'))->toStartWith('Edited By PTO was saved, but the next step did not run.');
});

// ---------------------------------------------------------------------
// Buttons, panel, and map section
// ---------------------------------------------------------------------

test('each role and status shows only its valid save buttons, with exactly one primary', function () {
    $objPto = formActionsPto();
    $objLgu = formActionsLgu();
    $fnPage = fn (User $objUser, string $strRoute, ?TourismEvent $objEvent = null) => test()->actingAs($objUser)
        ->get($objEvent ? route($strRoute, $objEvent) : route($strRoute))
        ->assertOk()
        ->getContent();
    // The save buttons are rendered once, at the end of the form.
    $fnPrimaryCount = fn (string $strHtml) => preg_match_all('/<button[^>]*name="after_save"[^>]*class="[^"]*btn-primary/', $strHtml);

    $strPtoNew = $fnPage($objPto, 'pto.events.create');
    expect($strPtoNew)->toContain('Save and publish')->toContain('Save as draft')->not->toContain('Save and submit for review')
        ->and($fnPrimaryCount($strPtoNew))->toEqual(1);

    $strLguNew = $fnPage($objLgu, 'lgu.events.create');
    expect($strLguNew)->toContain('Save and submit for review')->toContain('Save as draft')->not->toContain('Save and publish')
        ->and($fnPrimaryCount($strLguNew))->toEqual(1);

    $strLguReturned = $fnPage($objLgu, 'lgu.events.edit', formActionsEvent(TourismEvent::STATUS_FOR_CORRECTION, $objLgu, ['evt_review_remarks' => 'Please add the venue.']));
    expect($strLguReturned)->toContain('Save and resubmit')->toContain('Save as draft')->toContain('Please add the venue.')->not->toContain('Save and publish');

    $strPtoReview = $fnPage($objPto, 'pto.events.edit', formActionsEvent(TourismEvent::STATUS_FOR_PTO_REVIEW, $objLgu));
    expect($strPtoReview)->toContain('Save changes')->not->toContain('Save and publish')
        ->and($fnPrimaryCount($strPtoReview))->toEqual(1);

    $strPtoPublished = $fnPage($objPto, 'pto.events.edit', formActionsEvent(TourismEvent::STATUS_PUBLISHED, $objPto));
    expect($strPtoPublished)->toContain('Save changes')->not->toContain('Save and publish')
        ->and($fnPrimaryCount($strPtoPublished))->toEqual(1);

    $strPtoOnLguDraft = $fnPage($objPto, 'pto.events.edit', formActionsEvent(TourismEvent::STATUS_DRAFT, $objLgu));
    expect($strPtoOnLguDraft)->not->toContain('Save and publish')->toContain('Save changes');
});

test('the "After you save" steps follow the role and highlight the current status', function () {
    $objPto = formActionsPto();
    $objLgu = formActionsLgu();

    test()->actingAs($objPto)->get(route('pto.events.create'))
        ->assertOk()
        ->assertSee('After you save')
        ->assertSeeInOrder(['data-workflow-step="DRAFT"', 'data-workflow-step="PUBLISHED"', 'data-workflow-step="explore"'], false)
        ->assertDontSee('data-workflow-step="FOR_PTO_REVIEW"', false)
        ->assertDontSee('aria-current="step"', false);

    test()->actingAs($objLgu)->get(route('lgu.events.create'))
        ->assertOk()
        ->assertSeeInOrder(['Draft', 'For PTO review', 'Published', 'Appears on Explore'])
        ->assertSee('data-workflow-step="FOR_PTO_REVIEW"', false);

    $objPublished = formActionsEvent(TourismEvent::STATUS_PUBLISHED, $objPto);
    $strHtml = test()->actingAs($objPto)->get(route('pto.events.edit', $objPublished))->assertOk()->getContent();
    expect($strHtml)->toMatch('/data-workflow-step="PUBLISHED"\s+aria-current="step"/');

    $objReview = formActionsEvent(TourismEvent::STATUS_FOR_PTO_REVIEW, $objLgu);
    $strHtml = test()->actingAs($objPto)->get(route('pto.events.edit', $objReview))->assertOk()->getContent();
    expect($strHtml)->toMatch('/data-workflow-step="FOR_PTO_REVIEW"\s+aria-current="step"/');
});

test('the live preview uses the event card, shows the checklist, and renders event text escaped', function () {
    $objPto = formActionsPto();
    $objEvent = formActionsEvent(TourismEvent::STATUS_DRAFT, $objPto, ['evt_title' => '<img src=x onerror=alert(1)> Fest']);

    test()->actingAs($objPto)->get(route('pto.events.edit', $objEvent))
        ->assertOk()
        ->assertSee('Live preview')
        ->assertSee('data-event-preview', false)
        ->assertSee('data-preview-title', false)
        ->assertSee('Make it engaging')
        ->assertSeeInOrder(['Title and dates', 'Municipality', 'A photo or poster', 'Contact information', 'Map location'])
        ->assertDontSee('<img src=x onerror=alert(1)>', false)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt; Fest', false);
});

test('the map location section is collapsed for a new event and open when the event has coordinates', function () {
    $objPto = formActionsPto();

    $strNew = test()->actingAs($objPto)->get(route('pto.events.create'))->assertOk()->getContent();
    expect($strNew)->toMatch('/id="event-map-section"[^>]*\shidden/')
        ->toContain('Add map location');

    $objMapped = formActionsEvent(TourismEvent::STATUS_DRAFT, $objPto, ['evt_lat' => 6.9551, 'evt_lng' => 126.2166]);
    $strEdit = test()->actingAs($objPto)->get(route('pto.events.edit', $objMapped))->assertOk()->getContent();
    expect($strEdit)->not->toMatch('/id="event-map-section"[^>]*\shidden/')
        ->toContain('Clear location');
});

test('the form shows the venue as optional and the new description guidance', function () {
    test()->actingAs(formActionsLgu())->get(route('lgu.events.create'))
        ->assertOk()
        ->assertSee('Venue (optional)')
        ->assertSee('One or two sentences is enough. Plain text; line breaks are kept.')
        ->assertSee("A week-long celebration of Mati's Mandaya culture", false)
        ->assertSee('This event has already ended and won', false)
        ->assertDontSee('A new event is saved as a Draft');
});

// ---------------------------------------------------------------------
// Travel tip form
// ---------------------------------------------------------------------

test('the travel tip form saves and publishes, or saves as a draft, and previews the tip escaped', function () {
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);
    $arrPayload = ['tip_title' => 'Getting here', 'tip_icon' => 'ti-info-circle', 'tip_content' => 'Take the bus.', 'tip_sort_order' => '0'];

    test()->actingAs($objPto)->get(route('pto.travelTips.create'))
        ->assertOk()
        ->assertSee('Live preview')
        ->assertSee('data-travel-tip-preview', false)
        ->assertSee('Save and publish')
        ->assertSee('Save as draft')
        ->assertSee('Draft');

    test()->actingAs($objPto)->post(route('pto.travelTips.store'), [...$arrPayload, 'tip_is_published' => '1'])
        ->assertSessionHas('toast', 'The travel tip was saved and published. It appears on Explore.');
    $objTip = TravelTip::query()->sole();
    expect($objTip->tip_is_published)->toBeTrue();

    test()->actingAs($objPto)->put(route('pto.travelTips.update', $objTip), [...$arrPayload, 'tip_title' => '<b>Bold</b> tip', 'tip_is_published' => '0'])
        ->assertSessionHas('toast', 'The travel tip was saved as a draft. It is not on Explore until it is published.');
    expect($objTip->refresh()->tip_is_published)->toBeFalse();

    test()->actingAs($objPto)->get(route('pto.travelTips.edit', $objTip))
        ->assertOk()
        ->assertDontSee('<b>Bold</b>', false)
        ->assertSee('&lt;b&gt;Bold&lt;/b&gt; tip', false);
});
