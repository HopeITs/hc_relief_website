<?php

namespace App\Services\People;

use App\Support\FamilyCodes;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\Group;
use App\Support\TableTools\TableDefinition;
use App\Support\TableTools\TableState;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The people list (T06 contract): one row per person, with their current family, relation and status in that family. */
final class PeopleTable extends TableDefinition
{
    private const NAME = "TRIM(CONCAT_WS(' ', NULLIF(p.first_name, ''), NULLIF(p.father_name, ''), NULLIF(p.last_name, '')))";

    private const NAME_EN = "TRIM(CONCAT_WS(' ', NULLIF(p.first_name_en, ''), NULLIF(p.father_name_en, ''), NULLIF(p.last_name_en, '')))";

    public function key(): string
    {
        return 'people';
    }

    public function title(): string
    {
        return 'people.title';
    }

    public function capability(): string
    {
        return 'people.view';
    }

    public function centerColumn(): string
    {
        return 'p.center_id';
    }

    /** Without a search or filter every join keeps one row per person, so the total is the people themselves. */
    public function total(TableState $state, array $centers): ?int
    {
        return $state->search === '' && $state->filters === [] ? DB::table('people')->whereNull('deleted_at')->whereIn('center_id', $centers)->count() : null;
    }

    public function base(): Builder
    {
        return DB::table('people as p')
            ->leftJoin('family_members as m', 'm.id', '=', DB::raw('(SELECT cm.id FROM family_members cm WHERE cm.person_id = p.id AND cm.deleted_at IS NULL AND cm.left_on IS NULL ORDER BY cm.joined_on DESC, cm.id DESC LIMIT 1)'))
            ->leftJoin('families as f', fn ($j) => $j->on('f.id', '=', 'm.family_id')->whereNull('f.deleted_at'))
            ->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')
            ->leftJoin('relations as r', 'r.id', '=', 'm.relation_id')
            ->leftJoin('person_status_history as s', fn ($j) => $j->on('s.person_id', '=', 'p.id')->on('s.family_id', '=', 'm.family_id')
                ->where('s.is_current', true)->whereNull('s.deleted_at'))
            ->leftJoin('person_statuses as ps', 'ps.id', '=', 's.person_status_id')
            ->whereNull('p.deleted_at')
            ->select(['p.id', 'p.center_id as center', 'f.id as family_id', 'r.name_en as relation_en', 'ps.name_en as status_en']);
    }

    public function columns(): array
    {
        return [
            new Column('name', 'people.fields.name', self::NAME, sortable: true, searchable: true),
            new Column('name_en', 'people.fields.name_en', self::NAME_EN, searchable: true, visible: false),
            new Column('family_code', 'people.fields.family_code', 'IF(f.id IS NULL, NULL, '.FamilyCodes::sql('f').')', sortable: true, searchable: true),
            new Column('relation', 'people.fields.relation_id', 'r.name_ar', sortable: true,
                value: fn ($row) => PersonLabels::name($row->relation, $row->relation_en)),
            new Column('status', 'people.fields.person_status_id', 'ps.name_ar', sortable: true,
                value: fn ($row) => PersonLabels::status($row->status, $row->status_en)),
            new Column('sex', 'people.fields.sex', 'p.sex', sortable: true, value: fn ($row) => $row->sex === null ? null : __('people.sex.'.$row->sex)),
            new Column('age', 'people.fields.age', 'TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE())', sortable: true, numeric: true),
            new Column('birth_date', 'people.fields.birth_date', 'p.birth_date', sortable: true, visible: false),
            new Column('national_number', 'people.fields.national_number', 'p.national_number', searchable: true, capability: 'contacts.view', visible: false),
            new Column('receiver', 'people.fields.is_receiver', 'm.is_receiver', sortable: true, value: fn ($row) => $row->receiver === null ? null : (bool) $row->receiver),
        ];
    }

