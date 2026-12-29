<?php

namespace App\Services\People;

use App\Models\Account;
use App\Support\FamilyCodes;
use Illuminate\Support\Facades\DB;

/**
 * Read-only projections of people for the screens (T10) and the family profile tab (T08). National numbers are null without
 * contacts.view. Work and health come from visit records (written by the visits module) and are shown here as history only.
 */
final class PersonProfile
{
    private const LISTS = [
        'relations' => 'relation_id', 'person_statuses' => 'person_status_id', 'residences' => 'residence_id', 'nationalities' => 'nationality_id',
        'marital_statuses' => 'marital_status_id', 'education_levels' => 'education_level_id', 'education_types' => 'education_type_id',
        'education_fields' => 'education_field_id', 'aid_sources' => 'support_source_id', 'aid_periods' => 'support_period_id',
    ];

    public function __construct(private PeopleAccess $access, private PersonService $people) {}

    public function show(Account $actor, int $center, int $id): array
    {
        $person = $this->access->person($actor, $center, $id);
        $contacts = $this->access->canSeeContacts($actor, $center);
        if (! $contacts) {
            $person->national_number = null;
        }
        $nationality = $person->nationality_id === null ? null : DB::table('nationalities')->find($person->nationality_id);
        $familyId = $this->people->currentFamilyId($center, $id);

        $memberships = DB::table('family_members as m')->join('families as f', 'f.id', '=', 'm.family_id')
            ->leftJoin('relations as r', 'r.id', '=', 'm.relation_id')->where('m.person_id', $id)->where('m.center_id', $center)->whereNull('m.deleted_at')
            ->orderByRaw('m.left_on is null desc')->orderByDesc('m.joined_on')->orderByDesc('m.id')
            ->get(['m.id', 'm.family_id', 'f.code', 'f.city_id', 'f.deleted_at as family_archived', 'm.relation_id', 'r.name_ar as relation_ar', 'r.name_en as relation_en',
                'm.is_receiver', 'm.joined_on', 'm.left_on'])
            ->map(fn ($m) => ['id' => (int) $m->id, 'family_id' => (int) $m->family_id, 'code' => FamilyCodes::show($m->code, $m->city_id), 'archived' => $m->family_archived !== null,
                'relation_id' => $m->relation_id, 'relation' => PersonLabels::name($m->relation_ar, $m->relation_en), 'is_receiver' => (bool) $m->is_receiver,
                'joined_on' => $m->joined_on, 'left_on' => $m->left_on, 'current' => $m->left_on === null && (int) $m->family_id === $familyId])->all();

        $statuses = DB::table('person_status_history as s')->join('families as f', 'f.id', '=', 's.family_id')
            ->leftJoin('person_statuses as ps', 'ps.id', '=', 's.person_status_id')->leftJoin('residences as res', 'res.id', '=', 's.residence_id')
            ->leftJoin('aid_sources as src', 'src.id', '=', 's.support_source_id')->leftJoin('aid_periods as per', 'per.id', '=', 's.support_period_id')
            ->where('s.person_id', $id)->where('s.center_id', $center)->whereNull('s.deleted_at')
            ->orderByDesc('s.is_current')->orderByDesc('s.recorded_on')->orderByDesc('s.id')
            ->get(['s.*', 'f.code', 'f.city_id', 'ps.name_ar as status_ar', 'ps.name_en as status_en', 'ps.is_active_member', 'res.name_ar as residence_ar', 'res.name_en as residence_en',
                'src.name_ar as source_ar', 'src.name_en as source_en', 'per.name_ar as period_ar', 'per.name_en as period_en'])
            ->map(fn ($s) => ['id' => (int) $s->id, 'family_id' => (int) $s->family_id, 'code' => FamilyCodes::show($s->code, $s->city_id), 'is_current' => (bool) $s->is_current,
                'person_status_id' => $s->person_status_id, 'status' => PersonLabels::status($s->status_ar, $s->status_en), 'active_member' => (bool) $s->is_active_member,
                'year' => $s->status_year ?? $s->status_year_text, 'status_year' => $s->status_year, 'residence_id' => $s->residence_id,
                'residence' => PersonLabels::name($s->residence_ar, $s->residence_en), 'address_text' => $s->address_text,
                'support_source_id' => $s->support_source_id, 'support_source' => PersonLabels::name($s->source_ar, $s->source_en), 'support_amount' => $s->support_amount,
                'support_period_id' => $s->support_period_id, 'support_period' => PersonLabels::name($s->period_ar, $s->period_en), 'support_note' => $s->support_note,
                'recorded_on' => $s->recorded_on, 'note' => $s->note])->all();

        $marital = DB::table('person_marital_history as h')->leftJoin('marital_statuses as ms', 'ms.id', '=', 'h.marital_status_id')
            ->where('h.person_id', $id)->where('h.center_id', $center)->whereNull('h.deleted_at')->orderByDesc('h.is_current')->orderByDesc('h.recorded_on')->orderByDesc('h.id')
            ->get(['h.id', 'h.marital_status_id', 'h.recorded_on', 'h.is_current', 'ms.name_ar', 'ms.name_en'])
            ->map(fn ($h) => ['id' => (int) $h->id, 'marital_status_id' => $h->marital_status_id, 'status' => PersonLabels::name($h->name_ar, $h->name_en),
                'recorded_on' => $h->recorded_on, 'is_current' => (bool) $h->is_current])->all();

        $educations = DB::table('person_educations as e')->leftJoin('education_levels as l', 'l.id', '=', 'e.education_level_id')
            ->leftJoin('education_types as t', 't.id', '=', 'e.education_type_id')->leftJoin('education_fields as fd', 'fd.id', '=', 'e.education_field_id')
            ->where('e.person_id', $id)->whereNull('e.deleted_at')->orderBy('e.position')
            ->get(['e.*', 'l.name_ar as level_ar', 'l.name_en as level_en', 't.name_ar as type_ar', 't.name_en as type_en', 'fd.name_ar as field_ar', 'fd.name_en as field_en'])
            ->mapWithKeys(fn ($e) => [(int) $e->position => ['education_level_id' => $e->education_level_id, 'education_type_id' => $e->education_type_id,
                'education_field_id' => $e->education_field_id, 'note' => $e->note, 'level' => PersonLabels::name($e->level_ar, $e->level_en),
                'type' => PersonLabels::name($e->type_ar, $e->type_en), 'field' => PersonLabels::name($e->field_ar, $e->field_en)]])->all();

        return [
            'person' => (array) $person, 'center' => $center, 'name' => PersonLabels::fullName($person), 'name_en' => PersonLabels::fullName($person, true),
            'age' => PersonLabels::age($person->birth_date), 'nationality' => $nationality === null ? null : PersonLabels::name($nationality->name_ar, $nationality->name_en),
            'family_id' => $familyId, 'memberships' => $memberships, 'statuses' => $statuses, 'marital' => $marital, 'educations' => $educations,
            'work' => $this->work($center, $id), 'health' => $this->health($center, $id),
            'can' => ['view_contacts' => $contacts, 'manage' => $this->access->allowed($actor, $center, 'people.manage'),
                'delete' => $this->access->allowed($actor, $center, 'families.delete'), 'families' => $this->access->allowed($actor, $center, 'families.view'),
                'visits' => $this->access->allowed($actor, $center, 'visits.view')],
        ];
    }

