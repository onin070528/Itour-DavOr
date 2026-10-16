<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Eloquent model for one establishment's consolidated tourist-
 * arrival report for a single calendar month — the shared unit both the
 * Digital and Manual/Paper submission paths write into.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Models;

use App\Enums\ArrivalOriginScope;
use App\Enums\ArrivalResidence;
use App\Enums\MonthlyReportStatus;
use App\Enums\ReportSubmissionSource;
use App\Enums\UserRole;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One row per (lst_id, mar_period_month). `mar_submission_source` distinguishes
 * how it arrived — Digital (system-aggregated from that period's Arrival
 * rows at establishment submit time) or ManualPaper (LGU-encoded totals from
 * a physical report) — but both populate this same table, so LGU review,
 * verification, and consolidation into MunicipalReport never branch on
 * source. See App\Enums\MonthlyReportStatus for why "Not Submitted" is never
 * a value stored here.
 */
#[Table('tbl_monthly_arrival_reports', key: 'mar_id')]
#[Fillable([
    'lst_id', 'mun_id', 'mar_period_month', 'mar_submission_source', 'mar_status',
    'mar_party_male', 'mar_party_female', 'mar_party_adults', 'mar_party_children', 'mar_party_seniors',
    'mar_party_local', 'mar_party_foreign', 'mar_total_visitors',
    'mar_res_this_mun_male', 'mar_res_this_mun_female', 'mar_res_this_mun_total',
    'mar_res_other_mun_male', 'mar_res_other_mun_female', 'mar_res_other_mun_total',
    'mar_res_other_prov_male', 'mar_res_other_prov_female', 'mar_res_other_prov_total',
    'mar_res_foreign_male', 'mar_res_foreign_female', 'mar_res_foreign_total',
    'mar_submitted_by', 'mar_submitted_at', 'mar_verified_by', 'mar_verified_at',
    'mrp_id', 'mar_remarks',
])]
class MonthlyArrivalReport extends Model
{
    use HasFactory;

    public const CREATED_AT = 'mar_created_at';

    public const UPDATED_AT = 'mar_updated_at';

    protected function casts(): array
    {
        return [
            'mar_period_month' => 'date',
            'mar_submission_source' => ReportSubmissionSource::class,
            'mar_status' => MonthlyReportStatus::class,
            'mar_submitted_at' => 'datetime',
            'mar_verified_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'lst_id', 'lst_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'mun_id', 'mun_id');
    }

    /**
     * The user who submitted this report — the establishment user for
     * Digital, or the LGU user who encoded it for ManualPaper. Null while
     * the report is still a Draft.
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mar_submitted_by', 'usr_id');
    }

    /**
     * The LGU user who marked this report Verified, if any.
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mar_verified_by', 'usr_id');
    }

    public function municipalReport(): BelongsTo
    {
        return $this->belongsTo(MunicipalReport::class, 'mrp_id', 'mrp_id');
    }

    /**
     * The underlying per-visitor Arrival rows this report was aggregated
     * from — only ever populated for mar_submission_source = Digital.
     */
    public function arrivals(): HasMany
    {
        return $this->hasMany(Arrival::class, 'mar_id', 'mar_id');
    }

    /**
     * Within/outside-province and top-origin breakdown of this report's
     * underlying arrivals (see arrivals(), above — only ever populated for
     * Digital reports, so a ManualPaper report simply yields all-empty
     * results here rather than an error). A row with the DOT DTA-1
     * residence columns counts This + Other City/Municipality as within
     * Davao Oriental and Other Province as outside it; an older row falls
     * back to its single origin scope, weighted by arr_party_local. Home
     * province / country names are weighted by the part of the group they
     * describe (Other Province / Foreign Country), never the whole party.
     *
     * @return array{withinProvince: int, outsideProvince: int, topOriginPlaces: Collection<string, int>, topForeignCountries: Collection<string, int>}
     */
    public function originBreakdown(): array
    {
        $objArrivals = $this->relationLoaded('arrivals') ? $this->arrivals : $this->arrivals()->get();

        $fnHasResidence = fn (Arrival $objArrival) => $objArrival->arr_res_this_mun_total !== null
            || $objArrival->arr_res_other_mun_total !== null
            || $objArrival->arr_res_other_prov_total !== null
            || $objArrival->arr_res_foreign_total !== null;
        $fnWithin = fn (Arrival $objArrival) => $fnHasResidence($objArrival)
            ? (int) $objArrival->arr_res_this_mun_total + (int) $objArrival->arr_res_other_mun_total
            : ($objArrival->arr_local_origin_scope === ArrivalOriginScope::WithinProvince ? (int) $objArrival->arr_party_local : 0);
        $fnOutside = fn (Arrival $objArrival) => $fnHasResidence($objArrival)
            ? (int) $objArrival->arr_res_other_prov_total
            : ($objArrival->arr_local_origin_scope === ArrivalOriginScope::OutsideProvince ? (int) $objArrival->arr_party_local : 0);

        return [
            'withinProvince' => (int) $objArrivals->sum($fnWithin),
            'outsideProvince' => (int) $objArrivals->sum($fnOutside),
            // Provinces only: a within-province row's arr_local_origin_place
            // is a Davao Oriental municipality, not a province, and must
            // never show up in the "Top Origin Provinces" line of the reports.
            'topOriginPlaces' => $objArrivals->where('arr_local_origin_scope', ArrivalOriginScope::OutsideProvince)
                ->whereNotNull('arr_local_origin_place')
                ->groupBy('arr_local_origin_place')
                ->map(fn ($objGroup) => $objGroup->sum($fnOutside))
                ->filter()
                ->sortDesc()
                ->take(5),
            'topForeignCountries' => $objArrivals->whereNotNull('arr_foreign_country')
                ->groupBy('arr_foreign_country')
                ->map(fn ($objGroup) => $objGroup->sum('arr_party_foreign'))
                ->filter()
                ->sortDesc()
                ->take(5),
        ];
    }

