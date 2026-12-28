<?php

namespace App\Services\Visits;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Families\FamilyAccess;
use App\Services\People\PeopleAccess;
use App\Services\People\PersonLabels;
use App\Services\People\PersonService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The part of a family or person file that comes from visits (R10, R11): every visit, the one the file opens on, and its answers with
 * what they were on the visit before. Read only; each method first asks the family, person and visit rules whether the account may see it.
 */
final class FileVisits
{
    public function __construct(private AccountAccess $access, private FamilyAccess $families, private PeopleAccess $people, private PersonService $members,
        private VisitService $visits, private FamilySurvey $familySurvey, private PersonSurvey $personSurvey, private PersonAnswers $personAnswers) {}

    /** All visits of a family in every state and of every kind, newest first. @return Collection<int, object> */
    public function ofFamily(Account $actor, int $center, int $family): Collection
    {
        $this->families->find($actor, $center, $family);
        $this->visits->authorize($actor, $center, 'visits.view');

        return $this->rows($center, fn ($q) => $q->where('v.family_id', $family));
    }

    /** The visits of the person's current family, and any visit of an earlier family that asked about them. @return Collection<int, object> */
    public function ofPerson(Account $actor, int $center, int $person): Collection
    {
        $this->people->person($actor, $center, $person);
        $this->visits->authorize($actor, $center, 'visits.view');
        $family = $this->members->currentFamilyId($center, $person);

        return $this->rows($center, fn ($q) => $q->where(fn ($q) => $q->where('v.family_id', $family ?? 0)
            ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('person_visit_records as r')->whereColumn('r.visit_id', 'v.id')->where('r.person_id', $person)->whereNull('r.deleted_at'))));
    }

    private function rows(int $center, callable $of): Collection
    {
        return DB::table('visits as v')->join('visit_types as t', 't.id', '=', 'v.visit_type_id')->join('families as f', 'f.id', '=', 'v.family_id')
            ->where('v.center_id', $center)->whereNull('v.deleted_at')->tap($of)
            ->orderByRaw('COALESCE(v.visited_on, v.scheduled_on) DESC')->orderByDesc('v.id')
            ->get(['v.id', 'v.family_id', 'f.code as family_code', 'v.state', 'v.me_round', 't.code as kind', 't.name_ar', 't.name_en', DB::raw('COALESCE(v.visited_on, v.scheduled_on) as happens_on')])
            ->each(function ($v) {
                $v->id = (int) $v->id;
                $v->title = $v->kind === 'me' && $v->me_round !== null ? 'M&E '.$v->me_round : PersonLabels::name($v->name_ar, $v->name_en);
            });
    }

    /** The visit a file opens on: the last finished M&E visit; before the first one, the last finished visit, then the newest. */
    public static function opensOn(Collection $visits): ?object
    {
        return $visits->first(fn ($v) => $v->kind === 'me' && $v->state === 'done') ?? $visits->firstWhere('state', 'done') ?? $visits->first();
    }

    /**
     * The answered questions of a visit, each with what it was on the answered visit before when it changed.
     *
     * @return array<string, array<string, array{value: string, was: ?string}>>
     */
    public function familyAnswers(Account $actor, int $center, int $visit): array
    {
        $previous = $this->familySurvey->previous($center, $this->visits->find($actor, $center, $visit));

        return self::changes(fn (int $id) => $this->familySurvey->summary($this->familySurvey->load($actor, $center, $id)), $visit, $previous);
    }

    /** The same for one person; nothing when the visit did not ask about them. */
    public function personAnswers(Account $actor, int $center, int $visit, int $person): array
    {
        $this->people->person($actor, $center, $person);
        $row = $this->visits->find($actor, $center, $visit);
        if (! in_array($person, array_column($this->personSurvey->people($actor, $center, $visit), 'id'), true)) {
            return [];
        }

        return self::changes(fn (int $id) => $this->personAnswers->summary($this->personSurvey->load($actor, $center, $id, $person)), $visit, $this->personSurvey->previous($center, $row, $person));
    }

    private static function changes(callable $read, int $visit, ?object $previous): array
    {
        $now = $read($visit);
        $before = $now === [] || $previous === null ? [] : $read((int) $previous->id);
        foreach ($now as $section => $rows) {
            $old = $before[$section] ?? [];
            foreach ($rows as $label => $value) {
                $was = $old[$label] ?? null;
                // Rows of a list (illness 1, illness 2) may only have changed places: what is still in the list did not change.
                $moved = $was !== null && PersonAnswers::isListRow((string) $label) && (in_array($value, $old, true) || in_array($was, $rows, true));
                $now[$section][$label] = ['value' => $value, 'was' => $was === null || $moved || self::bare($was) === self::bare($value) ? null : $was];
            }
        }

        return $now;
    }

    /** "No · 0" and "No" say the same: an amount of zero beside another answer is not a change. */
    private static function bare(string $answer): string
    {
        $parts = explode(' · ', $answer);

        return implode(' · ', count($parts) > 1 ? array_filter($parts, fn ($part) => $part !== '0') : $parts);
    }

    /** One line per member asked on the visit: work and illness, and what they were before. @return list<array<string, mixed>> */
    public function memberLines(Account $actor, int $center, int $visit): array
    {
        if (! $this->access->check($actor, $center, 'people.view')) {
            return [];
        }
        $row = $this->visits->find($actor, $center, $visit);
        $asked = array_filter($this->personSurvey->people($actor, $center, $visit), fn ($p) => $p['answered']);
        if ($asked === []) {
            return [];
        }
        $now = $this->workAndIllness($center, $visit);
        $previous = $this->familySurvey->previous($center, $row);
        $before = $previous === null ? [] : $this->workAndIllness($center, (int) $previous->id);

        return array_values(array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'relation' => $p['relation'],
            'work' => $now[$p['id']]['work'] ?? null, 'illness' => $now[$p['id']]['illness'] ?? null,
            'work_before' => $before[$p['id']]['work'] ?? null, 'illness_before' => $before[$p['id']]['illness'] ?? null], $asked));
    }

    /** @return array<int, array{work?: string, illness?: string}> by person */
    private function workAndIllness(int $center, int $visit): array
    {
        $out = [];
        $of = fn (string $table) => DB::table($table.' as x')->where('x.center_id', $center)->where('x.visit_id', $visit)->whereNull('x.deleted_at')->orderBy('x.id');
        foreach ($of('person_work_records')->leftJoin('work_kinds as k', 'k.id', '=', 'x.work_kind_id')->get(['x.person_id', 'x.business_name', 'k.name_ar', 'k.name_en']) as $r) {
            $out[(int) $r->person_id]['work'][] = PersonLabels::name($r->name_ar, $r->name_en) ?? ($r->business_name ?: '—');
        }
        foreach ($of('person_visit_diseases')->join('diseases as d', 'd.id', '=', 'x.disease_id')->get(['x.person_id', 'd.name_ar', 'd.name_en']) as $r) {
            $out[(int) $r->person_id]['illness'][] = PersonLabels::name($r->name_ar, $r->name_en) ?? '—';
        }

        return array_map(fn ($p) => array_map(fn ($names) => implode('، ', array_unique($names)), $p), $out);
    }
}