    /** Work records of the person's visits, newest visit first. */
    private function work(int $center, int $id): array
    {
        return DB::table('person_work_records as w')->leftJoin('visits as v', 'v.id', '=', 'w.visit_id')
            ->leftJoin('work_kinds as k', 'k.id', '=', 'w.work_kind_id')->leftJoin('work_positions as p', 'p.id', '=', 'w.work_position_id')
            ->leftJoin('work_places as pl', 'pl.id', '=', 'w.work_place_id')
            ->where('w.person_id', $id)->where('w.center_id', $center)->whereNull('w.deleted_at')
            ->orderByDesc('v.visited_on')->orderByDesc('w.id')->limit(50)
            ->get(['w.id', 'v.visited_on', 'k.name_ar as kind_ar', 'k.name_en as kind_en', 'p.name_ar as position_ar', 'p.name_en as position_en',
                'pl.name_ar as place_ar', 'pl.name_en as place_en', 'w.monthly_wage', 'w.business_name', 'w.note'])
            ->map(fn ($w) => ['visited_on' => $w->visited_on, 'kind' => PersonLabels::name($w->kind_ar, $w->kind_en),
                'position' => PersonLabels::name($w->position_ar, $w->position_en), 'place' => PersonLabels::name($w->place_ar, $w->place_en),
                'wage' => $w->monthly_wage, 'business' => $w->business_name, 'note' => $w->note])->all();
    }

