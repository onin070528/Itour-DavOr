<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — per-listing feedback QR form and the dashboard bell notifications.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\EstablishmentImage;
use App\Models\Feedback;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\QrFeedback;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\MonthlyReportReminder;
use App\Support\TourismCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// makeEstablishmentListing()/makeEstablishmentUser() and makeLguUser() come from
// the Rbac test files (shared Pest namespace).

test('each published listing has its own feedback QR that opens the public feedback form for that listing', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objOther = makeEstablishmentListing('City of Mati', 'MATI', 'Other Resort');

    // The QR address redirects to the analytics feedback form with this listing preselected.
    test()->get(route('feedback.form', $objListing->lst_uuid))
        ->assertRedirect(route('feedback.create', ['listing' => $objListing->lst_slug]));
    test()->get(route('feedback.create', ['listing' => $objListing->lst_slug]))
        ->assertOk()
        ->assertSee('Botanika Resort');

    expect($objListing->lst_uuid)->not->toBe($objOther->lst_uuid);
});

test('an unpublished listing refuses feedback', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Draft Inn', ['lst_status' => 'DRAFT']);

    test()->get(route('feedback.form', $objListing->lst_uuid))->assertOk()->assertSee('not accepting feedback');
    test()->post(route('feedback.submit', $objListing->lst_uuid), ['rating' => 5, 'comment' => 'Lovely place'])->assertNotFound();
    expect(Feedback::query()->count())->toBe(0);
});

test('both entry points save one rated feedback that the establishment sees, and notify only for a new valid one', function () {
    Http::fake(['*' => Http::response(['success' => true])]);
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objEstablishment = makeEstablishmentUser($objListing);
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $arrPayload = [
        'listing' => $objListing->lst_slug,
        'feedback' => 'Friendly staff and clean rooms.',
        'rating' => 4,
        'aspects' => ['service' => 5, 'cleanliness' => '', 'value' => 3],
        'would_recommend' => '1',
        'consent' => '1',
        'cf-turnstile-response' => 'token',
    ];
    $strFormUrl = route('feedback.create', ['listing' => $objListing->lst_slug]);

    // Entry points: the listing page button and the feedback QR address.
    test()->get(route('listings.show', $objListing))->assertSee($strFormUrl, false);
    test()->get(route('feedback.form', $objListing->lst_uuid))->assertRedirect($strFormUrl);

    // Refused or spam submissions notify nobody.
    test()->post(route('feedback.store'), [...$arrPayload, 'rating' => ''])->assertSessionHasErrors('rating');
    test()->post(route('feedback.store'), [...$arrPayload, 'feedback' => 'Buy cheap things now', 'website' => 'spam'])->assertRedirect(route('feedback.thankYou'));
    expect($objEstablishment->notifications()->count())->toBe(0)
        ->and($objLgu->notifications()->count())->toBe(0);

    // A valid one, then the same text again (duplicate).
    test()->post(route('feedback.store'), $arrPayload)->assertRedirect(route('feedback.thankYou'));
    test()->post(route('feedback.store'), $arrPayload)->assertRedirect(route('feedback.thankYou'));

    $objFeedback = Feedback::query()->where('fbk_original_text', $arrPayload['feedback'])->sole();
    expect($objFeedback->fbk_rating)->toBe(4)
        ->and($objFeedback->fbk_aspect_ratings)->toBe(['service' => 5, 'value' => 3])
        ->and($objFeedback->fbk_would_recommend)->toBeTrue()
        ->and(QrFeedback::query()->count())->toBe(0)
        ->and($objEstablishment->notifications()->count())->toBe(1)
        ->and($objLgu->notifications()->count())->toBe(1);

    test()->actingAs($objEstablishment)->get(route('establishment.feedback.index'))
        ->assertOk()
        ->assertSee('Friendly staff and clean rooms.')
        ->assertSee('4 out of 5 stars')
        ->assertSee('Would recommend');
});

test('the establishment QR page shows both the arrival and feedback codes', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objUser = makeEstablishmentUser($objListing);
    // The arrival QR is for Online iTOUR establishments only (Listing::isAcceptingRegistrations()).
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    test()->actingAs($objUser)->get(route('establishment.qr'))
        ->assertOk()
        ->assertSee('Tourist Arrival QR')
        ->assertSee('Feedback QR')
        ->assertSee(route('feedback.form', $objListing->lst_uuid));
});