    public function filters(): array
    {
        $lookup = fn (string $table) => fn () => DB::table($table)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en'])
            ->mapWithKeys(fn ($r) => [$r->id => $table === 'person_statuses' ? PersonLabels::status($r->name_ar, $r->name_en) : PersonLabels::name($r->name_ar, $r->name_en)])->all();

        return [
            new Filter('status', 'people.fields.person_status_id', $lookup('person_statuses'), fn (Builder $q, string $v) => $q->where('s.person_status_id', (int) $v)),
            new Filter('relation', 'people.fields.relation_id', $lookup('relations'), fn (Builder $q, string $v) => $q->where('m.relation_id', (int) $v)),
            new Filter('sex', 'people.fields.sex', fn () => ['male' => __('people.sex.male'), 'female' => __('people.sex.female')],
                fn (Builder $q, string $v) => $q->where('p.sex', $v)),
            new Filter('age', 'people.fields.age', fn () => ['0-5' => '0 – 5', '6-11' => '6 – 11', '12-17' => '12 – 17', '18-59' => '18 – 59', '60-130' => '60+'],
                fn (Builder $q, string $v) => $q->whereRaw('TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE()) BETWEEN ? AND ?', array_map('intval', explode('-', $v)))),
            new Filter('receiver', 'people.fields.is_receiver', fn () => ['yes' => __('tables.yes'), 'no' => __('tables.no')],
                fn (Builder $q, string $v) => $q->where('m.is_receiver', $v === 'yes')),
            new Filter('nationality', 'people.fields.nationality_id', $lookup('nationalities'), fn (Builder $q, string $v) => $q->where('p.nationality_id', (int) $v)),
            new Filter('marital', 'people.fields.marital_status_id', $lookup('marital_statuses'),
                fn (Builder $q, string $v) => $q->whereExists(fn (Builder $e) => $e->selectRaw('1')->from('person_marital_history as mh')->whereColumn('mh.person_id', 'p.id')->where('mh.is_current', true)->whereNull('mh.deleted_at')->where('mh.marital_status_id', (int) $v))),
            new Filter('education', 'people.fields.education_level_id', $lookup('education_levels'),
                fn (Builder $q, string $v) => $q->whereExists(fn (Builder $e) => $e->selectRaw('1')->from('person_educations as pe')->whereColumn('pe.person_id', 'p.id')->whereNull('pe.deleted_at')->where('pe.education_level_id', (int) $v))),
            new Filter('membership', 'people.filters.membership', fn () => ['current' => __('people.filters.in_family'), 'none' => __('people.filters.no_family')],
                fn (Builder $q, string $v) => $v === 'none' ? $q->whereNull('f.id') : $q->whereNotNull('f.id')),
        ];
    }

    public function groups(): array
    {
        $age = 'TIMESTAMPDIFF(YEAR, p.birth_date, CURDATE())';

        return [
            new Group('status', 's.person_status_id'),
            new Group('relation', 'm.relation_id'),
            new Group('sex', 'p.sex'),
            new Group('age', "CASE WHEN $age BETWEEN 0 AND 5 THEN '0-5' WHEN $age BETWEEN 6 AND 11 THEN '6-11' WHEN $age BETWEEN 12 AND 17 THEN '12-17' WHEN $age BETWEEN 18 AND 59 THEN '18-59' WHEN $age BETWEEN 60 AND 130 THEN '60-130' END"),
            new Group('receiver', "CASE m.is_receiver WHEN 1 THEN 'yes' WHEN 0 THEN 'no' END"),
            new Group('nationality', 'p.nationality_id'),
            new Group('membership', "CASE WHEN f.id IS NULL THEN 'none' ELSE 'current' END"),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('f.code')->orderByDesc('m.is_receiver')->orderBy('p.id');
    }

    /** An exact family code or record number also finds the person. */
    public function searchAlso(): ?\Closure
    {
        return fn (Builder $q, string $word) => ctype_digit($word) ? $q->orWhere('p.id', (int) $word) : null;
    }
}
