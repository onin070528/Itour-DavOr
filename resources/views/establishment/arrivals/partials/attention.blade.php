{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Monthly Reports "Needs Your Attention": last month's report and
    its due date, then every returned report, draft, or unprepared last month
    — each with its one next action. Shown above the year filter and tabs.
    Expects $dueMonth, $dueDate, $dueReport and $attention (rows of month,
    report, pendingQrCount) from ArrivalsController::_attentionContext().
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@use('App\Enums\MonthlyReportStatus')

<section class="mt-6 rounded-md border border-sand-200 bg-sand-0 p-5" aria-labelledby="attention-heading">
    <h2 id="attention-heading" class="font-display text-base font-bold text-sand-900">Needs Your Attention</h2>

    @if ($dueReport && ! auth()->user()->can('editDraft', $dueReport))
        <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-sand-700">
            Last month ({{ $dueMonth->format('F Y') }}):
            <x-dashboard.status-badge :tone="$dueReport->mar_status->badgeTone()">{{ $dueReport->mar_status->label() }}</x-dashboard.status-badge>
        </p>
    @endif

    @if ($attention->isEmpty())
        <p class="mt-2 flex items-center gap-2 text-sm text-success"><i class="ti ti-circle-check" aria-hidden="true"></i> Nothing to do right now.</p>
    @else
        <ul class="mt-2 divide-y divide-sand-100">
            @foreach ($attention as $row)
                @php
                    $report = $row['report'];
                    $isDue = $row['month']->isSameMonth($dueMonth);
                @endphp
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0 text-sm">
                        <p class="flex flex-wrap items-center gap-2 font-semibold text-sand-900">
                            {{ $row['month']->format('F Y') }}
                            <x-dashboard.status-badge :tone="$report?->mar_status->badgeTone() ?? 'danger'">{{ $report?->mar_status->label() ?? 'Not Submitted' }}</x-dashboard.status-badge>
                            @if ($isDue)
                                <span @class(['text-xs font-semibold', 'text-danger' => today()->greaterThan($dueDate), 'text-warning-strong' => ! today()->greaterThan($dueDate)])>
                                    {{ today()->greaterThan($dueDate) ? 'Overdue: was due' : 'Due' }} {{ $dueDate->format('F j') }}
                                </span>
                            @endif
                        </p>
                        @if ($report?->mar_status === MonthlyReportStatus::ForCorrection)
                            <p class="text-danger">Returned by the LGU: {{ $report->mar_remarks ?: 'please check the report.' }}</p>
                        @elseif ($report)
                            <p class="text-sand-600">Saved as a draft but not sent to the LGU yet.</p>
                        @else
                            <p class="text-sand-600">No report has been prepared for this month yet.</p>
                        @endif
                        @if ($row['pendingQrCount'] > 0)
                            <p class="text-warning-strong">
                                {{ $row['pendingQrCount'] }} QR {{ str('check-in')->plural($row['pendingQrCount']) }} waiting for verification.
                                <a href="{{ route('establishment.arrivals.index', ['status' => 'Pending']) }}" class="font-semibold text-primary-700 hover:underline">Review</a>
                            </p>
                        @endif
                    </div>
                    @include('establishment.arrivals.partials.month-action', ['row' => $row])
                </li>
            @endforeach
        </ul>
    @endif
</section>
