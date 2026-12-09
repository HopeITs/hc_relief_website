<?php

declare(strict_types=1);

namespace App\Services\LegacyScoring;

use App\Models\Account;
use App\Services\AccountAccess;
use Illuminate\Support\Facades\DB;

/**
 * The desktop scoring archive, read only (owner, 2026-12-08: the new system does not score). Marks and weights are shown exactly as they
 * were imported: nothing here writes, recalculates or creates a mark, and a visit made in the new system simply has none.
 */
final class ScoreArchive
{
    public const CAPABILITY = 'visits.view';

    public function __construct(private AccountAccess $access) {}

    /**
     * The archived score of one visit, or null when the visit has none (every new visit). A visit missing, archived or in a center the
     * account cannot use answers 404; a center where the account lacks visits.view answers 403.
     *
     * @return array{visit: array<string, mixed>, final_mark: ?string, imported_at: ?string, sections: list<array{key: string, rows: list<array{label: string, raw: bool, values: list<mixed>, mark: mixed, kind: string}>}>}|null
     */
    public function visit(Account $actor, int $center, int $visitId): ?array
    {
        AccountAccess::forget();
        abort_unless($this->access->anyCenters($actor)->contains('id', $center), 404);
        abort_unless($this->access->check($actor, $center, self::CAPABILITY), 403);
        $visit = DB::table('visits as v')->join('families as f', 'f.id', '=', 'v.family_id')
            ->where('v.center_id', $center)->where('v.id', $visitId)->whereNull('v.deleted_at')
            ->where('f.center_id', $center)->whereNull('f.deleted_at')
            ->first(['v.id', 'v.family_id', 'f.code as family_code', 'v.name', 'v.state', 'v.scheduled_on', 'v.visited_on']);
        abort_if($visit === null, 404);

        $score = DB::table('legacy_family_scores')->where('center_id', $center)->where('visit_id', $visitId)->where('family_id', $visit->family_id)->whereNull('deleted_at')->first();
        if ($score === null) {
            return null;
        }

        return [
            'visit' => (array) $visit,
            'final_mark' => $score->final_mark,
            'imported_at' => $score->created_at,
            'sections' => self::sections(json_decode($score->parts, true, 512, JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * Every column of the archived row placed once, in the layout's order; columns the layout does not name go to "other" under their
     * desktop name. Values are returned untouched (strings, numbers or null as stored).
     *
     * @param  array<string, mixed>  $parts
     * @return list<array{key: string, rows: list<array{label: string, raw: bool, values: list<mixed>, mark: mixed, kind: string}>}>
     */
    public static function sections(array $parts): array
    {
        $used = [];
        $sections = [];
        foreach (ScoreLayout::SECTIONS as $key => $rows) {
            $out = [];
            foreach ($rows as $row) {
                [$label, $valueColumns, $markColumn] = $row;
                $present = array_values(array_filter([...$valueColumns, $markColumn], fn ($c) => $c !== null && array_key_exists($c, $parts)));
                if ($present === []) {
                    continue;
                }
                array_push($used, ...$present);
                $out[] = [
                    'label' => $label,
                    'raw' => false,
                    'values' => array_map(fn ($c) => $parts[$c], array_values(array_filter($valueColumns, fn ($c) => array_key_exists($c, $parts)))),
                    'mark' => $markColumn !== null && array_key_exists($markColumn, $parts) ? $parts[$markColumn] : null,
                    'kind' => $row[3] ?? 'row',
                ];
            }
            if ($out !== []) {
                $sections[] = ['key' => $key, 'rows' => $out];
            }
        }
        $other = [];
        foreach ($parts as $column => $value) {
            if (! in_array($column, $used, true)) {
                $other[] = ['label' => (string) $column, 'raw' => true, 'values' => [$value], 'mark' => null, 'kind' => 'row'];
            }
        }
        if ($other !== []) {
            $sections[] = ['key' => 'other', 'rows' => $other];
        }

        return $sections;
    }

    /**
     * The archived weight tables, grouped by desktop table. Visible to an account holding visits.view in any center (the weights are
     * global).
     *
     * @return list<array{table: string, rows: list<array{column: string, option: ?string, members: ?int, min: ?string, max: ?string, mark: string, active: bool}>}>
     */
    public function rules(Account $actor): array
    {
        AccountAccess::forget();
        abort_if($this->access->centers($actor, self::CAPABILITY)->isEmpty(), 403);
        $groups = [];
        foreach (DB::table('legacy_scoring_rules')->orderBy('factor')->orderByRaw('CAST(option_key AS UNSIGNED)')->orderBy('id')->get() as $r) {
            [$table, $column] = array_pad(explode('.', $r->factor, 2), 2, '');
            $note = is_string($r->note) ? (json_decode($r->note, true) ?: []) : [];
            $option = $note['name'] ?? $note['type'] ?? null;
            $groups[$table][] = [
                'column' => $column,
                'option' => $option === null ? (string) $r->option_key : (string) $option,
                'members' => $r->members_count === null ? null : (int) $r->members_count,
                'min' => $r->range_min,
                'max' => $r->range_max,
                'mark' => $r->mark,
                'active' => (bool) $r->is_active,
            ];
        }

        return array_map(fn ($table, $rows) => ['table' => $table, 'rows' => $rows], array_keys($groups), array_values($groups));
    }
}