test('the bell lists notifications, opening one marks it read, and users cannot open others', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objUser = makeEstablishmentUser($objListing);
    $objOtherUser = makeEstablishmentUser(makeEstablishmentListing('City of Mati', 'MATI', 'Other Resort'));

    $objUser->notify(new SystemNotice('x', 'Hello from the bell', route('establishment.feedback.index')));

    test()->actingAs($objUser)->get(route('establishment.dashboard'))->assertSee('Hello from the bell');

    $strId = $objUser->unreadNotifications()->first()->id;

    test()->actingAs($objOtherUser)->post(route('notifications.open', $strId))->assertNotFound();
    test()->actingAs($objUser)->post(route('notifications.open', $strId))->assertRedirect(route('establishment.feedback.index'));
    expect($objUser->fresh()->unreadNotifications)->toHaveCount(0);
});

test('mark all as read clears the unread count', function () {
    $objUser = makeEstablishmentUser(makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort'));
    $objUser->notify(new SystemNotice('x', 'One'));
    $objUser->notify(new SystemNotice('x', 'Two'));

    test()->actingAs($objUser)->post(route('notifications.readAll'))->assertRedirect();

    expect($objUser->fresh()->unreadNotifications)->toHaveCount(0);
});

test('the monthly report workflow notifies LGU, establishment and PTO in turn', function () {
    $objListing = makeEstablishmentListing('Boston', 'BOS', 'Pujada View Inn');
    $objLgu = makeLguUser($objListing->municipalityRecord);
    $objEstablishment = makeEstablishmentUser($objListing);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    test()->actingAs($objEstablishment)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09']);
    test()->actingAs($objEstablishment)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);
    expect($objLgu->unreadNotifications()->count())->toBe(1);

    // Returned for correction: the establishment is told, with the remarks.
    $objReport = MonthlyArrivalReport::query()->sole();
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.review', $objReport));
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.return', $objReport), ['remarks' => 'Please recheck the foreign guests.']);
    expect($objEstablishment->unreadNotifications()->count())->toBe(1);
    expect($objEstablishment->unreadNotifications()->first()->data['message'])->toContain('Please recheck the foreign guests.');

    // Resubmitted, then verified: the establishment is told it is going to the PTO.
    test()->actingAs($objEstablishment)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09']);
    test()->actingAs($objEstablishment)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);
    $objEstablishment->unreadNotifications->markAsRead();
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.review', $objReport));
    test()->actingAs($objLgu)->patch(route('lgu.monthlyReports.verify', $objReport));
    expect($objEstablishment->unreadNotifications()->count())->toBe(1);
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Verified);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-09']);
    expect($objPto->unreadNotifications()->count())->toBe(1);
});

test('the reminder command notifies an establishment once per stage', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-12 08:00'));
    $objUser = makeEstablishmentUser(makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort'));

    test()->artisan('reports:send-reminders')->assertSuccessful();
    test()->artisan('reports:send-reminders')->assertSuccessful();

    expect($objUser->notifications()->count())->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2026-10-15 08:00'));
    test()->artisan('reports:send-reminders')->assertSuccessful();

    expect($objUser->notifications()->count())->toBe(2);
});

function noArrivalRecordsListing(string $strName = 'Corner Eatery'): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Food & Dining'],
        ['cat_sort_order' => 2, 'cat_is_active' => true, 'cat_is_qr_enabled' => false],
    );

    return makeEstablishmentListing('City of Mati', 'MATI', $strName, ['cat_id' => $objCategory->cat_id, 'lst_category' => 'food']);
}

test('an establishment whose category does not need arrival records loses those pages but keeps feedback', function () {
    $objListing = noArrivalRecordsListing();
    $objUser = makeEstablishmentUser($objListing);

    test()->actingAs($objUser)->get(route('establishment.dashboard'))
        ->assertOk()
        ->assertDontSee('Record Arrival')
        ->assertDontSee('Monthly Report');

    foreach (['establishment.arrivals.record', 'establishment.arrivals.index', 'establishment.arrivals.monthly'] as $strRoute) {
        test()->actingAs($objUser)->get(route($strRoute))->assertForbidden();
    }
    test()->actingAs($objUser)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09'])->assertForbidden();

    test()->actingAs($objUser)->get(route('establishment.qr'))
        ->assertOk()
        ->assertSee('Feedback QR')
        ->assertDontSee('Tourist Arrival QR');

    // The feedback QR of an open listing goes on to the one public feedback
    // form (FeedbackController::show(), since 1846ffd).
    test()->get(route('feedback.form', $objListing->lst_uuid))->assertRedirect(route('feedback.create', ['listing' => $objListing->lst_slug]));
    test()->get(route('lgu.establishmentQr', $objListing->lst_uuid))->assertSee('not accepting registrations');
});

test('no reminders or Not Submitted rows for an establishment that does not need arrival records', function () {
    $objListing = noArrivalRecordsListing();
    $objUser = makeEstablishmentUser($objListing);
    $objLgu = makeLguUser($objListing->municipalityRecord);

    expect(MonthlyReportReminder::forListing($objListing, CarbonImmutable::parse('2026-10-20')))->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-10-15 08:00'));
    test()->artisan('reports:send-reminders')->assertSuccessful();
    expect($objUser->notifications()->count())->toBe(0);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index'))->assertOk()->assertDontSee('Corner Eatery');
});

