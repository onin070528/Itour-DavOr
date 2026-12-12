<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: RBAC policy for festivals and events (tbl_events): the LGU works
 * only on its own municipality's events, the PTO on every event.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TourismEvent;
use App\Models\User;

/**
 * Who may act, by role and municipality only. Which status an action is
 * allowed from (for example the LGU editing only Draft or For Correction
 * events) is checked by App\Services\TourismEventService, so an ordinary
 * "this event was already published" refusal is a friendly message, not a
 * security denial. A false answer that ends in a 403 is recorded once by
 * SecurityLogger::forbiddenResponse() (an ordinary UI check is not logged).
 */
class TourismEventPolicy
{
    public function viewAny(User $objUser): bool
    {
        return in_array($objUser->usr_role, [UserRole::PtoAdministrator, UserRole::Lgu], true);
    }

    public function view(User $objUser, TourismEvent $objEvent): bool
    {
        return $this->_isInScope($objUser, $objEvent);
    }

    /**
     * The LGU creates events for its own municipality only; the
     * municipality is assigned server-side from the account.
     */
    public function create(User $objUser): bool
    {
        return in_array($objUser->usr_role, [UserRole::PtoAdministrator, UserRole::Lgu], true);
    }

    public function update(User $objUser, TourismEvent $objEvent): bool
    {
        return $this->_isInScope($objUser, $objEvent);
    }

    /**
     * Sending an event to the PTO for review is the LGU's step. The PTO
     * publishes its own events directly instead (decision E3).
     */
    public function submit(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::Lgu && $objEvent->mun_id === $objUser->mun_id;
    }

    /**
     * The LGU taking its own unpublished event back to Draft.
     */
    public function withdraw(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::Lgu && $objEvent->mun_id === $objUser->mun_id;
    }

    public function publish(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    public function returnForCorrection(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    /**
     * PTO only. The LGU may not archive (decision E3); a direct LGU attempt
     * is refused here and its 403 recorded by SecurityLogger::forbiddenResponse().
     */
    public function archive(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    public function restore(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    /**
     * PTO only, and only for a Draft (decision E4; checked by the service).
     */
    public function delete(User $objUser, TourismEvent $objEvent): bool
    {
        return $objUser->usr_role === UserRole::PtoAdministrator;
    }

    /**
     * PTO: every event. LGU: its own municipality's events, compared by the
     * mun_id foreign key (never a display name).
     */
    private function _isInScope(User $objUser, TourismEvent $objEvent): bool
    {
        return match ($objUser->usr_role) {
            UserRole::PtoAdministrator => true,
            UserRole::Lgu => $objUser->mun_id !== null && $objEvent->mun_id === $objUser->mun_id,
            default => false,
        };
    }
}
