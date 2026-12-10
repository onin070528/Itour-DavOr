<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: PTO User Management account list (read from tbl_users) and the
 * hand-authored demo accounts that UserSeeder loads. The former hardcoded
 * dashboard, arrival, feedback, and report figures were removed on
 * 2026-12-10; every PTO page reads real data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Account data for the PTO (Provincial Tourism Office) workspace.
 *
 * users() reads the real tbl_users table for the User Management page;
 * seedUsers() is demo seed data only. The class keeps its old name so
 * existing callers (Pto\UsersController, UserSeeder) are unchanged.
 */
class PtoMockData
{
    /**
     * @return array<int, array{name: string, email: string, role: string, assignment: string, status: string, lastActive: string}>
     */
    public static function users(): array
    {
        return User::query()
            ->orderByDesc('usr_last_login_at')
            ->get()
            ->map(fn ($objUser) => [
                'id' => $objUser->usr_id,
                'name' => $objUser->usr_name,
                'email' => $objUser->usr_email,
                'role' => $objUser->usr_role->title(),
                'roleValue' => $objUser->usr_role->value,
                // Mirrors Pto\UsersController's write-side mapping: the LGU
                // role's meaningful field is usr_organization_subtitle (the
                // municipality), every other role's is usr_organization_name.
                'assignment' => $objUser->usr_role === UserRole::Lgu ? $objUser->usr_organization_subtitle : $objUser->usr_organization_name,
                'municipalityId' => $objUser->mun_id,
                'establishmentId' => $objUser->lst_id,
                'phone' => $objUser->usr_phone,
                'status' => $objUser->usr_status,
                'lastActive' => $objUser->usr_last_login_at?->toDateString() ?? $objUser->usr_created_at->toDateString(),
            ])
            ->all();
    }

    /**
     * The original, hand-authored account list — the seed data
     * database/seeders/UserSeeder.php loads into the real `tbl_users` table.
     * Not used for reads anymore (see users() above).
     *
     * @return array<int, array{name: string, email: string, role: string, assignment: string, status: string, lastActive: string}>
     */
    public static function seedUsers(): array
    {
        $arrRows = [
            ['Ma. Elena Bautista', 'ebautista@davaooriental.gov.ph', 'PTO Administrator', 'Provincial Tourism Office', 'Active', '2026-08-22'],
            ['Arnel Dizon', 'adizon@mati.gov.ph', 'LGU Tourism Personnel', 'City of Mati', 'Active', '2026-08-22'],
            ['Front Desk Account', 'frontdesk@botanikaresort.ph', 'Tourism Establishment', 'Botanika Nature Resort', 'Active', '2026-08-21'],
            ['Jonas Reyes', 'jreyes@cateel.gov.ph', 'LGU Tourism Personnel', 'Cateel', 'Active', '2026-08-20'],
            ['Front Desk Account', 'frontdesk@badjaoseafront.ph', 'Tourism Establishment', 'Badjao Seafront Restaurant', 'Active', '2026-08-19'],
            ['Liza Mangubat', 'lmangubat@baganga.gov.ph', 'LGU Tourism Personnel', 'Baganga', 'Active', '2026-08-18'],
            ['Front Desk Account', 'frontdesk@aliwagwageco.ph', 'Tourism Establishment', 'Aliwagwag Eco-Lodge', 'Active', '2026-08-16'],
            ['Reuben Castillo', 'rcastillo@govgeneroso.gov.ph', 'LGU Tourism Personnel', 'Governor Generoso', 'Inactive', '2026-06-02'],
            ['Front Desk Account', 'frontdesk@dahicansurf.ph', 'Tourism Establishment', 'Dahican Surf Guides & Tours', 'Active', '2026-08-11'],
            ['Patricia Uy', 'puy@sanisidro.gov.ph', 'LGU Tourism Personnel', 'San Isidro', 'Active', '2026-08-13'],
        ];

        return collect($arrRows)->map(fn ($arrRow) => [
            'name' => $arrRow[0],
            'email' => $arrRow[1],
            'role' => $arrRow[2],
            'assignment' => $arrRow[3],
            'status' => $arrRow[4],
            'lastActive' => $arrRow[5],
        ])->all();
    }
}