test('destinations always require arrival records', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Dahican Beach', ['lst_category' => 'destinations', 'lst_status' => 'Active']);

    expect($objListing->requiresArrivalRecords())->toBeTrue();
});

test('adding a destination from the LGU Add New form also creates its login, like an establishment', function () {
    $objMunicipality = makeMunicipality('City of Mati', 'MATI');
    $objLgu = makeLguUser($objMunicipality);

    test()->actingAs($objLgu)->post(route('lgu.users.store'), [
        'entryType' => 'destination',
        'name' => 'Dahican Beach',
        'barangay' => TourismCatalog::barangaysFor($objLgu->usr_organization_subtitle)[0],
        'ownerName' => 'Maria Santos',
        'contactPhone' => '0917 123 4567',
        'email' => 'maria@example.com',
    ])->assertRedirect()->assertSessionHas('accountCreated');

    $objListing = Listing::query()->where('lst_name', 'Dahican Beach')->sole();
    expect($objListing->lst_category)->toBe('destinations');
    // Decision D1 (2026-12-08): a new destination starts as Draft and is not
    // public until it passes PTO review.
    expect($objListing->lst_status)->toBe('DRAFT');
    expect($objListing->isPubliclyVisible())->toBeFalse();
    expect($objListing->mun_id)->toBe($objMunicipality->mun_id);

    $objMaintainer = User::query()->where('usr_email', 'maria@example.com')->sole();
    expect($objMaintainer->lst_id)->toBe($objListing->lst_id);
    expect($objMaintainer->usr_role)->toBe(UserRole::Establishment);

    // listed on the Accounts page with a View button and modal
    test()->actingAs($objLgu)->get(route('lgu.users'))
        ->assertOk()
        ->assertSee('Establishment / Destination')
        ->assertSee('Dahican Beach')
        ->assertSee('user-view-'.$objMaintainer->usr_id);

    // A new account must change its temporary password first (ForcePasswordChange); treat that as done.
    expect($objMaintainer->usr_must_change_password)->toBeTrue();
    $objMaintainer->forceFill(['usr_must_change_password' => false])->save();

    // the account works like an establishment's: arrivals, monthly report, no profile menu
    test()->actingAs($objMaintainer)->get(route('establishment.arrivals.monthly'))->assertOk();
    test()->actingAs($objMaintainer)->get(route('establishment.dashboard'))->assertOk()->assertDontSee('Establishment Profile');
    // A report is saved as a draft and reviewed before it can be submitted.
    test()->actingAs($objMaintainer)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09'])->assertSessionHasNoErrors();
    test()->actingAs($objMaintainer)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09'])->assertRedirect();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.index', ['period' => '2026-09']))->assertOk()->assertSee('Dahican Beach');
    expect($objLgu->unreadNotifications()->count())->toBe(1);

    // Editing the account changes only the login account (decision of
    // 2026-12-08): the public destination keeps its name and stays a
    // destination; its details are changed on the listing edit page.
    test()->actingAs($objLgu)->put(route('lgu.users.update', $objMaintainer->usr_id), [
        'name' => 'Dahican Beach Park',
        'barangay' => $objListing->lst_barangay,
        'ownerName' => 'Maria Santos',
        'contactPhone' => '0917 123 4567',
        'email' => 'maria@example.com',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($objMaintainer->fresh()->usr_name)->toBe('Dahican Beach Park');
    expect($objListing->fresh()->lst_name)->toBe('Dahican Beach');
    expect($objListing->fresh()->lst_category)->toBe('destinations');
});

