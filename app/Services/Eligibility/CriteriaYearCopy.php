<?php

namespace App\Services\Eligibility;

use Illuminate\Support\Facades\DB;

/**
 * Copies every criterion of one year, as it stands now (site edits included), with its conditions to another year. The copy is in force
 * from 1 January to 31 December of the new year. Does nothing when the new year already has criteria, so running it again is safe.
 */
final class CriteriaYearCopy
{
    /** @return int how many criteria were copied */
    public static function run(int $from, int $to): int
    {
        return DB::transaction(function () use ($from, $to) {
            if (DB::table('eligibility_criteria')->where('year', $to)->exists()) {
                return 0;
            }
            $stamps = ['created_at' => now(), 'updated_at' => now()];
            $criteria = DB::table('eligibility_criteria')->where('year', $from)->orderBy('id')->get();
            foreach ($criteria as $criterion) {
                $row = (array) $criterion;
                unset($row['id']);
                $id = DB::table('eligibility_criteria')->insertGetId(array_merge($row, ['year' => $to, 'valid_from' => $to.'-01-01', 'valid_to' => $to.'-12-31'], $stamps));
                foreach (DB::table('eligibility_conditions')->where('criterion_id', $criterion->id)->orderBy('id')->get() as $condition) {
                    $copy = (array) $condition;
                    unset($copy['id']);
                    DB::table('eligibility_conditions')->insert(array_merge($copy, ['criterion_id' => $id], $stamps));
                }
            }

            return $criteria->count();
        });
    }
}
