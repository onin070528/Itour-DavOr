<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the LGU notification sent when an establishment submits
 * its monthly tourist arrival report: the trigger, the recipients, no
 * duplicates, no notification for drafts, and no cross-municipality reach.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\User;
use App\Notifications\MonthlyArrivalReportSubmittedToLgu;
use Illuminate\Support\Str;

function submitNoticeMunicipality(string $strName, string $strCode): Municipality
{
    return Municipality::query()->firstOrCreate(['mun_code' => $strCode], ['mun_name' => $strName]);
}

/**
 * An accommodation establishment that records arrivals: filed under the
 * QR-enabled Accommodation category (as in CategorySeeder), so
 * Listing::requiresArrivalRecords() lets it save and submit monthly reports.
 */
function submitNoticeListing(Municipality $objMunicipality, string $strName): Listing
{
    $objCategory = Category::query()->firstOrCreate(
        ['cat_name' => 'Accommodation'],
        ['cat_sort_order' => 1, 'cat_is_active' => true, 'cat_is_qr_enabled' => true]
    );

    return Listing::query()->create([
        'lst_slug' => Str::slug($strName.'-'.Str::random(6)),
        'lst_name' => $strName,
        'lst_category' => 'accommodation',
        'cat_id' => $objCategory->cat_id,
        'lst_municipality' => $objMunicipality->mun_name,
        'mun_id' => $objMunicipality->mun_id,
        'lst_barangay' => 'Poblacion',
        'lst_status' => 'PUBLISHED',
    ]);
}

function submitNoticeOwner(Listing $objListing): User
{
    return User::factory()->create([
        'usr_role' => UserRole::Establishment,
        'mun_id' => $objListing->mun_id,
        'lst_id' => $objListing->lst_id,
    ]);
}

function submitNoticeLgu(Municipality $objMunicipality): User
{
    return User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
}

/**
 * One counted arrival in September 2026, then a saved draft for that month.
 */
function submitNoticeDraft(Listing $objListing, User $objOwner): MonthlyArrivalReport
{
    $objListing->arrivals()->forceCreate([
        'arr_source' => 'staff', 'arr_date' => '2026-09-12', 'arr_visit_type' => 'Daytour',
        'arr_party_male' => 2, 'arr_party_female' => 3, 'arr_party_size' => 5, 'arr_status' => 'Recorded',
    ]);

    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09'])->assertSessionHasNoErrors();

    return MonthlyArrivalReport::query()->where('lst_id', $objListing->lst_id)->sole();
}

test('submitting a monthly report notifies every LGU user of the establishment\'s municipality, once, with a link to the review page', function () {
    $objMati = submitNoticeMunicipality('City of Mati', 'MATI');
    $objBaganga = submitNoticeMunicipality('Baganga', 'BAG');
    $objListing = submitNoticeListing($objMati, 'Notice Resort');
    $objOwner = submitNoticeOwner($objListing);
    $objMatiLgu = submitNoticeLgu($objMati);
    $objBagangaLgu = submitNoticeLgu($objBaganga);
    $objPto = User::factory()->create(['usr_role' => UserRole::PtoAdministrator]);

    $objReport = submitNoticeDraft($objListing, $objOwner);

    // Saving a draft notifies nobody.
    expect($objMatiLgu->notifications()->count())->toBe(0);

    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09'])->assertRedirect();
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Submitted);

    foreach ([$objMatiLgu] as $objRecipient) {
        $arrNotices = $objRecipient->notifications()->get();
        expect($arrNotices)->toHaveCount(1);
        expect($arrNotices->first()->type)->toBe(MonthlyArrivalReportSubmittedToLgu::class);
        expect($arrNotices->first()->data['url'])->toBe(route('lgu.monthlyReports.show', $objReport, false));
        expect($arrNotices->first()->data['listing_name'])->toBe('Notice Resort');
        expect($arrNotices->first()->data['period'])->toBe('2026-09');
        expect($arrNotices->first()->data['message'])->toContain('September 2026');
    }

    // Other municipalities, the PTO, and the submitter are not notified.
    expect($objBagangaLgu->notifications()->count())->toBe(0);
    expect($objPto->notifications()->count())->toBe(0);
    expect($objOwner->notifications()->count())->toBe(0);

    // A resent submit, a refresh, or an export does not notify again.
    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09'])
        ->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objOwner)->get(route('establishment.arrivals.monthly.show', $objReport))->assertOk();
    test()->actingAs($objOwner)->get(route('establishment.arrivals.monthly.pdf', $objReport))->assertOk();
    expect($objMatiLgu->notifications()->count())->toBe(1);
});

test('the notification link opens the report for its own LGU, and another municipality\'s LGU is refused', function () {
    $objMati = submitNoticeMunicipality('City of Mati', 'MATI');
    $objBaganga = submitNoticeMunicipality('Baganga', 'BAG');
    $objListing = submitNoticeListing($objMati, 'Linked Resort');
    $objOwner = submitNoticeOwner($objListing);
    $objMatiLgu = submitNoticeLgu($objMati);
    $objBagangaLgu = submitNoticeLgu($objBaganga);

    $objReport = submitNoticeDraft($objListing, $objOwner);
    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);

    $objNotice = $objMatiLgu->notifications()->sole();
    test()->actingAs($objMatiLgu)->post(route('notifications.open', $objNotice->id))
        ->assertRedirect(route('lgu.monthlyReports.show', $objReport, false));
    expect($objNotice->fresh()->read_at)->not->toBeNull();
    test()->actingAs($objMatiLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertOk();

    // The other municipality's LGU neither received it nor can open the report or the notice.
    test()->actingAs($objBagangaLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertForbidden();
    test()->actingAs($objBagangaLgu)->post(route('notifications.open', $objNotice->id))->assertNotFound();
});

test('a resubmission after a return for correction notifies the LGU again, as a new submission', function () {
    $objMati = submitNoticeMunicipality('City of Mati', 'MATI');
    $objListing = submitNoticeListing($objMati, 'Resubmit Resort');
    $objOwner = submitNoticeOwner($objListing);
    $objMatiLgu = submitNoticeLgu($objMati);

    $objReport = submitNoticeDraft($objListing, $objOwner);
    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);
    test()->actingAs($objMatiLgu)->patch(route('lgu.monthlyReports.review', $objReport));
    test()->actingAs($objMatiLgu)->patch(route('lgu.monthlyReports.return', $objReport), ['remarks' => 'Please recount.'])->assertRedirect();
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::ForCorrection);
    expect($objMatiLgu->notifications()->count())->toBe(1);

    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.draft'), ['period_month' => '2026-09']);
    expect($objMatiLgu->notifications()->count())->toBe(1);

    test()->actingAs($objOwner)->post(route('establishment.arrivals.monthly.submit'), ['period_month' => '2026-09']);
    expect($objReport->fresh()->mar_status)->toBe(MonthlyReportStatus::Submitted);
    expect($objMatiLgu->notifications()->count())->toBe(2);
});
