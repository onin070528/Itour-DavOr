<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for a visitor-arrival record (staff-logged or QR self-check-in).
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Enums\ArrivalOriginScope;
use App\Enums\ArrivalResidence;
use App\Enums\ArrivalSource;
use App\Enums\ArrivalStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor-arrival submission, one group per row — either `staff`
 * (establishment "Record Arrival" Manual Entry) or `self_checkin` (public
 * QR Check-in). arr_party_size is the group's reported total (DOT DTA-1:
 * "Total number must be reported"); every breakdown — DTA-1 place of
 * residence by sex (arr_res_*) and the derived
 * arr_party_male/female/local/foreign totals — is optional, with NULL
 * meaning "not provided", never zero visitors. See the create_arrivals_table
 * migration for the legacy single-visitor columns still on this table.
 *
 * Source, status, owner, encoder, verification and submission-key columns
 * are deliberately not mass assignable: they are set only by
 * App\Services\ArrivalRecorder.
 */
#[Table('tbl_arrivals', key: 'arr_id')]
#[Fillable([
    'arr_date', 'arr_visitor_name', 'arr_visitor_contact', 'arr_gender', 'arr_classification',
    'arr_visit_type', 'arr_remarks', 'arr_party_male', 'arr_party_female',
    'arr_party_local', 'arr_party_foreign', 'arr_party_size',
    'arr_local_origin_scope', 'arr_local_origin_place', 'arr_foreign_country',
    'arr_res_this_mun_male', 'arr_res_this_mun_female', 'arr_res_this_mun_total',
    'arr_res_other_mun_male', 'arr_res_other_mun_female', 'arr_res_other_mun_total',
    'arr_res_other_prov_male', 'arr_res_other_prov_female', 'arr_res_other_prov_total',
    'arr_res_foreign_male', 'arr_res_foreign_female', 'arr_res_foreign_total',
    'arr_origin_details',
])]
class Arrival extends Model
{
    public const CREATED_AT = 'arr_created_at';

    public const UPDATED_AT = 'arr_updated_at';

    /** Memoized result of isPeriodLocked() for this row (see setPeriodLocked()). */
    private ?bool $blnPeriodLocked = null;

    protected function casts(): array
    {
        return [
            'arr_date' => 'date',
            'arr_source' => ArrivalSource::class,
            'arr_status' => ArrivalStatus::class,
            'arr_local_origin_scope' => ArrivalOriginScope::class,
            'arr_verified_at' => 'datetime',
            'arr_origin_details' => 'array',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'lst_id', 'lst_id');
    }

    /**
     * The establishment user who encoded this arrival at the front desk —
     * null for QR self-check-in rows (the tourist has no account).
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by', 'usr_id');
    } // end recorder

    /**
     * The establishment user who approved this QR Check-in, if any.
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'arr_verified_by', 'usr_id');
    } // end verifier

    /**
     * The digitally-submitted monthly report this row was aggregated into,
     * if its establishment has submitted that period yet.
     */
    public function monthlyArrivalReport(): BelongsTo
    {
        return $this->belongsTo(MonthlyArrivalReport::class, 'mar_id', 'mar_id');
    }

    /**
     * Rows that count toward verified arrival totals: Manual Entries and
     * approved QR Check-ins. Pending, returned, and legacy rows never do.
     */
    public function scopeCounted(Builder $objQuery): Builder
    {
        return $objQuery->whereIn('arr_status', ArrivalStatus::countedValues());
    } // end scopeCounted

    /**
     * Rows whose visit date falls in the given calendar month.
     */
    public function scopeInMonth(Builder $objQuery, CarbonInterface $dtMonth): Builder
    {
        // whereDate(), not whereBetween() on strings: a date-cast column can be
        // stored with a time part ("2026-10-31 00:00:00"), which a plain
        // string comparison would place after "2026-10-31".
        return $objQuery
            ->whereDate('arr_date', '>=', $dtMonth->copy()->startOfMonth()->toDateString())
            ->whereDate('arr_date', '<=', $dtMonth->copy()->endOfMonth()->toDateString());
    } // end scopeInMonth

    /**
     * Record identifier shown to staff ("GR-12").
     */
    public function displayId(): string
    {
        return 'GR-'.$this->arr_id;
    } // end displayId

    public function isQrCheckin(): bool
    {
        return $this->arr_source === ArrivalSource::SelfCheckin;
    } // end isQrCheckin

    public function isCounted(): bool
    {
        return $this->arr_status?->isCounted() ?? false;
    } // end isCounted

    /**
     * The DTA-1 place-of-residence breakdown, one entry per category. A
     * part is null when it was not provided.
     *
     * @return array<string, array{category: ArrivalResidence, male: ?int, female: ?int, total: ?int}>
     */
    public function residenceBreakdown(): array
    {
        $arrBreakdown = [];

        foreach (ArrivalResidence::cases() as $objCategory) {
            $arrBreakdown[$objCategory->value] = [
                'category' => $objCategory,
                'male' => $this->getAttribute($objCategory->column('male')),
                'female' => $this->getAttribute($objCategory->column('female')),
                'total' => $this->getAttribute($objCategory->column('total')),
            ];
        } // end foreach residence category

        return $arrBreakdown;
    } // end residenceBreakdown

