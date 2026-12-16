<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Authorization for one establishment's arrival records — viewing,
 * editing (Manual Entry or QR Check-in edit), and QR verification
 * (approve; resubmit for an older row returned before Return for
 * Correction was removed). Establishment staff act only on their own
 * establishment's rows (lst_id), and never once that month's monthly
 * report has been submitted or verified. A QR Check-in nobody approves
 * simply stays Pending and is never counted.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Policies;

use App\Enums\ArrivalStatus;
use App\Enums\UserRole;
use App\Models\Arrival;
use App\Models\User;

class ArrivalPolicy
{
    /**
     * Own establishment only (derived server-side from the account's lst_id).
     */
    public function view(User $user, Arrival $arrival): bool
    {
        return $user->usr_role === UserRole::Establishment
            && $user->lst_id !== null
            && $arrival->lst_id === $user->lst_id;
    }

    /**
     * Manual Entries, and QR Check-ins awaiting verification, returned, or
     * already approved (a controlled correction — sends it back to Pending).
     * Legacy rows are read-only.
     */
    public function update(User $user, Arrival $arrival): bool
    {
        $blnIsEditableStatus = in_array($arrival->arr_status, [ArrivalStatus::Recorded, ArrivalStatus::Pending, ArrivalStatus::Returned, ArrivalStatus::Approved], true);

        return $this->view($user, $arrival)
            && $blnIsEditableStatus
            && ! $arrival->isPeriodLocked();
    }

    public function approve(User $user, Arrival $arrival): bool
    {
        return $this->_isUnlockedQrWithStatus($user, $arrival, ArrivalStatus::Pending)
            && ! $arrival->hasCountDiscrepancy();
    }

    public function resubmit(User $user, Arrival $arrival): bool
    {
        return $this->_isUnlockedQrWithStatus($user, $arrival, ArrivalStatus::Returned);
    }

    private function _isUnlockedQrWithStatus(User $user, Arrival $arrival, ArrivalStatus $objStatus): bool
    {
        return $this->view($user, $arrival)
            && $arrival->isQrCheckin()
            && $arrival->arr_status === $objStatus
            && ! $arrival->isPeriodLocked();
    } // end _isUnlockedQrWithStatus
}
