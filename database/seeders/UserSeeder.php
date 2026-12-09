<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds the demo account list used by the PTO User Management page.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\PtoMockData;
use Database\Seeders\Concerns\RefusesProduction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class UserSeeder extends Seeder
{
    use RefusesProduction;

    /**
     * Seed one full-detail sample account per authenticated role, plus the
     * rest of App\Support\PtoMockData::users()' illustrative accounts (used
     * by the User Management page) so switching that page from mock data to
     * the real `users` table isn't a step backward, demo-content-wise.
     *
     * All demo accounts use the password "password" — change these before
     * any non-local deployment.
     *
     * Every LGU account here, and the PTO account, is seeded Inactive: the
     *
     * official accounts are the tourism.*@itourdavor.gov.ph ones from
     * RbacDemoAccountSeeder, and the database allows only one active LGU
     * account per municipality (users_one_active_lgu_per_municipality_unique).
     * Inactive keeps these rows (and the report history that references
     * them) without letting them sign in.
     *
     * Create-only and never in production: an account whose email already
     * exists is left exactly as it is, so re-seeding never resets a
     * password, status, or profile that was changed after seeding.
     */
    public function run(): void
    {
        if ($this->isRefusedInProduction('demo accounts')) {
            return;
        }

        User::query()->firstOrCreate(
            ['usr_email' => 'ebautista@davaooriental.gov.ph'],
            [
                'usr_name' => 'Ma. Elena Bautista',
                'usr_password' => 'password',
                'usr_email_verified_at' => now(),
                'usr_role' => UserRole::PtoAdministrator,
                'usr_organization_name' => 'Provincial Tourism Office',
                'usr_organization_subtitle' => 'Province of Davao Oriental',
                'usr_status' => 'Inactive',
                'usr_last_login_at' => Carbon::parse('2026-08-22'),
            ]
        );

        User::query()->firstOrCreate(
            ['usr_email' => 'adizon@mati.gov.ph'],
            [
                'usr_name' => 'Arnel Dizon',
                'usr_password' => 'password',
                'usr_email_verified_at' => now(),
                'usr_role' => UserRole::Lgu,
                'usr_organization_name' => 'Mati City Tourism Office',
                'usr_organization_subtitle' => 'City of Mati',
                'usr_status' => 'Inactive',
                'usr_last_login_at' => Carbon::parse('2026-08-22'),
            ]
        );

        User::query()->firstOrCreate(
            ['usr_email' => 'frontdesk@botanikaresort.ph'],
            [
                'usr_name' => 'Front Desk Account',
                'usr_password' => 'password',
                'usr_email_verified_at' => now(),
                'usr_role' => UserRole::Establishment,
                'usr_organization_name' => 'Botanika Nature Resort',
                'usr_organization_subtitle' => 'Brgy. Dahican, City of Mati',
                'usr_status' => 'Active',
                'usr_last_login_at' => Carbon::parse('2026-08-21'),
            ]
        );

        // The rest of PtoMockData::seedUsers() — the 3 above already have their
        // proper long-form usr_organization_name authored by hand, so they're
        // skipped here rather than flattened to the generic mapping below.
        $arrSeededEmails = ['ebautista@davaooriental.gov.ph', 'adizon@mati.gov.ph', 'frontdesk@botanikaresort.ph'];
        $objRoleByTitle = collect(UserRole::cases())->keyBy(fn (UserRole $objRole) => $objRole->title());

        foreach (PtoMockData::seedUsers() as $arrRow) {
            if (in_array($arrRow['email'], $arrSeededEmails, true)) {
                continue;
            }

            // No independent "long-form office name" source exists for
            // these (unlike the 3 hand-authored accounts above), so
            // usr_organization_name and usr_organization_subtitle both take the
            // mock's single "assignment" value verbatim — documented in
            // Pto\UsersController as the same mapping real account creation
            // uses, not a one-off guess for seed data.
            $objRole = $objRoleByTitle[$arrRow['role']] ?? UserRole::Lgu;

            User::query()->firstOrCreate(
                ['usr_email' => $arrRow['email']],
                [
                    'usr_name' => $arrRow['name'],
                    'usr_password' => 'password',
                    'usr_email_verified_at' => now(),
                    'usr_role' => $objRole,
                    'usr_organization_name' => $arrRow['assignment'],
                    'usr_organization_subtitle' => $arrRow['assignment'],
                    'usr_status' => $objRole === UserRole::Lgu ? 'Inactive' : $arrRow['status'],
                    'usr_last_login_at' => Carbon::parse($arrRow['lastActive']),
                ]
            );
        }
    }
}
