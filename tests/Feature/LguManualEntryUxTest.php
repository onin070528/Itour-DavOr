<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — LGU Manual Entry screens and the future-month rule: the
 * list, warnings, reporting-method restrictions, readable validation
 * messages, the next paper report, and unchanged data when only browsing.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportingMethod;
use App\Enums\ReportSubmissionSource;
use App\Models\MonthlyArrivalReport;
use App\Support\ManualReportForm;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-04-20'));
afterEach(fn () => CarbonImmutable::setTestNow());

// --- The future-month rule (server side) ---

test('a paper report cannot be created or saved for a future month', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Future Inn');
    $strStore = route('lgu.monthlyReports.manualEntry.store', $objListing);

    foreach (['draft', 'preview'] as $strIntent) {
        test()->actingAs($objLgu)->post($strStore, manualEntryPayload(['period_month' => '2026-05', 'intent' => $strIntent]))
            ->assertSessionHasErrors(['period_month' => 'A paper report cannot be created or saved for a future month.']);
    }
    expect(MonthlyArrivalReport::query()->count())->toBe(0);

    // An existing draft for a future month cannot be saved again either.
    $objFuture = manualEntryReport($objListing, MonthlyReportStatus::Draft, 7);
    $objFuture->update(['mar_period_month' => '2027-01-01']);
    $arrStored = $objFuture->fresh()->getAttributes();

    test()->actingAs($objLgu)->post($strStore, manualEntryPayload(['period_month' => '2027-01']))->assertSessionHasErrors('period_month');
    expect($objFuture->fresh()->getAttributes())->toBe($arrStored);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-05']))
        ->assertRedirect(route('lgu.monthlyReports.manualEntry.index'))
        ->assertSessionHas('toast_tone', 'danger');
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-05']))
        ->assertOk()->assertSee('May 2026 has not started yet.')->assertDontSee('btn-primary btn-small', false);
});

test('the current month can still be encoded, with a warning that it has not ended', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Current Inn');

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objListing, 'period' => '2026-04']))
        ->assertOk()->assertSee('April 2026 has not ended.');
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload(['period_month' => '2026-04']))
        ->assertSessionHasNoErrors();

    expect(MonthlyArrivalReport::query()->sole()->mar_period_month->format('Y-m'))->toBe('2026-04');
});

// --- List and navigation ---

test('the list opens on last month, filters and searches, and carries them to the form', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objAlpha = manualEntryEstablishment($objMati, 'Alpha Paper');
    manualEntryReport(manualEntryEstablishment($objMati, 'Bravo Paper'), MonthlyReportStatus::Draft, 5)->update(['mar_period_month' => '2026-03-01']);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry.index'))
        ->assertOk()
        ->assertViewHas('month', fn ($dtMonth) => $dtMonth->format('Y-m') === '2026-03')
        ->assertSee('can\'t be sent to PTO until it is submitted and verified', false);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-03', 'list' => 'not_encoded', 'q' => 'alp']))
        ->assertOk()
        ->assertSee('Alpha Paper')
        ->assertDontSee('Bravo Paper')
        ->assertSee(e(route('lgu.monthlyReports.manualEntry', ['listing' => $objAlpha, 'period' => '2026-03', 'list' => 'not_encoded', 'q' => 'alp'])), false);

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', ['listing' => $objAlpha, 'list' => 'not_encoded', 'q' => 'alp']), manualEntryPayload(['period_month' => '2026-03']))
        ->assertRedirect(route('lgu.monthlyReports.manualEntry', ['listing' => $objAlpha, 'period' => '2026-03', 'list' => 'not_encoded', 'q' => 'alp']));

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry.index', ['period' => '2023-02']))
        ->assertSee('<option value="2023-02" selected>February 2023</option>', false);
});

