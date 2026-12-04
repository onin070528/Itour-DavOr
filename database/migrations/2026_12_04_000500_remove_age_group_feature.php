<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Removes the retired Age Group feature (Adults / Children / Seniors)
 * from the database: strips the age keys from saved municipal report
 * snapshots and from operation-log payloads (every record is kept), then
 * drops the six age columns of tbl_arrivals and tbl_monthly_arrival_reports.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Approved removal of historical age data (2026-12-04).
 *
 * up():
 *  1. tbl_municipal_reports.mrp_frozen_snapshot: removes the adults /
 *     children / seniors figures from grand_total, each group's subtotal,
 *     and each establishment row. Everything else in the snapshot (the
 *     verification code, signatures, other figures) is kept as it was.
 *  2. tbl_operation_logs.opl_old_values / opl_new_values: removes the age
 *     keys and keeps every log record. The table is append-only through
 *     the OperationLog model (AppendOnly trait); this one approved cleanup
 *     writes through the query builder instead. A payload that is not valid
 *     JSON is left exactly as it is and reported.
 *  3. Drops arr_party_adults / _children / _seniors and mar_party_adults /
 *     _children / _seniors (no index, view or foreign key uses them).
 *
 * Rollback: down() adds the six columns back with their original
 * definitions (arr_*: nullable, no default; mar_*: NOT NULL default 0) but
 * no values. Removed figures are never re-created or guessed. The snapshot
 * and log cleanup cannot be reversed by a migration. To recover the
 * original data, restore the database backup made before this migration
 * ran (pg_dump custom format).
 */
