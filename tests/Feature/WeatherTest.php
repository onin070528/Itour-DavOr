<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Tests — the landing page weather chip's data: one batched
 * Open-Meteo call for all 11 municipalities, mapped labels and sunrise in
 * Philippine time, 30-minute caching, the 3-hour stale limit, and the "no
 * data" answer that makes the page hide the chip.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Services\WeatherService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

function fakeOpenMeteoBatch(int $intCode = 0): void
{
    $intPlaces = count(config('tourism_directory.weather.locations'));
    $arrOne = [
        'current' => ['temperature_2m' => 31.4, 'relative_humidity_2m' => 72, 'wind_speed_10m' => 9.6, 'weather_code' => $intCode],
        'daily' => ['sunrise' => ['2026-11-29T05:31']],
    ];

    Http::fake(['api.open-meteo.com/*' => Http::response(array_fill(0, $intPlaces, $arrOne))]);
}

it('returns one batch for all 11 municipalities with sunrise in Manila time', function () {
    fakeOpenMeteoBatch(0);

    $arrData = $this->getJson(route('weather.index'))->assertOk()->json();

    expect($arrData['available'])->toBeTrue()
        ->and($arrData['locations'])->toHaveCount(11)
        ->and($arrData['defaultLocation'])->toBe('mati')
        ->and($arrData['updatedAt'])->toMatch('/^\d{1,2}:\d{2} (AM|PM)$/')
        ->and($arrData['locations'][8])->toMatchArray([
            'key' => 'mati',
            'name' => 'City of Mati',
            'shortName' => 'Mati',
            'temperature' => 31,
            'humidity' => 72,
            'windSpeed' => 10,
            'sunrise' => '5:31 AM',
            'label' => 'Clear',
            'note' => 'Good for beaches',
        ]);

    Http::assertSentCount(1);
    Http::assertSent(fn ($objRequest) => str_contains($objRequest['latitude'], ',') && $objRequest['timezone'] === 'Asia/Manila');
});

it('lists the municipalities alphabetically with the City of Mati under M', function () {
    $arrNames = array_column(config('tourism_directory.weather.locations'), 'name');

    expect($arrNames)->toHaveCount(11)
        ->and($arrNames[0])->toBe('Baganga')
        ->and($arrNames[8])->toBe('City of Mati')
        ->and($arrNames[10])->toBe('Tarragona');
});

it('maps weather codes to labels and tips', function () {
    $objService = app(WeatherService::class);

    expect($objService->describeCode(2)['label'])->toBe('Partly Cloudy')
        ->and($objService->describeCode(81)['label'])->toBe('Rain Showers')
        ->and($objService->describeCode(96)['tip'])->toContain('Storm advisory');
});

it('picks the suitability note by the first matching rule', function (int $intCode, int $intWind, ?string $strExpected) {
    expect(app(WeatherService::class)->suitabilityNote($intCode, $intWind))->toBe($strExpected);
})->with([
    'thunderstorm' => [95, 5, 'Not ideal for outdoor trips'],
    'thunderstorm beats strong wind' => [96, 40, 'Not ideal for outdoor trips'],
    'heavy rain' => [65, 5, 'Not ideal for outdoor trips'],
    'violent showers' => [82, 5, 'Not ideal for outdoor trips'],
    'strong wind on a clear day' => [0, 30, 'Not ideal for island trips'],
    'strong wind beats light rain' => [61, 35, 'Not ideal for island trips'],
    'drizzle' => [51, 10, 'Better for indoor spots'],
    'light rain' => [61, 10, 'Better for indoor spots'],
    'rain showers' => [80, 10, 'Better for indoor spots'],
    'overcast' => [3, 10, 'Good for sightseeing'],
    'overcast with a breeze' => [3, 25, 'Good for sightseeing'],
    'clear and calm' => [0, 10, 'Good for beaches'],
    'partly cloudy and calm' => [2, 19, 'Good for beaches'],
    'clear but breezy (20-29 km/h)' => [0, 20, null],
    'fog' => [45, 5, null],
    'unknown code' => [99 - 20, 5, null],
]);

it('calls the API only once per cache window', function () {
    fakeOpenMeteoBatch(2);

    $this->getJson(route('weather.index'))->assertOk();
    $this->getJson(route('weather.index'))->assertOk();
    $this->getJson(route('weather.index'))->assertOk();

    Http::assertSentCount(1);
});

it('says no weather is available when the API fails and nothing is cached', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    $this->getJson(route('weather.index'))->assertOk()->assertExactJson(['available' => false]);
});

it('does not retry a failed call right away', function () {
    $intCalls = 0;
    Http::fake(function () use (&$intCalls) {
        $intCalls++;

        throw new ConnectionException('timeout');
    });

    $this->getJson(route('weather.index'));
    $this->getJson(route('weather.index'));

    expect($intCalls)->toBe(1);
});

it('keeps using the last good batch for three hours, then hides the chip', function () {
    fakeOpenMeteoBatch(0);
    $this->getJson(route('weather.index'))->assertJson(['available' => true]);

    // Cache window over, API now down: the backup is still served.
    Cache::forget('weather.batch');
    Http::fake(fn () => throw new ConnectionException('timeout'));
    $this->getJson(route('weather.index'))->assertJson(['available' => true]);

    // Past the 3-hour stale limit the backup is gone.
    Cache::forget('weather.batch.backup');
    Cache::forget('weather.batch.retry');
    $this->getJson(route('weather.index'))->assertExactJson(['available' => false]);
});

it('treats an incomplete API answer as a failure', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response([['current' => ['temperature_2m' => 30]]])]);

    $this->getJson(route('weather.index'))->assertExactJson(['available' => false]);
});

it('puts the chip above the hero headline and no weather card at the bottom', function () {
    $strHtml = $this->get(route('home'))->assertOk()->getContent();

    expect($strHtml)->toContain('data-weather-chip')
        ->and(strpos($strHtml, 'data-weather-chip'))->toBeLessThan(strpos($strHtml, 'Where the Philippines'))
        ->and($strHtml)->not->toContain('data-weather-card');
});