    /**
     * The group's specific origins from the Group Breakdown (see
     * App\Support\ArrivalOrigins::normalize()), or [] for a record saved
     * before origin details existed. A malformed entry is skipped, never an
     * error.
     *
     * @return array<int, array{bucket: string, name: ?string, male: ?int, female: ?int, total: ?int, gender_unknown: bool}>
     */
    public function originDetails(): array
    {
        $arrRows = [];

        foreach ((array) $this->arr_origin_details as $mixRow) {
            $blnUsable = is_array($mixRow) && ArrivalResidence::tryFrom((string) ($mixRow['bucket'] ?? '')) !== null;

            if (! $blnUsable) {
                continue;
            }

            $arrRows[] = [
                'bucket' => (string) $mixRow['bucket'],
                'name' => isset($mixRow['name']) && $mixRow['name'] !== '' ? (string) $mixRow['name'] : null,
                'male' => isset($mixRow['male']) ? (int) $mixRow['male'] : null,
                'female' => isset($mixRow['female']) ? (int) $mixRow['female'] : null,
                'total' => isset($mixRow['total']) ? (int) $mixRow['total'] : null,
                'gender_unknown' => (bool) ($mixRow['gender_unknown'] ?? false),
            ];
        } // end foreach saved origin

        return $arrRows;
    } // end originDetails

    /**
     * Known (provided) counts and the unspecified remainder of the reported
     * total, per breakdown. Residence uses the DTA-1 columns when the row
     * has them, else the legacy Local/Foreign totals.
     *
     * @return array{total: int, residence: int, sex: int, residenceUnspecified: int, sexUnspecified: int}
     */
    public function breakdownSummary(): array
    {
        $intTotal = (int) $this->arr_party_size;
        $blnHasResidenceColumns = collect($this->residenceBreakdown())->contains(fn (array $arrPart) => $arrPart['total'] !== null);

        $intResidence = $blnHasResidenceColumns
            ? (int) collect($this->residenceBreakdown())->sum(fn (array $arrPart) => (int) $arrPart['total'])
            : (int) $this->arr_party_local + (int) $this->arr_party_foreign;
        $intSex = (int) $this->arr_party_male + (int) $this->arr_party_female;

        return [
            'total' => $intTotal,
            'residence' => $intResidence,
            'sex' => $intSex,
            'residenceUnspecified' => max(0, $intTotal - $intResidence),
            'sexUnspecified' => max(0, $intTotal - $intSex),
        ];
    } // end breakdownSummary

    /**
     * Whether any known breakdown adds up to more than the reported total —
     * a legacy row, or a Group Breakdown saved with more visitors assigned
     * than the total (ArrivalRecorder accepts it, the form warns). Such a
     * row must be corrected before it can be approved.
     */
    public function hasCountDiscrepancy(): bool
    {
        $arrSummary = $this->breakdownSummary();

        return $arrSummary['total'] < 1
            || $arrSummary['residence'] > $arrSummary['total']
            || $arrSummary['sex'] > $arrSummary['total'];
    } // end hasCountDiscrepancy

    /**
     * Human label for a tbl_arrivals column in the change history.
     */
    public static function fieldLabel(string $strColumn): string
    {
        foreach (ArrivalResidence::cases() as $objCategory) {
            foreach (['male' => 'Male', 'female' => 'Female', 'total' => 'Total'] as $strPart => $strPartLabel) {
                if ($strColumn === $objCategory->column($strPart)) {
                    return "{$objCategory->label()} · {$strPartLabel}";
                }
            } // end foreach part
        } // end foreach residence category

        return match ($strColumn) {
            'arr_party_size' => 'Total visitors',
            'arr_date' => 'Visit date',
            'arr_visit_type' => 'Visit type',
            'arr_visitor_name' => 'Lead visitor name',
            'arr_party_male' => 'Male (all residences)',
            'arr_party_female' => 'Female (all residences)',
            'arr_party_local' => 'Philippine residents',
            'arr_party_foreign' => 'Foreign residents',
            'arr_local_origin_scope' => 'Origin scope',
            'arr_local_origin_place' => 'Home province',
            'arr_foreign_country' => 'Country of residence',
            'arr_origin_details' => 'Origin details',
            'arr_status' => 'Status',
            default => str($strColumn)->after('arr_')->replace('_', ' ')->ucfirst()->toString(),
        };
    } // end fieldLabel

    /**
     * Whether this row's month is closed to changes: its establishment's
     * monthly report for that month has been submitted or verified (any
     * status the owner can no longer edit).
     */
    public function isPeriodLocked(): bool
    {
        if ($this->blnPeriodLocked === null) {
            $this->blnPeriodLocked = self::isMonthLockedFor((int) $this->lst_id, $this->arr_date);
        }

        return $this->blnPeriodLocked;
    } // end isPeriodLocked

    /**
     * Lets a list page preload period locks for many rows at once (see
     * Establishment\ArrivalsController::index()) instead of one query per row.
     */
    public function setPeriodLocked(bool $blnLocked): void
    {
        $this->blnPeriodLocked = $blnLocked;
    } // end setPeriodLocked

    /**
     * Whether the establishment's monthly report for $dtDate's month has
     * already been submitted or verified (no longer editable by its owner).
     */
    public static function isMonthLockedFor(int $intListingId, CarbonInterface $dtDate): bool
    {
        $objReport = MonthlyArrivalReport::query()
            ->where('lst_id', $intListingId)
            ->forPeriod($dtDate)
            ->first();

        return $objReport !== null && ! $objReport->mar_status->isEditableByOwner();
    } // end isMonthLockedFor
}
