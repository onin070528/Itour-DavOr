<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Authorization for the landing page "Things to do" activities —
 * PTO Administrators only. The public section itself is ungated.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\User;

class ActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->usr_role === UserRole::PtoAdministrator;
    }

    public function create(User $user): bool
    {
        return $user->usr_role === UserRole::PtoAdministrator;
    }

    public function update(User $user, Activity $activity): bool
    {
        return $user->usr_role === UserRole::PtoAdministrator;
    }

    public function delete(User $user, Activity $activity): bool
    {
        return $user->usr_role === UserRole::PtoAdministrator;
    }
}
