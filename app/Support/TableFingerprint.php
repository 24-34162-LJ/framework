<?php

/*
 * FILE PURPOSE
 * File   : app/Support/TableFingerprint.php
 * Feature: Live updates
 * Purpose: A few cheap aggregate numbers that change whenever a table's rows change, for the
 *          "has anything changed?" endpoints. The AstraTrack tables have no updated_at column,
 *          so a change is detected from: row count and highest id (added/deleted rows), counts
 *          per status (a status edited in place), and sums of chosen columns (amounts,
 *          assignments). A table that does not exist is skipped. Plain SQL: MySQL and SQLite.
 */

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class TableFingerprint
{
    /**
     * @param  callable(Builder): Builder|null  $scope  narrows the rows (e.g. one shipment's children)
     * @param  list<string>  $groupBy  status-like columns: counts per value
     * @param  list<string>  $sums  numeric columns to add up
     * @param  list<string>  $counted  nullable columns: how many are set
     * @return array<int|string, mixed>
     */
    public static function of(string $table, string $key, array $groupBy = [], array $sums = [], array $counted = [], ?callable $scope = null): array
    {
        $query = fn (): Builder => $scope ? $scope(DB::table($table)) : DB::table($table);

        try {
            $select = ['COUNT(*) AS n', "MAX({$key}) AS top"];
            foreach ($sums as $i => $column) {
                $select[] = "SUM({$column}) AS s{$i}";
            }
            foreach ($counted as $i => $column) {
                $select[] = "COUNT({$column}) AS c{$i}";
            }
            $print = [(array) $query()->selectRaw(implode(', ', $select))->first()];

            foreach ($groupBy as $column) {
                $print[] = $query()->selectRaw("{$column} AS v, COUNT(*) AS n")
                    ->groupBy($column)->orderBy($column)->pluck('n', 'v')->all();
            }

            return $print;
        } catch (QueryException) {
            return [];   // table not there (older install or a test database)
        }
    }
}
