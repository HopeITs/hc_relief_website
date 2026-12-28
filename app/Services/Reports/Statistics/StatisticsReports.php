<?php

namespace App\Services\Reports\Statistics;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T29: the 28 statistics of the desktop Statistics screen, with corrected definitions (owner decision 2026-12-10).
 * The rules that differ from the desktop queries:
 *  - every family or person is counted once in a table;
 *  - a survey question is read from the latest visit that answered it (or from the chosen visit round), never from all visits
 *    at once, so a family cannot be both "yes" and "no"; retired questions keep their last old answer;
 *  - person status, marital status and enrollment are the current ones; members who left a family are not counted in it;
 *  - the program filter follows the real enrollment link;
 *  - an aid counts as received when it is answered "yes", or has a source where the question has no yes/no field.
 * The covered families and people are materialised in indexed temporary tables (joining them as derived tables took minutes on
 * the real data). MySQL cannot open a temporary table twice in one query, so each query reads each of them once.
 * Needs reports.view in the center. Nothing stored is written.
 * Every choice filter takes one value or several (any of them matches); the two status years are a range.
 *
 * Every statistic is ['columns' => list<string>, 'rows' => list<[label, ...numbers]>].
 */
final class StatisticsReports
{
    public const GROUPS = [
        'family' => ['summary', 'living_with', 'members_per_family', 'denominations'],
        'energy' => ['generator', 'solar', 'battery', 'electricity', 'generator_aid', 'generator_aid_sources', 'solar_aid_sources'],
        'aid' => ['aid_types', 'aid_sources', 'aid_members', 'aid_age'],
        'people' => ['gender', 'status', 'beneficiary', 'age_gender'],
        'work' => ['working', 'position', 'professions', 'project_sources'],
        'health' => ['disease_kind', 'diseases', 'medicine_aid'],
        'migration' => ['migration_year', 'migration_country'],
    ];

    public const FILTERS = ['religion', 'city', 'round', 'program', 'state', 'status', 'sex', 'age', 'marital', 'year_from', 'year_to', 'aid'];

    /** Aid choice that is not an aid type: support from relatives or friends (a household question). */
    public const RELATIVES = 'relatives';

    private int $center;

    /** @var array<string, mixed> */
    private array $f = [];

    /** @var array<string, true> temporary tables built for the current call */
    private array $built = [];

    public function __construct(private AccountAccess $access) {}

