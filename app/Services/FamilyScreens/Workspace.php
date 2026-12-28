<?php

namespace App\Services\FamilyScreens;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Families\FamilyAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only lists of the sections of a family file; each section keeps its own page number. Funding renders T11's funding.panel; domain writes belong to T10/T11/T13/T17/T23. */
final class Workspace
{
    public const TABS = ['overview' => 'families.view', 'people' => 'people.view', 'visits' => 'visits.view', 'forms' => 'families.view', 'funding' => 'families.view', 'payouts' => 'distributions.view', 'complaints' => 'complaints.view', 'history' => 'families.view'];

    public function tabs(Account $actor, int $center): array
    {
        return array_keys(array_filter(self::TABS, fn ($cap) => app(AccountAccess::class)->check($actor, $center, $cap)));
    }

    public function rows(Account $actor, int $center, int $family, string $tab)
    {
        return $this->query($actor, $center, $family, $tab)?->paginate(15, ['*'], $tab.'Page');
    }

    /** Every row of a tab, for the family file export. */
    public function all(Account $actor, int $center, int $family, string $tab): Collection
    {
        return $this->query($actor, $center, $family, $tab)?->get() ?? collect();
    }

    private function query(Account $actor, int $center, int $family, string $tab): ?Builder
    {
        app(FamilyAccess::class)->find($actor, $center, $family);
        abort_unless(in_array($tab, $this->tabs($actor, $center), true), 403);
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return match ($tab) {
            'people' => DB::table('family_members as m')->join('people as p', fn ($j) => $j->on('p.id', '=', 'm.person_id')->on('p.center_id', '=', 'm.center_id'))
                ->leftJoin('relations as r', 'r.id', '=', 'm.relation_id')->whereNull('p.deleted_at')->whereNull('m.deleted_at')->where('m.center_id', $center)->where('m.family_id', $family)
                ->select('m.id', 'p.id as person_id', 'p.first_name', 'p.father_name', 'p.last_name', 'p.birth_date', 'm.is_receiver', 'm.left_on', 'r.'.$name.' as relation')
                ->selectSub(DB::table('person_status_history as s')->join('person_statuses as ps', 'ps.id', '=', 's.person_status_id')->whereColumn('s.person_id', 'm.person_id')->whereColumn('s.family_id', 'm.family_id')
                    ->where('s.is_current', true)->whereNull('s.deleted_at')->orderByDesc('s.id')->limit(1)->selectRaw('COALESCE(ps.'.$name.', ps.name_ar)'), 'status')->orderByDesc('m.is_receiver')->orderBy('m.id'),
            'visits' => DB::table('visits as v')->join('visit_types as t', 't.id', '=', 'v.visit_type_id')->whereNull('v.deleted_at')->where('v.center_id', $center)->where('v.family_id', $family)
                ->select('v.id', 'v.name', 'v.state', 'v.scheduled_on', 'v.visited_on', 't.'.$name.' as type')->orderByRaw('COALESCE(v.visited_on, v.scheduled_on) DESC')->orderByDesc('v.id'),
            'payouts' => DB::table('payout_list_items as i')->join('distribution_partners as dp', fn ($j) => $j->on('dp.id', '=', 'i.distribution_partner_id')->on('dp.center_id', '=', 'i.center_id'))
                ->join('distributions as d', fn ($j) => $j->on('d.id', '=', 'dp.distribution_id')->on('d.center_id', '=', 'dp.center_id'))->whereNull('i.deleted_at')->whereNull('d.deleted_at')->where('i.center_id', $center)->where('i.family_id', $family)
                ->select('i.id', 'i.distribution_partner_id', 'i.members_count', 'i.amount', 'i.items', 'i.is_received', 'i.received_at', 'i.receipt_method', 'i.proxy_name', 'i.proxy_relation', 'i.proxy_outside', 'd.name', 'd.distributed_on', 'd.kind')->orderByDesc('d.distributed_on')->orderByDesc('i.id'),
            'complaints' => DB::table('complaints')->whereNull('deleted_at')->where('center_id', $center)->where('family_id', $family)->select('id', 'received_on', 'description', 'status', 'within_criteria', 'is_priority')->orderByDesc('id'),
            default => null,
        };
    }

    public function candidates(Account $actor, int $center, int $family, string $search): array
    {
        app(FamilyAccess::class)->find($actor, $center, $family, 'families.manage');
        if (trim($search) === '') {
            return [];
        }

        return DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->where('id', '!=', $family)
            ->where('code', 'like', '%'.mb_substr(trim($search), 0, 10).'%')->orderBy('code')->limit(10)->get(['id', 'code'])->map(fn ($r) => (array) $r)->all();
    }
}
