<?php

/*
 * System     : iTOUR - Integrated Tourism Information and Monitoring System
 * Purpose    : Shared validation, saving, correction and verification of one arrival (group) — used by both the public QR check-in and staff Arrival Recording.
 * Programmer : <name(s)>
 * Copyright  : 2026 University of Mindanao. All rights reserved.
 */

namespace App\Services;

use App\Enums\ArrivalOriginScope;
use App\Enums\ArrivalResidence;
use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use App\Models\Arrival;
use App\Models\Listing;
use App\Models\User;
use App\Rules\ContactNumber;
use App\Support\ArrivalOrigins;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One group = one arrival row. Both forms (CheckinController for QR
 * Check-in, Establishment\ArrivalsController for Manual Entry) send the
 * same DOT DTA-1 shaped headcount and share these rules and this save:
 *
 *  - totalVisitors (required): the group's reported total, stored in
 *    arr_party_size. DTA-1: "Total number must be reported."
 *  - residence.<category>.male|female|total (optional): DTA-1 place of
 *    residence by sex (see App\Enums\ArrivalResidence). A blank part is
 *    "not provided" (NULL), never zero.
 *  - origins[] (optional, the Group Breakdown): specific origin rows —
 *    bucket (residence group), name (province or country), male, female,
 *    total, totalOnly. When sent, the residence groups are summed from
 *    these rows (App\Support\ArrivalOrigins) instead of being read from
 *    `residence`, and the rows are kept in arr_origin_details. Requests
 *    without origins (an older page, or a check-in queued offline before
 *    this change) are saved exactly as before.
 *
 * Age groups are not collected: an obsolete adults / children / seniors
 * key in an old request is ignored (it is not in getRules(), so
 * validated() drops it) and never stored.
 *
 * Known parts may be partial; when they equal the reported total the
 * breakdown is complete. With the older `residence` grid they can never
 * add up to more than the total. A Group Breakdown (`origins`) that does is
 * saved as entered — never capped — and the form only warns: the row is
 * then flagged by Arrival::hasCountDiscrepancy() as before. The old
 * flat Male/Female and Local/Foreign totals (arr_party_*), which monthly
 * reports aggregate, are derived here from the residence grid so both
 * stay consistent.
 */
class ArrivalRecorder
{
    /** Visit types, stored as-is in arr_visit_type. */
    public const VISIT_TYPES = ['Daytour', 'Overnight'];

    /** Upper bound per count — far above any real group, blocks absurd values. */
    public const MAX_COUNT = 999;

    /**
     * Validation rules for the visit type, reported total, and optional
     * breakdown fields shared by both forms. Origin names are accepted
     * only when that part of the group is known to be non-empty.
     *
     * @return array<string, array<int, mixed>>
     */
    public function getRules(Request $objRequest): array
    {
        $strCountRule = 'max:'.self::MAX_COUNT;

        $blnHasLocalGuests = (int) $objRequest->input('local', 0) > 0;
        $blnHasForeignGuests = (int) $objRequest->input('foreign', 0) > 0;

        $blnHasOrigins = $objRequest->has('origins');

        $arrRules = [
            'visitorName' => ['nullable', 'string', 'max:255'],
            // A Philippine number (at most 11 digits) or, for a foreign tourist, + and at most 15 digits.
            'visitorContact' => ['nullable', 'string', new ContactNumber(true)],
            // No longer on either form; still accepted from an older page or a check-in queued offline.
            'remarks' => ['nullable', 'string', 'max:1000'],
            'visitType' => ['required', Rule::in(self::VISIT_TYPES)],
            'totalVisitors' => ['required', 'integer', 'min:1', $strCountRule],
            'residence' => ['nullable', 'array:'.implode(',', array_column(ArrivalResidence::cases(), 'value'))],
            'originProvince' => [
                'nullable',
                'string',
                'max:100',
                Rule::prohibitedIf($this->_residenceTotal($objRequest->input('residence'), ArrivalResidence::OtherProvince) < 1),
            ],
            'foreignCountry' => [
                'nullable',
                Rule::requiredIf($blnHasForeignGuests),
                'string',
                'max:100',
                Rule::prohibitedIf($this->_residenceTotal($objRequest->input('residence'), ArrivalResidence::ForeignCountry) < 1),
            ],
            // Group Breakdown rows; names and duplicates are checked in checkHeadcount().
            'origins' => ['nullable', 'array', 'max:'.ArrivalOrigins::MAX_ROWS],
            'origins.*' => ['array:bucket,name,male,female,total,totalOnly'],
            'origins.*.bucket' => ['required', Rule::enum(ArrivalResidence::class)],
            'origins.*.name' => ['nullable', 'string', 'max:100'],
            'origins.*.male' => ['nullable', 'integer', 'min:0', $strCountRule],
            'origins.*.female' => ['nullable', 'integer', 'min:0', $strCountRule],
            'origins.*.total' => ['nullable', 'integer', 'min:0', $strCountRule],
            'origins.*.totalOnly' => ['nullable', 'boolean'],
        ];

        // The rows replace the old grid and names: never both in one request.
        if ($blnHasOrigins) {
            array_push($arrRules['residence'], 'prohibited');
            array_push($arrRules['originProvince'], 'prohibited');
            array_push($arrRules['foreignCountry'], 'prohibited');
        }

        // Summary comment: every provided count is a whole number from 0 to MAX_COUNT.
        foreach (ArrivalResidence::cases() as $objCategory) {
            $arrRules["residence.{$objCategory->value}"] = ['nullable', 'array:male,female,total'];

            foreach (['male', 'female', 'total'] as $strPart) {
                $arrRules["residence.{$objCategory->value}.{$strPart}"] = ['nullable', 'integer', 'min:0', $strCountRule];
            } // end foreach part
        } // end foreach residence category

        return $arrRules;
    }

