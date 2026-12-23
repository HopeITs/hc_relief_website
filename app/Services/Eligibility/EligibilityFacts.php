<?php

namespace App\Services\Eligibility;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * T21: the values of the eligibility fields for a set of families of one center, read in batches (a handful of queries per 500
 * families, never one per family).
 *
 * - The head is the active member whose relation is «Head of family»; failing that, the member marked as the receiver.
 * - Household facts (properties, solar, small project, illnesses) come from the family's latest completed visit. A sold property is not
 *   a property. Solar counts against the family unless an energy aid was recorded as received (aid from a church or charity).
 * - A family with no completed visit has no household facts: owned_properties is 0 and the flags are false, and `visit_id` is null so
 *   the screen can say the answer rests on the head's data only.
 */
final class EligibilityFacts
{
    private const CHUNK = 500;

    /**
     * @param  list<int>  $familyIds
     * @return array<int, array<string, mixed>>
     */
    public function forFamilies(int $center, array $familyIds, ?Carbon $on = null): array
    {
        $on ??= now();
        $out = [];
        foreach (array_chunk(array_values(array_unique($familyIds)), self::CHUNK) as $chunk) {
            $out += $this->chunk($center, $chunk, $on);
        }

        return $out;
    }

    /** @param list<int> $ids */
    private function chunk(int $center, array $ids, Carbon $on): array
    {
        $members = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->leftJoin('relations as r', 'r.id', '=', 'fm.relation_id')
            ->leftJoin('person_status_history as sh', fn ($j) => $j->on('sh.person_id', '=', 'fm.person_id')->on('sh.family_id', '=', 'fm.family_id')->where('sh.is_current', true)->whereNull('sh.deleted_at'))
            ->leftJoin('person_statuses as ps', 'ps.id', '=', 'sh.person_status_id')
            ->where('fm.center_id', $center)->whereIn('fm.family_id', $ids)->whereNull('fm.left_on')->whereNull('fm.deleted_at')->whereNull('p.deleted_at')
            ->get(['fm.family_id', 'fm.person_id', 'fm.is_receiver', 'r.name_en as relation_en', 'p.birth_date', 'p.sex', 'ps.is_active_member']);

        $heads = [];
        $counts = [];
        $seen = [];
        foreach ($members as $m) {
            $fid = (int) $m->family_id;
            if (isset($seen[$fid][$m->person_id])) {
                continue;
            }
            $seen[$fid][$m->person_id] = true;
            if ($m->is_active_member === null || (bool) $m->is_active_member) {
                $counts[$fid] = ($counts[$fid] ?? 0) + 1;
            }
            $rank = $m->relation_en === 'Head of family' ? 2 : ($m->is_receiver ? 1 : 0);
            if ($rank > 0 && $rank > ($heads[$fid]['rank'] ?? 0)) {
                $heads[$fid] = ['rank' => $rank, 'person' => (int) $m->person_id, 'birth' => $m->birth_date, 'sex' => $m->sex];
            }
        }

        $marital = DB::table('person_marital_history')->where('center_id', $center)->whereIn('person_id', array_column($heads, 'person'))->where('is_current', true)->whereNull('deleted_at')
            ->orderBy('id')->pluck('marital_status_id', 'person_id')->all();

        $visits = [];
        foreach (DB::table('visits')->where('center_id', $center)->whereIn('family_id', $ids)->where('state', 'done')->whereNull('deleted_at')->get(['id', 'family_id', 'visited_on']) as $v) {
            $best = $visits[$v->family_id] ?? null;
            if ($best === null || [(string) $v->visited_on, $v->id] > [(string) $best->visited_on, $best->id]) {
                $visits[$v->family_id] = $v;
            }
        }
        $visitIds = array_map(fn ($v) => (int) $v->id, array_values($visits));
        $h = $this->household($center, $visitIds);

        $day = (int) $on->format('Ymd');
        $out = [];
        foreach ($ids as $fid) {
            $head = $heads[$fid] ?? null;
            $vid = isset($visits[$fid]) ? (int) $visits[$fid]->id : null;
            $ill = $vid === null ? [] : ($h['illness'][$vid] ?? []);
            $out[$fid] = [
                'visit_id' => $vid,
                'head_person_id' => $head['person'] ?? null,
                'head_age' => $head && $head['birth'] ? intdiv($day - (int) str_replace('-', '', substr((string) $head['birth'], 0, 10)), 10000) : null,
                'head_sex' => $head['sex'] ?? null,
                'head_marital' => $head && isset($marital[$head['person']]) ? (int) $marital[$head['person']] : null,
                'members_count' => $counts[$fid] ?? 0,
                'owned_properties' => $vid === null ? 0 : ($h['owned'][$vid] ?? 0),
                'has_small_project' => $vid !== null && isset($h['project'][$vid]),
                'has_solar_not_charity' => $vid !== null && isset($h['solar'][$vid]) && ! isset($h['energy_aid'][$vid]),
                'has_fatal_disease' => in_array('fatal', $ill, true),
                'has_disability' => in_array('disability', $ill, true),
                'has_kidney_failure' => in_array('kidney', $ill, true),
                'has_severe_illness' => $ill !== [],
            ];
        }

        return $out;
    }

    /** @param list<int> $visitIds @return array<string, array<int, mixed>> */
    private function household(int $center, array $visitIds): array
    {
        $r = ['owned' => [], 'project' => [], 'solar' => [], 'energy_aid' => [], 'illness' => []];
        if ($visitIds === []) {
            return $r;
        }
        foreach (DB::table('visit_assets')->where('center_id', $center)->whereIn('visit_id', $visitIds)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('ownership_status')->orWhere('ownership_status', '!=', 'sold'))->selectRaw('visit_id, COUNT(*) as n')->groupBy('visit_id')->get() as $row) {
            $r['owned'][(int) $row->visit_id] = (int) $row->n;
        }
        foreach (DB::table('person_microproject_records')->where('center_id', $center)->whereIn('visit_id', $visitIds)->whereNull('deleted_at')->distinct()->pluck('visit_id') as $id) {
            $r['project'][(int) $id] = true;
        }
        foreach (DB::table('visit_households')->where('center_id', $center)->whereIn('visit_id', $visitIds)->where('has_solar', true)->whereNull('deleted_at')->pluck('visit_id') as $id) {
            $r['solar'][(int) $id] = true;
        }
        foreach (DB::table('visit_aids')->where('center_id', $center)->whereIn('visit_id', $visitIds)->where('context', 'energy')->where('is_received', true)->whereNull('deleted_at')->distinct()->pluck('visit_id') as $id) {
            $r['energy_aid'][(int) $id] = true;
        }
        $rows = DB::table('person_visit_diseases as pd')->join('diseases as d', 'd.id', '=', 'pd.disease_id')
            ->where('pd.center_id', $center)->whereIn('pd.visit_id', $visitIds)->whereNull('pd.deleted_at')->where(fn ($q) => $q->whereNull('pd.is_recovered')->orWhere('pd.is_recovered', false))
            ->get(['pd.visit_id', 'd.is_fatal', 'd.is_disability', 'd.name_ar', 'd.name_en']);
        foreach ($rows as $row) {
            $kidney = preg_match('/كلى|كلو/u', (string) $row->name_ar) === 1 || preg_match('/kidney|renal/i', (string) $row->name_en) === 1;
            foreach (['fatal' => $row->is_fatal, 'disability' => $row->is_disability, 'kidney' => $kidney] as $kind => $on) {
                if ($on) {
                    $r['illness'][(int) $row->visit_id][] = $kind;
                }
            }
        }

        return $r;
    }
}
