<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Current weather and sunrise for the province's 11 municipalities
 * from the free Open-Meteo API (no key), fetched in ONE batch request and
 * cached. A failed or slow call never raises an error: the last good batch
 * (kept for a few hours) is used, and when there is none the caller gets
 * null so the landing page can hide the weather chip.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Services;

use App\Models\Announcement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WeatherService
{
    private const API_URL = 'https://api.open-meteo.com/v1/forecast';

    private const FRESH_KEY = 'weather.batch';

    private const BACKUP_KEY = 'weather.batch.backup';

    private const RETRY_KEY = 'weather.batch.retry';

    private const LOCK_KEY = 'weather.batch.lock';

    /**
     * The weather for every configured municipality, or null when no usable
     * data exists (API down and no batch newer than the stale limit).
     * At most one API call is made per cache window: concurrent requests wait
     * on a lock instead of calling again, and a failed call is not retried
     * until the retry window has passed.
     *
     * @return ?array{updatedAt: string, defaultLocation: string, locations: array<int, array<string, mixed>>}
     */
    public function batch(): ?array
    {
        $arrBatch = $this->_cachedBatch();

        return $arrBatch === null ? null : $this->_withAdvisoryNote($arrBatch);
    }

    /**
     * An active advisory that affects water activities replaces every
     * municipality's suitability note (first match, ahead of the weather
     * rules). Applied after the cache, so it starts and ends on time.
     *
     * @param  array<string, mixed>  $arrBatch
     * @return array<string, mixed>
     */
    private function _withAdvisoryNote(array $arrBatch): array
    {
        if (! Announcement::isWaterActivitySuspended()) {
            return $arrBatch;
        }

        $strNote = (string) config('tourism_directory.weather.water_advisory_note');
        $arrBatch['locations'] = array_map(
            fn (array $arrLocation) => ['note' => $strNote, 'noteTone' => 'warning'] + $arrLocation,
            $arrBatch['locations'] ?? [],
        );

        return $arrBatch;
    }

    /**
     * The cached batch (see batch()), before any advisory is applied.
     *
     * @return ?array<string, mixed>
     */
    private function _cachedBatch(): ?array
    {
        $arrFresh = Cache::get(self::FRESH_KEY);

        if (is_array($arrFresh)) {
            return $arrFresh;
        }

        if (Cache::has(self::RETRY_KEY)) {
            return $this->_backup();
        }

        $objLock = Cache::lock(self::LOCK_KEY, 10);

        if (! $objLock->get()) {
            return $this->_backup();
        }

        try {
            // Another request may have refilled the cache while this one waited.
            $arrFresh = Cache::get(self::FRESH_KEY);

            if (is_array($arrFresh)) {
                return $arrFresh;
            }

            $arrBatch = $this->_fetchBatch();

            if ($arrBatch === null) {
                Cache::put(self::RETRY_KEY, true, now()->addMinutes((int) config('tourism_directory.weather.failure_retry_minutes')));

                return $this->_backup();
            }

            Cache::put(self::FRESH_KEY, $arrBatch, now()->addMinutes((int) config('tourism_directory.weather.cache_minutes')));
            Cache::put(self::BACKUP_KEY, $arrBatch, now()->addHours((int) config('tourism_directory.weather.stale_hours')));

            return $arrBatch;
        } finally {
            $objLock->release();
        }
    }

    /**
     * The last good batch, still inside the stale limit (the cache entry
     * itself expires then), or null.
     *
     * @return ?array<string, mixed>
     */
    private function _backup(): ?array
    {
        $arrBackup = Cache::get(self::BACKUP_KEY);

        return is_array($arrBackup) ? $arrBackup : null;
    }

    /**
     * One Open-Meteo call for all places (comma-separated coordinates, always
     * in config order). Only the fixed coordinates are sent. Returns null on
     * any failure or an incomplete response.
     *
     * @return ?array{updatedAt: string, defaultLocation: string, locations: array<int, array<string, mixed>>}
     */
    private function _fetchBatch(): ?array
    {
        $arrConfigured = config('tourism_directory.weather.locations');
        $strTimezone = (string) config('tourism_directory.weather.timezone');

        try {
            $objResponse = Http::timeout((int) config('tourism_directory.weather.timeout_seconds'))
                ->acceptJson()
                ->get(self::API_URL, [
                    'latitude' => implode(',', array_column($arrConfigured, 'latitude')),
                    'longitude' => implode(',', array_column($arrConfigured, 'longitude')),
                    'current' => 'temperature_2m,relative_humidity_2m,wind_speed_10m,weather_code',
                    'daily' => 'sunrise',
                    'forecast_days' => 1,
                    'timezone' => $strTimezone,
                ]);

            $arrResults = $objResponse->successful() ? $objResponse->json() : null;
        } catch (Throwable $objError) {
            return null;
        }

        if (! is_array($arrResults) || ! array_is_list($arrResults) || count($arrResults) !== count($arrConfigured)) {
            return null;
        }

        $arrLocations = [];
        $intIndex = 0;

        foreach ($arrConfigured as $strKey => $arrPlace) {
            $arrCurrent = $arrResults[$intIndex]['current'] ?? null;
            $strSunrise = $arrResults[$intIndex]['daily']['sunrise'][0] ?? null;
            $intIndex++;

            $blnIsComplete = is_array($arrCurrent)
                && is_numeric($arrCurrent['temperature_2m'] ?? null)
                && is_numeric($arrCurrent['relative_humidity_2m'] ?? null)
                && is_numeric($arrCurrent['wind_speed_10m'] ?? null)
                && is_numeric($arrCurrent['weather_code'] ?? null)
                && is_string($strSunrise);

            if (! $blnIsComplete) {
                return null;
            }

            $arrLocations[] = [
                'key' => $strKey,
                'name' => $arrPlace['name'],
                'shortName' => Str::after($arrPlace['name'], 'City of '),
                'temperature' => (int) round($arrCurrent['temperature_2m']),
                'humidity' => (int) round($arrCurrent['relative_humidity_2m']),
                'windSpeed' => (int) round($arrCurrent['wind_speed_10m']),
                // Open-Meteo returns the sunrise already in the requested timezone.
                'sunrise' => Carbon::parse($strSunrise, $strTimezone)->format('g:i A'),
                'note' => $this->suitabilityNote((int) $arrCurrent['weather_code'], (int) round($arrCurrent['wind_speed_10m'])),
            ] + $this->describeCode((int) $arrCurrent['weather_code']);
        }

        return [
            'updatedAt' => now($strTimezone)->format('g:i A'),
            'defaultLocation' => (string) config('tourism_directory.weather.default_location'),
            'locations' => $arrLocations,
        ];
    }

    /**
     * The short suitability note for the weather chip, or null when no rule
     * matches (the chip then shows no note at all). The rules and wording are
     * in config('tourism_directory.weather.notes'); the first match wins:
     * storm or heavy rain, strong wind, light rain, cloudy, fair and calm.
     */
    public function suitabilityNote(int $intCode, int $intWindSpeed): ?string
    {
        $arrRules = config('tourism_directory.weather.notes');
        $arrMessages = $arrRules['messages'];

        return match (true) {
            $intCode >= $arrRules['storm_min_code'], in_array($intCode, $arrRules['heavy_rain_codes'], true) => $arrMessages['storm'],
            $intWindSpeed >= $arrRules['strong_wind_kmh'] => $arrMessages['strong_wind'],
            in_array($intCode, $arrRules['light_rain_codes'], true) => $arrMessages['light_rain'],
            in_array($intCode, $arrRules['cloudy_codes'], true) => $arrMessages['cloudy'],
            in_array($intCode, $arrRules['fair_codes'], true) && $intWindSpeed < $arrRules['calm_wind_kmh'] => $arrMessages['fair'],
            default => null,
        };
    }

    /**
     * Turns a WMO weather code into a label, Tabler icon and a travel tip.
     *
     * @return array{label: string, icon: string, tip: string}
     */
    public function describeCode(int $intCode): array
    {
        return match (true) {
            $intCode === 0 => ['label' => 'Clear', 'icon' => 'ti-sun', 'tip' => 'Clear skies — ideal for beaches, viewpoints, and island trips.'],
            $intCode === 1 => ['label' => 'Mainly Clear', 'icon' => 'ti-sun', 'tip' => 'Clear skies — ideal for beaches, viewpoints, and island trips.'],
            $intCode === 2 => ['label' => 'Partly Cloudy', 'icon' => 'ti-cloud', 'tip' => 'Mild weather — great for outdoor sightseeing and waterfalls.'],
            $intCode === 3 => ['label' => 'Overcast', 'icon' => 'ti-cloud', 'tip' => 'Mild weather — great for outdoor sightseeing and waterfalls.'],
            in_array($intCode, [45, 48], true) => ['label' => 'Foggy', 'icon' => 'ti-mist', 'tip' => 'Reduced visibility — take extra care on mountain and coastal roads.'],
            ($intCode >= 51 && $intCode <= 57) => ['label' => 'Drizzle', 'icon' => 'ti-cloud-rain', 'tip' => 'Passing showers — bring light rain gear and check trail conditions.'],
            ($intCode >= 61 && $intCode <= 65) => ['label' => 'Rain', 'icon' => 'ti-cloud-rain', 'tip' => 'Passing showers — bring light rain gear and check trail conditions.'],
            ($intCode >= 80 && $intCode <= 82) => ['label' => 'Rain Showers', 'icon' => 'ti-cloud-rain', 'tip' => 'Passing showers — bring light rain gear and check trail conditions.'],
            $intCode >= 95 => ['label' => 'Thunderstorm', 'icon' => 'ti-cloud-storm', 'tip' => 'Storm advisory — prioritize indoor spots and monitor local alerts.'],
            default => ['label' => 'Changing Weather', 'icon' => 'ti-cloud', 'tip' => 'Conditions are changing — check local updates before heading out.'],
        };
    }
}