test('Next paper report to encode stays in the same municipality, month, and paper establishments, changing nothing', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objAlpha = manualEntryEstablishment($objMati, 'Alpha Paper');
    manualEntryOnlineEstablishment($objMati, 'Bravo Online');
    manualEntryReport(manualEntryEstablishment($objMati, 'Charlie Paper'), MonthlyReportStatus::Draft, 5)->update(['mar_period_month' => '2026-03-01']);
    manualEntryEstablishment(manualEntryMunicipality('Baganga', 'BAG'), 'Delta Elsewhere');
    $objEcho = manualEntryEstablishment($objMati, 'Echo Paper');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objAlpha), manualEntryPayload(['period_month' => '2026-03']));
    $arrStored = MonthlyArrivalReport::query()->orderBy('mar_id')->get()->map->getAttributes()->all();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objAlpha, 'period' => '2026-03']))
        ->assertOk()
        ->assertViewHas('nextListing', fn ($objNext) => $objNext->lst_id === $objEcho->lst_id)
        ->assertSee('Next paper report to encode: Echo Paper');

    expect(MonthlyArrivalReport::query()->orderBy('mar_id')->get()->map->getAttributes()->all())->toBe($arrStored);
});

test('a report encoded for a month already with PTO is warned about', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    manualEntryReport(manualEntryEstablishment($objMati, 'Sent Paper'), MonthlyReportStatus::Verified, 10)->update(['mar_period_month' => '2026-03-01']);
    $objLate = manualEntryEstablishment($objMati, 'Late Paper');
    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.consolidate'), ['period_month' => '2026-03']);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry', ['listing' => $objLate, 'period' => '2026-03']))
        ->assertOk()
        ->assertSee('is already with PTO.')
        ->assertSee('A report encoded now is not included in the submitted copy.');
});

// --- Reporting-method restrictions (explained, never changed) ---

test('a paper draft stranded by a switch to Online is explained and left untouched', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Switched Inn');
    $objDraft = manualEntryReport($objListing, MonthlyReportStatus::Draft, 6);
    $objDraft->update(['mar_period_month' => '2026-03-01']);
    $objListing->forceFill(['lst_reporting_mode' => ReportingMethod::OnlineItour])->save();
    $arrStored = $objDraft->fresh()->getAttributes();

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-03']))
        ->assertOk()->assertSee('Switched Inn')->assertSee('switch the establishment back to Manual/Paper reporting');
    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objDraft))
        ->assertOk()
        ->assertSee('This paper draft can\'t be edited or submitted', false)
        ->assertDontSee(route('lgu.monthlyReports.submit', $objDraft), false);

    expect($objDraft->fresh()->getAttributes())->toBe($arrStored);
});

test('an online draft that blocks paper encoding is explained without its figures', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objDraft = manualEntryReport(manualEntryEstablishment($objMati, 'Former Online'), MonthlyReportStatus::Draft, 87654, ReportSubmissionSource::Digital);
    $objDraft->update(['mar_period_month' => '2026-03-01']);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.manualEntry.index', ['period' => '2026-03']))
        ->assertOk()
        ->assertSee('Only the establishment can finish it')
        ->assertDontSee('87,654')
        ->assertDontSee(route('lgu.monthlyReports.show', $objDraft), false);
});

// --- Readable messages ---

test('validation messages name the boxes in words, for Manual Entry and Correct Report', function () {
    $objMati = manualEntryMunicipality('City of Mati', 'MATI');
    $objLgu = manualEntryLgu($objMati);
    $objListing = manualEntryEstablishment($objMati, 'Words Inn');

    $strBox = ManualReportForm::attributeNames()['res_this_mun_male'];
    expect($strBox)->toEndWith('– Male')->not->toContain('res_');

    test()->actingAs($objLgu)->post(route('lgu.monthlyReports.manualEntry.store', $objListing), manualEntryPayload(['period_month' => '2026-03', 'res_this_mun_male' => -1]))
        ->assertSessionHasErrors(['res_this_mun_male' => __('validation.min.numeric', ['attribute' => $strBox, 'min' => 0])]);

    $objReport = manualEntryReport($objListing, MonthlyReportStatus::Submitted, 5);
    test()->actingAs($objLgu)->put(route('lgu.monthlyReports.update', $objReport), ['total_visitors' => -1, 'reason' => 'x'])
        ->assertSessionHasErrors(['total_visitors' => __('validation.min.numeric', ['attribute' => 'Total Visitors', 'min' => 0])]);
});
