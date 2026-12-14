<?php

/*
 * System     : iTOUR - Integrated Tourism Information and Monitoring System
 * Purpose    : Removes the SAMPLE travel tips and events that
 *              ExploreSampleContentSeeder adds for testing the Explore page.
 * Programmer : <name(s)>
 * Copyright  : 2026 University of Mindanao. All rights reserved.
 */

namespace App\Console\Commands;

use App\Models\TourismEvent;
use App\Models\TravelTip;
use Database\Seeders\ExploreSampleContentSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

/**
 * The counterpart of ExploreSampleContentSeeder: it removes exactly what
 * that seeder adds, matched on the "SAMPLE" title prefix the seeder puts on
 * every record it writes. Real travel tips and real events never carry that
 * prefix, so nothing an administrator authored is matched.
 *
 * The rows are deleted directly rather than through the event workflow:
 * they were written straight into the table by a seeder, never created,
 * published, or logged through the PTO screens, so there is no workflow
 * history to keep. Nothing else is touched.
 */
class RemoveSampleExploreContent extends Command
{
    use ConfirmableTrait;

    protected $signature = 'explore:remove-sample-content {--force : Skip the confirmation prompt}';

    protected $description = 'Deletes the SAMPLE travel tips and events seeded by ExploreSampleContentSeeder. Records without the SAMPLE title prefix are never touched.';

    /**
     * Lists what matches, asks once, then deletes. Safe to run again: a
     * second run finds nothing and deletes nothing.
     */
    public function handle(): int
    {
        $strPrefix = ExploreSampleContentSeeder::SAMPLE_PREFIX;
        $objTips = TravelTip::query()->where('tip_title', 'like', $strPrefix.'%')->get();
        $objEvents = TourismEvent::query()->where('evt_title', 'like', $strPrefix.'%')->get();

        if ($objTips->isEmpty() && $objEvents->isEmpty()) {
            $this->info("No {$strPrefix} travel tips or events found — nothing to remove.");

            return self::SUCCESS;
        }

        $this->line("{$strPrefix} records found in ".config('database.connections.'.config('database.default').'.database').':');

        foreach ($objTips as $objTip) {
            $this->line("  travel tip #{$objTip->tip_id}  {$objTip->tip_title}");
        }

        foreach ($objEvents as $objEvent) {
            $this->line("  event     #{$objEvent->evt_id}  {$objEvent->evt_title} ({$objEvent->evt_status})");
        }

        // Always ask, not only in production: this deletes rows. --force
        // skips the prompt for a non-interactive shell.
        if (! $this->confirmToProceed('Deleting these records', fn () => true)) {
            return self::FAILURE;
        }

        $intTips = TravelTip::query()->whereIn('tip_id', $objTips->pluck('tip_id'))->delete();
        $intEvents = TourismEvent::query()->whereIn('evt_id', $objEvents->pluck('evt_id'))->delete();

        $this->info("Removed {$intTips} sample travel tip(s) and {$intEvents} sample event(s).");

        return self::SUCCESS;
    }
}
