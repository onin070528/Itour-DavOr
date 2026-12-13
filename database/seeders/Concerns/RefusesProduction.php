<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Shared production guard for the seeders that write demo data.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders\Concerns;

trait RefusesProduction
{
    /**
     * Whether this seeder must stop because the application runs in
     * production, unless ALLOW_DEMO_SEEDING=true is set. Demo accounts, listings, arrivals, and reports are never
     * written to a production database; the seeder says so on the console
     * and returns without writing anything.
     */
    protected function isRefusedInProduction(string $strWhat = 'demo data'): bool
    {
        if (! app()->environment('production')) {
            return false;
        }

        // Explicit opt-in for a demo or showcase deployment. Off by default,
        // so a real production database is still protected.
        if (filter_var(env('ALLOW_DEMO_SEEDING', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $this->command?->warn(class_basename(static::class).": skipped — refusing to seed {$strWhat} in production.");

        return true;
    }
}
