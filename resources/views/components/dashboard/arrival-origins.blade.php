{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Read-only list of an arrival's specific origins from the Group
    Breakdown (Arrival::originDetails()): residence group, province or
    country, Male / Female when given, the total, and "gender not
    specified" when the split was unknown. Used in the establishment's
    arrival details modal and, compact, in the LGU and PTO "Underlying
    Arrivals" tables. Renders nothing (or "—" when compact) for a record
    saved before origin details existed — its DTA-1 figures still show
    where they always did. Values are escaped Blade output only.
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['arrival', 'municipalityName' => null, 'compact' => false])

@php
    $origins = $arrival->originDetails();
    $countText = fn ($value) => $value === null ? 'not specified' : number_format($value);
    // No Male and no Female given: shown as gender not specified, like a total-only row.
    $isSexUnknown = fn (array $origin) => $origin['gender_unknown'] || ($origin['male'] === null && $origin['female'] === null);
    $rowLabel = function (array $origin) use ($municipalityName, $compact) {
        $bucket = \App\Enums\ArrivalResidence::from($origin['bucket']);

        if (! \App\Support\ArrivalOrigins::hasNamedOrigins($bucket)) {
            return $bucket->label($compact ? null : $municipalityName);
        }

        return $origin['name'] ?? ($bucket === \App\Enums\ArrivalResidence::ForeignCountry ? 'Country not specified' : 'Province not specified');
    };
@endphp

@if ($compact)
    @if ($origins === [])
        <span class="text-sand-400">—</span>
    @else
        <ul class="flex flex-col gap-0.5 text-xs">
            @foreach ($origins as $origin)
                <li>
                    <span class="font-semibold text-sand-800">{{ $rowLabel($origin) }}</span>
                    {{ $origin['total'] === null ? '(count not specified)' : number_format($origin['total']) }}
                    @if ($origin['total'] !== null)
                        <span class="text-sand-500">
                            @if ($isSexUnknown($origin))
                                (gender not specified)
                            @else
                                ({{ $origin['male'] ?? '?' }} M / {{ $origin['female'] ?? '?' }} F)
                            @endif
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@elseif ($origins !== [])
    <div {{ $attributes->merge(['class' => 'mt-3']) }}>
        <h4 class="text-xs font-semibold text-sand-600">Specific origins</h4>
        <ul class="mt-1.5 flex flex-col divide-y divide-sand-100 rounded-sm border border-sand-200 text-xs">
            @foreach ($origins as $origin)
                <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 px-3 py-2">
                    <span class="min-w-0">
                        <span class="font-semibold text-sand-900">{{ $rowLabel($origin) }}</span>
                        @if (\App\Support\ArrivalOrigins::hasNamedOrigins(\App\Enums\ArrivalResidence::from($origin['bucket'])))
                            <span class="block text-sand-500">{{ \App\Enums\ArrivalResidence::from($origin['bucket'])->label() }}</span>
                        @endif
                    </span>
                    <span class="text-right text-sand-700">
                        @if ($isSexUnknown($origin))
                            Gender not specified ·
                        @else
                            Male {{ $countText($origin['male']) }} · Female {{ $countText($origin['female']) }} ·
                        @endif
                        <span class="font-semibold text-sand-900">Total {{ $countText($origin['total']) }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
