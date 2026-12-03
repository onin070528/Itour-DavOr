<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: The single definition of the monthly report breakdown an LGU
 * encodes from a paper report (Manual Entry) or corrects (Correct Report)
 * — labels, validation, and the stored mar_* figures — laid out like one
 * row of DOT Form DTA-1 / DTA-2M: each place-of-residence group's Male /
 * Female / Total, the Grand Total by sex, and the reported Total.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Support;

use App\Enums\ArrivalResidence;
use App\Models\MonthlyArrivalReport;

/**
 * DTA-1 rule: "Total number must be reported. Sex and Residence entries are
 * optional." Only the Total is required. Every breakdown box may be left
 * blank (not recorded); a residence figure left blank is stored as NULL,
 * never as zero. The Grand Total Male / Female default to the sum of the
 * residence groups (the form's own formula) and may be given on their own
 * when the paper report has sex but no residence. The optional age groups
 * mirror the online Record Arrival form.
 *
 * A report saved before the residence groups existed keeps its recorded
 * Local / Foreign totals until residence figures are entered for it — they
 * are never split into residence groups by guesswork.
 */
final class ManualReportForm
{
    public const IS_PROVISIONAL = false;

    /** The reported total (DOT DTA-1: "Total number must be reported"). */
    public const TOTAL_FIELD = 'total_visitors';

    /** Upper bound for any monthly figure. */
    public const MAX_FIGURE = 1000000;

    /** Grand Total by sex (DTA-1 Grand Total Male / Female) => label. */
    private const SEX_FIELDS = ['party_male' => 'Male', 'party_female' => 'Female'];

    /** Optional age groups => label. */
    private const AGE_FIELDS = ['party_adults' => 'Adults', 'party_children' => 'Children', 'party_seniors' => 'Seniors'];

    private const SEX_GROUP = 'Grand Total by sex';

    /**
     * Field groups as shown on the form: group label => [field => label].
     * A residence field is named res_<group>_<part> and stored in
     * mar_res_<group>_<part>; the others in mar_<field>.
     *
     * @return array<string, array<string, string>>
     */
    public static function groups(): array
    {
        $arrGroups = [];

        foreach (ArrivalResidence::cases() as $objResidence) {
            $arrGroups[$objResidence->label()] = [
                self::residenceField($objResidence, 'male') => 'Male',
                self::residenceField($objResidence, 'female') => 'Female',
                self::residenceField($objResidence, 'total') => 'Total',
            ];
        } // end foreach residence

        return [
            ...$arrGroups,
            self::SEX_GROUP => self::SEX_FIELDS,
            'By age group' => self::AGE_FIELDS,
        ];
    } // end groups

    /**
     * Short help shown under a group's heading.
     *
     * @return array<string, string>
     */
    public static function groupHints(): array
    {
        return [
            self::SEX_GROUP => 'Leave blank to use the Male and Female figures entered by place of residence. Fill in only when the paper report gives the sex of more visitors than that.',
        ];
    } // end groupHints

    /**
     * @return array<string, string> field => label, in form order.
     */
    public static function fields(): array
    {
        return array_merge(...array_values(self::groups()));
    } // end fields

    /**
     * The names validation messages use for the total and each box, e.g.
     * "This Province – Male". Wording only; no rule depends on them.
     *
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        $arrNames = [self::TOTAL_FIELD => 'Total Visitors'];

        foreach (self::groups() as $strGroup => $arrFields) {
            foreach ($arrFields as $strField => $strLabel) {
                $arrNames[$strField] = "{$strGroup} – {$strLabel}";
            } // end foreach field
        } // end foreach group

        return $arrNames;
    } // end attributeNames

    public static function residenceField(ArrivalResidence $objResidence, string $strPart): string
    {
        return "res_{$objResidence->value}_{$strPart}";
    } // end residenceField

    /**
     * Server-side rules for the breakdown fields: each is optional (blank =
     * not recorded on the paper report) and, when given, a whole number.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return array_map(fn () => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_FIGURE], self::fields());
    } // end rules

    /**
     * The reported total is required on its own — it is never derived from
     * a (possibly incomplete) breakdown.
     *
     * @return array<int, string>
     */
    public static function totalRules(): array
    {
        return ['required', 'integer', 'min:0', 'max:'.self::MAX_FIGURE];
    } // end totalRules

