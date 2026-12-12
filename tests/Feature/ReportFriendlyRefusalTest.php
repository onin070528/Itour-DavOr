<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests that a report download or preview that cannot go ahead
 * (nothing to export, a PDF that failed to render) answers with a friendly
 * message on a working page — never a bare 422/500 or internal details —
 * while an out-of-scope request is still a 403.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Models\MonthlyArrivalReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a PDF that fails to render sends the user back with a friendly message and no internal details', function () {
    [, $objUser, $objReport] = dtaOneAugustReport();
    Pdf::shouldReceive('loadView')->andThrow(new RuntimeException('dompdf: /var/secret/font-cache is not writable'));

    $objResponse = test()->actingAs($objUser)
        ->from(route('establishment.arrivals.monthly.show', $objReport))
        ->get(route('establishment.arrivals.monthly.pdf', $objReport));

    $objResponse->assertRedirect(route('establishment.arrivals.monthly.show', $objReport))
        ->assertSessionHas('toast', 'The PDF could not be generated. Please use Print instead.')
        ->assertSessionHas('toast_tone', 'danger');
    expect(session('toast'))->not->toContain('secret');
});

test('a download opened in a new tab without a referrer lands on the reports page with the message', function () {
    $objListing = dtaOneListing();
    $objLgu = dtaOneLgu($objListing);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objListing->mun_id, 'mar_period_month' => '2026-08-01',
        'mar_submission_source' => ReportSubmissionSource::ManualPaper, 'mar_status' => MonthlyReportStatus::ForReview,
        'mar_total_visitors' => 40, 'mar_submitted_by' => $objLgu->usr_id, 'mar_submitted_at' => now(),
    ]);

    test()->actingAs($objLgu)->get(route('lgu.monthlyReports.dtaOne', $objReport))
        ->assertRedirect(route('lgu.monthlyReports.show', $objReport))
        ->assertSessionHas('toast_tone', 'danger');
});

test('a report of another municipality is still refused with a 403, not a friendly message', function () {
    [, , $objReport] = dtaOneAugustReport();
    $objOtherLgu = dtaOneLgu(dtaOneListing('Baganga Inn', 'Baganga', 'BAGA'));

    test()->actingAs($objOtherLgu)->get(route('lgu.monthlyReports.dtaOne', $objReport))->assertForbidden();
    test()->actingAs($objOtherLgu)->patch(route('lgu.monthlyReports.verify', $objReport))->assertForbidden();
});
