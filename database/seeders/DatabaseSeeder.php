<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Root seeder — runs every application seeder in dependency order.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Listing;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Model events stay enabled on purpose: Listing's creating hook
     * assigns every new listing its QR check-in uuid.
     *
     * Two kinds of seeders run, in the dependency order below:
     *  - Structural (every environment): MunicipalitySeeder, CategorySeeder,
     *    RbacScopeBackfillSeeder, SentimentLexiconSeeder, FeedbackIssueLexiconSeeder,
     *    and the curated destinations of ListingSeeder.
     *  - Demo data (refused in production by Concerns\RefusesProduction):
     *    UserSeeder, ListingSeeder's establishments, ArrivalSeeder,
     *    MunicipalReportSeeder, RbacDemoAccountSeeder, DemoAccountLinkSeeder,
     *    DemoMonthlyReportSeeder, FeedbackSeeder.
     * The demo seeders and ListingSeeder are create-only, so running this
     * again never overwrites listings, accounts, arrivals, or reports edited
     * after seeding. The structural seeders keep reference data (municipality
     * names, sentiment and issue lexicons) in step with the code;
     * RbacScopeBackfillSeeder only fills empty municipality/listing links.
     *
     * CategorySeeder runs only on a first install (no categories yet). On an
     * existing database it is skipped, because it would reset category
     * settings and fill the category of any listing that has none — for
     * example a listing still waiting for LGU confirmation. Run it on its
     * own (db:seed --class=CategorySeeder) only when that is intended.
     */
    public function run(): void
    {
        $blnIsFirstCategorySetup = ! Category::query()->exists();

        $this->call(array_values(array_filter([
            MunicipalitySeeder::class,
            UserSeeder::class,
            ListingSeeder::class,
            $blnIsFirstCategorySetup ? CategorySeeder::class : null,
            ArrivalSeeder::class,
            HistoricalArrivalSeeder::class,
            RbacScopeBackfillSeeder::class,
            RbacDemoAccountSeeder::class,
            // After the accounts exist and are linked, before the demo
            // reports: links demo data to the active accounts.
            DemoAccountLinkSeeder::class,
            DemoMonthlyReportSeeder::class,
            // After DemoMonthlyReportSeeder: it consolidates the
            // establishment reports that seeder creates.
            MunicipalReportSeeder::class,
            SentimentLexiconSeeder::class,
            FeedbackIssueLexiconSeeder::class,
            FeedbackSeeder::class,
        ])));

        if (! $blnIsFirstCategorySetup) {
            $this->command?->warn('CategorySeeder: skipped — categories already exist, so existing category settings and listing categories are left unchanged.');
        }

        // WithoutModelEvents above also mutes Listing's creating hook that
        // assigns each listing its check-in uuid — fill them in here so a
        // fresh seed never leaves every QR code unusable.
        Listing::backfillMissingUuids();
    }
}
