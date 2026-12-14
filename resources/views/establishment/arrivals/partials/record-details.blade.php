{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Arrival record details modal, in reading order: status and
    warnings, the visit, one visitor table (DOT DTA-1 place of residence by
    sex, with the totals by sex and the not-specified part), the guests'
    origin, the original tourist-submitted values next to staff
    corrections, the change and approval history, and the decisions ArrivalPolicy allows (Approve,
    Return for Correction with a reason, Resubmit for Verification).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    $breakdown = $record->breakdownSummary();
    $residence = $record->residenceBreakdown();
    $hasResidence = collect($residence)->contains(fn ($part) => $part['total'] !== null);
    $countText = fn ($value) => $value === null ? 'Not specified' : number_format($value);

    // The tourist's original values: the "old" side of the first staff
    // change to each field (later changes are corrections of corrections).
    $originalValues = [];
    if ($record->isQrCheckin()) {
        foreach ($recordHistory->where('opl_action', 'update') as $log) {
            foreach ((array) $log->opl_old_values as $column => $value) {
                $originalValues[$column] ??= $value;
            }
        }
    }
    $formatLogValue = function ($value) {
        if ($value === null || $value === '') {
            return 'Not specified';
        }
        // Group Breakdown origins (arr_origin_details), stored as JSON: "Cebu 2, Japan 1".
        $origins = is_string($value) && str_starts_with($value, '[') ? json_decode($value, true) : $value;
        if (is_array($origins) && array_is_list($origins) && isset($origins[0]['bucket'])) {
            return collect($origins)->map(fn ($origin) => ($origin['name'] ?? \App\Enums\ArrivalResidence::tryFrom((string) $origin['bucket'])?->label()).' '.($origin['total'] ?? '?'))->implode(', ');
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            return \Illuminate\Support\Carbon::parse($value)->format('M j, Y');
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    };
    $actionLabels = ['create' => 'Recorded', 'update' => 'Corrected', 'approve' => 'Approved', 'return' => 'Returned for correction', 'submit' => 'Resubmitted for verification'];
@endphp

<x-dashboard.modal id="arrival-details-{{ $record->arr_id }}" :title="'Arrival '.$record->displayId()" max-width="max-w-2xl">
    <div class="flex flex-col gap-4 text-sm">
        <div class="flex flex-wrap items-center gap-2">
            <x-dashboard.status-badge :tone="$record->arr_status?->badgeTone() ?? 'neutral'">{{ $record->arr_status?->label() ?? '—' }}</x-dashboard.status-badge>
            <span class="text-xs font-semibold text-sand-600">{{ $record->arr_source?->label() ?? '—' }}</span>
        </div>

        {{-- The reason stays on the record after a resubmit; it is only shown
             as the current return reason while the record is Returned. --}}
        @if ($record->arr_review_remarks && $record->arr_status === \App\Enums\ArrivalStatus::Returned)
            <div class="rounded-sm border border-danger bg-danger-bg px-3 py-2 text-sand-900">
                <p class="text-xs font-semibold text-danger">Return reason</p>
                <p class="mt-0.5">{{ $record->arr_review_remarks }}</p>
            </div>
        @elseif ($record->arr_review_remarks)
            <div class="rounded-sm border border-sand-200 bg-sand-50 px-3 py-2 text-sand-800">
                <p class="text-xs font-semibold text-sand-600">Earlier return reason (since resubmitted)</p>
                <p class="mt-0.5">{{ $record->arr_review_remarks }}</p>
            </div>
        @endif

        @if ($overlapIds !== [])
            <div class="rounded-sm border border-warning bg-warning-bg px-3 py-2 text-sand-900">
                <p class="text-xs font-semibold text-warning">Possible overlap</p>
                <p class="mt-0.5">A Manual Entry on the same date has the same lead name or total: {{ implode(', ', $overlapIds) }}. If it is the same group, return this registration with that reason instead of approving it. Nothing is merged or removed automatically.</p>
            </div>
        @endif

        @if ($record->hasCountDiscrepancy())
            <div class="rounded-sm border border-danger bg-danger-bg px-3 py-2 text-sand-900">
                This record's breakdown adds up to more than its total. Correct it before it can be approved.
            </div>
        @endif

        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div>
                <dt class="text-xs text-sand-500">Visit Date</dt>
                <dd class="font-semibold text-sand-900">{{ $record->arr_date->format('M j, Y') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-sand-500">Visit Type</dt>
                <dd class="font-semibold text-sand-900">{{ $record->arr_visit_type ?? 'Not recorded' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-sand-500">Reported Total</dt>
                <dd class="font-display text-lg font-extrabold text-primary-900">{{ number_format($breakdown['total']) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-sand-500">Lead Visitor</dt>
                <dd class="font-semibold text-sand-900">{{ $record->arr_visitor_name ?: 'Not given' }}</dd>
            </div>
            {{-- Internal to the establishment's own staff (this modal is only on
                 the signed-in Arrival Records page); never shown publicly. --}}
            <div>
                <dt class="text-xs text-sand-500">Contact Number</dt>
                <dd class="font-semibold text-sand-900">{{ $record->arr_visitor_contact ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-sand-500">{{ $record->isQrCheckin() ? 'Submitted by tourist' : 'Recorded by' }}</dt>
                <dd class="text-sand-900">
                    {{ $record->isQrCheckin() ? 'QR Check-in' : ($record->recorder?->usr_name ?? 'Staff') }}
                    <span class="block text-xs text-sand-500">{{ $record->arr_created_at?->format('M j, Y g:i A') }}</span>
                </dd>
            </div>
            @if ($record->arr_verified_at)
                <div>
                    <dt class="text-xs text-sand-500">Approved by</dt>
                    <dd class="text-sand-900">
                        {{ $record->verifier?->usr_name ?? 'Staff' }}
                        <span class="block text-xs text-sand-500">{{ $record->arr_verified_at->format('M j, Y g:i A') }}</span>
                    </dd>
                </div>
            @endif
        </dl>

        @if ($record->arr_remarks)
            <div>
                <h3 class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Remarks</h3>
                <p class="mt-1 whitespace-pre-line text-sand-800">{{ $record->arr_remarks }}</p>
            </div>
        @endif

        <div>
            <h3 class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Visitors (DOT DTA-1)</h3>
            @if ($hasResidence)
                <div class="mt-2 overflow-x-auto rounded-sm border border-sand-200">
                    <table class="w-full text-xs">
                        <thead class="bg-sand-50 text-sand-500">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left font-semibold">Residence</th>
                                <th scope="col" class="px-2 py-2 text-right font-semibold">Male</th>
                                <th scope="col" class="px-2 py-2 text-right font-semibold">Female</th>
                                <th scope="col" class="px-3 py-2 text-right font-semibold">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sand-100">
                            @foreach ($residence as $part)
                                <tr>
                                    <th scope="row" class="px-3 py-2 text-left font-medium text-sand-800">{{ $part['category']->label($establishmentMunicipality) }}</th>
                                    <td class="px-2 py-2 text-right text-sand-700">{{ $part['male'] ?? '—' }}</td>
                                    <td class="px-2 py-2 text-right text-sand-700">{{ $part['female'] ?? '—' }}</td>
                                    <td class="px-3 py-2 text-right font-semibold text-sand-900">{{ $part['total'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="divide-y divide-sand-100 border-t border-sand-200 bg-sand-50">
                            <tr>
                                <th scope="row" class="px-3 py-2 text-left font-semibold text-sand-800">All residences</th>
                                <td class="px-2 py-2 text-right font-semibold text-sand-900">{{ $record->arr_party_male ?? '—' }}</td>
                                <td class="px-2 py-2 text-right font-semibold text-sand-900">{{ $record->arr_party_female ?? '—' }}</td>
                                <td class="px-3 py-2 text-right font-semibold text-sand-900">{{ number_format($breakdown['residence']) }}</td>
                            </tr>
                            <tr>
                                <th scope="row" class="px-3 py-2 text-left font-medium text-sand-600">Not specified</th>
                                <td colspan="2" class="px-2 py-2 text-right text-sand-700">{{ $breakdown['sexUnspecified'] }} <span class="text-sand-500">by sex</span></td>
                                <td class="px-3 py-2 text-right font-semibold text-sand-700">{{ $breakdown['residenceUnspecified'] }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="mt-1 text-xs text-sand-500">— = not provided.</p>
            @else
                <p class="mt-1 text-sand-600">
                    Not specified{{ $record->arr_party_local !== null || $record->arr_party_foreign !== null ? ' by DTA-1 category' : '' }}.
                    @if ($record->arr_party_local !== null || $record->arr_party_foreign !== null)
                        Older record: {{ $countText($record->arr_party_local) }} Philippine, {{ $countText($record->arr_party_foreign) }} foreign.
                    @endif
                </p>
                <p class="mt-1 text-xs text-sand-600">Male {{ $countText($record->arr_party_male) }}, Female {{ $countText($record->arr_party_female) }}; {{ $breakdown['sexUnspecified'] }} not specified by sex.</p>
            @endif
            {{-- Group Breakdown origins (newer records); older ones show the single names below. --}}
            <x-dashboard.arrival-origins :arrival="$record" :municipality-name="$establishmentMunicipality" />
            @if ($record->arr_origin_details === null && ($record->arr_local_origin_place || $record->arr_foreign_country))
                <p class="mt-2 text-xs text-sand-600">
                    @if ($record->arr_local_origin_place)
                        Home {{ $record->arr_local_origin_scope === \App\Enums\ArrivalOriginScope::WithinProvince ? 'municipality' : 'province' }}: {{ $record->arr_local_origin_place }}.
                    @endif
                    @if ($record->arr_foreign_country)
                        Country: {{ $record->arr_foreign_country }}.
                    @endif
                </p>
            @endif
        </div>

        @if ($originalValues !== [])
            <div>
                <h3 class="text-xs font-semibold tracking-wide text-sand-500 uppercase">Tourist-submitted vs. current values</h3>
                <div class="mt-2 overflow-x-auto rounded-sm border border-sand-200">
                    <table class="w-full text-xs">
                        <thead class="bg-sand-50 text-sand-500">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left font-semibold">Field</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold">Submitted by tourist</th>
                                <th scope="col" class="px-3 py-2 text-left font-semibold">Current</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sand-100">
                            @foreach ($originalValues as $column => $value)
                                <tr>
                                    <th scope="row" class="px-3 py-2 text-left font-medium text-sand-800">{{ \App\Models\Arrival::fieldLabel($column) }}</th>
                                    <td class="px-3 py-2 text-sand-700">{{ $formatLogValue($value) }}</td>
                                    <td class="px-3 py-2 font-semibold text-sand-900">{{ $formatLogValue($record->getRawOriginal($column)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div>
            <h3 class="text-xs font-semibold tracking-wide text-sand-500 uppercase">History</h3>
            <ol class="mt-2 flex flex-col gap-2 border-l border-sand-200 pl-3">
                @if ($record->isQrCheckin())
                    <li>
                        <p class="font-semibold text-sand-900">Submitted by tourist (QR Check-in)</p>
                        <p class="text-xs text-sand-500">{{ $record->arr_created_at?->format('M j, Y g:i A') }}</p>
                    </li>
                @endif
                @foreach ($recordHistory as $log)
                    <li>
                        <p class="font-semibold text-sand-900">{{ $actionLabels[$log->opl_action] ?? str($log->opl_action)->headline() }} <span class="font-normal text-sand-600">by {{ $log->user?->usr_name ?? 'Staff' }}</span></p>
                        <p class="text-xs text-sand-500">{{ $log->opl_created_at?->format('M j, Y g:i A') }}</p>
                        @if ($log->opl_reason)
                            <p class="mt-0.5 text-xs text-sand-700">Reason: {{ $log->opl_reason }}</p>
                        @endif
                        @if ($log->opl_action === 'update' && $log->opl_new_values)
                            <ul class="mt-0.5 text-xs text-sand-600">
                                @foreach ((array) $log->opl_new_values as $column => $value)
                                    <li>{{ \App\Models\Arrival::fieldLabel($column) }}: {{ $formatLogValue(($log->opl_old_values ?? [])[$column] ?? null) }} → {{ $formatLogValue($value) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
                @if ($recordHistory->isEmpty() && ! $record->isQrCheckin())
                    <li class="text-xs text-sand-500">No changes recorded.</li>
                @endif
            </ol>
        </div>
    </div>

    <x-slot:footer>
        <div class="flex w-full flex-wrap items-center justify-end gap-2">
            @can('returnForCorrection', $record)
                <button type="button" data-modal-open="arrival-return-{{ $record->arr_id }}" class="btn-warning min-h-10 px-4 py-2 text-sm">Return for Correction</button>
            @endcan
            @can('update', $record)
                <a href="{{ route('establishment.arrivals.edit', $record) }}" class="btn-secondary min-h-10">{{ $record->isQrCheckin() ? 'Edit on Behalf' : 'Edit' }}</a>
            @endcan
            @can('resubmit', $record)
                <form data-submit-once method="POST" action="{{ route('establishment.arrivals.resubmit', $record) }}">
                    @csrf
                    <button type="submit" class="btn-primary min-h-10">Resubmit for Verification</button>
                </form>
            @endcan
            @can('approve', $record)
                <form data-submit-once method="POST" action="{{ route('establishment.arrivals.approve', $record) }}">
                    @csrf
                    <button type="submit" class="btn-primary min-h-10">Approve · {{ $record->arr_party_size }} {{ str('visitor')->plural($record->arr_party_size) }}</button>
                </form>
            @endcan
            @if ($record->isPeriodLocked() && $record->arr_status === \App\Enums\ArrivalStatus::Pending)
                {{-- A late QR Check-in: never counted, and the submitted report
                     stays as it is. Including it is the LGU's audited correction. --}}
                <p class="mr-auto text-xs text-sand-600">This month's report is already submitted, so this registration can't be approved here. Return it with a reason, or ask your LGU to correct the {{ $record->arr_date->format('F Y') }} report.</p>
            @elseif ($record->isPeriodLocked())
                <p class="mr-auto text-xs text-sand-500">Locked: this month's report is submitted.</p>
            @endif
            <button type="button" data-modal-close class="btn-secondary min-h-10">Close</button>
        </div>
    </x-slot:footer>
</x-dashboard.modal>

@can('returnForCorrection', $record)
    <x-dashboard.modal id="arrival-return-{{ $record->arr_id }}" :title="'Return '.$record->displayId().' for Correction'">
        <form data-submit-once method="POST" action="{{ route('establishment.arrivals.return', $record) }}" id="arrival-return-form-{{ $record->arr_id }}">
            @csrf
            <p class="text-sm text-sand-600">A returned registration is not counted. Say what needs correcting — for example, "Headcount doesn't match the group at the front desk" or "Same group as GR-12".</p>
            <label for="arrival-return-reason-{{ $record->arr_id }}" class="mt-3 block text-xs font-semibold text-sand-700">Reason <span class="text-danger" aria-hidden="true">*</span></label>
            <textarea id="arrival-return-reason-{{ $record->arr_id }}" name="reason" rows="3" maxlength="1000" required class="mt-1 w-full rounded-sm border border-sand-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"></textarea>
        </form>
        <x-slot:footer>
            <button type="button" data-modal-close class="btn-secondary min-h-10">Cancel</button>
            <button type="submit" form="arrival-return-form-{{ $record->arr_id }}" class="btn-warning bg-warning-bg min-h-10 px-4 py-2 text-sm">Return for Correction</button>
        </x-slot:footer>
    </x-dashboard.modal>
@endcan
