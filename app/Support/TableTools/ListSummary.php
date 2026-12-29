<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Illuminate\Support\Facades\DB;

/** Counts (or totals of a number column) of a list as it is searched and filtered, divided by one or two of its groups. */
final class ListSummary
{
    /** @return array<string, string> the groups this account may use: key => label */
    public static function groups(PreparedTable $table): array
    {
        $out = [];
        foreach ($table->definition->groups() as $group) {
            if (isset($table->filters[$group->key]) && $table->filters[$group->key]['options'] !== []) {
                $out[$group->key] = __($table->filters[$group->key]['filter']->label);
            }
        }

        return $out;
    }

    /** @return array<string, string> what can be measured: "rows", or a number column of the list */
    public static function measures(PreparedTable $table): array
    {
        $out = ['rows' => __('tables.measure_rows')];
        foreach ($table->columns as $column) {
            if (in_array($column->key, $table->definition->measures(), true)) {
                $out[$column->key] = __('tables.measure_total', ['column' => $column->heading()]);
            }
        }

        return $out;
    }

    /**
     * @return array{by: string, by2: string, measure: string, rows: list<array{key: string, label: string, link: bool, total: float, cells: array<string, float>}>, columns: list<array{key: string, label: string, link: bool}>, total: float}
     */
    public static function of(PreparedTable $table, string $by, string $by2, string $measure): array
    {
        $groups = self::groups($table);
        $by = isset($groups[$by]) ? $by : (string) array_key_first($groups);
        $by2 = isset($groups[$by2]) && $by2 !== $by ? $by2 : '';
        $measure = isset(self::measures($table)[$measure]) ? $measure : 'rows';
        $select = collect($table->definition->groups())->pluck('select', 'key');
        $query = $table->query()->reorder()->select(DB::raw("({$select[$by]}) as g"))->selectRaw($by2 === '' ? 'NULL as g2' : "({$select[$by2]}) as g2");
        $column = collect($table->columns)->firstWhere('key', $measure);
        $query->selectRaw($column === null ? '1 as m' : "({$column->select}) as m");

        $cells = [];
        foreach (DB::query()->fromSub($query, 't')->groupBy('g', 'g2')->get(['g', 'g2', DB::raw('SUM(m) as n')]) as $row) {
            // A value no filter offers (an item switched off since) is shown, but does not open anything.
            [$a] = self::named($table, $by, $row->g);
            [$b] = $by2 === '' ? [''] : self::named($table, $by2, $row->g2);
            $cells[$a][$b] = ($cells[$a][$b] ?? 0) + (float) $row->n;
        }
        $totals = array_map(fn (array $row) => array_sum($row), $cells);
        $across = [];
        foreach ($cells as $row) {
            foreach ($row as $key => $n) {
                $across[$key] = ($across[$key] ?? 0) + $n;
            }
        }
        $line = fn (string $group, string $key) => ['key' => $key, 'label' => self::named($table, $group, $key)[1], 'link' => ! in_array($key, ['', '?'], true)];

        return ['by' => $by, 'by2' => $by2, 'measure' => $measure, 'total' => (float) array_sum($totals),
            'columns' => $by2 === '' ? [] : array_map(fn ($key) => $line($by2, (string) $key), self::order($table, $by2, $across)),
            'rows' => array_map(fn ($key) => $line($by, (string) $key) + ['total' => $totals[$key], 'cells' => $cells[$key]], self::order($table, $by, $totals))];
    }

    /** @return array{0: string, 1: string} the key and the words of a value; "" is not recorded, "?" is no longer offered */
    private static function named(PreparedTable $table, string $group, mixed $value): array
    {
        $options = $table->filters[$group]['options'];

        return match (true) {
            $value === null || $value === '' => ['', __('tables.group_none')],
            isset($options[$value]) => [(string) $value, (string) $options[$value]],
            default => ['?', __('tables.group_other')],
        };
    }

    /** Months and ages in their own order, the rest from the largest; what is not recorded comes last. @return list<string|int> */
    private static function order(PreparedTable $table, string $group, array $totals): array
    {
        $place = array_flip(array_map('strval', array_keys($table->filters[$group]['options'])));
        $keys = array_keys($totals);
        usort($keys, function ($a, $b) use ($totals, $place, $group) {
            $last = fn ($k) => in_array((string) $k, ['', '?'], true);

            return [$last($a), in_array($group, ['month', 'age'], true) ? ($place[$a] ?? 0) : -$totals[$a], $place[$a] ?? 0] <=> [$last($b), in_array($group, ['month', 'age'], true) ? ($place[$b] ?? 0) : -$totals[$b], $place[$b] ?? 0];
        });

        return $keys;
    }
}
