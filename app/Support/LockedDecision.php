<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Runs a workflow decision (verify, return, approve, submit...)
 * on a row-locked fresh copy of the record, inside one transaction, only
 * if the decision is still allowed under that lock. Two people deciding at
 * the same time, or a page left open after someone else decided, can then
 * never overwrite a newer decision: the second one changes nothing and the
 * caller shows a friendly "already handled" message instead.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The same shape as ListingPublishWorkflow::_transition(), for records
 * outside the listing workflow. Authorization of WHO may act (role,
 * ownership, municipality) stays with the caller and is checked before
 * this runs: a refusal there is a genuine 403. This only re-checks WHETHER
 * the record is still in a state that allows the decision.
 */
class LockedDecision
{
    /**
     * Locks the record's row, re-reads it, and applies $fnApply when
     * $fnIsStillAllowed is true for the locked copy. Returns the locked,
     * updated copy, or NULL when the record is gone or no longer allows
     * the decision (nothing is changed then). Any exception inside
     * $fnApply rolls the whole transaction back and is re-thrown.
     *
     * @template TModel of Model
     *
     * @param  TModel  $objRecord
     * @param  Closure(TModel): bool  $fnIsStillAllowed
     * @param  Closure(TModel): void  $fnApply
     * @return TModel|null
     */
    public static function run(Model $objRecord, Closure $fnIsStillAllowed, Closure $fnApply): ?Model
    {
        return DB::transaction(function () use ($objRecord, $fnIsStillAllowed, $fnApply): ?Model {
            $objLocked = $objRecord->newQuery()->lockForUpdate()->find($objRecord->getKey());

            if ($objLocked === null || ! $fnIsStillAllowed($objLocked)) {
                return null;
            }

            $fnApply($objLocked);

            return $objLocked;
        });
    } // end run
}
