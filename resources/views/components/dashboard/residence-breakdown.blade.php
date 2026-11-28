{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: A monthly report's DOT Form DTA-1 place-of-residence figures
    (each group's Male / Female / Total) for the LGU and PTO report pages.
    A figure that wasn't recorded shows "—", never zero. Renders nothing
    for a report without residence figures.
    Props: report (MonthlyArrivalReport)
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@props(['report'])

@if ($report->hasResidenceBreakdown())
    <div class="mt-5 overflow-x-auto border-t border-sand-200 pt-5">
        <h3 class="font-display text-sm font-bold text-sand-900">Place of Residence (DOT Form DTA-1)</h3>
        <table class="mt-3 w-full min-w-[480px] border-collapse text-sm">
            <thead>
                <tr class="border-b border-sand-200 bg-sand-50 text-left text-xs font-semibold tracking-wide text-sand-500 uppercase">
                    <th class="px-4 py-2.5">Residence</th>
                    <th class="px-4 py-2.5 text-right">Male</th>
                    <th class="px-4 py-2.5 text-right">Female</th>
                    <th class="px-4 py-2.5 text-right">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-sand-100">
                @foreach (\App\Enums\ArrivalResidence::cases() as $objResidence)
                    <tr>
                        <td class="px-4 py-2.5 text-sand-700">{{ $objResidence->label($report->municipality?->mun_name) }}</td>
                        @foreach (['male', 'female', 'total'] as $strPart)
                            @php($mixValue = $report->{$objResidence->reportColumn($strPart)})
                            <td class="px-4 py-2.5 text-right text-sand-800">{{ $mixValue === null ? '—' : number_format($mixValue) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="mt-2 text-xs text-sand-500">"—" means the figure was not recorded (not zero).</p>
    </div>
@endif
