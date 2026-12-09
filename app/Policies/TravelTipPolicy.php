<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: RBAC policy for the Explore "Know before you go" travel tips —
 * managed by the PTO only.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TravelTip;
use App\Models\User;

class TravelTipPolicy
{
    public function viewAny(User $objUser): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    public function create(User $objUser): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    public function update(User $objUser, TravelTip $objTip): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    public function delete(User $objUser, TravelTip $objTip): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }
}