    /**
     * The DOT DTA-1 place-of-residence columns (each group's male, female,
     * total), keyed by the figure name the DTA reports use
     * ("this_mun_male" ... "foreign_total"). NULL in any of them means
     * "not recorded", never zero.
     *
     * @return array<string, string>
     */
    public static function residenceColumns(): array
    {
        $arrColumns = [];

        foreach (ArrivalResidence::cases() as $objResidence) {
            foreach (['male', 'female', 'total'] as $strPart) {
                $arrColumns["{$objResidence->value}_{$strPart}"] = $objResidence->reportColumn($strPart);
            } // end foreach part
        } // end foreach residence

        return $arrColumns;
    } // end residenceColumns

    /**
     * Whether any place-of-residence figure was recorded on this report.
     * A report saved before those figures existed (or one that gave none)
     * has only the older Local/Foreign totals.
     */
    public function hasResidenceBreakdown(): bool
    {
        foreach (self::residenceColumns() as $strColumn) {
            if ($this->{$strColumn} !== null) {
                return true;
            }
        } // end foreach column

        return false;
    } // end hasResidenceBreakdown

    /**
     * Human label for a tbl_monthly_arrival_reports column in the
     * Verification History, or null for a column that is not shown there
     * (who/when stamps, internal links, remarks shown elsewhere) — so the
     * history never displays raw column names or internal identifiers.
     */
    public static function historyFieldLabel(string $strColumn): ?string
    {
        foreach (ArrivalResidence::cases() as $objResidence) {
            foreach (['male' => 'Male', 'female' => 'Female', 'total' => 'Total'] as $strPart => $strPartLabel) {
                if ($strColumn === $objResidence->reportColumn($strPart)) {
                    return "{$objResidence->label()} · {$strPartLabel}";
                }
            } // end foreach part
        } // end foreach residence

        return match ($strColumn) {
            'mar_status' => 'Status',
            'mar_total_visitors' => 'Total visitors',
            'mar_party_male' => 'Male (all residences)',
            'mar_party_female' => 'Female (all residences)',
            'mar_party_adults' => 'Adults',
            'mar_party_children' => 'Children',
            'mar_party_seniors' => 'Seniors',
            'mar_party_local' => 'Philippine residents',
            'mar_party_foreign' => 'Foreign residents',
            default => null,
        };
    } // end historyFieldLabel

    /**
     * A logged value as shown in the Verification History: a status by its
     * label, a figure as a number, and an empty value as "Not specified".
     */
    public static function historyValue(string $strColumn, mixed $mixValue): string
    {
        if ($mixValue === null || $mixValue === '') {
            return 'Not specified';
        }

        if ($strColumn === 'mar_status') {
            return MonthlyReportStatus::tryFrom((string) $mixValue)?->label() ?? 'Unknown';
        }

        return is_numeric($mixValue) ? number_format((float) $mixValue) : 'Changed';
    } // end historyValue

    public function scopeVisibleTo(Builder $objQuery, User $objUser): Builder
    {
        return match ($objUser->usr_role) {
            UserRole::PtoAdministrator => $objQuery,
            UserRole::Lgu => $objQuery->where('mun_id', $objUser->mun_id),
            UserRole::Establishment => $objQuery->where('lst_id', $objUser->lst_id),
            default => $objQuery->whereRaw('1 = 0'),
        };
    }

    public function scopeForPeriod(Builder $objQuery, CarbonInterface $dtmMonth): Builder
    {
        // whereDate(), not where() — Eloquent's date cast serializes this
        // column with a time component on write (connection grammar's
        // dateFormat, not date-only), so an exact string match against
        // toDateString() alone would silently never find existing rows.
        return $objQuery->whereDate('mar_period_month', $dtmMonth->copy()->startOfMonth()->toDateString());
    }
}
