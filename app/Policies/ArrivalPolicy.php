<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Authorization for one establishment's arrival records — viewing,
 * editing (Manual Entry edit / QR Edit on Behalf), and QR verification
 * (approve, return for correction, resubmit). Establishment staff act only
 * on their own establishment's rows (lst_id), and never once that month's
 * monthly report has been submitted or verified — except returning a
 * still-Pending (never counted) QR Check-in, which leaves the report as is.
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

    /**
     * Allowed even after the month's report was submitted or verified (a QR
     * Check-in that arrived late): a Pending registration was never
     * counted, so returning it changes no report figure. Approving it there
     * stays locked — including it is the LGU's audited report correction.
     */
    public function returnForCorrection(User $user, Arrival $arrival): bool
    {
        return $this->view($user, $arrival)
            && $arrival->isQrCheckin()
            && $arrival->arr_status === ArrivalStatus::Pending;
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