test('a destination account can upload photos that go to its LGU for approval', function () {
    Storage::fake();
    $objMunicipality = makeMunicipality('City of Mati', 'MATI');
    $objLgu = makeLguUser($objMunicipality);

    test()->actingAs($objLgu)->post(route('lgu.users.store'), [
        'entryType' => 'destination', 'name' => 'Dahican Beach',
        'barangay' => TourismCatalog::barangaysFor($objLgu->usr_organization_subtitle)[0],
        'ownerName' => 'Maria Santos', 'contactPhone' => '0917 123 4567', 'email' => 'maria@example.com',
    ]);
    $objMaintainer = User::query()->where('usr_email', 'maria@example.com')->sole();
    $objListing = Listing::query()->where('lst_name', 'Dahican Beach')->sole();
    // A new account must change its temporary password first; treat that as done.
    $objMaintainer->forceFill(['usr_must_change_password' => false])->save();
    // A new destination starts as Draft (decision D1, 2026-12-08), and a photo
    // on an unsent Draft record is not yet with the LGU (QA D1). This test is
    // about a live destination, so stand in for its PTO approval.
    $objListing->forceFill(['lst_status' => 'Active'])->save();

    test()->actingAs($objMaintainer)->get(route('establishment.photos'))->assertOk()->assertSee('Add Photo');
    test()->actingAs($objMaintainer)->get(route('establishment.dashboard'))->assertSee('Photos');

    test()->actingAs($objMaintainer)->post(route('establishment.images.store'), [
        'listing_id' => $objListing->lst_id,
        'photos' => [UploadedFile::fake()->image('beach.jpg', 1600, 1200)],
        'ownership_declared' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $objImage = EstablishmentImage::query()->where('lst_id', $objListing->lst_id)->sole();
    expect($objImage->img_status->value)->toBe('PENDING');
    expect($objLgu->can('approve', $objImage))->toBeTrue();
});

test('an establishment account has no destination Photos page', function () {
    $objUser = makeEstablishmentUser(makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort'));

    test()->actingAs($objUser)->get(route('establishment.photos'))->assertNotFound();
});

test('the LGU Add New modal asks before closing when clicked outside', function () {
    $objLgu = makeLguUser(makeMunicipality('City of Mati', 'MATI'));

    test()->actingAs($objLgu)->get(route('lgu.users'))
        ->assertOk()
        ->assertSee('data-confirm-outside-close', false);
});

test('the Record Arrival form saves the contact number formatted, has no Remarks field, and shows every detail field', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    $objUser = makeEstablishmentUser($objListing);

    // The DTA-1 form (217f302, e8ecaf0): one required total, then place of
    // residence by sex, Home Province and Country of Residence.
    test()->actingAs($objUser)->get(route('establishment.arrivals.record'))
        ->assertOk()
        ->assertSee('Contact Number')
        ->assertSee('id="visitor-contact"', false)
        ->assertDontSee('id="arrival-remarks"', false)
        ->assertSee('Group Breakdown (Helps Local Tourism)')
        ->assertSee('Other Province (Philippines)')
        ->assertSee('Foreign Country Residence');

    // Remarks sent by an older page (or an arrival queued offline) are still kept and shown.
    test()->actingAs($objUser)->postJson(route('establishment.arrivals.store'), [
        'date' => '2026-10-09', 'visitorName' => 'Juan Dela Cruz', 'visitorContact' => '09171234567',
        'remarks' => 'Birthday group', 'visitType' => 'Daytour', 'totalVisitors' => 3,
        'residence' => ['other_prov' => ['male' => 2, 'female' => 1]], 'originProvince' => 'Davao del Sur',
        'submissionKey' => (string) Str::uuid(),
    ])->assertOk();

    $objArrival = $objListing->arrivals()->sole();
    expect($objArrival->arr_visitor_contact)->toBe('0917 123 4567');
    expect($objArrival->arr_remarks)->toBe('Birthday group');

    test()->actingAs($objUser)->get(route('establishment.arrivals.index'))
        ->assertSee('0917 123 4567')
        ->assertSee('Birthday group')
        ->assertDontSee('Classification');
});

test('the public QR check-in form has the same fields as the Record Arrival form', function () {
    $objListing = makeEstablishmentListing('City of Mati', 'MATI', 'Botanika Resort');
    // The public form opens only for an Online iTOUR establishment with an
    // active account (Listing::isAcceptingRegistrations()).
    makeEstablishmentUser($objListing);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();

    // Both forms share the DTA-1 residence fields (arrivals/partials/residence-fields).
    test()->get(route('lgu.establishmentQr', $objListing->lst_uuid))
        ->assertOk()
        ->assertSee('Visit Type')
        ->assertSee('Date')
        ->assertSee('Contact Number')
        ->assertSee('id="qr-visitor-contact"', false)
        ->assertDontSee('id="qr-remarks"', false)
        ->assertSee('Group Breakdown (Helps Local Tourism)')
        ->assertSee('Other Province (Philippines)')
        ->assertSee('Foreign Country Residence');

    // Remarks from a check-in queued offline before this change are still kept.
    test()->postJson(route('checkin.store', $objListing->lst_uuid), [
        'visitorName' => 'Ana Reyes', 'visitorContact' => '09171234567', 'visitType' => 'Overnight',
        'remarks' => 'Honeymoon', 'totalVisitors' => 2,
        'residence' => ['other_prov' => ['male' => 1, 'female' => 1]], 'originProvince' => 'Davao del Sur',
        'submissionKey' => (string) Str::uuid(),
    ])->assertOk();

    $objArrival = $objListing->arrivals()->sole();
    expect($objArrival->arr_visit_type)->toBe('Overnight');
    expect($objArrival->arr_remarks)->toBe('Honeymoon');
});