    /**
     * Friendly messages for the origin rules, shared by every form that
     * validates with getRules().
     *
     * @return array<string, string>
     */
    public function getMessages(): array
    {
        return [
            'localOriginScope.required' => 'Please tell us whether your local guests are from within or outside Davao Oriental.',
            'localOriginPlace.required' => 'Please choose the municipality or enter the home province of your local guests.',
            'foreignCountry.required' => 'Please enter the home country of your foreign guests.',
        ];
    }

    /**
     * Counting rules, as an after-validation hook: a residence group's
     * Male + Female can't exceed its own Total, and an older `residence`
     * grid can't add up to more than the reported total. A Group Breakdown
     * (`origins`) larger than the total is accepted as entered: the forms
     * show a warning only. A partial breakdown is fine — the rest is "not
     * specified", never zero. Skipped when field validation already failed.
     */
    public function checkHeadcount(Validator $objValidator, Request $objRequest): void
    {
        if ($objValidator->errors()->isNotEmpty()) {
            return;
        }

        $intTotal = (int) $objRequest->input('totalVisitors');
        $arrResidence = (array) $objRequest->input('residence', []);
        $intResidenceSum = 0;
        $blnHasOrigins = $objRequest->has('origins');

        if ($blnHasOrigins) {
            $arrOrigins = array_values((array) $objRequest->input('origins', []));

            foreach (ArrivalOrigins::problems($arrOrigins) as $strField => $strMessage) {
                $objValidator->errors()->add($strField, $strMessage);
            } // end foreach origin problem

            $arrResidence = ArrivalOrigins::residenceFromRows(ArrivalOrigins::normalize($arrOrigins));
        }

        foreach (ArrivalResidence::cases() as $objCategory) {
            $arrPart = (array) ($arrResidence[$objCategory->value] ?? []);
            $intSexSum = (int) ($arrPart['male'] ?? 0) + (int) ($arrPart['female'] ?? 0);
            $blnHasTotal = isset($arrPart['total']) && $arrPart['total'] !== '';

            if ($blnHasTotal && $intSexSum > (int) $arrPart['total']) {
                $objValidator->errors()->add("residence.{$objCategory->value}.total", "{$objCategory->label()}: Male + Female ({$intSexSum}) is more than its Total ({$arrPart['total']}).");
            }

            $intResidenceSum += $this->_residenceTotal($arrResidence, $objCategory);
        } // end foreach residence category

        if (! $blnHasOrigins && $intResidenceSum > $intTotal) {
            $objValidator->errors()->add('residence', "The place-of-residence counts add up to {$intResidenceSum}, more than the reported total of {$intTotal}.");
        }
    }

    /**
     * A residence group's effective total from raw input: its Total when
     * given, else Male + Female when either is given, else 0 (unknown).
     *
     * @param  mixed  $mixResidence  the raw `residence` input
     */
    private function _residenceTotal(mixed $mixResidence, ArrivalResidence $objCategory): int
    {
        $arrPart = is_array($mixResidence) ? (array) ($mixResidence[$objCategory->value] ?? []) : [];

        return (int) ($this->_effectiveResidenceTotal($arrPart) ?? 0);
    } // end _residenceTotal

