<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Daily job that puts a bell notification in front of every
 * establishment (report to its LGU) and every LGU user (municipal report to
 * the PTO) whose last-month report is almost due (3 days before the 15th),
 * due, or overdue. Each stage notifies once (overdue: once a week).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\MonthlyReportReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendMonthlyReportReminders extends Command
{
    protected $signature = 'reports:send-reminders';

    protected $description = 'Notify establishments whose monthly report is almost due, due, or overdue';

    public function handle(): int
    {
        $dtmToday = CarbonImmutable::now();
        $intSent = 0;

        User::query()
            ->where('usr_role', UserRole::Establishment)
            ->whereNotNull('lst_id')
            ->with('establishment')
            ->each(function (User $objUser) use ($dtmToday, &$intSent) {
                if (! $objUser->establishment) {
                    return;
                }

                $arrReminder = MonthlyReportReminder::forListing($objUser->establishment, $dtmToday);

                if ($arrReminder && $this->_notifyOnce($objUser, $arrReminder, $dtmToday, 'your LGU', route('establishment.arrivals.monthly', ['year' => $arrReminder['period']->year, 'tab' => 'records']))) {
                    $intSent++;
                }
            });

        // LGU users: the municipal report is due to the PTO on the same 15th.
        User::query()
            ->where('usr_role', UserRole::Lgu)
            ->whereNotNull('mun_id')
            ->each(function (User $objUser) use ($dtmToday, &$intSent) {
                $arrReminder = MonthlyReportReminder::forMunicipality($objUser->mun_id, $dtmToday);

                if (! $arrReminder) {
                    return;
                }

                $strUrl = route('lgu.monthlyReports.municipal.show', $arrReminder['period']->format('Y-m'));

                if ($this->_notifyOnce($objUser, $arrReminder, $dtmToday, 'the PTO', $strUrl)) {
                    $intSent++;
                }
            });

        $this->info("Sent {$intSent} reminder(s).");

        return self::SUCCESS;
    }

    /**
     * Sends one reminder bell notification unless the same stage was
     * already sent (overdue repeats weekly). True when one was sent.
     *
     * @param  array{stage: string, period: CarbonImmutable, due: CarbonImmutable, daysLeft: int}  $arrReminder
     */
    private function _notifyOnce(User $objUser, array $arrReminder, CarbonImmutable $dtmToday, string $strRecipient, string $strUrl): bool
    {
        $strMonth = $arrReminder['period']->format('F Y');
        $strDedupe = 'report-reminder:'.$arrReminder['period']->format('Y-m').':'.$arrReminder['stage']
            .($arrReminder['stage'] === 'overdue' ? ':'.$dtmToday->format('o-W') : '');

        if ($objUser->notifications()->where('data', 'like', '%"dedupe":"'.$strDedupe.'"%')->exists()) {
            return false;
        }

        $strMessage = match ($arrReminder['stage']) {
            'upcoming' => "Reminder: the {$strMonth} report is due on {$arrReminder['due']->format('F j')} — send it to {$strRecipient}.",
            'due' => "The {$strMonth} report is due today. Please send it to {$strRecipient}.",
            default => "The {$strMonth} report is overdue. Please send it to {$strRecipient} now.",
        };

        $objUser->notify(new SystemNotice(
            'report-reminder',
            $strMessage,
            $strUrl,
            'ti-alert-triangle',
            ['dedupe' => $strDedupe],
        ));

        return true;
    }
}
