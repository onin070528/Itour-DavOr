<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Picks the account a demo record belongs to — the active PTO,
 * the active LGU of a municipality, or a listing's establishment account —
 * so seeded data is linked to accounts people actually sign in with.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders\Concerns;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait ResolvesDemoAccounts
{
    /**
     * The PTO account demo reviews are recorded under: the first Active
     * PTO account, or the first PTO account at all when none is Active.
     */
    protected function _activePtoAccount(): ?User
    {
        return $this->_preferActive(User::query()->where('usr_role', UserRole::PtoAdministrator));
    }

    /**
     * The LGU account of one municipality: its Active account (the database
     * allows only one), or its first LGU account when none is Active.
     */
    protected function _activeLguAccount(?int $intMunicipalityId): ?User
    {
        if ($intMunicipalityId === null) {
            return null;
        }

        return $this->_preferActive(User::query()->where('usr_role', UserRole::Lgu)->where('mun_id', $intMunicipalityId));
    }

    /**
     * The establishment account linked to a listing, if it has one —
     * preferring an Active one.
     */
    protected function _establishmentAccount(int $intListingId): ?User
    {
        return $this->_preferActive(User::query()->where('usr_role', UserRole::Establishment)->where('lst_id', $intListingId));
    }

    /**
     * Whether an account is missing or Inactive — the only links a demo
     * repair may move. A link to any other account was set on purpose and
     * is left alone.
     */
    protected function _isMissingOrInactive(?User $objUser): bool
    {
        return $objUser === null || $objUser->usr_status === 'Inactive';
    }

    /**
     * The first Active account of the query, ordered by id, or the first
     * account of any status when none is Active — so a database seeded
     * without the official demo accounts still gets a link.
     */
    private function _preferActive(Builder $objQuery): ?User
    {
        $objActive = (clone $objQuery)->where('usr_status', 'Active')->orderBy('usr_id')->first();

        return $objActive ?? $objQuery->orderBy('usr_id')->first();
    }
}
