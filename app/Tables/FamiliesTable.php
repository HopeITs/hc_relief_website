<?php

namespace App\Tables;

use App\Services\AccountAccess;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Families\FamilyFlags;
use App\Services\Reports\ReportCache;
use App\Support\FamilyCodes;
use App\Support\ReceiptDay;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\Group;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FamiliesTable extends TableDefinition
{
    private const RECEIVER = "(SELECT TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) FROM family_members fm JOIN people p ON p.id = fm.person_id AND p.center_id = fm.center_id WHERE fm.family_id = f.id AND fm.center_id = f.center_id AND fm.is_receiver = 1 AND fm.deleted_at IS NULL AND fm.left_on IS NULL AND p.deleted_at IS NULL ORDER BY fm.id LIMIT 1)";

    /** Receipts through the current funding link, including older enrollment periods on that same link. */
    private const RECEIVED = 'FROM payout_list_items pli JOIN distribution_partners dp ON dp.id = pli.distribution_partner_id AND dp.center_id = pli.center_id WHERE pli.family_id = e.family_id AND pli.center_id = e.center_id AND dp.partner_program_id = e.partner_program_id AND pli.is_received = 1 AND pli.deleted_at IS NULL AND dp.deleted_at IS NULL';

    /** The month a receipt counts in: that of its distribution, as in the finance report (old receipts have no day of their own). */
    private const RECEIPT_DAY = '(SELECT COALESCE(di.distributed_on, DATE(di.created_at)) FROM distributions di WHERE di.id = dp.distribution_id)';

    /** The last finished monitoring visit, else the last finished visit: the one the family file opens on. */
    private const LAST_VISIT = "(SELECT COALESCE(MAX(CASE WHEN vt.code = 'me' THEN COALESCE(v.visited_on, v.scheduled_on) END), MAX(COALESCE(v.visited_on, v.scheduled_on))) FROM visits v JOIN visit_types vt ON vt.id = v.visit_type_id WHERE v.family_id = f.id AND v.center_id = f.center_id AND v.state = 'done' AND v.deleted_at IS NULL)";

    private const MEMBERS = '(SELECT COUNT(*) FROM family_members mm JOIN people mp ON mp.id = mm.person_id WHERE mm.family_id = f.id AND mm.center_id = f.center_id AND mm.left_on IS NULL AND mm.deleted_at IS NULL AND mp.deleted_at IS NULL)';

    /** The funder and partner a family is counted under: the active enrollment, else the last one. */
    private const LINK = 'COALESCE(e.partner_program_id, (SELECT h.partner_program_id FROM family_enrollments h WHERE h.family_id = f.id AND h.center_id = f.center_id AND h.deleted_at IS NULL ORDER BY h.activated_on DESC, h.id DESC LIMIT 1))';

    /** An active family not visited for more than this many months is late. */
    public const LATE_MONTHS = 12;

    /** @var array{from: string, to: string} the months receipts are counted from and to (Y-m), empty = no limit */
    private array $period = ['from' => '', 'to' => ''];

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

    public function with(array $input): static
    {
        $asked = is_array($input['period'] ?? null) ? $input['period'] : [];
        $month = fn (mixed $v) => is_string($v) && preg_match('/\A(19|20)\d{2}-(0[1-9]|1[0-2])\z/', $v) === 1 ? $v : '';
        $period = ['from' => $month($asked['from'] ?? null), 'to' => $month($asked['to'] ?? null)];
        if ($period['from'] !== '' && $period['to'] !== '' && $period['from'] > $period['to']) {
            $period = ['from' => $period['to'], 'to' => $period['from']];
        }
        $copy = clone $this;
        $copy->period = $period;

        return $copy;
    }

    /** @return array{from: string, to: string} */
    public function period(): array
    {
        return $this->period;
    }

    public function auditDetails(): array
    {
        return $this->period === ['from' => '', 'to' => ''] ? [] : [['field' => 'period', 'after' => $this->period['from'].'..'.$this->period['to']]];
    }

    /** RECEIVED within the chosen months. The months were checked in with(): digits and a dash only. */
    private function received(): string
    {
        return self::RECEIVED
            .($this->period['from'] === '' ? '' : ' AND '.self::RECEIPT_DAY." >= '{$this->period['from']}-01'")
            .($this->period['to'] === '' ? '' : ' AND '.self::RECEIPT_DAY." <= LAST_DAY('{$this->period['to']}-01')");
    }

    /** A receipt at all, or within the chosen months; without them the first receipt kept from the old program counts too. */
    private function hasReceived(): string
    {
        return ($this->period === ['from' => '', 'to' => ''] ? 'e.first_received_on IS NOT NULL OR ' : '').'EXISTS (SELECT 1 '.$this->received().')';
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
            new Column('receiver', 'desk.cols.receiver', self::RECEIVER, searchable: true),
            new Column('program', 'desk.cols.program', 'pr.code', sortable: true, searchable: true, visible: false),
            new Column('partner', 'desk.cols.partner', "COALESCE(NULLIF(pa.$name, ''), pa.name_ar)", sortable: true, searchable: true),
            new Column('activated', 'desk.cols.activated', 'e.activated_on', sortable: true, visible: false),
            new Column('month', 'desk.cols.month', "DATE_FORMAT(e.activated_on, '%Y-%m')", sortable: true, visible: false),
            new Column('first_aid', 'desk.cols.first_aid', 'COALESCE(e.first_received_on, (SELECT MIN('.ReceiptDay::sql('pli', null).') '.self::RECEIVED.'))', sortable: true, visible: false),
            new Column('last_aid', 'desk.cols.last_aid', '(SELECT MAX('.ReceiptDay::sql('pli', null).') '.self::RECEIVED.')', sortable: true, visible: false),
            new Column('aid_count', 'desk.cols.aid_count', '(CASE WHEN e.id IS NULL THEN NULL ELSE (SELECT COUNT(*) '.$this->received().') END)', sortable: true, numeric: true, visible: false),
            new Column('aid_total', 'desk.cols.aid_total', '(CASE WHEN e.id IS NULL THEN NULL ELSE (SELECT COALESCE(SUM(pli.amount), 0) '.$this->received().') END)', sortable: true, numeric: true, capability: 'distributions.view', visible: false),
            new Column('members', 'family-ui.members', self::MEMBERS, sortable: true, numeric: true),
            new Column('last_visit', 'family-ui.last_visit', self::LAST_VISIT, sortable: true),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true, visible: false),
            new Column('area', 'families.fields.area_id', "COALESCE(NULLIF(a.$name, ''), a.name_ar)", sortable: true, searchable: true),
            new Column('denomination', 'families.fields.denomination_id', "COALESCE(NULLIF(d.$name, ''), d.name_ar)", sortable: true, searchable: true, visible: false),
            new Column('address', 'families.fields.address', 'f.address', searchable: true, visible: false),
            new Column('mobile', 'families.fields.mobile', 'f.mobile', searchable: true, capability: 'contacts.view'),
            new Column('mobile_2', 'families.fields.mobile_2', 'f.mobile_2', searchable: true, capability: 'contacts.view', visible: false),
            new Column('landline', 'families.fields.landline', 'f.landline', searchable: true, capability: 'contacts.view', visible: false),
            new Column('booklet', 'families.fields.booklet_number', 'f.booklet_number', searchable: true, visible: false),
            new Column('shared', 'families.fields.lives_with_other_family', 'f.lives_with_other_family', visible: false, value: fn ($r) => (bool) $r->shared),
            new Column('eligibility', 'eligibility.column', null, visible: false, value: fn ($r) => $this->matching()[(int) $r->id]['criterion'] ?? __('eligibility.outside')),
            new Column('created', 'family-ui.created', 'f.created_at', sortable: true, visible: false),
        ];
    }

    public function groups(): array
    {
        $link = fn (string $column) => "SELECT gp.$column FROM partner_programs gp WHERE gp.center_id = f.center_id AND gp.id = ".self::LINK;

        return [
            new Group('area', 'f.area_id'),
            new Group('active', "CASE WHEN e.id IS NULL THEN 'no' ELSE 'yes' END"),
            new Group('partner', $link('partner_id')),
            new Group('program', $link('program_id')),
            new Group('denomination', 'f.denomination_id'),
            new Group('city', 'f.city_id'),
            new Group('month', "DATE_FORMAT(e.activated_on, '%Y-%m')"),
            new Group('aid', 'CASE WHEN '.$this->hasReceived()." THEN 'received' ELSE 'none' END"),
            new Group('visit_suitable', "CASE WHEN f.visit_suitable IS NULL THEN 'unknown' WHEN f.visit_suitable THEN 'yes' ELSE 'no' END"),
            new Group('shared', "CASE WHEN f.lives_with_other_family THEN 'yes' ELSE 'no' END"),
        ];
    }

    public function measures(): array
    {
        return ['members', 'aid_count', 'aid_total'];
    }

    /** Funder or partner: of the active enrollment, else of the last one, so the filter keeps inactive families too. */
    private function fundedBy(Builder $query, string $column, int $id): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('partner_programs as fp')->where('fp.'.$column, $id)->whereColumn('fp.center_id', 'f.center_id')
            ->whereRaw('fp.id = '.self::LINK));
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
                fn ($q, $v) => $q->whereRaw(($v === 'none' ? 'NOT ' : '').'('.$this->hasReceived().')')),
            new Filter('area', 'families.fields.area_id', fn ($ids) => DB::table('areas')->whereIn('center_id', $ids)->orderBy('sort_order')->pluck(DB::raw("COALESCE(NULLIF($name, ''), name_ar) as name"), 'id')->all(), fn ($q, $v) => $q->where('f.area_id', (int) $v)),
            new Filter('denomination', 'families.fields.denomination_id', fn ($ids) => DB::table('denominations')->orderBy('sort_order')->pluck(DB::raw("COALESCE(NULLIF($name, ''), name_ar) as name"), 'id')->all(), fn ($q, $v) => $q->where('f.denomination_id', (int) $v)),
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
