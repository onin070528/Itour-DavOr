<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — demo data is linked to the accounts people sign in with:
 * the report seeders prefer active accounts, DemoAccountLinkSeeder moves
 * older demo rows off Inactive accounts, logs each change as a system
 * action, and changes nothing on a second run.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Enums\ReportSubmissionSource;
use App\Models\Arrival;
use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use App\Models\MunicipalReport;
use App\Models\OperationLog;
use App\Models\User;
use Database\Seeders\ArrivalSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DemoAccountLinkSeeder;
use Database\Seeders\DemoMonthlyReportSeeder;
use Database\Seeders\ListingSeeder;
use Database\Seeders\MunicipalitySeeder;
use Database\Seeders\MunicipalReportSeeder;
use Database\Seeders\RbacDemoAccountSeeder;
use Database\Seeders\RbacScopeBackfillSeeder;
use Database\Seeders\UserSeeder;

/**
 * Seeds the demo data the way it was seeded before the official accounts
 * existed, so every report is linked to the legacy Inactive accounts.
 */
function demoAccountLinkSeedLegacyState(): void
{
    test()->seed(MunicipalitySeeder::class);
    test()->seed(UserSeeder::class);
    test()->seed(ListingSeeder::class);
    test()->seed(CategorySeeder::class);
    test()->seed(ArrivalSeeder::class);
    test()->seed(RbacScopeBackfillSeeder::class);
    test()->seed(DemoMonthlyReportSeeder::class);
    test()->seed(MunicipalReportSeeder::class);
}

function demoAccountLinkUser(string $strEmail): User
{
    return User::query()->where('usr_email', $strEmail)->firstOrFail();
}