    /** Diseases and disabilities by visit, with the degree words of the owner's change list. */
    private function health(int $center, int $id): array
    {
        return DB::table('person_visit_diseases as d')->leftJoin('visits as v', 'v.id', '=', 'd.visit_id')->join('diseases as ds', 'ds.id', '=', 'd.disease_id')
            ->leftJoin('disease_categories as c', 'c.id', '=', 'ds.disease_category_id')
            ->where('d.person_id', $id)->where('d.center_id', $center)->whereNull('d.deleted_at')
            ->orderByDesc('v.visited_on')->orderBy('ds.sort_order')->orderBy('d.id')->limit(100)
            ->get(['v.visited_on', 'ds.name_ar', 'ds.name_en', 'ds.severity_scale', 'ds.is_disability', 'c.name_ar as category_ar', 'c.name_en as category_en',
                'd.severity', 'd.is_recovered', 'd.note'])
            ->map(fn ($d) => ['visited_on' => $d->visited_on, 'disease' => PersonLabels::name($d->name_ar, $d->name_en),
                'category' => PersonLabels::name($d->category_ar, $d->category_en), 'disability' => (bool) $d->is_disability,
                'degree' => PersonLabels::severity($d->severity_scale, $d->severity, $d->is_recovered === null ? null : (bool) $d->is_recovered),
                'recovered' => $d->severity_scale === 'cancer' ? null : ($d->is_recovered === null ? null : (bool) $d->is_recovered), 'note' => $d->note])->all();
    }

    /**
     * The choices of the person form: active values, plus the inactive ones this person already uses (so editing never drops them).
     *
     * @return array<string, list<array{id: int, label: string, active: bool}>>
     */
    public function lookups(Account $actor, int $center, ?array $profile = null): array
    {
        $this->access->authorize($actor, $center, 'people.manage');
        $used = [];
        if ($profile !== null) {
            $rows = [$profile['person'], ...array_filter($profile['memberships'], fn ($m) => $m['current']), ...array_filter($profile['statuses'], fn ($s) => $s['is_current']),
                ...array_filter($profile['marital'], fn ($m) => $m['is_current']), ...array_values($profile['educations'])];
            foreach ($rows as $row) {
                foreach (self::LISTS as $column) {
                    if (($row[$column] ?? null) !== null) {
                        $used[$column][] = (int) $row[$column];
                    }
                }
            }
        }
        $lists = [];
        foreach (self::LISTS as $table => $column) {
            $extra = $used[$column] ?? [];
            $lists[$table] = DB::table($table)->where(fn ($q) => $q->where('is_active', true)->when($extra !== [], fn ($q) => $q->orWhereIn('id', $extra)))
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'active' => (bool) $row->is_active,
                    'label' => $table === 'person_statuses' ? PersonLabels::status($row->name_ar, $row->name_en) : PersonLabels::name($row->name_ar, $row->name_en)])->all();
        }

        return $lists;
    }

    /**
     * T08's members tab: the family's current members with relation, status and receiver.
     *
     * @return list<array<string, mixed>>
     */
    public function members(Account $actor, int $center, int $familyId): array
    {
        $this->access->authorize($actor, $center, 'people.view');
        $this->access->family($center, $familyId);
        $contacts = $this->access->canSeeContacts($actor, $center);

        return DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')
            ->leftJoin('relations as r', 'r.id', '=', 'm.relation_id')
            ->leftJoin('person_status_history as s', fn ($j) => $j->on('s.person_id', '=', 'm.person_id')->on('s.family_id', '=', 'm.family_id')
                ->where('s.is_current', true)->whereNull('s.deleted_at'))
            ->leftJoin('person_statuses as ps', 'ps.id', '=', 's.person_status_id')
            ->where('m.family_id', $familyId)->where('m.center_id', $center)->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('p.deleted_at')
            ->orderByDesc('m.is_receiver')->orderBy('r.sort_order')->orderBy('p.birth_date')->orderBy('p.id')
            ->get(['p.*', 'm.is_receiver', 'r.name_ar as relation_ar', 'r.name_en as relation_en', 'ps.name_ar as status_ar', 'ps.name_en as status_en', 'ps.is_active_member'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => PersonLabels::fullName($p), 'sex' => $p->sex, 'birth_date' => $p->birth_date, 'age' => PersonLabels::age($p->birth_date),
                'national_number' => $contacts ? $p->national_number : null, 'relation' => PersonLabels::name($p->relation_ar, $p->relation_en),
                'status' => PersonLabels::status($p->status_ar, $p->status_en), 'active_member' => (bool) $p->is_active_member, 'is_receiver' => (bool) $p->is_receiver])->all();
    }
}
