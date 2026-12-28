<?php

namespace App\Services\Eligibility;

use App\Models\Account;
use App\Services\AccountAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * T21: tells, for each family, whether it is inside or outside the active criteria and which criterion it matches.
 *
 * A criterion matches when every normal condition holds and no exclusion condition holds. Criteria are tried in their sort order and
 * the first match is reported. A criterion without normal conditions never matches (it would accept everyone). A condition whose fact is
 * unknown (no birth date, for example) does not hold. The year defaults to the latest year that has an active criterion.
 * The result is advice for staff and for the complaint form; it never changes a family or a payout list. Needs families.view in the center.
 */
final class EligibilityEvaluator
{
    public function __construct(private AccountAccess $access, private EligibilityFacts $facts) {}

    private function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'families.view'), 403);
    }

    /** Active criteria whose period covers today (a criterion without dates is always in force). */
    private function inForce(): Builder
    {
        $day = now()->toDateString();

        return DB::table('eligibility_criteria')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $day))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $day));
    }

    /** The year of the newest criterion in force today; null when none is in force. */
    public function currentYear(): ?int
    {
        $year = $this->inForce()->max('year');

        return $year === null ? null : (int) $year;
    }

    /** Whether a criterion row is in force today. */
    public function isInForce(object $criterion): bool
    {
        $day = now()->toDateString();

        return (bool) $criterion->is_active
            && ($criterion->valid_from === null || (string) $criterion->valid_from <= $day)
            && ($criterion->valid_to === null || (string) $criterion->valid_to >= $day);
    }

    /** @return Collection<int, object> active criteria of the year with their `conditions`, in sort order */
    public function criteria(?int $year = null, ?int $program = null): Collection
    {
        if ($year === null && $this->currentYear() === null) {
            return collect();
        }
        $criteria = ($year === null ? $this->inForce() : DB::table('eligibility_criteria')->where('is_active', true)->where('year', $year))
            ->when($program !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('program_id')->orWhere('program_id', $program)))
            ->orderBy('sort_order')->orderBy('id')->get();
        $conditions = DB::table('eligibility_conditions')->whereIn('criterion_id', $criteria->pluck('id'))->orderBy('id')->get()->groupBy('criterion_id');

        return $criteria->map(function ($c) use ($conditions) {
            $c->conditions = ($conditions[$c->id] ?? collect())->map(function ($k) {
                $k->value = $k->value === null ? null : json_decode((string) $k->value, true);

                return $k;
            })->values();

            return $c;
        });
    }

    /** Whether one condition holds for the facts. */
    public static function holds(object $condition, array $facts): bool
    {
        $field = $condition->field;
        if (! array_key_exists($field, $facts) || $facts[$field] === null) {
            return false;
        }
        $fact = $facts[$field];
        $value = $condition->value;
        $text = fn ($v) => (string) $v;

        return match ($condition->operator) {
            'eq' => is_numeric($fact) && is_numeric($value) ? (float) $fact === (float) $value : $text($fact) === $text($value),
            'neq' => is_numeric($fact) && is_numeric($value) ? (float) $fact !== (float) $value : $text($fact) !== $text($value),
            'gte' => is_numeric($fact) && is_numeric($value) && $fact >= $value,
            'lte' => is_numeric($fact) && is_numeric($value) && $fact <= $value,
            'between' => is_numeric($fact) && is_array($value) && count($value) === 2 && $fact >= $value[0] && $fact <= $value[1],
            'in' => is_array($value) && in_array($text($fact), array_map($text, $value), true),
            'not_in' => is_array($value) && ! in_array($text($fact), array_map($text, $value), true),
            'is_true' => (bool) $fact === true,
            'is_false' => (bool) $fact === false,
            default => false,
        };
    }

    /** @return array{ok: bool, failed: list<object>, excluded: list<object>} */
    public static function match(object $criterion, array $facts): array
    {
        $failed = [];
        $excluded = [];
        $normal = 0;
        foreach ($criterion->conditions as $condition) {
            $holds = self::holds($condition, $facts);
            if ($condition->is_exclusion) {
                $holds && $excluded[] = $condition;
            } else {
                $normal++;
                $holds || $failed[] = $condition;
            }
        }

        return ['ok' => $normal > 0 && $failed === [] && $excluded === [], 'failed' => $failed, 'excluded' => $excluded];
    }

    /**
     * @param  list<int>  $familyIds
     * @return array<int, array{eligible: bool, criterion_id: ?int, criterion: ?string, visit_id: ?int, facts: array<string, mixed>}>
     */
    public function evaluate(Account $actor, int $center, array $familyIds, ?int $year = null, ?int $program = null): array
    {
        $this->authorize($actor, $center);
        $criteria = $this->criteria($year, $program);
        $ar = app()->getLocale() === 'ar';
        $out = [];
        foreach ($this->facts->forFamilies($center, $familyIds) as $id => $facts) {
            $hit = $criteria->first(fn ($c) => self::match($c, $facts)['ok']);
            $out[$id] = [
                'eligible' => $hit !== null, 'criterion_id' => $hit?->id, 'criterion' => $hit === null ? null : ($ar ? $hit->name_ar : ($hit->name_en ?: $hit->name_ar)),
                'visit_id' => $facts['visit_id'], 'facts' => $facts,
            ];
        }

        return $out;
    }

    /** Why a family is inside or outside, criterion by criterion, for the check box of the editor and the complaint form. */
    public function explain(Account $actor, int $center, int $familyId, ?int $year = null): array
    {
        $this->authorize($actor, $center);
        abort_unless(DB::table('families')->where('id', $familyId)->where('center_id', $center)->whereNull('deleted_at')->exists(), 404);
        $facts = $this->facts->forFamilies($center, [$familyId])[$familyId];
        $rows = $this->criteria($year)->map(fn ($c) => ['criterion' => $c, 'match' => self::match($c, $facts)])->values()->all();

        return ['facts' => $facts, 'rows' => $rows, 'eligible' => collect($rows)->contains(fn ($r) => $r['match']['ok'])];
    }

    /**
     * The eligible families of the centers (all active families of each) with the criterion each one matches, for list columns and filters.
     *
     * @param  list<int>  $centers
     * @return array<int, string> family id => criterion name
     */
    public function eligibleMap(Account $actor, array $centers, ?int $year = null): array
    {
        return array_map(fn (array $r) => (string) $r['criterion'], $this->hits($actor, $centers, $year));
    }

    /**
     * The same families with the id of the criterion each one is counted under (the first it matches).
     *
     * @param  list<int>  $centers
     * @return array<int, int> family id => criterion id
     */
    public function matchedCriteria(Account $actor, array $centers, ?int $year = null): array
    {
        return array_map(fn (array $r) => (int) $r['criterion_id'], $this->hits($actor, $centers, $year));
    }

    /**
     * The same answer for chosen families only.
     *
     * @param  array<int, list<int>>  $families  center id => family ids
     * @return array<int, array{criterion_id: int, criterion: string}> family id => the criterion it is counted under
     */
    public function matching(Account $actor, array $families): array
    {
        $hits = [];
        foreach ($families as $center => $ids) {
            foreach ($this->evaluate($actor, (int) $center, $ids) as $id => $r) {
                $r['eligible'] && $hits[$id] = ['criterion_id' => (int) $r['criterion_id'], 'criterion' => (string) $r['criterion']];
            }
        }

        return $hits;
    }

    private function hits(Account $actor, array $centers, ?int $year): array
    {
        $hits = [];
        foreach ($centers as $center) {
            $this->authorize($actor, (int) $center);
            DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->orderBy('id')->select('id')->chunkById(2000, function ($rows) use ($actor, $center, $year, &$hits) {
                foreach ($this->evaluate($actor, (int) $center, $rows->pluck('id')->map(fn ($i) => (int) $i)->all(), $year) as $id => $r) {
                    $r['eligible'] && $hits[$id] = ['criterion_id' => $r['criterion_id'], 'criterion' => $r['criterion']];
                }
            });
        }

        return $hits;
    }

    /**
     * @param  list<int>  $centers
     * @return list<int>
     */
    public function eligibleIds(Account $actor, array $centers, ?int $year = null): array
    {
        return array_keys($this->eligibleMap($actor, $centers, $year));
    }
}
