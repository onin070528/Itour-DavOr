<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — shared dashboard UI consistency: status indicators are
 * coloured text with a square marker (no pill), Return for correction uses
 * the amber warning style (never solid red), and the shared confirmation
 * dialog is primary unless a trigger asks for the destructive style.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

test('the status indicator is coloured text with a square marker, not a pill, for every tone', function () {
    foreach (['success' => 'text-success', 'warning' => 'text-warning-strong', 'danger' => 'text-danger', 'info' => 'text-primary-700', 'neutral' => 'text-sand-700'] as $strTone => $strTextClass) {
        $strHtml = Blade::render('<x-dashboard.status-badge :tone="$tone">For Review</x-dashboard.status-badge>', ['tone' => $strTone]);

        expect($strHtml)->toContain($strTextClass)
            ->toContain('h-2 w-2 shrink-0')
            ->toContain('For Review')
            ->not->toContain('rounded')
            ->not->toContain('-bg ')
            ->not->toContain('bg-primary-100')
            ->not->toContain('bg-sand-200');
    }
});

test('Return for Correction uses the amber warning style and the confirm dialog defaults to primary', function () {
    $objMunicipality = Municipality::query()->firstOrCreate(['mun_code' => 'MATI'], ['mun_name' => 'City of Mati']);
    $objLgu = User::factory()->create(['usr_role' => UserRole::Lgu, 'mun_id' => $objMunicipality->mun_id]);
    $objListing = Listing::query()->create([
        'lst_slug' => Str::slug('ui-resort-'.Str::random(6)), 'lst_name' => 'UI Resort', 'lst_category' => 'accommodation',
        'lst_municipality' => $objMunicipality->mun_name, 'mun_id' => $objMunicipality->mun_id, 'lst_barangay' => 'Poblacion', 'lst_status' => 'PUBLISHED',
    ]);
    $objReport = MonthlyArrivalReport::query()->create([
        'lst_id' => $objListing->lst_id, 'mun_id' => $objMunicipality->mun_id, 'mar_period_month' => '2026-09-01',
        'mar_submission_source' => ReportSubmissionSource::Digital, 'mar_status' => MonthlyReportStatus::ForReview,
        'mar_party_male' => 3, 'mar_party_female' => 2, 'mar_total_visitors' => 5,
        'mar_submitted_by' => User::factory()->create()->usr_id, 'mar_submitted_at' => now(),
    ]);

    $strPage = test()->actingAs($objLgu)->get(route('lgu.monthlyReports.show', $objReport))->assertOk()->getContent();

    expect($strPage)->toMatch('/data-modal-open="return-report-modal" class="btn-warning[^"]*"/');
    expect($strPage)->toMatch('/form="return-report-form" class="btn-warning bg-warning-bg[^"]*"/');
    expect($strPage)->not->toMatch('/form="return-report-form" class="[^"]*bg-danger/');
    // The shared confirm dialog starts in the primary colour.
    expect($strPage)->toMatch('/data-confirm-button class="rounded-sm bg-primary-700/');
});
