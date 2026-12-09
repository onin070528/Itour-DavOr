<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Seeds the six draft "Things to do" activities (unpublished,
 * pending PTO approval) with their listing tags and our own photos.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace Database\Seeders;

use App\Enums\PhotoStatus;
use App\Models\Activity;
use App\Services\ActivityService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Run once: php artisan db:seed --class=ActivitySeeder
 *
 * Idempotent: an activity whose slug already exists is left untouched, so
 * PTO edits are never overwritten. Each photo is copied (resized to 1600px)
 * from the shared iTOUR photo library into activity-images/ under a random
 * name; the library file itself is never changed or deleted.
 */
class ActivitySeeder extends Seeder
{
    /** Folder of the shared iTOUR photo library on the public disk. */
    private const PHOTO_LIBRARY = 'itour-images';

    public function run(ActivityService $objActivities): void
    {
        $intSortOrder = 0;

        foreach ($this->_activities() as $arrActivity) {
            $intSortOrder += 10;

            if (Activity::query()->where('act_slug', $arrActivity['slug'])->exists()) {
                $this->command?->line("Skipped {$arrActivity['slug']} (already exists).");

                continue;
            }

            $strImage = $this->_copyPhoto($objActivities, $arrActivity['photo']);

            DB::transaction(function () use ($arrActivity, $strImage, $intSortOrder) {
                $objActivity = new Activity([
                    'act_name' => $arrActivity['name'],
                    'act_slug' => $arrActivity['slug'],
                    'act_summary' => $arrActivity['summary'],
                    'act_tip' => $arrActivity['tip'],
                    'act_photo_status' => PhotoStatus::Own->value,
                    'act_water_based' => $arrActivity['water'],
                    'act_sort_order' => $intSortOrder,
                ]);
                $objActivity->act_is_signature = $arrActivity['signature'];
                $objActivity->act_is_published = false;
                $objActivity->act_image = $strImage;
                $objActivity->save();

                foreach ($arrActivity['tags'] as $strTag) {
                    $objActivity->tags()->create(['atg_tag' => $strTag]);
                }
            });

            $this->command?->info("Seeded {$arrActivity['slug']} (draft)".($strImage === null ? ' without a photo' : '').'.');
        } // end foreach activity
    }

    /**
     * Copies a library photo into activity-images/, or returns null (with a
     * warning) when the file is missing.
     */
    private function _copyPhoto(ActivityService $objActivities, string $strFile): ?string
    {
        $strPath = storage_path('app/public/'.self::PHOTO_LIBRARY.'/'.$strFile);

        if (! is_file($strPath)) {
            $this->command?->warn("Photo {$strFile} was not found; the activity is seeded without a photo.");

            return null;
        }

        return $objActivities->storeImage(new UploadedFile($strPath, $strFile, null, null, true));
    }

    /**
     * The draft text (pending PTO approval), tags, and photos. All photos
     * are our own (lst_photo_status = own); no DOT-sourced photo is used.
     *
     * @return array<int, array{name: string, slug: string, summary: string, tip: ?string, tags: array<int, string>, photo: string, signature: bool, water: bool}>
     */
    private function _activities(): array
    {
        return [
            [
                'name' => "Catch the country's first sunrise",
                'slug' => 'catch-the-countrys-first-sunrise',
                'summary' => 'Pusan Point in Caraga is the easternmost point of the Philippines. Arrive before dawn for the first light over the Pacific.',
                'tip' => 'Arrive before dawn',
                'tags' => ['Sunrise'],
                'photo' => 'sunrise-point.jpg',
                'signature' => true,
                'water' => false,
            ],
            [
                'name' => 'Island hopping and beaches',
                'slug' => 'island-hopping-and-beaches',
                'summary' => 'White-sand islands and clear water around Pujada Bay and the coast of Mati.',
                'tip' => null,
                'tags' => ['Beach', 'Island', 'Protected Seascape', 'Snorkeling'],
                'photo' => 'pujada-bay.jpg',
                'signature' => false,
                'water' => true,
            ],
            [
                'name' => 'Surf and skimboard',
                'slug' => 'surf-and-skimboard',
                'summary' => 'Ride the waves at Dahican Beach, home of local skimboarders.',
                'tip' => null,
                'tags' => ['Surfing'],
                'photo' => 'dahican.jpg',
                'signature' => false,
                'water' => true,
            ],
            [
                'name' => 'Trek a UNESCO forest',
                'slug' => 'trek-a-unesco-forest',
                'summary' => 'Hike Mt. Hamiguitan, the first UNESCO World Heritage Site in Mindanao.',
                'tip' => 'Coordinate with the park office first',
                'tags' => ['Trekking', 'UNESCO'],
                'photo' => 'hamiguitan.jpg',
                'signature' => false,
                'water' => false,
            ],
            [
                'name' => 'Chase waterfalls',
                'slug' => 'chase-waterfalls',
                'summary' => 'Follow the cascades of Aliwagwag Falls in Cateel.',
                'tip' => null,
                'tags' => ['Waterfalls'],
                'photo' => 'aliwagwag.jpg',
                'signature' => false,
                'water' => false,
            ],
            [
                'name' => 'Discover Mandaya culture and heritage',
                'slug' => 'discover-mandaya-culture-and-heritage',
                'summary' => "Explore the province's indigenous heritage at the Subangan Museum and local festivals.",
                'tip' => null,
                'tags' => ['Crafts', 'Heritage', 'Museum'],
                'photo' => 'museum.jpg',
                'signature' => false,
                'water' => false,
            ],
        ];
    }
}
