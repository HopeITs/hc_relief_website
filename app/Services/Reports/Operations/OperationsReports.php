<?php

namespace App\Services\Reports\Operations;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Reports\Months\Members;
use App\Services\Reports\Months\ReportMoment;
use App\Support\Filters\Multi;
use App\Support\ReceiptDay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * T24: the operations reports of one center, ported from the desktop routines Member_AgeGender, Compare_Distributions and work_schedule,
 * plus the indicator board and the staff productivity table. Complaint figures belong to T23, finance figures to T20.
 *
 *  - ageGender: active members (current status "active member") by age range and sex. Age is the calendar-year difference with a minimum of
 *    1 (as the desktop did); a missing birth date or sex has its own column/row, so every table adds up to the member total.
 *    It is read as of today, a chosen day or a kept month (R25); of a distribution, as of its own date.
 *  - why, months: why two moments differ and the kept months; see Reports\Months.
 *  - compare: the families of a distribution against the previous distribution (the latest one dated before it): new, dropped and kept.
 *  - schedule: partner x distribution matrix of the first appointment of the year.
 *  - indicators: a fixed catalogue of counts (see INDICATORS); each number is one query with the stated definition.
 *  - productivity: records each account created or closed in a period (families, people, visits, complaints, receipts) and its audit events.
 * Needs reports.view in the center (productivity also needs audit.view); checked on every call. Nothing here writes.
 */
final class OperationsReports
{
    public const REPORTS = ['age_gender', 'distribution_age_gender', 'compare', 'schedule', 'indicators', 'productivity', 'received_families', 'why', 'months'];

    public const INDICATORS = [
        'families' => ['families_total', 'families_active', 'families_inactive', 'families_shared_housing', 'families_visited', 'families_never_visited', 'families_inside_criteria'],
        'people' => ['members_active', 'members_beneficiaries', 'members_male', 'members_female', 'members_children', 'members_elderly'],
        'visits' => ['visits_total', 'visits_done', 'visits_scheduled', 'visits_cancelled'],
        'distributions' => ['distributions_total', 'lists_approved', 'families_received', 'cash_delivered'],
        'complaints' => ['complaints_total', 'complaints_open', 'complaints_closed'],
    ];

    public function __construct(private AccountAccess $access, private EligibilityEvaluator $eligibility) {}

    private function authorize(Account $actor, int $center, array $capabilities = ['reports.view']): void
    {
        AccountAccess::forget();
        foreach ($capabilities as $capability) {
            abort_unless($this->access->check($actor, $center, $capability), 403);
        }
    }

