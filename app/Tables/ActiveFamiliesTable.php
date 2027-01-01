<?php

namespace App\Tables;

use App\Support\FamilyCodes;
use App\Support\ReceiptDay;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * T26: the families that are funded now, one row per active program link: program, partner, month of activation, first aid with its date,
 * last aid and what was received. Reads only; the definition of "active" is the one of the indicators (an active, undeleted enrollment).
 */
final class ActiveFamiliesTable extends TableDefinition
{
    public const RECEIVER = "(SELECT TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) FROM family_members fm JOIN people p ON p.id = fm.person_id WHERE fm.family_id = f.id AND fm.is_receiver = 1 AND fm.deleted_at IS NULL AND fm.left_on IS NULL LIMIT 1)";

    /** Receipts of this family through the same program link (one family can be funded by two programs). */
    private const RECEIVED = 'FROM payout_list_items pli JOIN distribution_partners dp ON dp.id = pli.distribution_partner_id WHERE pli.family_id = e.family_id AND dp.partner_program_id = e.partner_program_id AND pli.is_received = 1 AND pli.deleted_at IS NULL AND dp.deleted_at IS NULL';

    public function key(): string
    {
        return 'active_families';
    }

    public function title(): string
    {
        return 'desk.active.title';
    }

    public function capability(): string
    {
        return 'families.view';
    }

    public function centerColumn(): string
    {
        return 'e.center_id';
    }

    public function base(): Builder
    {
        return DB::table('family_enrollments as e')->join('families as f', 'f.id', '=', 'e.family_id')->join('centers as c', 'c.id', '=', 'e.center_id')
            ->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')
            ->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('e.is_active', true)->whereNull('e.deleted_at')->whereNull('f.deleted_at')->select('e.id', 'e.center_id', 'e.family_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Column('code', 'families.fields.code', FamilyCodes::sql('f'), sortable: true, searchable: true),
            new Column('receiver', 'desk.cols.receiver', self::RECEIVER, searchable: true),
            new Column('program', 'desk.cols.program', 'pr.code', sortable: true, searchable: true),
            new Column('partner', 'desk.cols.partner', "COALESCE(NULLIF(pa.$name, ''), pa.name_ar)", sortable: true, searchable: true),
            new Column('activated', 'desk.cols.activated', 'e.activated_on', sortable: true),
            new Column('month', 'desk.cols.month', "DATE_FORMAT(e.activated_on, '%Y-%m')", sortable: true),
            new Column('first_aid', 'desk.cols.first_aid', 'COALESCE(e.first_received_on, (SELECT MIN('.ReceiptDay::sql('pli', null).') '.self::RECEIVED.'))', sortable: true),
            new Column('last_aid', 'desk.cols.last_aid', '(SELECT MAX('.ReceiptDay::sql('pli', null).') '.self::RECEIVED.')', sortable: true),
            new Column('aid_count', 'desk.cols.aid_count', '(SELECT COUNT(*) '.self::RECEIVED.')', sortable: true, numeric: true),
            new Column('aid_total', 'desk.cols.aid_total', '(SELECT COALESCE(SUM(pli.amount), 0) '.self::RECEIVED.')', sortable: true, numeric: true, capability: 'distributions.view'),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('e.center_id', (int) $v)),
            new Filter('program', 'desk.cols.program', fn ($ids) => DB::table('programs')->orderBy('sort_order')->pluck('code', 'id')->all(), fn ($q, $v) => $q->where('pp.program_id', (int) $v)),
            new Filter('partner', 'desk.cols.partner', fn ($ids) => DB::table('partners')->whereIn('center_id', $ids)->whereNull('deleted_at')->orderBy('name_ar')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('pp.partner_id', (int) $v)),
            new Filter('month', 'desk.cols.month', fn ($ids) => DB::table('family_enrollments')->whereIn('center_id', $ids)->where('is_active', true)->whereNull('deleted_at')->whereNotNull('activated_on')
                ->selectRaw("DATE_FORMAT(activated_on, '%Y-%m') as m")->distinct()->orderByDesc('m')->pluck('m', 'm')->all(), fn ($q, $v) => $q->whereRaw("DATE_FORMAT(e.activated_on, '%Y-%m') = ?", [(string) $v])),
            new Filter('aid', 'desk.cols.aid_state', fn ($ids) => ['received' => __('desk.aid_received'), 'none' => __('desk.aid_none')],
                fn ($q, $v) => $q->whereRaw(($v === 'none' ? 'NOT ' : '').'(e.first_received_on IS NOT NULL OR EXISTS (SELECT 1 '.self::RECEIVED.'))')),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('f.code')->orderBy('e.id');
    }
}