    private function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'reports.view'), 403);
        $this->center = $center;
    }

    public function canExport(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'reports.view') && $this->access->check($actor, $center, 'reports.export');
    }

    /**
     * @param  array<string, mixed>  $filters  keys of FILTERS
     * @return array<string, array{columns: list<string>, rows: list<array<int, mixed>>}>
     */
    public function group(Account $actor, int $center, string $group, array $filters = []): array
    {
        $this->authorize($actor, $center);
        abort_unless(isset(self::GROUPS[$group]), 404);
        $this->f = [];
        foreach (array_intersect_key($filters, array_flip(self::FILTERS)) as $name => $value) {
            $value = in_array($name, ['year_from', 'year_to'], true) ? (is_scalar($value) ? (string) $value : '') : Multi::clean($value);
            filled($value) && $this->f[$name] = $value;
        }
        $this->built = [];
        $out = [];
        foreach (self::GROUPS[$group] as $key) {
            $out[$key] = $this->{lcfirst(str_replace('_', '', ucwords($key, '_')))}();
        }

        return $out;
    }

    /** @return array{rounds: list<string>, aids: array<int|string, string>} choices of the two filters that come from data */
    public function choices(Account $actor, int $center): array
    {
        $this->authorize($actor, $center);
        // one row looked up per type: the database turns a plain EXISTS into a pass over every aid answer
        $aids = DB::table('aid_types as t')->whereRaw("(SELECT a.id FROM visit_aids a WHERE a.aid_type_id = t.id AND a.center_id = ?
                AND a.context IN ('household', 'energy', 'housing') AND a.deleted_at IS NULL LIMIT 1) IS NOT NULL", [$center])
            ->orderBy('t.sort_order')->orderBy('t.id')->get(['t.id', 't.name_ar', 't.name_en'])->mapWithKeys(fn ($t) => [(int) $t->id => $this->name($t)])->all();

        return [
            'rounds' => DB::table('visits')->where('center_id', $center)->whereNull('deleted_at')->whereNotNull('name')->where('name', '<>', '')->distinct()->orderBy('name')->pluck('name')->all(),
            'aids' => $aids + [self::RELATIVES => __('statistics.relatives')],
        ];
    }

    // ---- the populations -----------------------------------------------------------------------------------------------

    private function name(object $row): string
    {
        return app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar);
    }

    /** The web id of a desktop list row (imported lists keep the mapping); 0 when the center has none. */
    private function legacy(string $list, int $id): int
    {
        return (int) DB::table('lookup_legacy_map')->where('center_id', $this->center)->where('lookup_table', $list)->where('legacy_id', $id)->value('target_value');
    }

    /** Builds a temporary table once per call and returns its name. */
    private function temporary(string $name, \Closure $query, string $key): string
    {
        if (! isset($this->built[$name])) {
            $q = $query();
            DB::statement("DROP TEMPORARY TABLE IF EXISTS $name");
            DB::statement("CREATE TEMPORARY TABLE $name (PRIMARY KEY ($key)) ".$q->toSql(), $q->getBindings());
            $this->built[$name] = true;
        }

        return $name;
    }

    /** Family ids covered by the family filters. */
    private function families(): Builder
    {
        return DB::table($this->temporary('stat_families', fn () => $this->familyQuery(), 'id').' as tf')->select('tf.id');
    }

    private function familyQuery(): Builder
    {
        $q = DB::table('families as fa')->where('fa.center_id', $this->center)->whereNull('fa.deleted_at')->select('fa.id');
        // both choices together still leave out the families with no denomination
        if (isset($this->f['religion'])) {
            $muslim = $this->legacy('parish', 12);
            $q->whereNotNull('fa.denomination_id');
            count($this->f['religion']) === 1 && $q->where('fa.denomination_id', $this->f['religion'][0] === 'muslim' ? '=' : '<>', $muslim);
        }
        if (isset($this->f['city'])) {
            $q->whereIn('fa.city_id', array_map('intval', $this->f['city']));
        }
        if (isset($this->f['round'])) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('visits as rv')->whereColumn('rv.family_id', 'fa.id')->whereIn('rv.name', $this->f['round'])->whereNull('rv.deleted_at'));
        }
        $programs = array_map('intval', $this->f['program'] ?? []);
        $enrolled = fn (?bool $active) => fn ($s) => $s->selectRaw('1')->from('family_enrollments as e')->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')
            ->whereColumn('e.family_id', 'fa.id')->whereNull('e.deleted_at')->when($active !== null, fn ($w) => $w->where('e.is_active', $active))
            ->when($programs !== [], fn ($w) => $w->whereIn('pp.program_id', $programs));
        $state = $this->f['state'] ?? [];
        match (count($state) === 1 ? $state[0] : null) {
            'active' => $q->whereExists($enrolled(true)),
            // inactive: enrolled at some time, with no active enrollment now
            'inactive' => $q->whereExists($enrolled(null))->whereNotExists($enrolled(true)),
            default => $programs !== [] || $state !== [] ? $q->whereExists($enrolled(null)) : null,
        };

        return $q;
    }

    /**
     * Current members of those families that pass the person filters, once each:
     * pid, sex, age, active (status counts as a member), status_id, status_year, residence_id.
     */
    private function people(): Builder
    {
        return DB::table($this->temporary('stat_people', fn () => $this->peopleQuery(), 'pid').' as tp')->select('tp.*');
    }

    private function peopleQuery(): Builder
    {
        $q = DB::table('family_members as fm')->joinSub($this->families(), 'sc', 'sc.id', '=', 'fm.family_id')->join('people as p', 'p.id', '=', 'fm.person_id')
            ->leftJoin('person_status_history as sh', fn ($j) => $j->on('sh.person_id', '=', 'fm.person_id')->on('sh.family_id', '=', 'fm.family_id')->where('sh.is_current', true)->whereNull('sh.deleted_at'))
            ->leftJoin('person_statuses as ps', 'ps.id', '=', 'sh.person_status_id')
            ->where('fm.center_id', $this->center)->whereNull('fm.left_on')->whereNull('fm.deleted_at')->whereNull('p.deleted_at');
        if (isset($this->f['status'])) {
            $q->whereIn('sh.person_status_id', array_map('intval', $this->f['status']));
        }
        if (isset($this->f['sex'])) {
            $q->whereIn('p.sex', $this->f['sex']);
        }
        if (isset($this->f['age'])) {
            $ranges = DB::table('age_ranges')->whereIn('id', array_map('intval', $this->f['age']))->get(['min_age', 'max_age']);
            abort_if($ranges->isEmpty(), 404);
            $q->where(function ($w) use ($ranges) {
                foreach ($ranges as $range) {
                    $w->orWhereRaw('YEAR(CURDATE()) - YEAR(p.birth_date) BETWEEN ? AND ?', [(int) $range->min_age, (int) ($range->max_age ?? 200)]);
                }
            });
        }
        if (isset($this->f['marital'])) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('person_marital_history as mh')->whereColumn('mh.person_id', 'p.id')->where('mh.is_current', true)
                ->whereNull('mh.deleted_at')->whereIn('mh.marital_status_id', array_map('intval', $this->f['marital'])));
        }
        if (isset($this->f['year_from'])) {
            $q->where('sh.status_year', '>=', (int) $this->f['year_from']);
        }
        if (isset($this->f['year_to'])) {
            $q->where('sh.status_year', '<=', (int) $this->f['year_to']);
        }

        return $q->groupBy('p.id', 'p.sex', 'p.birth_date')->selectRaw('p.id as pid, p.sex, YEAR(CURDATE()) - YEAR(p.birth_date) as age,
            MAX(CASE WHEN ps.is_active_member IS NULL OR ps.is_active_member = 1 THEN 1 ELSE 0 END) as active,
            MAX(sh.person_status_id) as status_id, MAX(sh.status_year) as status_year, MAX(sh.residence_id) as residence_id');
    }

    /** Keeps, of rows ranked by visit date inside each partition, only the latest. */
    private function latest(Builder $q, string $partition): Builder
    {
        $q->selectRaw("ROW_NUMBER() OVER (PARTITION BY $partition ORDER BY COALESCE(v.visited_on, v.scheduled_on) DESC, v.id DESC) as rn");

        return DB::query()->fromSub($q, 'x')->where('x.rn', 1);
    }

    private function visitScope(Builder $q): Builder
    {
        return $q->whereNull('v.deleted_at')->when(isset($this->f['round']), fn ($w) => $w->whereIn('v.name', $this->f['round']));
    }

    /** Latest answer of one household question per family: family_id, val. */
    private function household(string $column): Builder
    {
        $q = $this->visitScope(DB::table('visit_households as h')->join('visits as v', 'v.id', '=', 'h.visit_id')
            ->joinSub($this->families(), 'sc', 'sc.id', '=', 'v.family_id')->whereNull('h.deleted_at')->whereNotNull('h.'.$column))
            ->select(['v.family_id', 'h.'.$column.' as val']);

        return $this->latest($q, 'v.family_id');
    }

    /**
     * Latest answer of each family aid per family: family_id, aid_type_id, aid_source_id, received. Worked out once per call.
     *
     * @param  int|list<int>|null  $types
     */
    private function familyAids(int|array|null $types = null): Builder
    {
        $table = $this->temporary('stat_family_aids', function () {
            $q = $this->visitScope(DB::table('visit_aids as a')->join('visits as v', 'v.id', '=', 'a.visit_id')
                ->joinSub($this->families(), 'sc', 'sc.id', '=', 'v.family_id')->whereNull('a.deleted_at')->whereIn('a.context', ['household', 'energy', 'housing'])
                ->where(fn ($w) => $w->whereNotNull('a.is_received')->orWhereNotNull('a.aid_source_id')))
                ->selectRaw('v.family_id, a.aid_type_id, a.aid_source_id, CASE WHEN a.is_received = 1 OR (a.is_received IS NULL AND a.aid_source_id IS NOT NULL) THEN 1 ELSE 0 END as received');

            return $this->latest($q, 'v.family_id, a.aid_type_id')->select(['x.family_id', 'x.aid_type_id', 'x.aid_source_id', 'x.received']);
        }, 'family_id, aid_type_id');

        return DB::table($table.' as x')->when($types !== null, fn ($w) => $w->whereIn('x.aid_type_id', (array) $types));
    }

    /** @return array{types: ?list<int>, relatives: bool} the chosen aids; types null = every type, both when nothing is chosen */
    private function chosenAids(): array
    {
        $choice = $this->f['aid'] ?? [];
        $types = array_map('intval', array_values(array_diff($choice, [self::RELATIVES])));

        return ['types' => $choice === [] ? null : $types, 'relatives' => $choice === [] || in_array(self::RELATIVES, $choice, true)];
    }

    /** Families receiving a chosen aid (any family aid when none is chosen): family_id. */
    private function aidedFamilies(): Builder
    {
        if (! isset($this->built['stat_aided'])) {
            ['types' => $types, 'relatives' => $relatives] = $this->chosenAids();
            DB::statement('DROP TEMPORARY TABLE IF EXISTS stat_aided');
            DB::statement('CREATE TEMPORARY TABLE stat_aided (family_id BIGINT UNSIGNED NOT NULL PRIMARY KEY)');
            if ($relatives) {
                DB::table('stat_aided')->insertOrIgnoreUsing(['family_id'], $this->household('has_relatives_support')->where('x.val', 1)->select('x.family_id'));
            }
            if ($types !== []) {
                DB::table('stat_aided')->insertOrIgnoreUsing(['family_id'], $this->familyAids($types)->where('x.received', 1)->select('x.family_id'));
            }
            $this->built['stat_aided'] = true;
        }

        return DB::table('stat_aided as ai')->select('ai.family_id');
    }

    /** Latest yes/no answer of a person question, for the people covered: person_id, val. */
    private function personAnswer(string $column): Builder
    {
        $table = $this->temporary('stat_'.$column, fn () => $this->latest($this->visitScope(DB::table('person_visit_records as r')->join('visits as v', 'v.id', '=', 'r.visit_id')
            ->joinSub($this->people(), 'pp', 'pp.pid', '=', 'r.person_id')->whereNull('r.deleted_at')->whereNotNull('r.'.$column))
            ->select(['r.person_id', 'r.'.$column.' as val']), 'r.person_id')->select(['x.person_id', 'x.val']), 'person_id');

        return DB::table($table.' as x');
    }

    /** Rows of a table linked to a person and a visit, kept only for the person's latest visit that has any. */
    private function personRows(string $table, array $columns, ?\Closure $where = null): Builder
    {
        $q = $this->visitScope(DB::table($table.' as r')->join('visits as v', 'v.id', '=', 'r.visit_id')
            ->joinSub($this->people(), 'pp', 'pp.pid', '=', 'r.person_id')->whereNull('r.deleted_at')->when($where, $where))
            ->select(['r.person_id', ...array_map(fn ($c) => 'r.'.$c, $columns)])
            ->selectRaw('DENSE_RANK() OVER (PARTITION BY r.person_id ORDER BY COALESCE(v.visited_on, v.scheduled_on) DESC, v.id DESC) as rn');

        return DB::query()->fromSub($q, 'x')->where('x.rn', 1);
    }

    // ---- shapes ---------------------------------------------------------------------------------------------------------

    private function table(array $rows, array $columns = ['count']): array
    {
        return ['columns' => $columns, 'rows' => array_values($rows)];
    }

    private function yesNo(Builder $latest): array
    {
        $n = $latest->selectRaw('x.val, COUNT(*) n')->groupBy('x.val')->pluck('n', 'val');

        return $this->table([[__('statistics.yes'), (int) ($n[1] ?? 0)], [__('statistics.no'), (int) ($n[0] ?? 0)]]);
    }

    /** Rows named from a lookup list, busiest first. @param Builder $counts select of (k, n) */
    private function named(Builder $counts, string $lookup, ?int $limit = null): array
    {
        $found = $counts->get();
        $names = DB::table($lookup)->whereIn('id', $found->pluck('k')->filter()->all())->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($r) => [$r->id => $this->name($r)]);
        // ties keep the same order on every database engine
        $rows = $found->sortBy([['n', 'desc'], ['k', 'asc']])->when($limit, fn ($c) => $c->take($limit))->map(fn ($r) => [$names[$r->k] ?? __('statistics.unspecified'), (int) $r->n]);

        return $this->table($rows->all());
    }

    /** How many families have each number of current members. */
    private function sizes(Builder $families): array
    {
        $perFamily = DB::table('family_members as fm')->joinSub($families, 'sz', 'sz.family_id', '=', 'fm.family_id')
            ->whereNull('fm.left_on')->whereNull('fm.deleted_at')->groupBy('fm.family_id')->selectRaw('fm.family_id, COUNT(DISTINCT fm.person_id) as size');
        $rows = DB::query()->fromSub($perFamily, 's')->selectRaw('s.size, COUNT(*) n')->groupBy('s.size')->orderBy('s.size')->get();

        return $this->table($rows->map(fn ($r) => [(string) $r->size, (int) $r->n])->all());
    }

    private function bySex(Builder $q, string $label): array
    {
        return [$label, (int) (clone $q)->where('m.sex', 'male')->count(), (int) (clone $q)->where('m.sex', 'female')->count()];
    }

    private function members(): Builder
    {
        return DB::query()->fromSub($this->people(), 'm');
    }

    // ---- family (4) -----------------------------------------------------------------------------------------------------

    private function summary(): array
    {
        $families = (int) DB::query()->fromSub($this->families(), 's')->count();
        $m = $this->members()->selectRaw('COUNT(*) n, SUM(m.active) active, AVG(m.age) age')->first();
        $amps = (float) $this->household('generator_amps')->sum('x.val');

        return $this->table([
            [__('statistics.total_families'), $families],
            [__('statistics.total_members'), (int) $m->n],
            [__('statistics.active_per_family'), $families === 0 ? 0 : round((int) $m->active / $families, 1)],
            [__('statistics.average_age'), round((float) $m->age, 1)],
            [__('statistics.project_people'), (int) $this->personAnswer('has_microproject')->where('x.val', 1)->count()],
            // the desktop's price assumption: 85,000 per amp per week
            [__('statistics.yearly_power_cost'), $amps * 85000 * 52],
        ], ['value']);
    }

    private function livingWith(): array
    {
        $n = DB::table('families as fa')->joinSub($this->families(), 'sc', 'sc.id', '=', 'fa.id')->selectRaw('fa.lives_with_other_family as val, COUNT(*) n')->groupBy('val')->pluck('n', 'val');

        return $this->table([[__('statistics.yes'), (int) ($n[1] ?? 0)], [__('statistics.no'), (int) ($n[0] ?? 0)]]);
    }

    private function membersPerFamily(): array
    {
        return $this->sizes(DB::query()->fromSub($this->families(), 's')->select('s.id as family_id'));
    }

    private function denominations(): array
    {
        return $this->named(DB::table('families as fa')->joinSub($this->families(), 'sc', 'sc.id', '=', 'fa.id')->selectRaw('fa.denomination_id as k, COUNT(*) n')->groupBy('fa.denomination_id'), 'denominations');
    }

    // ---- energy (7) -----------------------------------------------------------------------------------------------------

    private function generator(): array
    {
        return $this->yesNo($this->household('has_generator_subscription'));
    }

    private function solar(): array
    {
        return $this->yesNo($this->household('has_solar'));
    }

    private function battery(): array
    {
        return $this->yesNo($this->household('has_battery'));
    }

    private function electricity(): array
    {
        return $this->yesNo($this->household('has_electricity'));
    }

    private function generatorAid(): array
    {
        return $this->yesNo(DB::query()->fromSub($this->familyAids($this->legacy('aid', 4))->select('x.received as val'), 'x'));
    }

    private function aidSourcesOf(int $type): array
    {
        return $this->named($this->familyAids($type)->where('x.received', 1)->selectRaw('x.aid_source_id as k, COUNT(*) n')->groupBy('x.aid_source_id'), 'aid_sources');
    }

    private function generatorAidSources(): array
    {
        return $this->aidSourcesOf($this->legacy('aid', 4));
    }

    private function solarAidSources(): array
    {
        return $this->aidSourcesOf((int) DB::table('aid_types')->where('name_en', 'Solar allowance')->value('id'));
    }

    // ---- aid (4) --------------------------------------------------------------------------------------------------------

    private function aidTypes(): array
    {
        ['types' => $types, 'relatives' => $relatives] = $this->chosenAids();
        $rows = [];
        if ($types !== []) {
            $counts = $this->familyAids($types)->where('x.received', 1)->selectRaw('x.aid_type_id as k, COUNT(*) n')->groupBy('x.aid_type_id');
            $rows = $this->named($counts, 'aid_types')['rows'];
        }
        if ($relatives) {
            $rows[] = [__('statistics.relatives'), (int) $this->household('has_relatives_support')->where('x.val', 1)->count()];
        }

        return $this->table($rows);
    }

    /** Sources of the chosen aids, a family once per source; the food basket when none is chosen, as the desktop did. */
    private function aidSources(): array
    {
        ['types' => $types] = $this->chosenAids();
        if ($types === []) {
            return $this->table([]);
        }
        $counts = $this->familyAids($types ?? [$this->legacy('aid', 11)])->where('x.received', 1)->selectRaw('x.aid_source_id as k, COUNT(DISTINCT x.family_id) n')->groupBy('x.aid_source_id');

        return $this->named($counts, 'aid_sources');
    }

    private function aidMembers(): array
    {
        return $this->sizes($this->aidedFamilies());
    }

    private function aidAge(): array
    {
        $aided = $this->aidedFamilies();
        $age = $this->members()->where('m.active', 1)->whereExists(fn ($q) => $q->selectRaw('1')->from('family_members as fm')
            ->whereColumn('fm.person_id', 'm.pid')->whereNull('fm.left_on')->whereNull('fm.deleted_at')->whereIn('fm.family_id', $aided))->avg('m.age');

        return $this->table([[__('statistics.average_age_aided'), round((float) $age, 1)]], ['value']);
    }

    // ---- people (4) -----------------------------------------------------------------------------------------------------

    private function gender(): array
    {
        $n = $this->members()->selectRaw('m.sex, COUNT(*) n')->groupBy('m.sex')->pluck('n', 'sex');

        return $this->table([[__('statistics.male'), (int) ($n['male'] ?? 0)], [__('statistics.female'), (int) ($n['female'] ?? 0)],
            [__('statistics.unspecified'), (int) $n->except(['male', 'female'])->sum()]]);
    }

    private function status(): array
    {
        return $this->named($this->members()->selectRaw('m.status_id as k, COUNT(*) n')->groupBy('m.status_id'), 'person_statuses');
    }

    private function beneficiary(): array
    {
        $n = $this->members()->selectRaw('m.active, COUNT(*) n')->groupBy('m.active')->pluck('n', 'active');

        return $this->table([[__('statistics.beneficiary_yes'), (int) ($n[1] ?? 0)], [__('statistics.beneficiary_no'), (int) ($n[0] ?? 0)]]);
    }

    private function ageGender(): array
    {
        $rows = [];
        foreach (DB::table('age_ranges')->where('is_active', true)->whereNotNull('min_age')->orderBy('sort_order')->orderBy('id')->get(['name_ar', 'name_en', 'min_age', 'max_age']) as $range) {
            $rows[] = $this->bySex($this->members()->whereBetween('m.age', [(int) $range->min_age, (int) ($range->max_age ?? 200)]), $this->name($range));
        }

        return $this->table($rows, ['male', 'female']);
    }

    // ---- work (4) -------------------------------------------------------------------------------------------------------

    private function working(): array
    {
        $rows = [];
        foreach ([1 => 'working_yes', 0 => 'working_no'] as $value => $label) {
            $q = DB::query()->fromSub($this->members()->where('m.active', 1)->joinSub($this->personAnswer('has_work'), 'w', 'w.person_id', '=', 'm.pid')->where('w.val', $value)->select('m.sex'), 'm');
            $rows[] = $this->bySex($q, __('statistics.'.$label));
        }

        return $this->table($rows, ['male', 'female']);
    }

    /** Working active members: a person with an owner or partner position counts as owner. */
    private function position(): array
    {
        $owners = array_map(fn ($id) => $this->legacy('workposition', $id), [2, 3, 6]);
        $workers = array_map(fn ($id) => $this->legacy('workposition', $id), [1, 4, 5]);
        $working = $this->personAnswer('has_work')->where('x.val', 1)->select('x.person_id');
        $perPerson = $this->personRows('person_work_records', ['work_position_id'], fn ($q) => $q->where('pp.active', 1))
            ->joinSub($working, 'w', 'w.person_id', '=', 'x.person_id')->groupBy('x.person_id')
            ->selectRaw('MAX(CASE WHEN x.work_position_id IN ('.implode(',', $owners).') THEN 2 WHEN x.work_position_id IN ('.implode(',', $workers).') THEN 1 ELSE 0 END) as kind');
        $n = DB::query()->fromSub($perPerson, 'k')->selectRaw('k.kind, COUNT(*) n')->groupBy('k.kind')->pluck('n', 'kind');

        return $this->table([[__('statistics.owner'), (int) ($n[2] ?? 0)], [__('statistics.worker'), (int) ($n[1] ?? 0)], [__('statistics.unspecified'), (int) ($n[0] ?? 0)]]);
    }

    private function professions(): array
    {
        $counts = $this->personRows('person_work_records', ['work_kind_id'])->whereNotNull('x.work_kind_id')->selectRaw('x.work_kind_id as k, COUNT(DISTINCT x.person_id) n')->groupBy('x.work_kind_id');

        return $this->named($counts, 'work_kinds', 10);
    }

    private function projectSources(): array
    {
        $counts = DB::table('visit_aids as a')->join('person_microproject_records as r', 'r.id', '=', 'a.microproject_record_id')
            ->joinSub($this->people(), 'm', 'm.pid', '=', 'r.person_id')->whereNull('a.deleted_at')->whereNull('r.deleted_at')->whereNotNull('a.aid_source_id')
            ->selectRaw('a.aid_source_id as k, COUNT(DISTINCT r.person_id) n')->groupBy('a.aid_source_id');

        return $this->named($counts, 'aid_sources');
    }

    // ---- health (3) -----------------------------------------------------------------------------------------------------

    /** The diseases of the latest visit that recorded any, for people whose latest answer says they are ill. */
    private function illnesses(): Builder
    {
        $ill = $this->personAnswer('has_disease');

        return $this->personRows('person_visit_diseases', ['disease_id'], fn ($q) => $q->where(fn ($w) => $w->whereNull('r.is_recovered')->orWhere('r.is_recovered', false)))
            ->joinSub($ill, 'ill', 'ill.person_id', '=', 'x.person_id')->where('ill.val', 1)
            ->join('diseases as d', 'd.id', '=', 'x.disease_id');
    }

    private function diseaseKind(): array
    {
        $rows = [];
        foreach (['is_fatal' => 'fatal', 'is_disability' => 'disability'] as $column => $label) {
            $rows[] = [__('statistics.'.$label), (int) $this->illnesses()->where('d.'.$column, true)->distinct()->count('x.person_id')];
        }

        return $this->table($rows);
    }

    private function diseases(): array
    {
        return $this->named($this->illnesses()->selectRaw('x.disease_id as k, COUNT(DISTINCT x.person_id) n')->groupBy('x.disease_id'), 'diseases', 10);
    }

    /** Ill people receiving medicine boxes or money for medicine (a person may receive both). */
    private function medicineAid(): array
    {
        $rows = [];
        $ill = $this->personAnswer('has_disease');
        foreach ([21 => 'medicine_boxes', 1 => 'medicine_money'] as $legacy => $label) {
            $latest = $this->latest($this->visitScope(DB::table('visit_aids as a')->join('visits as v', 'v.id', '=', 'a.visit_id')
                ->joinSub($this->people(), 'pp', 'pp.pid', '=', 'a.person_id')->whereNull('a.deleted_at')->where('a.context', 'person')->where('a.aid_type_id', $this->legacy('aid', $legacy))
                ->where(fn ($w) => $w->whereNotNull('a.is_received')->orWhereNotNull('a.aid_source_id')))
                ->selectRaw('a.person_id, CASE WHEN a.is_received = 1 OR (a.is_received IS NULL AND a.aid_source_id IS NOT NULL) THEN 1 ELSE 0 END as received'), 'a.person_id')->where('x.received', 1);
            $rows[] = [__('statistics.'.$label), (int) $latest->joinSub(clone $ill, 'ill', 'ill.person_id', '=', 'x.person_id')->where('ill.val', 1)->count()];
        }

        return $this->table($rows);
    }

    // ---- migration (2) --------------------------------------------------------------------------------------------------

    /** Members whose current status is travelling, abroad or inside the country. */
    private function migrants(): Builder
    {
        return $this->members()->whereIn('m.status_id', [$this->legacy('personstate', 2), $this->legacy('personstate', 12)]);
    }

    private function migrationYear(): array
    {
        $rows = $this->migrants()->where('m.status_year', '>', 0)->selectRaw('m.status_year as y, COUNT(*) n')->groupBy('m.status_year')->orderByDesc('y')->limit(20)->get();

        return $this->table($rows->map(fn ($r) => [(string) $r->y, (int) $r->n])->all());
    }

    private function migrationCountry(): array
    {
        return $this->named($this->migrants()->selectRaw('m.residence_id as k, COUNT(*) n')->groupBy('m.residence_id'), 'residences', 10);
    }
}
