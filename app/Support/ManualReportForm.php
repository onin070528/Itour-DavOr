<?php

/*
 * System     : iTOUR - Integrated Tourism Information and Monitoring System
 * Purpose    : The single definition of the Manual/Paper monthly report fields — labels, validation, and totals.
 * Programmer : <name(s)>
 * Copyright  : 2026 University of Mindanao. All rights reserved.
 */

namespace App\Support;

/**
 * PROVISIONAL. The official PTO paper monthly report form has not been
 * provided yet, so Manual Entry temporarily reuses the breakdown columns a
 * digital report already stores on monthly_arrival_reports (sex, age
 * group, residence). Those columns feed verification, consolidation, and
 * the official A4 report, so they are kept as-is for compatibility.
 *
 * When the official form arrives, update the groups below (and add any
 * new columns with a migration); the Manual Entry form, its validation,
 * and the stored totals all read from here, so nothing else needs to
 * change to pick the new fields up.
 */
final class ManualReportForm
{
    public const IS_PROVISIONAL = true;

    /**
     * Field groups as shown on the form: group label => [column => label].
     *
     * @return array<string, array<string, string>>
     */
    public static function groups(): array
    {
        return [
            'By sex' => [
                'party_male' => 'Male',
                'party_female' => 'Female',
            ],
            'By age group' => [
                'party_adults' => 'Adults',
                'party_children' => 'Children',
                'party_seniors' => 'Seniors',
            ],
            'By residence' => [
                'party_local' => 'Local',
                'party_foreign' => 'Foreign',
            ],
        ];
    } // end groups

    /**
     * @return array<string, string> column => label, in form order.
     */
    public static function fields(): array
    {
        return array_merge(...array_values(self::groups()));
    } // end fields

    /** The reported total (DOT DTA-1: "Total number must be reported"). */
    public const TOTAL_FIELD = 'total_visitors';

    /** Upper bound for any monthly figure. */
    public const MAX_FIGURE = 1000000;

    /**
     * Server-side rules for the breakdown fields: each is optional (blank =
     * not specified on the paper report) and, when given, a whole number.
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
     * D4: a breakdown group may add up to less than the total (the rest is
     * "Not Specified" on the official report) but never to more. Shared by
     * Manual Entry and the LGU correction form.
     *
     * @param  array<string, mixed>  $arrValues  validated input keyed like fields() plus TOTAL_FIELD
     * @return array<string, string> first field of each offending group => message
     */
    public static function breakdownErrors(array $arrValues): array
    {
        $intTotal = (int) ($arrValues[self::TOTAL_FIELD] ?? 0);
        $arrErrors = [];

        foreach (self::groups() as $arrFields) {
            $intSum = 0;

            foreach (array_keys($arrFields) as $strField) {
                $intSum += (int) ($arrValues[$strField] ?? 0);
            } // end foreach field

            if ($intSum > $intTotal) {
                $arrErrors[array_key_first($arrFields)] = implode(' + ', $arrFields)." ({$intSum}) is more than the Total Visitors ({$intTotal}).";
            }
        } // end foreach group

        return $arrErrors;
    } // end breakdownErrors

    /**
     * The mar_* columns to store from validated input: the reported total
     * as typed, and each breakdown figure (a blank one is stored as 0 known
     * visitors, so the official report shows the rest as Not Specified).
     *
     * @param  array<string, mixed>  $arrValidated
     * @return array<string, int>
     */
    public static function figures(array $arrValidated): array
    {
        $arrFigures = [];

        foreach (array_keys(self::fields()) as $strColumn) {
            $arrFigures['mar_'.$strColumn] = (int) ($arrValidated[$strColumn] ?? 0);
        }

        $arrFigures['mar_total_visitors'] = (int) $arrValidated[self::TOTAL_FIELD];

        return $arrFigures;
    } // end figures
}