    /**
     * A breakdown may be partial (the rest is "Not Specified") but never
     * add up to more than its total: a residence group's Male + Female
     * against its own Total, the residence groups, the Grand Total by sex,
     * and the age groups against the reported Total. The Grand Total Male /
     * Female, when given, can't be less than the residence groups' Male /
     * Female. Shared by Manual Entry and Correct Report.
     *
     * @param  array<string, mixed>  $arrValues  validated input keyed like fields() plus TOTAL_FIELD
     * @param  ?MonthlyArrivalReport  $objExisting  the report being changed, if any
     * @return array<string, string> offending field (or 'residence') => message
     */
    public static function breakdownErrors(array $arrValues, ?MonthlyArrivalReport $objExisting = null): array
    {
        $intTotal = (int) ($arrValues[self::TOTAL_FIELD] ?? 0);
        $arrResidence = self::_residenceSummary($arrValues);
        $arrErrors = [];

        foreach ($arrResidence['groups'] as $strValue => $arrGroup) {
            $intSexSum = (int) $arrGroup['male'] + (int) $arrGroup['female'];

            if ($arrGroup['total'] !== null && $intSexSum > $arrGroup['total']) {
                $strLabel = ArrivalResidence::from($strValue)->label();
                $arrErrors[self::residenceField(ArrivalResidence::from($strValue), 'total')] = "{$strLabel}: Male + Female ({$intSexSum}) is more than its Total ({$arrGroup['total']}).";
            }
        } // end foreach residence group

        if ($arrResidence['sum'] > $intTotal) {
            $arrErrors['residence'] = "The place-of-residence totals add up to {$arrResidence['sum']}, more than the Total Visitors ({$intTotal}).";
        }

        foreach (['party_male' => 'male', 'party_female' => 'female'] as $strField => $strPart) {
            $intGiven = self::_countOrNull($arrValues[$strField] ?? null);
            $intByResidence = (int) $arrResidence[$strPart];

            if ($intGiven !== null && $intGiven < $intByResidence) {
                $arrErrors[$strField] = 'Grand Total '.self::SEX_FIELDS[$strField]." ({$intGiven}) is less than the ".self::SEX_FIELDS[$strField]." visitors entered by place of residence ({$intByResidence}).";
            }
        } // end foreach sex field

        $intSexSum = (int) self::_grandSex($arrValues, $arrResidence, 'male') + (int) self::_grandSex($arrValues, $arrResidence, 'female');

        if ($intSexSum > $intTotal && ! isset($arrErrors['party_male'])) {
            $arrErrors['party_male'] = "Male + Female ({$intSexSum}) is more than the Total Visitors ({$intTotal}).";
        }

        $intAgeSum = 0;

        foreach (array_keys(self::AGE_FIELDS) as $strField) {
            $intAgeSum += (int) ($arrValues[$strField] ?? 0);
        } // end foreach age field

        if ($intAgeSum > $intTotal) {
            $arrErrors['party_adults'] = implode(' + ', self::AGE_FIELDS)." ({$intAgeSum}) is more than the Total Visitors ({$intTotal}).";
        }

        if (self::_keepsLegacyResidence($arrResidence, $objExisting)) {
            $intLegacySum = (int) $objExisting->mar_party_local + (int) $objExisting->mar_party_foreign;

            if ($intLegacySum > $intTotal) {
                $arrErrors[self::TOTAL_FIELD] = "The Local + Foreign figures recorded before the place-of-residence groups ({$intLegacySum}) are more than the Total Visitors ({$intTotal}). Enter the place-of-residence figures instead.";
            }
        }

        return $arrErrors;
    } // end breakdownErrors

    /**
     * The mar_* columns to store from validated input: the reported total
     * as typed, the residence groups (NULL where not recorded, a group's
     * Total defaulting to its Male + Female), the Grand Total by sex
     * (defaulting to the residence groups' sum), the derived Local
     * (Philippines) / Foreign totals, and the age groups. Blank sex and age
     * figures are stored as 0 known visitors in their non-nullable columns,
     * as before; the official report shows the rest as Not Specified.
     *
     * @param  array<string, mixed>  $arrValidated
     * @param  ?MonthlyArrivalReport  $objExisting  the report being changed, if any
     * @return array<string, int|null>
     */
    public static function figures(array $arrValidated, ?MonthlyArrivalReport $objExisting = null): array
    {
        $arrResidence = self::_residenceSummary($arrValidated);
        $arrFigures = [];

        foreach ($arrResidence['groups'] as $strValue => $arrGroup) {
            $objResidence = ArrivalResidence::from($strValue);

            foreach (['male', 'female', 'total'] as $strPart) {
                $arrFigures[$objResidence->reportColumn($strPart)] = $arrGroup[$strPart];
            } // end foreach part
        } // end foreach residence group

        $arrFigures['mar_party_male'] = (int) self::_grandSex($arrValidated, $arrResidence, 'male');
        $arrFigures['mar_party_female'] = (int) self::_grandSex($arrValidated, $arrResidence, 'female');

        if (self::_keepsLegacyResidence($arrResidence, $objExisting)) {
            $arrFigures['mar_party_local'] = (int) $objExisting->mar_party_local;
            $arrFigures['mar_party_foreign'] = (int) $objExisting->mar_party_foreign;
        } else {
            $arrFigures['mar_party_local'] = (int) $arrResidence['philippines'];
            $arrFigures['mar_party_foreign'] = (int) $arrResidence['foreign'];
        }

        foreach (array_keys(self::AGE_FIELDS) as $strField) {
            $arrFigures['mar_'.$strField] = (int) ($arrValidated[$strField] ?? 0);
        } // end foreach age field

        $arrFigures['mar_total_visitors'] = (int) $arrValidated[self::TOTAL_FIELD];

        return $arrFigures;
    } // end figures

