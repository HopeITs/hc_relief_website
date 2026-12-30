<?php

declare(strict_types=1);

namespace App\Services\Reports\Months;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Reports\Operations\OperationsReports;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Why did the number change (R25): the members counted at one moment against those counted at another, each person under one reason.
 * What left and what joined add up exactly to the difference of the two totals; the changes of age group and of data are among those
 * counted at both and do not change the total. A death or a journey belongs to the month it was recorded in, not the one it happened in.
 */
final class MonthChanges
{
    public function __construct(private AccountAccess $access, private OperationsReports $reports) {}

    /**
     * @param  array{scope?: string, program?: mixed, city?: mixed}  $filters
     * @return array{from: int, to: int, left: int, joined: int, reasons: array<string, array{group: string, label: string, rows: list<array{0: int, 1: ?int, 2: ?int, 3: ?int}>}>, ranges: list<array{label: string, before: int, after: int}>}
     *                                                                                                                                                                                                                                           rows: person, family, age before, age after
     */
    public function between(Account $actor, int $center, ReportMoment $from, ReportMoment $to, array $filters = []): array
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'reports.view'), 403);
        $filters = array_intersect_key($filters, ['scope' => 1, 'program' => 1, 'city' => 1]);
        $before = $this->people($center, $from, $filters);
        $after = $this->people($center, $to, $filters);
        $left = array_diff_key($before, $after);
        $joined = array_diff_key($after, $before);
        $statuses = DB::table('person_statuses')->get()->keyBy('id');
        $ar = app()->getLocale() === 'ar';
        $reasons = [];
        $put = function (string $group, string $key, int $person, ?array $a, ?array $b, ?string $label = null) use (&$reasons): void {
            $reasons[$key] ??= ['group' => $group, 'label' => $label ?? __('months.reasons.'.$key), 'rows' => []];
            $reasons[$key]['rows'][] = [$person, ($b ?? $a)[0], $a[1] ?? null, $b[1] ?? null];
        };

        // Where are they at the other moment? With their status, counted or not.
        $then = $this->known($center, $to, array_keys($left), $statuses);
        foreach ($left as $person => $a) {
            $status = $then[$person] ?? null;
            if ($status !== null && ! $status[0]) {
                $name = $statuses[$status[1]] ?? null;
                $put('left', 'status_'.$status[1], $person, $a, null, $name === null ? null : ($ar ? $name->name_ar : ($name->name_en ?: $name->name_ar)));
            } else {
                $put('left', $status === null ? 'removed' : ($filters === [] || ! $this->filtered($filters) ? 'corrected_out' : 'family_out'), $person, $a, null);
            }
        }
        $then = $this->known($center, $from, array_keys($joined), $statuses);
        foreach ($joined as $person => $b) {
            $status = $then[$person] ?? null;
            $put('joined', match (true) {
                $b[2] !== null && $b[2] > $from->day => 'born',
                $status === null => 'added',
                ! $status[0] => 'returned',
                default => $this->filtered($filters) ? 'family_in' : 'corrected_in',
            }, $person, null, $b);
        }

        $ranges = $this->reports->ranges();
        $rangeOf = [];
        $label = [];
        foreach ($ranges as $r) {
            $label[(int) $r->id] = $ar ? $r->name_ar : ($r->name_en ?: $r->name_ar);
        }
        $label[0] = __('operations.age_unknown');
        $of = function (?int $age) use ($ranges, &$rangeOf): int {
            return $rangeOf[$age ?? -1] ??= (int) (collect($ranges)->first(fn ($r) => $age !== null && $age >= $r->min_age && $age <= $r->max_age)?->id ?? 0);
        };
        $table = array_map(fn ($name) => ['label' => $name, 'before' => 0, 'after' => 0], $label);
        foreach ($before as $person => $a) {
            $table[$was = $of($a[1])]['before']++;
            $b = $after[$person] ?? null;
            if ($b === null) {
                continue;
            }
            if ($a[2] !== $b[2] || $a[3] !== $b[3]) {
                $put('same', 'data', $person, $a, $b);
            } elseif ($was !== $is = $of($b[1])) {
                $put('same', "age_{$was}_{$is}", $person, $a, $b, __('months.reasons.aged', ['from' => $label[$was], 'to' => $label[$is]]));
            }
        }
        foreach ($after as $b) {
            $table[$of($b[1])]['after']++;
        }
        uasort($reasons, fn ($a, $b) => count($b['rows']) <=> count($a['rows']));

        return ['from' => count($before), 'to' => count($after), 'left' => count($left), 'joined' => count($joined), 'reasons' => $reasons, 'ranges' => array_values($table)];
    }

    /** @param list<array{0: int, 1: ?int, 2: ?int, 3: ?int}> $rows the rows of one reason @return Collection<int, object> */
    public function names(array $rows): Collection
    {
        return Members::named(collect($rows)->map(fn ($r) => (object) ['person_id' => $r[0], 'family_id' => $r[1], 'before' => $r[2], 'after' => $r[3]]));
    }

    private function filtered(array $filters): bool
    {
        return ($filters['scope'] ?? 'all') === 'active' || ! in_array($filters['program'] ?? [], [[], null, ''], true) || ! in_array($filters['city'] ?? [], [[], null, ''], true);
    }

    /** @return array<int, array{0: ?int, 1: ?int, 2: ?string, 3: ?string}> person => family, age, birth date, sex; each person once */
    private function people(int $center, ReportMoment $moment, array $filters): array
    {
        $out = [];
        foreach (Members::at($center, $moment, $filters)->orderBy('m.family_id')->cursor() as $r) {
            $out[(int) $r->person_id] ??= [$r->family_id === null ? null : (int) $r->family_id, $r->age === null ? null : (int) $r->age, $r->birth_date, $r->sex];
        }

        return $out;
    }

    /** The people among these who were members at the moment. @return array<int, array{0: bool, 1: ?int}> person => counted?, status */
    private function known(int $center, ReportMoment $moment, array $people, Collection $statuses): array
    {
        $out = [];
        foreach (array_chunk($people, 1000) as $ids) {
            foreach (Members::on($center, $moment->day)->whereIn('fm.person_id', $ids)->get() as $r) {
                $counted = (bool) ($statuses[$r->person_status_id]->is_active_member ?? true);
                if ($counted || ! isset($out[(int) $r->person_id])) {
                    $out[(int) $r->person_id] = [$counted, $r->person_status_id === null ? null : (int) $r->person_status_id];
                }
            }
        }

        return $out;
    }
}
