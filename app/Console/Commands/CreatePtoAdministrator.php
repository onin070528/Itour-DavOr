<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Creates the first PTO Administrator account on a fresh production
 * database, where the demo account seeders are refused.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

class CreatePtoAdministrator extends Command
{
    protected $signature = 'itour:create-pto-admin';

    protected $description = 'Creates the first PTO Administrator from INITIAL_PTO_EMAIL and INITIAL_PTO_PASSWORD. Does nothing if the email already exists.';

    /**
     * Create-only: an existing account is never modified, so redeploying with
     * the variables still set cannot reset a password. The account must change
     * its password at first sign-in. The password is never printed or logged.
     */
    public function handle(): int
    {
        $strEmail = (string) env('INITIAL_PTO_EMAIL');
        $strPassword = (string) env('INITIAL_PTO_PASSWORD');

        if ($strEmail === '' || $strPassword === '') {
            $this->line('INITIAL_PTO_EMAIL / INITIAL_PTO_PASSWORD not set — skipped.');

            return self::SUCCESS;
        }

        if (strlen($strPassword) < 12) {
            $this->error('INITIAL_PTO_PASSWORD must be at least 12 characters — skipped.');

            return self::FAILURE;
        }

        $objUser = User::query()->firstOrCreate(
            ['usr_email' => $strEmail],
            [
                'usr_name' => 'PTO Administrator',
                'usr_password' => $strPassword,
                'usr_email_verified_at' => now(),
                'usr_role' => UserRole::PtoAdministrator,
                'usr_organization_name' => 'Provincial Tourism Office',
                'usr_organization_subtitle' => 'Province of Davao Oriental',
                'usr_status' => 'Active',
                'usr_must_change_password' => true,
            ]
        );

        $this->info($objUser->wasRecentlyCreated ? 'PTO administrator created.' : 'PTO administrator already exists — unchanged.');

        return self::SUCCESS;
    }
}