    /**
     * The value a form box starts with for $objReport: a residence figure as
     * stored (blank when NULL), and a sex or age figure as stored — except a
     * 0 whose group doesn't cover the total, which is shown blank because
     * it can't be told apart from "not recorded".
     */
    public static function formValue(?MonthlyArrivalReport $objReport, string $strField): ?int
    {
        if ($objReport === null) {
            return null;
        }

        if (str_starts_with($strField, 'res_')) {
            $mixValue = $objReport->{'mar_'.$strField};

            return $mixValue === null ? null : (int) $mixValue;
        }

        $arrGroupColumns = array_key_exists($strField, self::SEX_FIELDS)
            ? ['mar_party_male', 'mar_party_female']
            : ['mar_party_adults', 'mar_party_children', 'mar_party_seniors'];
        $intKnownSum = array_sum(array_map(fn (string $strColumn) => (int) $objReport->{$strColumn}, $arrGroupColumns));

        return OfficialReportBuilder::knownPart((int) $objReport->{'mar_'.$strField}, $intKnownSum, (int) $objReport->mar_total_visitors);
    } // end formValue

    /**
     * The report's Local / Foreign totals recorded before the residence
     * groups, when they are kept as-is (see the class note) — for the
     * form's notice. NULL when they aren't.
     *
     * @return ?array{local: int, foreign: int}
     */
    public static function legacyResidence(?MonthlyArrivalReport $objReport): ?array
    {
        $blnHasLegacy = $objReport !== null
            && ! $objReport->hasResidenceBreakdown()
            && ((int) $objReport->mar_party_local + (int) $objReport->mar_party_foreign) > 0;

        return $blnHasLegacy
            ? ['local' => (int) $objReport->mar_party_local, 'foreign' => (int) $objReport->mar_party_foreign]
            : null;
    } // end legacyResidence

    /**
     * Each residence group's figures from input (Total defaulting to Male +
     * Female), and their sums.
     *
     * @param  array<string, mixed>  $arrValues
     * @return array{groups: array<string, array{male: ?int, female: ?int, total: ?int}>, has: bool, sum: int, male: ?int, female: ?int, philippines: ?int, foreign: ?int}
     */
    private static function _residenceSummary(array $arrValues): array
    {
        $arrSummary = ['groups' => [], 'has' => false, 'sum' => 0, 'male' => null, 'female' => null, 'philippines' => null, 'foreign' => null];

        foreach (ArrivalResidence::cases() as $objResidence) {
            $intMale = self::_countOrNull($arrValues[self::residenceField($objResidence, 'male')] ?? null);
            $intFemale = self::_countOrNull($arrValues[self::residenceField($objResidence, 'female')] ?? null);
            $intTotal = ArrivalResidence::effectiveTotal($intMale, $intFemale, self::_countOrNull($arrValues[self::residenceField($objResidence, 'total')] ?? null));

            $arrSummary['groups'][$objResidence->value] = ['male' => $intMale, 'female' => $intFemale, 'total' => $intTotal];

            if ($intTotal === null) {
                continue;
            }

            $arrSummary['has'] = true;
            $arrSummary['sum'] += $intTotal;
            $arrSummary['male'] = $intMale === null ? $arrSummary['male'] : (int) $arrSummary['male'] + $intMale;
            $arrSummary['female'] = $intFemale === null ? $arrSummary['female'] : (int) $arrSummary['female'] + $intFemale;

            if ($objResidence->isPhilippines()) {
                $arrSummary['philippines'] = (int) $arrSummary['philippines'] + $intTotal;
            } else {
                $arrSummary['foreign'] = $intTotal;
            }
        } // end foreach residence

        return $arrSummary;
    } // end _residenceSummary

    /**
     * Grand Total Male or Female: as given, else the residence groups' sum.
     *
     * @param  array<string, mixed>  $arrValues
     * @param  array<string, mixed>  $arrResidence  _residenceSummary()
     */
    private static function _grandSex(array $arrValues, array $arrResidence, string $strPart): ?int
    {
        return self::_countOrNull($arrValues["party_{$strPart}"] ?? null) ?? $arrResidence[$strPart];
    } // end _grandSex

    /**
     * Whether the report's Local / Foreign totals recorded before the
     * residence groups are kept: the report has no residence figures and
     * none were entered now.
     *
     * @param  array<string, mixed>  $arrResidence  _residenceSummary()
     */
    private static function _keepsLegacyResidence(array $arrResidence, ?MonthlyArrivalReport $objExisting): bool
    {
        return ! $arrResidence['has'] && $objExisting !== null && ! $objExisting->hasResidenceBreakdown();
    } // end _keepsLegacyResidence

    private static function _countOrNull(mixed $mixValue): ?int
    {
        return $mixValue === null || $mixValue === '' ? null : (int) $mixValue;
    } // end _countOrNull
}