    /**
     * @param  array<string, mixed>  $arrPart
     */
    private function _effectiveResidenceTotal(array $arrPart): ?int
    {
        return ArrivalResidence::effectiveTotal(
            $this->_countOrNull($arrPart['male'] ?? null),
            $this->_countOrNull($arrPart['female'] ?? null),
            $this->_countOrNull($arrPart['total'] ?? null),
        );
    } // end _effectiveResidenceTotal

    private function _countOrNull(mixed $mixValue): ?int
    {
        return $mixValue === null || $mixValue === '' ? null : (int) $mixValue;
    } // end _countOrNull

    /**
     * The tbl_arrivals headcount columns for validated input: the reported
     * total, the DTA-1 residence grid (NULL where not provided), and the
     * derived Male/Female and Local(Philippines)/Foreign
     * totals monthly reports aggregate. A derived total is NULL when none of
     * its parts were provided.
     *
     * @param  array<string, mixed>  $arrData  validated input
     * @return array<string, mixed>
     */
    public function headcountColumns(array $arrData): array
    {
        $arrColumns = ['arr_party_size' => (int) $arrData['totalVisitors']];
        $arrResidence = (array) ($arrData['residence'] ?? []);
        $arrOriginRows = null;

        // Group Breakdown: the residence groups are the sums of its rows.
        if (array_key_exists('origins', $arrData)) {
            $arrOriginRows = ArrivalOrigins::normalize(array_values((array) $arrData['origins']));
            $arrResidence = ArrivalOrigins::residenceFromRows($arrOriginRows);
            $arrData['originProvince'] = ArrivalOrigins::largestName($arrOriginRows, ArrivalResidence::OtherProvince);
            $arrData['foreignCountry'] = ArrivalOrigins::largestName($arrOriginRows, ArrivalResidence::ForeignCountry);
        }
        $intMale = null;
        $intFemale = null;
        $intPhilippines = null;

        foreach (ArrivalResidence::cases() as $objCategory) {
            $arrPart = (array) ($arrResidence[$objCategory->value] ?? []);
            $intPartMale = $this->_countOrNull($arrPart['male'] ?? null);
            $intPartFemale = $this->_countOrNull($arrPart['female'] ?? null);
            $intPartTotal = $this->_effectiveResidenceTotal($arrPart);

            $arrColumns[$objCategory->column('male')] = $intPartMale;
            $arrColumns[$objCategory->column('female')] = $intPartFemale;
            $arrColumns[$objCategory->column('total')] = $intPartTotal;

            $intMale = $intPartMale === null ? $intMale : (int) $intMale + $intPartMale;
            $intFemale = $intPartFemale === null ? $intFemale : (int) $intFemale + $intPartFemale;

            if ($objCategory->isPhilippines() && $intPartTotal !== null) {
                $intPhilippines = (int) $intPhilippines + $intPartTotal;
            }
        } // end foreach residence category

        $arrColumns['arr_party_male'] = $intMale;
        $arrColumns['arr_party_female'] = $intFemale;
        $arrColumns['arr_party_local'] = $intPhilippines;
        $arrColumns['arr_party_foreign'] = $arrColumns[ArrivalResidence::ForeignCountry->column('total')];

        // Home province / country names feed the reports' "Top Origin
        // Provinces / Countries" lines (MonthlyArrivalReport::originBreakdown()).
        $strProvince = trim((string) ($arrData['originProvince'] ?? ''));
        $strCountry = trim((string) ($arrData['foreignCountry'] ?? ''));

        $arrColumns['arr_local_origin_scope'] = $strProvince !== '' ? ArrivalOriginScope::OutsideProvince : null;
        $arrColumns['arr_local_origin_place'] = $strProvince !== '' ? $strProvince : null;
        $arrColumns['arr_foreign_country'] = $strCountry !== '' ? $strCountry : null;
        $arrColumns['arr_origin_details'] = $arrOriginRows !== null && $arrOriginRows !== [] ? $arrOriginRows : null;

        return $arrColumns;
    } // end headcountColumns

