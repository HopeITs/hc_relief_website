<?php

declare(strict_types=1);

namespace App\Services\Reports\Months;

use App\Support\FamilyCodes;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The members of the center as they were on a day (R25). Each has the status recorded last on or before that day, and the age of that day.
 * Whoever was born, joined or was first recorded later is not among them. What the desktop data does not date follows today's data:
 * the city of a family, and the funding of a family that ended without a recorded date (it is then not counted as funded).
 * A kept month is read from its own rows and never calculated again.
 */
final class Members
{
    /** person_id, family_id, sex, birth_date, age, person_status_id, partner_program_id, city_id: the counted (active) members. */
    public static function at(int $center, ReportMoment $moment, array $filters = []): Builder
    {
        $rows = $moment->month === null
            ? DB::query()->fromSub(self::on($center, $moment->day), 'r')->leftJoin('person_statuses as ps', 'ps.id', '=', 'r.person_status_id')
                ->where(fn ($q) => $q->whereNull('ps.id')->orWhere('ps.is_active_member', true))->select('r.*')
            : DB::table('report_month_people as rp')->where('rp.report_month_id', $moment->month->id)->where('rp.center_id', $center)
                ->selectRaw('COALESCE(rp.person_id, -CAST(rp.id AS SIGNED)) as person_id, rp.family_id, rp.sex, rp.birth_date, rp.age, rp.person_status_id, rp.partner_program_id, rp.city_id');
        $cities = Multi::ids($filters['city'] ?? null);
        $programs = Multi::ids($filters['program'] ?? null);
        $distributions = Multi::ids($filters['distribution'] ?? null);
        $partners = Multi::ids($filters['partner'] ?? null);

        return DB::query()->fromSub($rows, 'm')->select('m.*')
            ->when($cities !== [], fn ($q) => $q->whereIn('m.city_id', $cities))
            ->when(($filters['scope'] ?? 'all') === 'active' || $programs !== [], fn ($q) => $q->whereNotNull('m.partner_program_id'))
            ->when($programs !== [], fn ($q) => $q->whereIn('m.partner_program_id', DB::table('partner_programs')->whereIn('program_id', $programs)->pluck('id')))
            ->when($distributions !== [], fn ($q) => $q->whereIn('m.family_id', fn ($s) => $s->select('pli.family_id')->from('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')
                ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->where('dp.center_id', $center)->whereIn('dp.distribution_id', $distributions)
                ->whereNull('dp.deleted_at')->whereNull('pli.deleted_at')->when($partners !== [], fn ($w) => $w->whereIn('pp.partner_id', $partners))));
    }

    /** Every member known on the day, whatever the status. The day has been checked by ReportMoment. */
    public static function on(int $center, string $day): Builder
    {
        $past = 'FROM person_status_history h WHERE h.person_id = fm.person_id AND h.family_id = fm.family_id AND h.deleted_at IS NULL';
        $by = "$past AND (h.recorded_on IS NULL OR h.recorded_on <= '$day')";

        return DB::table('family_members as fm')->join('families as fa', 'fa.id', '=', 'fm.family_id')->join('people as p', 'p.id', '=', 'fm.person_id')
            ->leftJoin('person_status_history as sh', fn ($j) => $j->on('sh.person_id', '=', 'fm.person_id')->on('sh.family_id', '=', 'fm.family_id')->where('sh.is_current', true)->whereNull('sh.deleted_at')
                ->where(fn ($q) => $q->whereNull('sh.recorded_on')->orWhere('sh.recorded_on', '<=', $day)))
            ->where('fm.center_id', $center)->whereNull('fm.deleted_at')->whereNull('fa.deleted_at')->whereNull('p.deleted_at')
            ->where(fn ($q) => $q->whereNull('fm.joined_on')->orWhere('fm.joined_on', '<=', $day))->where(fn ($q) => $q->whereNull('fm.left_on')->orWhere('fm.left_on', '>', $day))
            ->where(fn ($q) => $q->whereNull('p.birth_date')->orWhere('p.birth_date', '<=', $day))
            ->whereRaw("(sh.id IS NOT NULL OR EXISTS (SELECT 1 $by) OR NOT EXISTS (SELECT 1 $past))")
            ->selectRaw("fm.person_id, fm.family_id, p.sex, p.birth_date, CASE WHEN p.birth_date IS NULL THEN NULL ELSE GREATEST(YEAR('$day') - YEAR(p.birth_date), 1) END as age,"
                ." CASE WHEN sh.id IS NOT NULL THEN sh.person_status_id ELSE (SELECT h.person_status_id $by ORDER BY h.recorded_on DESC, h.id DESC LIMIT 1) END as person_status_id,"
                .' (SELECT fe.partner_program_id FROM family_enrollments fe WHERE fe.family_id = fm.family_id AND fe.deleted_at IS NULL'
                ." AND (fe.activated_on IS NULL OR fe.activated_on <= '$day') AND (fe.is_active = 1 OR fe.deactivated_on > '$day') ORDER BY fe.is_active DESC, fe.id DESC LIMIT 1) as partner_program_id, fa.city_id");
    }

    /**
     * Names for rows of person_id and family_id. Someone outside the limit of the account, or gone since, has no name here.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object> the same rows with code and name, by family code
     */
    public static function named(Collection $rows): Collection
    {
        $people = $codes = [];
        foreach ($rows->pluck('person_id')->unique()->chunk(1000) as $ids) {
            foreach (DB::table('people')->whereIn('id', $ids->values())->get(['id', 'first_name', 'father_name', 'last_name']) as $p) {
                $people[(int) $p->id] = trim(implode(' ', array_filter([$p->first_name, $p->father_name, $p->last_name])));
            }
        }
        foreach ($rows->pluck('family_id')->filter()->unique()->chunk(1000) as $ids) {
            $codes += DB::table('families as f')->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')->whereIn('f.id', $ids->values())->selectRaw('f.id, '.FamilyCodes::sql('f').' as code')->pluck('code', 'id')->all();
        }

        return $rows->map(fn ($r) => (object) (['code' => $codes[(int) $r->family_id] ?? '', 'name' => $people[(int) $r->person_id] ?? ''] + (array) $r))->sortBy('code', SORT_NATURAL)->values();
    }
}