    public function canProductivity(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'reports.view') && $this->access->check($actor, $center, 'audit.view');
    }

    public function canExport(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'reports.view') && $this->access->check($actor, $center, 'reports.export');
    }

    /** @return Collection<int, object> distributions of the center, newest first */
    public function distributions(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->orderByRaw('COALESCE(distributed_on, created_at) DESC')->orderByDesc('id')->get(['id', 'name', 'distributed_on']);
    }

    // ---- age and gender -------------------------------------------------------------------------------------------------

    /** The ids of the families a report covers: every family, or the active ones, of a program, or the lists of a distribution (and partner). */
    private function families(int $center, array $f): Builder
    {
        $q = DB::table('families as fa')->where('fa.center_id', $center)->whereNull('fa.deleted_at')->select('fa.id');
        $distributions = Multi::ids($f['distribution'] ?? null);
        $partners = Multi::ids($f['partner'] ?? null);
        $programs = Multi::ids($f['program'] ?? null);
        $cities = Multi::ids($f['city'] ?? null);
        $q->when($cities !== [], fn ($w) => $w->whereIn('fa.city_id', $cities));
        if ($distributions !== []) {
            $q->whereIn('fa.id', fn ($s) => $s->select('pli.family_id')->from('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')
                ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->where('dp.center_id', $center)->whereIn('dp.distribution_id', $distributions)
                ->whereNull('dp.deleted_at')->whereNull('pli.deleted_at')->when($partners !== [], fn ($w) => $w->whereIn('pp.partner_id', $partners)));
        }
        if (($f['scope'] ?? 'all') === 'active' || $programs !== []) {
            $q->whereIn('fa.id', fn ($s) => $s->select('e.family_id')->from('family_enrollments as e')->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')
                ->where('e.center_id', $center)->where('e.is_active', true)->whereNull('e.deleted_at')->when($programs !== [], fn ($w) => $w->whereIn('pp.program_id', $programs)));
        }

        return $q;
    }

    /** The day an age and gender report is read as of: the one asked for; for distributions the date of the latest of them; null is today. */
    public function moment(int $center, array $f): ?ReportMoment
    {
        if (($f['moment'] ?? null) instanceof ReportMoment) {
            return $f['moment']->key === 'today' ? null : $f['moment'];
        }
        $distributions = Multi::ids($f['distribution'] ?? null);
        $day = $distributions === [] ? null : DB::table('distributions')->where('center_id', $center)->whereIn('id', $distributions)->max('distributed_on');

        return $day === null ? null : ReportMoment::parse($center, substr((string) $day, 0, 10)); // a date still to come is read as today
    }

    /**
     * The people behind a number of the age and gender report. $row is the place of the row in it, or 'all'.
     *
     * @return Collection<int, object> code, name, sex, birth_date, age
     */
    public function members(Account $actor, int $center, array $filters, string $row): Collection
    {
        $this->authorize($actor, $center);
        $ranges = $this->ranges();
        $place = function (?int $age) use ($ranges): int {
            foreach ($ranges as $i => $r) {
                if ($age !== null && $age >= $r->min_age && $age <= $r->max_age) {
                    return $i;
                }
            }

            return count($ranges);
        };
        $rows = Members::at($center, $this->moment($center, $filters) ?? ReportMoment::today(), $filters)->orderBy('m.family_id')->get()->unique('person_id')
            ->filter(fn ($m) => $row === 'all' || (string) $place($m->age === null ? null : (int) $m->age) === $row);

        return Members::named($rows->values());
    }

    /** @return list<object> age ranges of the list (the N/A range is not a range) */
    public function ranges(): array
    {
        return DB::table('age_ranges')->where('is_active', true)->whereNotNull('min_age')->whereNotNull('max_age')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'min_age', 'max_age'])->all();
    }

    /** @return Collection<int, object> the active members of the covered families, counted by age (null = unknown) and sex */
    private function activeMembers(int $center, array $filters = []): Collection
    {
        $people = DB::table('family_members as fm')->joinSub($this->families($center, $filters), 'sc', 'sc.id', '=', 'fm.family_id')->join('people as p', 'p.id', '=', 'fm.person_id')
            ->leftJoin('person_status_history as sh', fn ($j) => $j->on('sh.person_id', '=', 'fm.person_id')->on('sh.family_id', '=', 'fm.family_id')->where('sh.is_current', true)->whereNull('sh.deleted_at'))
            ->leftJoin('person_statuses as ps', 'ps.id', '=', 'sh.person_status_id')
            ->where('fm.center_id', $center)->whereNull('fm.left_on')->whereNull('fm.deleted_at')->whereNull('p.deleted_at')->where(fn ($w) => $w->whereNull('ps.is_active_member')->orWhere('ps.is_active_member', true))
            ->selectRaw('p.id as pid, p.sex, CASE WHEN p.birth_date IS NULL THEN NULL ELSE GREATEST(YEAR(CURDATE()) - YEAR(p.birth_date), 1) END as age')->distinct();

        return DB::query()->fromSub($people, 'm')->selectRaw('m.age, m.sex, COUNT(*) n')->groupBy('m.age', 'm.sex')->get();
    }

    /**
     * @param  array{scope?: string, program?: mixed, distribution?: mixed, partner?: mixed, city?: mixed, moment?: ?ReportMoment}  $filters
     * @return array{rows: list<array{label: string, male: int, female: int, unspecified: int, total: int}>, totals: array<string,int>, families: int}
     */
    public function ageGender(Account $actor, int $center, array $filters = []): array
    {
        $this->authorize($actor, $center);
        $ranges = $this->ranges();
        $ar = app()->getLocale() === 'ar';
        $moment = $this->moment($center, $filters);
        $counts = $moment === null ? $this->activeMembers($center, $filters)
            : DB::query()->fromSub(Members::at($center, $moment, $filters), 'c')->selectRaw('c.age, c.sex, COUNT(DISTINCT c.person_id) n')->groupBy('c.age', 'c.sex')->get();

        $rows = [];
        foreach ($ranges as $r) {
            $rows[(int) $r->id] = ['label' => $ar ? $r->name_ar : ($r->name_en ?: $r->name_ar), 'male' => 0, 'female' => 0, 'unspecified' => 0, 'total' => 0];
        }
        $rows['other'] = ['label' => __('operations.age_unknown'), 'male' => 0, 'female' => 0, 'unspecified' => 0, 'total' => 0];
        foreach ($counts as $c) {
            $key = 'other';
            if ($c->age !== null) {
                foreach ($ranges as $r) {
                    if ($c->age >= $r->min_age && $c->age <= $r->max_age) {
                        $key = (int) $r->id;
                        break;
                    }
                }
            }
            $col = in_array($c->sex, ['male', 'female'], true) ? $c->sex : 'unspecified';
            $rows[$key][$col] += (int) $c->n;
            $rows[$key]['total'] += (int) $c->n;
        }
        $totals = ['male' => 0, 'female' => 0, 'unspecified' => 0, 'total' => 0];
        foreach ($rows as $row) {
            foreach ($totals as $k => $_) {
                $totals[$k] += $row[$k];
            }
        }

        return ['rows' => array_values($rows), 'totals' => $totals, 'families' => $moment !== null && Multi::ids($filters['distribution'] ?? null) === [] ? (int) DB::query()->fromSub(Members::at($center, $moment, $filters), 'c')->distinct()->count('c.family_id')
            : (int) DB::query()->fromSub($this->families($center, $filters), 'c')->count()];
    }

    // ---- distribution comparison ----------------------------------------------------------------------------------------

    /** The family codes and receiver names of a distribution's lists. @return Collection<int, object> keyed by family id */
    private function distributionFamilies(int $center, int $distribution, array $partners): Collection
    {
        return DB::table('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->join('families as fa', 'fa.id', '=', 'pli.family_id')
            ->leftJoin('family_members as fm', fn ($j) => $j->on('fm.family_id', '=', 'fa.id')->where('fm.is_receiver', true)->whereNull('fm.deleted_at')->whereNull('fm.left_on'))
            ->leftJoin('people as p', 'p.id', '=', 'fm.person_id')
            ->where('dp.center_id', $center)->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')->whereNull('pli.deleted_at')->whereNull('fa.deleted_at')
            ->when($partners !== [], fn ($q) => $q->whereIn('pp.partner_id', $partners))
            ->orderBy('fa.code')->get(['fa.id', 'fa.code', 'p.first_name', 'p.father_name', 'p.last_name'])->unique('id')->keyBy('id');
    }

    /** @return array{current: object, previous: ?object, new: Collection, dropped: Collection, kept: int} */
    public function compare(Account $actor, int $center, int $distribution, int|array|string|null $partner = null): array
    {
        $this->authorize($actor, $center);
        $partners = Multi::ids($partner);
        $current = DB::table('distributions')->where('center_id', $center)->where('id', $distribution)->whereNull('deleted_at')->first(['id', 'name', 'distributed_on']);
        abort_if($current === null, 404);
        $previous = $current->distributed_on === null ? null : DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->where('distributed_on', '<', $current->distributed_on)
            ->orderByDesc('distributed_on')->orderByDesc('id')->first(['id', 'name', 'distributed_on']);
        $now = $this->distributionFamilies($center, $distribution, $partners);
        $before = $previous === null ? collect() : $this->distributionFamilies($center, (int) $previous->id, $partners);
        $label = fn ($f) => ['code' => $f->code, 'receiver' => trim(implode(' ', array_filter([$f->first_name, $f->father_name, $f->last_name])))];

        return [
            'current' => $current, 'previous' => $previous,
            'new' => $now->diffKeys($before)->map($label)->values(), 'dropped' => $before->diffKeys($now)->map($label)->values(), 'kept' => $now->intersectByKeys($before)->count(),
        ];
    }

    // ---- work schedule --------------------------------------------------------------------------------------------------

    /** @return array{distributions: array<int,string>, rows: list<array{partner: string, program: string, cells: array<int, ?string>}>} */
    public function schedule(Account $actor, int $center, int|array|string $year, int|array|string|null $program = null, int|array|string|null $city = null): array
    {
        $cities = Multi::ids($city);
        $this->authorize($actor, $center);
        $years = Multi::ids($year) ?: [(int) now()->year];
        $programs = Multi::ids($program);
        $ar = app()->getLocale() === 'ar';
        $distributions = DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->whereIn(DB::raw('YEAR(COALESCE(distributed_on, created_at))'), $years)
            ->when($programs !== [], fn ($q) => $q->whereIn('program_id', $programs))->when($cities !== [], fn ($q) => $q->whereIn('city_id', $cities))->orderByRaw('COALESCE(distributed_on, created_at)')->orderBy('id')->pluck('name', 'id')->all();
        $rows = [];
        $lists = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->leftJoin('distribution_slots as s', fn ($j) => $j->on('s.distribution_partner_id', '=', 'dp.id')->whereNull('s.deleted_at')->whereNull('s.cancelled_at'))
            ->where('dp.center_id', $center)->whereIn('dp.distribution_id', array_keys($distributions) ?: [0])->whereNull('dp.deleted_at')
            ->groupBy('dp.id', 'dp.distribution_id', 'dp.title', 'pa.id', 'pa.name_ar', 'pa.name_en', 'pr.code')
            ->selectRaw('dp.distribution_id, pa.id as partner_id, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, dp.title) as name_en, pr.code, MIN(s.slot_date) as slot_date, MIN(s.slot_time) as slot_time')
            ->orderByRaw('COALESCE(pa.name_ar, dp.title)')->get();
        foreach ($lists as $l) {
            $key = ($l->partner_id ?? $l->name_ar).'-'.$l->code;
            $rows[$key] ??= ['partner' => $ar ? $l->name_ar : ($l->name_en ?: $l->name_ar), 'program' => (string) $l->code, 'cells' => array_fill_keys(array_keys($distributions), null)];
            $rows[$key]['cells'][(int) $l->distribution_id] = $l->slot_date === null ? null : trim($l->slot_date.' '.$l->slot_time);
        }

        return ['distributions' => $distributions, 'rows' => array_values($rows)];
    }

    // ---- indicators -----------------------------------------------------------------------------------------------------

    /** @return array<string, array<string, int|string>> group => indicator => value (money as a 2-decimal string) */
    public function indicators(Account $actor, int $center, int|array|string|null $year = null, int|array|string|null $city = null): array
    {
        $this->authorize($actor, $center);
        $years = Multi::ids($year);
        $cities = Multi::ids($city);
        // Families, people, visits and complaints follow the city of the family; distributions their own.
        $in = fn (Builder $q, string $col) => $cities === [] ? $q : $q->whereIn($col, fn ($s) => $s->select('id')->from('families')->where('center_id', $center)->whereIn('city_id', $cities));
        $at = fn (Builder $q) => $cities === [] ? $q : $q->whereIn('d.city_id', $cities);
        $fam = fn () => $in(DB::table('families as fa')->where('fa.center_id', $center)->whereNull('fa.deleted_at'), 'fa.id');
        $inYear = fn (Builder $q, string $col) => $years === [] ? $q : $q->whereIn(DB::raw("YEAR($col)"), $years);
        $active = fn () => $in(DB::table('family_enrollments as e')->where('e.center_id', $center)->where('e.is_active', true)->whereNull('e.deleted_at'), 'e.family_id')->distinct()->pluck('e.family_id');
        $activeCount = $active()->count();
        $familiesTotal = (int) $fam()->count();
        $visited = $in(DB::table('visits as v')->where('v.center_id', $center)->where('v.state', 'done')->whereNull('v.deleted_at'), 'v.family_id')->distinct()->count('v.family_id');
        $people = $this->activeMembers($center, ['city' => $cities]);
        $beneficiaries = $in(DB::table('family_members as fm'), 'fm.family_id')->join('people as p', 'p.id', '=', 'fm.person_id')->where('fm.center_id', $center)->whereNull('fm.left_on')->whereNull('fm.deleted_at')->whereNull('p.deleted_at')->where('p.is_beneficiary', true)->distinct()->count('p.id');
        $children = 0;
        $elderly = 0;
        foreach ($people as $count) {
            if ($count->age !== null) {
                $count->age < 18 && $children += (int) $count->n;
                $count->age >= 65 && $elderly += (int) $count->n;
            }
        }
        $visits = fn (?string $state = null) => (int) $inYear($in(DB::table('visits as v'), 'v.family_id')->where('v.center_id', $center)->whereNull('v.deleted_at')->when($state, fn ($q) => $q->where('v.state', $state)), 'COALESCE(v.visited_on, v.scheduled_on)')->count();
        $lists = $inYear($at(DB::table('distribution_partners as dp'))->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.center_id', $center)->where('dp.list_approved', true)->whereNull('dp.deleted_at')->whereNull('d.deleted_at'), 'COALESCE(d.distributed_on, d.created_at)');
        $items = $inYear($at(DB::table('payout_list_items as pli'))->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->where('pli.center_id', $center)->where('dp.list_approved', true)->whereNull('pli.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('pli.is_received', true), 'COALESCE(d.distributed_on, d.created_at)');
        $complaints = fn (?string $status = null) => (int) $inYear($in(DB::table('complaints as c'), 'c.family_id')->where('c.center_id', $center)->whereNull('c.deleted_at')->when($status === 'open', fn ($q) => $q->where('c.status', '<>', 'closed'))->when($status === 'closed', fn ($q) => $q->where('c.status', 'closed')), 'c.received_on')->count();
        $distributionsCount = (int) $inYear($at(DB::table('distributions as d'))->where('d.center_id', $center)->whereNull('d.deleted_at'), 'COALESCE(d.distributed_on, d.created_at)')->count();
        $criteria = $this->eligibility->currentYear() === null ? 0 : count($cities === [] ? $this->eligibility->eligibleIds($actor, [$center]) : array_intersect($this->eligibility->eligibleIds($actor, [$center]), $fam()->pluck('fa.id')->all()));

        return [
            'families' => ['families_total' => $familiesTotal, 'families_active' => $activeCount, 'families_inactive' => $familiesTotal - $activeCount,
                'families_shared_housing' => (int) $fam()->where('fa.lives_with_other_family', true)->count(),
                'families_visited' => (int) $visited, 'families_never_visited' => $familiesTotal - (int) $visited, 'families_inside_criteria' => $criteria],
            'people' => ['members_active' => (int) $people->sum('n'), 'members_beneficiaries' => (int) $beneficiaries, 'members_male' => (int) $people->where('sex', 'male')->sum('n'), 'members_female' => (int) $people->where('sex', 'female')->sum('n'),
                'members_children' => $children, 'members_elderly' => $elderly],
            'visits' => ['visits_total' => $visits(), 'visits_done' => $visits('done'), 'visits_scheduled' => $visits('scheduled'), 'visits_cancelled' => $visits('cancelled') + $visits('cancelled_final')],
            'distributions' => ['distributions_total' => $distributionsCount, 'lists_approved' => (int) $lists->count(), 'families_received' => (int) (clone $items)->distinct()->count('pli.family_id'),
                'cash_delivered' => number_format(((int) round(((float) (clone $items)->where('d.kind', 'cash')->sum('pli.amount')) * 100)) / 100, 2, '.', '')],
            'complaints' => ['complaints_total' => $complaints(), 'complaints_open' => $complaints('open'), 'complaints_closed' => $complaints('closed')],
        ];
    }

    // ---- families that received, by date ---------------------------------------------------------------------------------

    /**
     * Families that received in a period, one row each: how many lists they received on and on which dates. The date of a receipt is the day it
     * was confirmed, or the distribution date for old rows without one. Filters: partner(s), distribution(s), city(ies) of the distribution.
     *
     * @return Collection<int, object{code: string, receiver: string, times: int, dates: string}>
     */
    public function receivedFamilies(Account $actor, int $center, string $from, string $to, int|array|string|null $partner = null, int|array|string|null $distribution = null, int|array|string|null $city = null): Collection
    {
        $cities = Multi::ids($city);
        $this->authorize($actor, $center);
        $partners = Multi::ids($partner);
        $distributions = Multi::ids($distribution);
        $day = ReceiptDay::sql();
        $rows = DB::table('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->join('families as fa', 'fa.id', '=', 'pli.family_id')
            ->where('pli.center_id', $center)->where('pli.is_received', true)->whereNull('pli.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->whereNull('fa.deleted_at')
            ->whereRaw($day.' BETWEEN ? AND ?', [$from, $to])
            ->when($partners !== [], fn ($q) => $q->whereIn('pp.partner_id', $partners))->when($distributions !== [], fn ($q) => $q->whereIn('dp.distribution_id', $distributions))
            ->when($cities !== [], fn ($q) => $q->whereIn('d.city_id', $cities))
            ->groupBy('fa.id', 'fa.code')->orderBy('fa.code')->limit(50001)
            ->selectRaw('fa.id, fa.code, COUNT(*) as times, GROUP_CONCAT(DISTINCT '.$day.' ORDER BY '.$day." SEPARATOR ', ') as dates")->get();
        $names = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereIn('fm.family_id', $rows->pluck('id'))->where('fm.is_receiver', true)
            ->whereNull('fm.deleted_at')->whereNull('fm.left_on')->get(['fm.family_id', 'p.first_name', 'p.father_name', 'p.last_name'])->keyBy('family_id');

        return $rows->map(function ($r) use ($names) {
            $n = $names[$r->id] ?? null;
            $r->receiver = $n === null ? '' : trim(implode(' ', array_filter([$n->first_name, $n->father_name, $n->last_name])));

            return $r;
        });
    }

    // ---- productivity ---------------------------------------------------------------------------------------------------

    /** @return Collection<int, object> one row per account with activity in the period, busiest first */
    public function productivity(Account $actor, int $center, string $from, string $to): Collection
    {
        $this->authorize($actor, $center, ['reports.view', 'audit.view']);
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();
        abort_if($start->gt($end) || $start->diffInDays($end) > 800, 422);
        $by = fn (string $table, string $column, string $dateColumn, array $where = []) => DB::table($table)->where('center_id', $center)->whereNotNull($column)->whereBetween($dateColumn, [$start, $end])
            ->when($where !== [], fn ($q) => $q->where($where))->selectRaw("$column as account_id, COUNT(*) n")->groupBy($column)->pluck('n', 'account_id')->map(fn ($n) => (int) $n)->all();
        $metrics = [
            'families' => $by('families', 'created_by', 'created_at'), 'people' => $by('people', 'created_by', 'created_at'), 'visits' => $by('visits', 'created_by', 'created_at'),
            'complaints' => $by('complaints', 'created_by', 'created_at'), 'closed' => $by('complaints', 'resolved_by', 'resolved_at'), 'receipts' => $by('payout_list_items', 'received_by', 'received_at'),
            'events' => DB::table('account_audit_events')->where('center_id', $center)->where('outcome', 'succeeded')->whereNotNull('account_id')->whereBetween('occurred_at', [$start, $end])->selectRaw('account_id, COUNT(*) n')->groupBy('account_id')->pluck('n', 'account_id')->map(fn ($n) => (int) $n)->all(),
        ];
        $ids = collect($metrics)->flatMap(fn ($m) => array_keys($m))->unique()->values();
        $names = DB::table('accounts')->whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($metrics, $names) {
            $row = ['account_id' => (int) $id, 'name' => $names[$id] ?? '#'.$id];
            foreach ($metrics as $k => $m) {
                $row[$k] = $m[$id] ?? 0;
            }
            $row['records'] = $row['families'] + $row['people'] + $row['visits'] + $row['complaints'] + $row['closed'] + $row['receipts'];

            return (object) $row;
        })->sortByDesc('records')->values();
    }
}
