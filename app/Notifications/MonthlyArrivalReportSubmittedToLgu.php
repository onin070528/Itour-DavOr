<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: In-app notification telling the LGU users of the establishment's
 * own municipality that an establishment submitted its monthly tourist
 * arrival report for review.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Notifications;

use App\Models\Listing;
use App\Models\MonthlyArrivalReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MonthlyArrivalReportSubmittedToLgu extends Notification
{
    use Queueable;

    public function __construct(
        private readonly MonthlyArrivalReport $objReport,
        private readonly Listing $objListing,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $objNotifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $objNotifiable): array
    {
        $strPeriod = $this->objReport->mar_period_month->format('F Y');
        $strSubmittedAt = $this->objReport->mar_submitted_at?->format('M j, Y g:i A');

        return [
            'report_id' => $this->objReport->mar_id,
            'listing_id' => $this->objListing->lst_id,
            'listing_name' => $this->objListing->lst_name,
            'municipality_id' => $this->objReport->mun_id,
            'period' => $this->objReport->mar_period_month->format('Y-m'),
            'submitted_at' => $this->objReport->mar_submitted_at?->toIso8601String(),
            'message' => "Monthly report submitted: {$this->objListing->lst_name} sent its {$strPeriod} tourist arrival report for review".($strSubmittedAt ? " on {$strSubmittedAt}." : '.'),
            // Relative, so the bell only ever redirects within iTOUR.
            'url' => route('lgu.monthlyReports.show', $this->objReport, false),
        ];
    }
}