test('the report seeders link demo reports to the active accounts when they exist', function () {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(UserSeeder::class);
    $this->seed(ListingSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(RbacScopeBackfillSeeder::class);
    $this->seed(RbacDemoAccountSeeder::class);
    $this->seed(DemoMonthlyReportSeeder::class);
    $this->seed(MunicipalReportSeeder::class);

    $objMatiLgu = demoAccountLinkUser('tourism.mati@itourdavor.gov.ph');
    $objPto = demoAccountLinkUser('tourism@itourdavor.gov.ph');
    $objPaperReport = MonthlyArrivalReport::query()->whereHas('listing', fn ($objQuery) => $objQuery->where('lst_slug', 'pasalubong-center'))->firstOrFail();

    expect($objPaperReport->mar_submitted_by)->toBe($objMatiLgu->usr_id)
        ->and($objPaperReport->mar_verified_by)->toBe($objMatiLgu->usr_id)
        ->and($objPaperReport->mar_submission_source)->toBe(ReportSubmissionSource::ManualPaper);

    $objApproved = MunicipalReport::query()->where('mun_id', $objMatiLgu->mun_id)->where('mrp_status', MunicipalReport::STATUS_APPROVED)->firstOrFail();

    expect($objApproved->mrp_submitted_by)->toBe($objMatiLgu->usr_id)
        ->and($objApproved->mrp_reviewed_by)->toBe($objPto->usr_id);
});

test('DemoAccountLinkSeeder moves legacy demo data onto the active accounts and logs each change as a system action', function () {
    demoAccountLinkSeedLegacyState();
    $this->seed(RbacDemoAccountSeeder::class);

    $objLegacyMati = demoAccountLinkUser('adizon@mati.gov.ph');
    $objMatiLgu = demoAccountLinkUser('tourism.mati@itourdavor.gov.ph');
    $objPto = demoAccountLinkUser('tourism@itourdavor.gov.ph');
    $objBotanikaDesk = demoAccountLinkUser('frontdesk@botanikaresort.ph');
    expect(MonthlyArrivalReport::query()->where('mar_verified_by', $objLegacyMati->usr_id)->exists())->toBeTrue();

    $this->seed(DemoAccountLinkSeeder::class);

    // No demo row stays on an Inactive account.
    $arrInactiveIds = User::query()->where('usr_status', 'Inactive')->pluck('usr_id')->all();
    expect(MonthlyArrivalReport::query()->whereIn('mar_submitted_by', $arrInactiveIds)->orWhereIn('mar_verified_by', $arrInactiveIds)->exists())->toBeFalse()
        ->and(MunicipalReport::query()->whereIn('mrp_submitted_by', $arrInactiveIds)->orWhereIn('mrp_reviewed_by', $arrInactiveIds)->exists())->toBeFalse();

    // Paper listings are encoded by their LGU; online listings keep their own account.
    $objPaperReport = MonthlyArrivalReport::query()->whereHas('listing', fn ($objQuery) => $objQuery->where('lst_slug', 'pasalubong-center'))->firstOrFail();
    $objOnlineReport = MonthlyArrivalReport::query()->where('lst_id', $objBotanikaDesk->lst_id)->firstOrFail();

    expect($objPaperReport->mar_submitted_by)->toBe($objMatiLgu->usr_id)
        ->and($objPaperReport->mar_submission_source)->toBe(ReportSubmissionSource::ManualPaper)
        ->and($objPaperReport->mar_verified_by)->toBe($objMatiLgu->usr_id)
        ->and($objOnlineReport->mar_submitted_by)->toBe($objBotanikaDesk->usr_id)
        ->and($objOnlineReport->mar_submission_source)->toBe(ReportSubmissionSource::Digital);

    // Municipal reports: LGU submitter, PTO reviewer, waiting reports keep no reviewer.
    $objApproved = MunicipalReport::query()->where('mun_id', $objMatiLgu->mun_id)->where('mrp_status', MunicipalReport::STATUS_APPROVED)->firstOrFail();
    $objWaiting = MunicipalReport::query()->where('mun_id', $objMatiLgu->mun_id)->where('mrp_status', MunicipalReport::STATUS_SUBMITTED)->firstOrFail();

    expect($objApproved->mrp_submitted_by)->toBe($objMatiLgu->usr_id)
        ->and($objApproved->mrp_reviewed_by)->toBe($objPto->usr_id)
        ->and($objWaiting->mrp_reviewed_by)->toBeNull();

    // The frozen official report names the active accounts now.
    $strSnapshot = json_encode($objApproved->mrp_frozen_snapshot);
    expect($strSnapshot)->toContain($objMatiLgu->usr_name)
        ->and($strSnapshot)->toContain($objPto->usr_name)
        ->and($strSnapshot)->not->toContain($objLegacyMati->usr_name)
        ->and($strSnapshot)->not->toContain('Ma. Elena Bautista');

    // Seeded front-desk arrivals are recorded by the resort's account.
    expect(Arrival::query()->where('lst_id', $objBotanikaDesk->lst_id)->whereNull('recorded_by')->exists())->toBeFalse();

    // The unlinked demo establishment account gets its Draft listing.
    $objAliwagwag = demoAccountLinkUser('frontdesk@aliwagwageco.ph');
    $objListing = Listing::query()->findOrFail($objAliwagwag->lst_id);
    expect($objListing->lst_status)->toBe('DRAFT')
        ->and($objListing->isPubliclyVisible())->toBeFalse()
        ->and($objAliwagwag->mun_id)->toBe($objListing->mun_id)
        ->and($objListing->lst_municipality)->toBe('Cateel');

    // Every change is a system action: no account, with the repair reason.
    $objLogs = OperationLog::query()->where('opl_reason', 'like', '%DemoAccountLinkSeeder%')->get();
    expect($objLogs)->not->toBeEmpty()
        ->and($objLogs->pluck('usr_id')->unique()->all())->toBe([null])
        ->and($objLogs->pluck('opl_entity_type')->unique()->sort()->values()->all())
        ->toBe(['arrival', 'establishment', 'monthly_arrival_report', 'municipal_report', 'user']);
});

test('re-running DemoAccountLinkSeeder changes nothing and leaves a deliberate link alone', function () {
    demoAccountLinkSeedLegacyState();
    $this->seed(RbacDemoAccountSeeder::class);
    $this->seed(DemoAccountLinkSeeder::class);

    // An administrator reassigns one report's verifier to another active account.
    $objOtherPto = demoAccountLinkUser('tourism.admin2@itourdavor.gov.ph');
    $objReport = MonthlyArrivalReport::query()->orderBy('mar_id')->firstOrFail();
    $objReport->forceFill(['mar_verified_by' => $objOtherPto->usr_id])->save();

    $arrReportsBefore = MonthlyArrivalReport::query()->orderBy('mar_id')->get()->map->getAttributes()->all();
    $arrMunicipalBefore = MunicipalReport::query()->orderBy('mrp_id')->get()->map->getAttributes()->all();
    $intLogsBefore = OperationLog::query()->count();

    $this->seed(DemoAccountLinkSeeder::class);

    expect(MonthlyArrivalReport::query()->orderBy('mar_id')->get()->map->getAttributes()->all())->toBe($arrReportsBefore)
        ->and(MunicipalReport::query()->orderBy('mrp_id')->get()->map->getAttributes()->all())->toBe($arrMunicipalBefore)
        ->and(OperationLog::query()->count())->toBe($intLogsBefore)
        ->and($objReport->fresh()->mar_verified_by)->toBe($objOtherPto->usr_id);
});