return new class extends Migration
{
    /** The age columns, by table. */
    private const AGE_COLUMNS = [
        'tbl_arrivals' => ['arr_party_adults', 'arr_party_children', 'arr_party_seniors'],
        'tbl_monthly_arrival_reports' => ['mar_party_adults', 'mar_party_children', 'mar_party_seniors'],
    ];

    /** Age figure keys in an official report row (snapshot rows, subtotals, grand total). */
    public const SNAPSHOT_KEYS = ['adults', 'children', 'seniors'];

    /** Log entity types whose payloads may also carry request-style age keys. */
    private const REPORTING_ENTITY_TYPES = ['arrival', 'monthly_arrival_report', 'municipal_report'];

    /** Payloads that could not be cleaned safely: "table#id column: reason". */
    public array $arrSkipped = [];

    public function up(): void
    {
        $this->_cleanSnapshots();
        $this->_cleanOperationLogs();

        foreach (self::AGE_COLUMNS as $strTable => $arrColumns) {
            $arrExisting = array_values(array_filter($arrColumns, fn (string $strColumn) => Schema::hasColumn($strTable, $strColumn)));

            if ($arrExisting !== []) {
                Schema::table($strTable, function (Blueprint $objTable) use ($arrExisting) {
                    $objTable->dropColumn($arrExisting);
                });
            }
        } // end foreach table

        $this->_reportSkipped();
    }

    public function down(): void
    {
        // Structure only: the removed values are not re-created.
        Schema::table('tbl_arrivals', function (Blueprint $objTable) {
            foreach (self::AGE_COLUMNS['tbl_arrivals'] as $strColumn) {
                if (! Schema::hasColumn('tbl_arrivals', $strColumn)) {
                    $objTable->unsignedInteger($strColumn)->nullable();
                }
            } // end foreach column
        });

        Schema::table('tbl_monthly_arrival_reports', function (Blueprint $objTable) {
            foreach (self::AGE_COLUMNS['tbl_monthly_arrival_reports'] as $strColumn) {
                if (! Schema::hasColumn('tbl_monthly_arrival_reports', $strColumn)) {
                    $objTable->unsignedInteger($strColumn)->default(0);
                }
            } // end foreach column
        });
    }

    /**
     * A municipal report snapshot without its age figures, or NULL when it
     * has none (nothing to change). Only grand_total, groups.*.subtotal and
     * groups.*.rows.* are touched.
     *
     * @param  array<string, mixed>  $arrSnapshot
     * @return ?array<string, mixed>
     */
    public function stripSnapshot(array $arrSnapshot): ?array
    {
        $blnIsChanged = false;
        $fnStrip = function (mixed $mixRow) use (&$blnIsChanged): mixed {
            if (! is_array($mixRow)) {
                return $mixRow;
            }

            foreach (self::SNAPSHOT_KEYS as $strKey) {
                if (array_key_exists($strKey, $mixRow)) {
                    unset($mixRow[$strKey]);
                    $blnIsChanged = true;
                }
            } // end foreach key

            return $mixRow;
        };

        if (array_key_exists('grand_total', $arrSnapshot)) {
            $arrSnapshot['grand_total'] = $fnStrip($arrSnapshot['grand_total']);
        }

        if (is_array($arrSnapshot['groups'] ?? null)) {
            foreach ($arrSnapshot['groups'] as $strCategory => $mixGroup) {
                if (! is_array($mixGroup)) {
                    continue;
                }

                if (array_key_exists('subtotal', $mixGroup)) {
                    $mixGroup['subtotal'] = $fnStrip($mixGroup['subtotal']);
                }

                if (is_array($mixGroup['rows'] ?? null)) {
                    $mixGroup['rows'] = array_map($fnStrip, $mixGroup['rows']);
                }

                $arrSnapshot['groups'][$strCategory] = $mixGroup;
            } // end foreach group
        }

        return $blnIsChanged ? $arrSnapshot : null;
    } // end stripSnapshot

    /**
     * An operation-log payload without its age keys, at any depth, or NULL
     * when it has none. The age column names are removed from every log;
     * the request-style names (adults, party_adults, ...) only from the
     * logs of arrivals and reports, where they can only mean age groups.
     *
     * @param  array<mixed>  $arrPayload
     * @return ?array<mixed>
     */
    public function stripLogPayload(array $arrPayload, ?string $strEntityType): ?array
    {
        $arrKeys = array_merge(...array_values(self::AGE_COLUMNS));

        if (in_array($strEntityType, self::REPORTING_ENTITY_TYPES, true)) {
            $arrKeys = [...$arrKeys, ...self::SNAPSHOT_KEYS, 'party_adults', 'party_children', 'party_seniors'];
        }

        $blnIsChanged = false;
        $fnStrip = function (array $arrValue) use (&$fnStrip, &$blnIsChanged, $arrKeys): array {
            foreach ($arrValue as $mixKey => $mixItem) {
                if (is_string($mixKey) && in_array($mixKey, $arrKeys, true)) {
                    unset($arrValue[$mixKey]);
                    $blnIsChanged = true;
                } elseif (is_array($mixItem)) {
                    $arrValue[$mixKey] = $fnStrip($mixItem);
                }
            } // end foreach item

            return $arrValue;
        };

        $arrStripped = $fnStrip($arrPayload);

        return $blnIsChanged ? $arrStripped : null;
    } // end stripLogPayload

    /**
     * Step 1: the saved municipal report snapshots.
     */
    private function _cleanSnapshots(): void
    {
        if (! Schema::hasColumn('tbl_municipal_reports', 'mrp_frozen_snapshot')) {
            return;
        }

        DB::table('tbl_municipal_reports')
            ->whereNotNull('mrp_frozen_snapshot')
            ->orderBy('mrp_id')
            ->chunkById(200, function ($objRows) {
                foreach ($objRows as $objRow) {
                    $arrSnapshot = $this->_decode($objRow->mrp_frozen_snapshot, "tbl_municipal_reports#{$objRow->mrp_id} mrp_frozen_snapshot");

                    if ($arrSnapshot === null) {
                        continue;
                    }

                    $arrStripped = $this->stripSnapshot($arrSnapshot);

                    if ($arrStripped !== null) {
                        DB::table('tbl_municipal_reports')
                            ->where('mrp_id', $objRow->mrp_id)
                            ->update(['mrp_frozen_snapshot' => json_encode($arrStripped)]);
                    }
                } // end foreach report
            }, 'mrp_id');
    } // end _cleanSnapshots

    /**
     * Step 2: the operation-log payloads. Only rows whose text mentions an
     * age key are read.
     */
    private function _cleanOperationLogs(): void
    {
        if (! Schema::hasTable('tbl_operation_logs')) {
            return;
        }

        $arrNeedles = ['%adults%', '%children%', '%seniors%'];

        DB::table('tbl_operation_logs')
            ->where(function ($objQuery) use ($arrNeedles) {
                foreach (['opl_old_values', 'opl_new_values'] as $strColumn) {
                    foreach ($arrNeedles as $strNeedle) {
                        $objQuery->orWhereRaw("CAST({$strColumn} AS TEXT) LIKE ?", [$strNeedle]);
                    } // end foreach needle
                } // end foreach column
            })
            ->orderBy('opl_id')
            ->chunkById(200, function ($objRows) {
                foreach ($objRows as $objRow) {
                    $arrChanges = [];

                    foreach (['opl_old_values', 'opl_new_values'] as $strColumn) {
                        if ($objRow->{$strColumn} === null) {
                            continue;
                        }

                        $arrPayload = $this->_decode($objRow->{$strColumn}, "tbl_operation_logs#{$objRow->opl_id} {$strColumn}");
                        $arrStripped = $arrPayload === null ? null : $this->stripLogPayload($arrPayload, $objRow->opl_entity_type);

                        if ($arrStripped !== null) {
                            $arrChanges[$strColumn] = json_encode($arrStripped);
                        }
                    } // end foreach payload column

                    if ($arrChanges !== []) {
                        DB::table('tbl_operation_logs')->where('opl_id', $objRow->opl_id)->update($arrChanges);
                    }
                } // end foreach log
            }, 'opl_id');
    } // end _cleanOperationLogs

    /**
     * A stored JSON object/array as a PHP array, or NULL (record left as it
     * is, and reported) when it is not valid JSON or not an object/array.
     *
     * @return ?array<mixed>
     */
    private function _decode(mixed $mixValue, string $strWhere): ?array
    {
        if (is_array($mixValue)) {
            return $mixValue;
        }

        try {
            $mixDecoded = json_decode((string) $mixValue, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $objException) {
            $this->arrSkipped[] = "{$strWhere}: not valid JSON ({$objException->getMessage()}); left unchanged.";

            return null;
        }

        if (! is_array($mixDecoded)) {
            $this->arrSkipped[] = "{$strWhere}: not a JSON object or array; left unchanged.";

            return null;
        }

        return $mixDecoded;
    } // end _decode

    /**
     * Lists the payloads left unchanged in the migrate command's output.
     */
    private function _reportSkipped(): void
    {
        $blnIsConsole = app()->runningInConsole() && ! app()->runningUnitTests();

        if ($this->arrSkipped === [] || ! $blnIsConsole) {
            return;
        }

        echo PHP_EOL.'Age removal: payloads left unchanged (not valid JSON):'.PHP_EOL;

        foreach ($this->arrSkipped as $strLine) {
            echo '  - '.$strLine.PHP_EOL;
        } // end foreach skipped
    } // end _reportSkipped
};
