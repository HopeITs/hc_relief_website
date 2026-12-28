<?php

namespace App\Tables;

use App\Services\AccountAccess;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Families\FamilyFlags;
use App\Services\Reports\ReportCache;
use App\Support\FamilyCodes;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FamiliesTable extends TableDefinition
{
    private const RECEIVER = "(SELECT TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) FROM family_members fm JOIN people p ON p.id = fm.person_id AND p.center_id = fm.center_id WHERE fm.family_id = f.id AND fm.center_id = f.center_id AND fm.is_receiver = 1 AND fm.deleted_at IS NULL AND fm.left_on IS NULL AND p.deleted_at IS NULL ORDER BY fm.id LIMIT 1)";

    /** Receipts through the current funding link, including older enrollment periods on that same link. */
    private const RECEIVED = 'FROM payout_list_items pli JOIN distribution_partners dp ON dp.id = pli.distribution_partner_id AND dp.center_id = pli.center_id WHERE pli.family_id = e.family_id AND pli.center_id = e.center_id AND dp.partner_program_id = e.partner_program_id AND pli.is_received = 1 AND pli.deleted_at IS NULL AND dp.deleted_at IS NULL';

    /** @var array{0: string, 1: array<int, array{criterion_id: int, criterion: string}>}|null the last answer of matching(), by the list it was asked for */
    private ?array $matching = null;

    /**
     * The families inside the criteria (T22) with the criterion each is counted under. Every family has to be read for it, so only the
     * ones the other filters left are, and the screens keep the answer until something changes (exports always read again).
     *
     * @return array<int, array{criterion_id: int, criterion: string}>
     */
    private function matching(?Builder $list = null): array
    {
        if ($list === null && $this->matching !== null) {
            return $this->matching[1]; // the column: the rows shown are among the families already read
        }
        $user = auth()->user();
        $list ??= $this->base()->whereIn('f.center_id', app(AccountAccess::class)->centers($user, 'families.view')->pluck('id')->all());
        $list = (clone $list)->reorder()->select('f.id', 'f.center_id');
        $key = ['eligibility', $list->toSql(), $list->getBindings()];
        if (($this->matching[0] ?? null) !== serialize($key)) {
            $read = fn () => app(EligibilityEvaluator::class)->matching($user, $list->get()->groupBy('center_id')->map(fn ($rows) => $rows->pluck('id')->map(fn ($id) => (int) $id)->all())->all());
            $this->matching = [serialize($key), request()->routeIs('exports.*') ? $read() : ReportCache::remember($key, $read)['data']];
        }

        return $this->matching[1];
    }

    public function key(): string
    {
        return 'families';
    }

    public function title(): string
    {
        return 'family-ui.title';
    }

    public function capability(): string
    {
        return 'families.view';
    }

    public function centerColumn(): string
    {
        return 'f.center_id';
    }

    public function base(): Builder
    {
        return DB::table('families as f')->join('centers as c', 'c.id', '=', 'f.center_id')
            ->leftJoin('areas as a', fn ($j) => $j->on('a.id', '=', 'f.area_id')->on('a.center_id', '=', 'f.center_id'))
            // active_guard uniquely limits a family to one live active enrollment; history must not duplicate family rows.
            ->leftJoin('family_enrollments as e', fn ($j) => $j->on('e.family_id', '=', 'f.id')->on('e.center_id', '=', 'f.center_id')->where('e.is_active', true)->whereNull('e.deleted_at'))
            ->leftJoin('partner_programs as pp', fn ($j) => $j->on('pp.id', '=', 'e.partner_program_id')->on('pp.center_id', '=', 'e.center_id'))
            ->leftJoin('partners as pa', fn ($j) => $j->on('pa.id', '=', 'pp.partner_id')->on('pa.center_id', '=', 'pp.center_id'))
            ->leftJoin('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')
            ->leftJoin('denominations as d', 'd.id', '=', 'f.denomination_id')->whereNull('f.deleted_at')->select('f.id', 'f.center_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Column('code', 'families.fields.code', FamilyCodes::sql('f'), sortable: true, searchable: true),
            new Column('active', 'family-ui.active_filter', 'e.id IS NOT NULL', sortable: true, value: fn ($r) => __($r->active ? 'family-ui.active_yes' : 'family-ui.active_no')),
            new Column('receiver', 'desk.cols.receiver', self::RECEIVER, searchable: true, visible: false),
            new Column('program', 'desk.cols.program', 'pr.code', sortable: true, searchable: true, visible: false),
            new Column('partner', 'desk.cols.partner', "COALESCE(NULLIF(pa.$name, ''), pa.name_ar)", sortable: true, searchable: true, visible: false),
            new Column('activated', 'desk.cols.activated', 'e.activated_on', sortable: true, visible: false),
            new Column('month', 'desk.cols.month', "DATE_FORMAT(e.activated_on, '%Y-%m')", sortable: true, visible: false),
            new Column('first_aid', 'desk.cols.first_aid', 'COALESCE(e.first_received_on, (SELECT MIN(DATE(pli.received_at)) '.self::RECEIVED.'))', sortable: true, visible: false),
            new Column('last_aid', 'desk.cols.last_aid', '(SELECT MAX(DATE(pli.received_at)) '.self::RECEIVED.')', sortable: true, visible: false),
            new Column('aid_count', 'desk.cols.aid_count', '(CASE WHEN e.id IS NULL THEN NULL ELSE (SELECT COUNT(*) '.self::RECEIVED.') END)', sortable: true, numeric: true, visible: false),
            new Column('aid_total', 'desk.cols.aid_total', '(CASE WHEN e.id IS NULL THEN NULL ELSE (SELECT COALESCE(SUM(pli.amount), 0) '.self::RECEIVED.') END)', sortable: true, numeric: true, capability: 'distributions.view', visible: false),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true),
            new Column('area', 'families.fields.area_id', 'a.'.$name, sortable: true, searchable: true),
            new Column('denomination', 'families.fields.denomination_id', 'd.'.$name, sortable: true, searchable: true),
            new Column('address', 'families.fields.address', 'f.address', searchable: true),
            new Column('mobile', 'families.fields.mobile', 'f.mobile', searchable: true, capability: 'contacts.view'),
            new Column('mobile_2', 'families.fields.mobile_2', 'f.mobile_2', searchable: true, capability: 'contacts.view', visible: false),
            new Column('landline', 'families.fields.landline', 'f.landline', searchable: true, capability: 'contacts.view', visible: false),
            new Column('booklet', 'families.fields.booklet_number', 'f.booklet_number', searchable: true, visible: false),
            new Column('shared', 'families.fields.lives_with_other_family', 'f.lives_with_other_family', value: fn ($r) => (bool) $r->shared),
            new Column('eligibility', 'eligibility.column', null, visible: false, value: fn ($r) => $this->matching()[(int) $r->id]['criterion'] ?? __('eligibility.outside')),
            new Column('created', 'family-ui.created', 'f.created_at', sortable: true, visible: false),
        ];
    }

    /** Funder or partner: of the active enrollment, else of the last one, so the filter keeps inactive families too. */
    private function fundedBy(Builder $query, string $column, int $id): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('partner_programs as fp')->where('fp.'.$column, $id)->whereColumn('fp.center_id', 'f.center_id')
            ->whereRaw('fp.id = COALESCE(e.partner_program_id, (SELECT h.partner_program_id FROM family_enrollments h WHERE h.family_id = f.id AND h.center_id = f.center_id AND h.deleted_at IS NULL ORDER BY h.activated_on DESC, h.id DESC LIMIT 1))'));
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.center_id', (int) $v)),
            new Filter('active', 'family-ui.active_filter', fn ($ids) => ['yes' => __('family-ui.active_yes'), 'no' => __('family-ui.active_no')],
                fn ($q, $v) => $v === 'yes' ? $q->whereNotNull('e.id') : $q->whereNull('e.id')),
            new Filter('program', 'desk.cols.program', fn ($ids) => DB::table('programs')->orderBy('sort_order')->pluck('code', 'id')->all(), fn ($q, $v) => $this->fundedBy($q, 'program_id', (int) $v)),
            new Filter('partner', 'desk.cols.partner', fn ($ids) => DB::table('partners')->whereIn('center_id', $ids)->whereNull('deleted_at')->orderBy('name_ar')->pluck($name, 'id')->all(), fn ($q, $v) => $this->fundedBy($q, 'partner_id', (int) $v)),
            new Filter('month', 'desk.cols.month', fn ($ids) => DB::table('family_enrollments')->whereIn('center_id', $ids)->where('is_active', true)->whereNull('deleted_at')->whereNotNull('activated_on')
                ->selectRaw("DATE_FORMAT(activated_on, '%Y-%m') as m")->distinct()->orderByDesc('m')->pluck('m', 'm')->all(), fn ($q, $v) => $q->whereRaw("DATE_FORMAT(e.activated_on, '%Y-%m') = ?", [(string) $v])),
            new Filter('aid', 'desk.cols.aid_state', fn ($ids) => ['received' => __('desk.aid_received'), 'none' => __('desk.aid_none')],
                fn ($q, $v) => $q->whereRaw(($v === 'none' ? 'NOT ' : '').'(e.first_received_on IS NOT NULL OR EXISTS (SELECT 1 '.self::RECEIVED.'))')),
            new Filter('area', 'families.fields.area_id', fn ($ids) => DB::table('areas')->whereIn('center_id', $ids)->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.area_id', (int) $v)),
            new Filter('denomination', 'families.fields.denomination_id', fn ($ids) => DB::table('denominations')->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.denomination_id', (int) $v)),
            new Filter('flag', 'family-ui.flag_filter', fn ($ids) => collect(FamilyFlags::FLAGS)->mapWithKeys(fn ($f) => [$f => __('families.flags.'.$f)])->all(),
                fn ($q, $v) => $q->whereExists(fn ($q) => $q->selectRaw('1')->from('family_status_flags as sf')->whereColumn('sf.family_id', 'f.id')->whereColumn('sf.center_id', 'f.center_id')->whereNull('sf.deleted_at')->where('sf.flag', $v)->where('sf.is_on', true))),
            new Filter('eligibility', 'eligibility.filter', fn ($ids) => ['inside' => __('eligibility.inside'), 'outside' => __('eligibility.outside')]
                + app(EligibilityEvaluator::class)->criteria()->mapWithKeys(fn ($c) => ['c'.$c->id => app()->getLocale() === 'ar' ? $c->name_ar : ($c->name_en ?: $c->name_ar)])->all(),
                fn ($q, $v, $left) => match (true) {
                    $v === 'inside' => $q->whereIntegerInRaw('f.id', array_keys($this->matching($left)) ?: [0]),
                    $v === 'outside' => $q->whereIntegerNotInRaw('f.id', array_keys($this->matching($left))),
                    default => $q->whereIntegerInRaw('f.id', array_keys(array_map(fn (array $m) => $m['criterion_id'], $this->matching($left)), (int) substr((string) $v, 1), true) ?: [0]),
                }, last: true),
            Filter::dates('created_between', 'family-ui.created', 'f.created_at'),
            new Filter('visit_suitable', 'families.fields.visit_suitable', fn ($ids) => ['yes' => __('tables.yes'), 'no' => __('tables.no'), 'unknown' => __('family-ui.unknown')],
                fn ($q, $v) => match ($v) {
                    'yes' => $q->where('f.visit_suitable', true), 'no' => $q->where('f.visit_suitable', false), default => $q->whereNull('f.visit_suitable')
                }),
            new Filter('city', 'families.fields.city_id', fn ($ids) => DB::table('cities')->orderBy('id')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.city_id', (int) $v)),
            new Filter('shared', 'families.fields.lives_with_other_family', fn ($ids) => ['yes' => __('tables.yes'), 'no' => __('tables.no')], fn ($q, $v) => $q->where('f.lives_with_other_family', $v === 'yes')),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('f.code')->orderBy('f.id');
    }
}