    /**
     * Saves one validated arrival against $objListing exactly once per
     * submission key: a repeated submission of the same form (double tap,
     * retry after a dropped response) returns the row it already created
     * instead of counting the group twice.
     *
     * @param  array<string, mixed>  $arrData  validated input (getRules() fields plus visitorName/visitorContact/submissionKey)
     * @return array{arrival: ?Arrival, duplicate: bool} arrival is null when the key belongs to another establishment
     */
    public function recordOnce(Listing $objListing, array $arrData, ArrivalSource $objSource, ?int $intRecordedBy, string $strDate): array
    {
        $strKey = (string) $arrData['submissionKey'];
        $objExisting = Arrival::query()->where('arr_submission_key', $strKey)->first();

        if ($objExisting) {
            return ['arrival' => $objExisting->lst_id === $objListing->lst_id ? $objExisting : null, 'duplicate' => true];
        }

        $objArrival = new Arrival([
            'arr_date' => $strDate,
            'arr_visitor_name' => $arrData['visitorName'] ?? null,
            'arr_visitor_contact' => $arrData['visitorContact'] ?? null,
            'arr_visit_type' => $arrData['visitType'],
            'arr_remarks' => $arrData['remarks'] ?? null,
            ...$this->headcountColumns($arrData),
        ]);

        // A Manual Entry is staff-verified on save; a QR Check-in waits for staff approval.
        $objArrival->forceFill([
            'lst_id' => $objListing->lst_id,
            'arr_source' => $objSource,
            'recorded_by' => $intRecordedBy,
            'arr_status' => $objSource === ArrivalSource::Staff ? ArrivalStatus::Recorded : ArrivalStatus::Pending,
            'arr_submission_key' => $strKey,
        ]);

        try {
            // Savepoint, so a lost race on the unique key doesn't abort an outer transaction.
            DB::transaction(fn () => $objArrival->save());
        } catch (UniqueConstraintViolationException) {
            $objExisting = Arrival::query()->where('arr_submission_key', $strKey)->first();

            return ['arrival' => $objExisting?->lst_id === $objListing->lst_id ? $objExisting : null, 'duplicate' => true];
        }

        return ['arrival' => $objArrival, 'duplicate' => false];
    } // end recordOnce

    /**
     * Applies a staff correction (Manual Entry edit, or Edit on Behalf of a
     * QR Check-in) to the existing row — never a new row. Only visit and
     * headcount fields change; source, owner, encoder and contact never do.
     * Editing an Approved QR Check-in sends it back to Pending so the
     * corrected figures are verified again; editing never approves.
     *
     * @param  array<string, mixed>  $arrData  validated input
     */
    public function applyCorrection(Arrival $objArrival, array $arrData): void
    {
        $objArrival->fill([
            'arr_date' => $arrData['date'],
            'arr_visitor_name' => $arrData['visitorName'] ?? null,
            'arr_visit_type' => $arrData['visitType'],
            ...$this->headcountColumns($arrData),
        ]);

        if ($objArrival->arr_status === ArrivalStatus::Approved) {
            $objArrival->forceFill(['arr_status' => ArrivalStatus::Pending, 'arr_verified_by' => null, 'arr_verified_at' => null]);
        }

        $objArrival->save();
    } // end applyCorrection

    /**
     * Pending -> Approved, as one conditional UPDATE so a repeated or
     * concurrent approval can never count the same registration twice.
     * Returns false when the row was no longer Pending.
     */
    public function approve(Arrival $objArrival, User $objUser): bool
    {
        return $this->_transition($objArrival, ArrivalStatus::Pending, [
            'arr_status' => ArrivalStatus::Approved->value,
            'arr_verified_by' => $objUser->usr_id,
            'arr_verified_at' => now(),
            'arr_review_remarks' => null,
        ]);
    } // end approve

    /**
     * Pending -> Returned for Correction, with the required reason. A
     * returned registration is not counted.
     */
    public function returnForCorrection(Arrival $objArrival, string $strReason): bool
    {
        return $this->_transition($objArrival, ArrivalStatus::Pending, [
            'arr_status' => ArrivalStatus::Returned->value,
            'arr_review_remarks' => $strReason,
        ]);
    } // end returnForCorrection

    /**
     * Returned -> Pending, once staff have corrected the registration and
     * want to verify it again. The return reason stays for the record.
     */
    public function resubmit(Arrival $objArrival): bool
    {
        return $this->_transition($objArrival, ArrivalStatus::Returned, ['arr_status' => ArrivalStatus::Pending->value]);
    } // end resubmit

    /**
     * @param  array<string, mixed>  $arrValues
     */
    private function _transition(Arrival $objArrival, ArrivalStatus $objFrom, array $arrValues): bool
    {
        $intAffected = Arrival::query()
            ->whereKey($objArrival->arr_id)
            ->where('arr_status', $objFrom->value)
            ->update($arrValues + ['arr_updated_at' => now()]);

        if ($intAffected === 1) {
            $objArrival->refresh();
        }

        return $intAffected === 1;
    } // end _transition
}
