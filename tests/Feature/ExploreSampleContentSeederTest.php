<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — ExploreSampleContentSeeder: SAMPLE-labelled published
 * events and tips with no creator and no operation log entry, idempotent,
 * not wired into DatabaseSeeder, and refused in production.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Models\Municipality;
use App\Models\OperationLog;
use App\Models\TourismEvent;
use App\Models\TravelTip;
use Database\Seeders\ExploreSampleContentSeeder;
use Database\Seeders\MunicipalitySeeder;

test('the sample seeder adds SAMPLE-labelled published events and tips, credited to no one and not logged', function () {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(ExploreSampleContentSeeder::class);

    $colEvents = TourismEvent::query()->get();
    $colTips = TravelTip::query()->orderBy('tip_sort_order')->get();

    expect($colEvents)->toHaveCount(3)->and($colTips)->toHaveCount(4);
    expect($colEvents->every(fn (TourismEvent $objEvent) => str_starts_with($objEvent->evt_title, 'SAMPLE ')
        && $objEvent->evt_status === TourismEvent::STATUS_PUBLISHED
        && $objEvent->evt_created_by === null))->toBeTrue();
    expect($colTips->every(fn (TravelTip $objTip) => str_starts_with($objTip->tip_title, 'SAMPLE ')
        && $objTip->tip_is_published
        && $objTip->tip_created_by === null))->toBeTrue();
    expect($colTips->last()->tip_link_route)->toBe('hotlines');
    expect(OperationLog::query()->count())->toBe(0);

    $this->get(route('explore'))->assertOk()->assertSee('SAMPLE Ongoing Festival')->assertSee('SAMPLE Emergency hotlines');
    $this->get(route('events.index'))->assertOk()->assertSee('SAMPLE Weekend Trade Fair');
});

test('running the sample seeder twice adds nothing new and keeps edits', function () {
    $this->seed(MunicipalitySeeder::class);
    $this->seed(ExploreSampleContentSeeder::class);
    TravelTip::query()->where('tip_title', 'SAMPLE Getting here')->update(['tip_content' => 'Edited by the PTO.']);

    $this->seed(ExploreSampleContentSeeder::class);

    expect(TourismEvent::query()->count())->toBe(3)->and(TravelTip::query()->count())->toBe(4);
    expect(TravelTip::query()->where('tip_title', 'SAMPLE Getting here')->value('tip_content'))->toBe('Edited by the PTO.');
});

test('the sample seeder skips events whose municipality does not exist', function () {
    Municipality::query()->create(['mun_name' => 'Cateel', 'mun_code' => 'CATEEL']);

    $this->seed(ExploreSampleContentSeeder::class);

    expect(TourismEvent::query()->pluck('evt_title')->all())->toBe(['SAMPLE Weekend Trade Fair']);
});

test('the sample seeder is not part of DatabaseSeeder and refuses to run in production', function () {
    expect(file_get_contents(database_path('seeders/DatabaseSeeder.php')))->not->toContain('ExploreSampleContentSeeder');

    $this->app['env'] = 'production';

    try {
        expect(fn () => (new ExploreSampleContentSeeder)->run())->toThrow(RuntimeException::class);
    } finally {
        $this->app['env'] = 'testing';
    }

    expect(TourismEvent::query()->count())->toBe(0);
});
