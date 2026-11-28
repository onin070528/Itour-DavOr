{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Compact weather chip above the hero headline, with a municipality picker dropdown.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
{{-- Filled by initWeatherChip() in resources/js/weather_chip.js from
     GET /weather (WeatherService: one cached Open-Meteo batch for all 11
     municipalities). Starts as a same-size skeleton; the whole block is
     removed when no weather data is available. --}}
<div data-weather-chip data-weather-url="{{ route('weather.index') }}" class="relative mb-4 flex justify-center">
    <div data-weather-skeleton class="h-9 w-72 max-w-full animate-pulse rounded-full border border-primary-300/40 bg-primary-900/85" aria-hidden="true"></div>

    <button
        type="button"
        data-weather-button
        hidden
        aria-haspopup="listbox"
        aria-expanded="false"
        aria-controls="weather-listbox"
        class="inline-flex h-9 max-w-full items-center gap-2 rounded-full border border-primary-300/40 bg-primary-900/85 px-3.5 text-[13px] font-medium whitespace-nowrap text-sand-0 transition-colors hover:bg-primary-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-500 sm:text-sm"
    >
        <i data-weather-icon class="ti ti-cloud text-base text-accent-300" role="img" aria-label="Weather"></i>
        <span class="font-semibold"><span data-weather-temperature>--</span>°C</span>
        <span class="hidden sm:inline" aria-hidden="true">in</span>
        <span class="sm:hidden" aria-hidden="true">·</span>
        <span data-weather-place class="min-w-0 truncate"></span>
        <span data-weather-note-separator aria-hidden="true">·</span>
        <span data-weather-note></span>
        <span class="hidden sm:inline" aria-hidden="true">·</span>
        <span class="hidden sm:inline">Sunrise <span data-weather-sunrise></span></span>
        <i class="ti ti-chevron-down text-sm text-white/70" aria-hidden="true"></i>
    </button>

    {{-- Below `sm` the panel is a bottom sheet (backdrop + close button);
         from `sm` up it hangs under the chip, centered. --}}
    <div data-weather-backdrop hidden class="fixed inset-0 z-40 bg-black/50 sm:hidden"></div>
    <div
        data-weather-panel
        hidden
        class="fixed inset-x-0 bottom-0 z-50 rounded-t-2xl border border-primary-300/40 bg-primary-900 text-left text-sand-0 shadow-2xl sm:absolute sm:inset-x-auto sm:top-full sm:bottom-auto sm:left-1/2 sm:mt-2 sm:w-80 sm:max-h-none sm:-translate-x-1/2 sm:overflow-visible sm:rounded-xl"
    >
        <div class="flex items-start justify-between gap-3 border-b border-white/15 px-4 py-3">
            <div class="min-w-0">
                <p data-weather-detail-name class="font-display text-base font-bold"></p>
                <p class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-white/80">
                    <span class="inline-flex items-center gap-1"><i class="ti ti-droplet" aria-hidden="true"></i><span>Humidity <span data-weather-detail-humidity></span></span></span>
                    <span class="inline-flex items-center gap-1"><i class="ti ti-wind" aria-hidden="true"></i><span>Wind <span data-weather-detail-wind></span></span></span>
                </p>
            </div>
            <button type="button" data-weather-close class="-mr-1 rounded-sm p-1 text-white/80 hover:text-white sm:hidden" aria-label="Close weather">
                <i class="ti ti-x text-lg" aria-hidden="true"></i>
            </button>
        </div>

        <ul id="weather-listbox" data-weather-list role="listbox" tabindex="-1" aria-label="Choose a municipality" class="py-1 focus:outline-none"></ul>

        <p data-weather-updated class="border-t border-white/15 px-4 py-2 text-[11px] text-white/70"></p>
    </div>
</div>
