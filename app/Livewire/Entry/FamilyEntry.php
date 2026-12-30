<?php

declare(strict_types=1);

namespace App\Livewire\Entry;

use App\Livewire\Concerns\GuidedForm;
use App\Services\AccountAccess;
use App\Services\Entry\DesktopRules;
use App\Services\Entry\Drafts;
use App\Services\Families\FamilyAccess;
use App\Services\Families\FamilyData;
use App\Services\Families\FamilyService;
use App\Services\People\PersonData;
use App\Services\People\PersonProfile;
use App\Services\People\PersonService;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\FixedLine;
use App\Services\Visits\PersonSurvey;
use App\Services\Visits\VisitService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * R13: one entry page. A new family with its members and its M&E visit, or a registered family with new members and a visit; the visit
 * can be left out. Everything is saved together or not at all, through the same services and rules as the single pages. What is typed
 * is kept as a draft of this account for seven days.
 */
class FamilyEntry extends Component
{
    use GuidedForm;

    private const DRAFT = ['selectedCenter', 'household', 'members', 'answers', 'visit', 'survey', 'open', 'copiedFrom'];

    private const LISTS = ['home_types', 'denominations', 'living_room_statuses', 'bed_statuses', 'relations', 'aid_periods', 'aid_sources', 'asset_types', 'income_types',
        'displacement_statuses', 'diseases', 'need_types', 'work_kinds', 'work_positions', 'work_sectors', 'employment_types', 'experience_levels', 'work_places'];

    #[Locked]
    public int $centerId = 0;

    /** The registered family; null when the page adds one. */
    #[Locked]
    public ?int $familyId = null;

    /** The scheduled M&E visit that this page records; null for a new visit. */
    #[Locked]
    public ?int $visitId = null;

    #[Locked]
    public ?int $copiedFrom = null;

    #[Locked]
    public ?string $draftAt = null;

    public int $selectedCenter = 0;

    /** The fields of a new family. */
    public array $household = [];

    /** New members, each in the shape of the person form plus their questionnaire. */
    public array $members = [];

    /** Questionnaires of registered members, by person id. */
    public array $answers = [];

    public array $visit = [];

    /** The family questionnaire. */
    public array $survey = [];

    /** Optional parts that are open: home, m0-more, m0-survey, a12. */
    public array $open = [];

    public function mount(?int $center = null, ?int $family = null): void
    {
        $actor = auth()->user();
        if ($family !== null) {
            $this->centerId = $this->selectedCenter = (int) $center;
            app(FamilyAccess::class)->find($actor, $this->centerId, $family);
            $this->familyId = $family;
            abort_unless($this->can('people.manage') || $this->can('visits.manage'), 403);
        } else {
            $centers = app(AccountAccess::class)->centers($actor, 'families.manage');
            abort_if($centers->isEmpty(), 403);
            $this->centerId = $this->selectedCenter = (int) $centers->first()->id;
        }
        $this->blank();
        $draft = Cache::get($this->draftKey());
        if (is_array($draft)) {
            $this->restore($draft);
        }
    }

    private function can(string $capability): bool
    {
        return app(AccountAccess::class)->check(auth()->user(), $this->centerId, $capability);
    }

    private function blank(): void
    {
        $this->household = $this->members = $this->answers = $this->survey = $this->visit = $this->open = $this->touched = [];
        $this->copiedFrom = $this->draftAt = $this->visitId = null;
        $this->tried = false;
        $this->resetValidation();
        if ($this->familyId === null) {
            $this->household = array_fill_keys(FamilyData::FIELDS, '');
            $this->household['lives_with_other_family'] = false;
            $this->household['city_id'] = (string) (DB::table('cities')->where('is_active', true)->orderBy('id')->value('id') ?? '');
            if ($this->can('people.manage')) {
                $this->members[] = $this->blankMember(true);
            }
        }
        if ($this->can('visits.manage')) {
            $this->startVisit();
        }
        $this->guardContacts();
    }

    /** A scheduled M&E visit is the one being recorded; otherwise the next round starts today. */
    private function startVisit(): void
    {
        $visits = $this->familyId === null ? null : DB::table('visits')->where('center_id', $this->centerId)->where('family_id', $this->familyId)
            ->where('visit_type_id', $this->meType())->whereNull('deleted_at');
        $scheduled = $visits === null ? null : (clone $visits)->where('state', 'scheduled')->orderBy('scheduled_on')->orderBy('id')->value('id');
        $round = $visits === null ? null : (clone $visits)->max('me_round');
        $today = now()->toDateString();
        $this->visitId = $scheduled === null ? null : (int) $scheduled;
        $form = $this->visitId !== null ? app(VisitService::class)->form(auth()->user(), $this->centerId, $this->visitId) : [
            'me_round' => (string) min(max(VisitService::ME_ROUNDS), $round === null ? 0 : $round + 1), 'scheduled_on' => $today, 'scheduled_time' => '', 'story' => '',
            'visitor_1' => '', 'visitor_2' => '', 'other_visitors' => '', 'link_1' => '', 'link_2' => '', 'link_3' => ''];
        $done = $visits !== null && (clone $visits)->where('state', 'done')->where('visited_on', $today)->exists();
        $this->visit = ['now' => $done ? '0' : '1', 'visited_on' => $today] + array_diff_key($form, array_flip(['family_id', 'visit_type_id', 'name', 'state', 'cancel_reason']));
        $this->survey = $this->blankSurvey();
    }

    private function meType(): int
    {
        return (int) DB::table('visit_types')->where('code', 'me')->value('id');
    }

    private function blankMember(bool $receiver = false): array
    {
        $education = array_fill_keys(PersonData::EDUCATION, '');

        return ['identity' => array_fill_keys(PersonData::PERSON, ''), 'membership' => ['relation_id' => '', 'is_receiver' => $receiver, 'joined_on' => now()->toDateString()],
            'status' => array_fill_keys(PersonData::STATUS, ''), 'marital' => ['marital_status_id' => ''], 'educations' => [1 => $education, 2 => $education],
            'givesSupport' => false, 'survey' => $this->blankAnswers()];
    }

    /** The stored answers when the scheduled visit already has some, else empty ones. */
    private function blankSurvey(): array
    {
        $s = app(FamilySurvey::class);

        return $s->form($this->visitId === null ? FamilySurvey::blank() : $s->load(auth()->user(), $this->centerId, $this->visitId));
    }

    private function blankAnswers(?int $person = null): array
    {
        $s = app(PersonSurvey::class);

        return $s->form($person === null || $this->visitId === null ? PersonSurvey::blank() : $s->load(auth()->user(), $this->centerId, $this->visitId, $person));
    }

    // ---- draft

    private function draftKey(): string
    {
        return 'entry-draft:'.auth()->id().':'.($this->familyId === null ? 'new' : $this->centerId.':'.$this->familyId);
    }

    private function keepDraft(): void
    {
        $this->guardContacts();
        Drafts::put((int) auth()->id(), $this->draftKey(), $this->only(self::DRAFT) + ['visit_id' => $this->visitId, 'at' => now()->format('Y-m-d H:i')], ['kind' => 'entry', 'center' => $this->centerId, 'family' => $this->familyId]);
    }

    private function restore(array $draft): void
    {
        if ($this->familyId === null) {
            if (! app(AccountAccess::class)->centers(auth()->user(), 'families.manage')->contains('id', $draft['selectedCenter'])) {
                return;
            }
            $this->centerId = (int) $draft['selectedCenter'];
        }
        [$visit, $survey] = [$this->visit, $this->survey];
        $this->fill(array_intersect_key($draft, array_flip(self::DRAFT)));
        $this->answers = array_intersect_key($this->answers, array_flip($this->people()));
        if ($draft['visit_id'] !== $this->visitId) {
            // The scheduled visit was recorded, removed or added meanwhile: the answers stay, the row numbers of the other visit do not.
            $this->survey = $this->withoutIds($this->survey);
            $this->answers = array_map($this->withoutIds(...), $this->answers);
            $this->visit = $this->visit === [] ? [] : array_intersect_key($visit, ['me_round' => 1, 'scheduled_on' => 1]) + $this->visit;
        }
        if (! $this->can('people.manage')) {
            $this->members = [];
        }
        if (! $this->can('visits.manage')) {
            $this->visit = $this->survey = $this->answers = [];
        } elseif ($this->visit === [] || $this->survey === []) {
            [$this->visit, $this->survey] = [$visit, $survey];
        }
        $this->draftAt = $draft['at'];
        $this->guardContacts();
    }

    private function withoutIds(array $form): array
    {
        foreach ($form['grids'] ?? [] as $grid => $rows) {
            $form['grids'][$grid] = array_map(fn ($row) => ['id' => ''] + $row, $rows);
        }

        return $form;
    }

    public function discardDraft(): void
    {
        Drafts::forget((int) auth()->id(), $this->draftKey());
        $this->blank();
    }

    // ---- typing

    public function updatedSelectedCenter(): void
    {
        abort_if($this->familyId !== null, 403);
        abort_unless(app(AccountAccess::class)->check(auth()->user(), $this->selectedCenter, 'families.manage'), 403);
        $this->centerId = $this->selectedCenter;
        $this->household['area_id'] = '';
        $this->members = $this->can('people.manage') ? $this->members : [];
        if (! $this->can('visits.manage')) {
            $this->visit = $this->survey = [];
        } elseif ($this->visit === []) {
            $this->startVisit();
        } else {
            $this->visit['visitor_1'] = $this->visit['visitor_2'] = '';
        }
        $this->resetValidation();
    }

    public function updated(string $property, mixed $value): void
    {
        if (preg_match('/\Amembers\.(\d+)\.(.+)\z/', $property, $m) === 1) {
            $this->memberChanged((int) $m[1], $m[2], $value);
        } elseif (str_starts_with($property, 'survey.') && filled($value)) {
            $this->survey = app(FamilySurvey::class)->forHomeType($this->centerId, $this->survey, substr($property, 7), (string) $value);
        }
        $this->keepDraft();
    }

    private function memberChanged(int $i, string $field, mixed $value): void
    {
        if ($field === 'membership.is_receiver' && $value) {
            foreach (array_keys($this->members) as $j) {
                $this->members[$j]['membership']['is_receiver'] = $j === $i;
            }
        }
        if ($field === 'identity.is_educated' && (string) $value === '0') {
            $this->members[$i]['educations'] = array_map(fn () => array_fill_keys(PersonData::EDUCATION, ''), $this->members[$i]['educations']);
        }
    }

    public function toggle(string $part): void
    {
        abort_unless(preg_match('/\A(home|m\d+-(more|survey)|a(\d+))\z/', $part, $m) === 1, 422);
        if (isset($m[3]) && ! isset($this->answers[$m[3]])) {
            abort_unless($this->can('visits.manage') && in_array((int) $m[3], $this->people(), true), 404);
            $this->answers[$m[3]] = $this->blankAnswers((int) $m[3]);
        }
        $this->open = in_array($part, $this->open, true) ? array_values(array_diff($this->open, [$part])) : [...$this->open, $part];
        $this->keepDraft();
    }

    public function addMember(): void
    {
        abort_unless($this->can('people.manage'), 403);
        abort_if(count($this->members) >= 25, 422);
        $member = $this->blankMember($this->familyId === null && $this->members === []);
        $member['identity']['last_name'] = $this->members[0]['identity']['last_name'] ?? $this->lastName();
        $this->members[] = $member;
        $this->keepDraft();
        $this->dispatch('entry-member-added', id: 'member-'.(count($this->members) - 1));
    }

    private function lastName(): string
    {
        return $this->familyId === null ? '' : (string) DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.center_id', $this->centerId)->where('m.family_id', $this->familyId)
            ->where('m.is_receiver', true)->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('p.deleted_at')->value('p.last_name');
    }

    public function removeMember(int $i): void
    {
        abort_unless(isset($this->members[$i]), 404);
        unset($this->members[$i]);
        $this->members = array_values($this->members);
        // The open parts and marks of the members after it move with them.
        $shift = fn (string $key, string $pattern, string $form) => preg_match($pattern, $key, $m) !== 1 ? $key : ((int) $m[1] === $i ? null : sprintf($form, (int) $m[1] > $i ? $m[1] - 1 : $m[1], $m[2]));
        $this->open = array_values(array_filter(array_map(fn ($p) => $shift($p, '/\Am(\d+)-(.+)\z/', 'm%d-%s'), $this->open)));
        $this->touched = array_values(array_filter(array_map(fn ($p) => $shift($p, '/\Amembers\.(\d+)\.(.+)\z/', 'members.%d.%s'), $this->touched)));
        $this->resetValidation();
        $this->keepDraft();
    }

    public function addRow(string $grid, string $root): void
    {
        $family = $this->surveyRoot($grid, $root);
        $rows = data_get($this, $root.'.grids.'.$grid);
        $rows[] = $family ? FamilySurvey::blankRow($grid) : app(PersonSurvey::class)->blankRow($grid);
        $this->putRows($root, $grid, $rows);
    }

    public function removeRow(string $grid, int $index, string $root): void
    {
        $this->surveyRoot($grid, $root);
        $rows = data_get($this, $root.'.grids.'.$grid);
        unset($rows[$index]);
        $this->putRows($root, $grid, array_values($rows));
    }

    /** Whether $root holds the family questionnaire; refuses anything that is not a questionnaire of this page. */
    private function surveyRoot(string $grid, string $root): bool
    {
        $family = $root === 'survey';
        abort_unless($this->can('visits.manage') && ($family || preg_match('/\A(members\.\d+\.survey|answers\.\d+)\z/', $root) === 1)
            && isset(($family ? FamilySurvey::GRIDS : PersonSurvey::GRIDS)[$grid]) && is_array(data_get($this, $root.'.grids.'.$grid)), 422);

        return $family;
    }

    private function putRows(string $root, string $grid, array $rows): void
    {
        $parts = explode('.', $root);
        $value = $this->{$parts[0]};
        data_set($value, implode('.', [...array_slice($parts, 1), 'grids', $grid]), $rows);
        $this->{$parts[0]} = $value;
        $this->keepDraft();
    }

    public function clearCoordinates(): void
    {
        $this->household['latitude'] = $this->household['longitude'] = '';
        $this->dispatch('family-map-clear');
        $this->keepDraft();
    }

    public function useWorkingMembers(): void
    {
        $this->survey['h']['working_members_count'] = (string) $this->working();
        $this->keepDraft();
    }

    private function working(): int
    {
        return count(array_filter([...array_column($this->members, 'survey'), ...$this->answers], fn ($f) => ($f['grids']['work'] ?? []) !== []));
    }

    /** Empties the questionnaire, so the rest can be saved without a visit. */
    public function clearAnswers(): void
    {
        abort_unless($this->can('visits.manage'), 403);
        $this->survey = $this->blankSurvey();
        $this->answers = [];
        foreach (array_keys($this->members) as $i) {
            $this->members[$i]['survey'] = $this->blankAnswers();
        }
        $this->copiedFrom = null;
        $this->open = array_values(array_filter($this->open, fn ($p) => ! str_starts_with($p, 'a')));
        $this->resetValidation();
        $this->keepDraft();
    }

    /** The last visit with answers before this one. */
    private function previous(): ?object
    {
        return $this->familyId === null || $this->visit === [] ? null : app(FamilySurvey::class)->previous($this->centerId, (object) [
            'id' => $this->visitId ?? PHP_INT_MAX, 'family_id' => $this->familyId, 'visited_on' => $this->visit['visited_on'] ?: null, 'scheduled_on' => now()->toDateString()]);
    }

    public function copyPrevious(): void
    {
        abort_unless($this->can('visits.manage'), 403);
        $previous = $this->previous();
        abort_if($previous === null, 404);
        abort_if($this->answered(), 409);
        [$family, $person, $actor] = [app(FamilySurvey::class), app(PersonSurvey::class), auth()->user()];
        $this->survey = $family->form($family->load($actor, $this->centerId, (int) $previous->id), false);
        foreach (array_intersect($this->people(), $this->answeredOn((int) $previous->id)) as $id) {
            $this->answers[$id] = $person->form($person->load($actor, $this->centerId, (int) $previous->id, $id), false);
        }
        $this->copiedFrom = (int) $previous->id;
        $this->keepDraft();
        session()->flash('entry_status', __('survey.copied', ['name' => $previous->name ?: $previous->visited_on]));
    }

    /** @return list<int> people with answers on a visit */
    private function answeredOn(int $visit): array
    {
        return DB::table('person_visit_records')->where('visit_id', $visit)->whereNull('deleted_at')->pluck('person_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> the registered members */
    private function people(): array
    {
        return $this->familyId === null ? [] : DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.center_id', $this->centerId)->where('m.family_id', $this->familyId)
            ->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('p.deleted_at')->pluck('p.id')->map(fn ($id) => (int) $id)->all();
    }

    /** True when any question of the visit has an answer. */
    private function answered(): bool
    {
        if ($this->survey === []) {
            return false;
        }
        if ($this->survey != $this->blankSurvey()) {
            return true;
        }
        $blank = $this->blankAnswers();
        foreach ($this->members as $member) {
            if ($member['survey'] != $blank) {
                return true;
            }
        }
        foreach ($this->answers as $id => $form) {
            if ($form != $this->blankAnswers((int) $id)) {
                return true;
            }
        }

        return false;
    }

    private function guardContacts(): void
    {
        if ($this->can('contacts.view')) {
            return;
        }
        unset($this->household['mobile'], $this->household['mobile_2'], $this->household['landline']);
        foreach (array_keys($this->members) as $i) {
            unset($this->members[$i]['identity']['national_number']);
        }
    }

    // ---- rules and saving

    private function recording(): bool
    {
        return ($this->visit['now'] ?? '0') === '1';
    }

    protected function entryIssues(): array
    {
        $rules = app(DesktopRules::class);
        $out = ['errors' => [], 'warnings' => [], 'missing' => []];
        $add = function (array $issues, callable $key, string $who = '') use (&$out): void {
            foreach (['errors', 'warnings'] as $kind) {
                foreach ($issues[$kind] as $k => $message) {
                    $out[$kind][$key($k)] = $who === '' ? $message : $who.': '.$message;
                }
            }
            $out['missing'] = [...$out['missing'], ...array_map($key, $issues['missing'])];
        };
        if ($this->familyId === null) {
            $add($rules->family($this->household, null, $this->centerId, null), fn ($k) => 'household.'.$k);
            if ($this->members !== [] && ! collect($this->members)->contains(fn ($m) => $m['membership']['is_receiver'])) {
                $out['warnings']['receiver'] = __('entry.no_receiver_here');
            }
        }
        $contacts = $this->can('contacts.view');
        foreach ($this->members as $i => $member) {
            $add($rules->person($member, null, $this->centerId, null, true, $contacts), fn ($k) => $this->memberKey($i, $k), __('entry.member_n', ['n' => $i + 1]));
        }
        if ($this->recording()) {
            $visited = (string) $this->visit['visited_on'];
            $add($rules->visit(['state' => 'done', 'visited_on' => $visited, 'scheduled_on' => $visited ?: now()->toDateString()]), fn ($k) => 'visit.'.$k);
        } elseif ($this->visit !== [] && $this->answered()) {
            $out['errors']['visit.now'] = __('entry.answers_without_visit');
        }

        return $out;
    }

    /** person.first_name of the services is members.0.identity.first_name here. */
    private function memberKey(int $i, string $key): string
    {
        return "members.$i.".(str_starts_with($key, 'person.') ? 'identity.'.substr($key, 7) : $key);
    }

    public function save(): void
    {
        $this->guardContacts();
        try {
            $this->guardEntry();
            $id = DB::transaction(fn () => $this->write());
        } catch (ValidationException $e) {
            $this->showErrors(array_keys($e->errors()));
            throw $e;
        }
        Drafts::forget((int) auth()->id(), $this->draftKey());
        session()->flash('family_saved', __($this->recording() ? 'entry.saved_visit' : 'entry.saved'));
        $this->redirectRoute('families.show', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'family' => $id]);
    }

    private function write(): int
    {
        $actor = auth()->user();
        $family = $this->familyId ?? $this->within(fn ($k) => 'household.'.$k, fn () => app(FamilyService::class)->save($actor, $this->centerId, null, $this->household));
        DB::table('families')->where('id', $family)->lockForUpdate()->value('id');
        $contacts = $this->can('contacts.view');
        $ids = [];
        foreach ($this->members as $i => $member) {
            if (! $member['givesSupport']) {
                $member['status'] = ['support_source_id' => null, 'support_amount' => null, 'support_period_id' => null, 'support_note' => null] + $member['status'];
            }
            $ids[$i] = $this->within(fn ($k) => $this->memberKey($i, $k), fn () => app(PersonService::class)->create($actor, $this->centerId, $family, PersonData::fromForm($member, $contacts)));
        }
        if ($this->recording()) {
            $this->writeVisit($family, $ids);
        }

        return $family;
    }

    /** @param  array<int, int>  $ids  the people just added, by their place on the page */
    private function writeVisit(int $family, array $ids): void
    {
        $actor = auth()->user();
        $visits = app(VisitService::class);
        if ($this->visitId !== null && $visits->find($actor, $this->centerId, $this->visitId, 'visits.manage', true)->state !== 'scheduled') {
            throw ValidationException::withMessages(['visit.now' => __('entry.visit_taken')]);
        }
        $visited = (string) $this->visit['visited_on'];
        $scheduled = (string) ($this->visit['scheduled_on'] ?? '');
        $id = $this->within(fn ($k) => 'visit.'.$k, fn () => $visits->save($actor, $this->centerId, $this->visitId, [
            'family_id' => $family, 'visit_type_id' => $this->meType(), 'name' => '', 'state' => 'done', 'cancel_reason' => '',
            // A scheduled visit keeps its date, unless it took place earlier; a new one is dated the day it took place.
            'scheduled_on' => $this->visitId === null || $scheduled === '' ? $visited : min($scheduled, $visited)] + $this->visit));
        $visit = DB::table('visits')->where('id', $id)->first();
        [$survey, $person] = [app(FamilySurvey::class), app(PersonSurvey::class)];
        $source = fn (?object $previous) => $previous !== null && $this->copiedFrom === (int) $previous->id ? $this->copiedFrom : null;
        $this->within(fn ($k) => 'survey.'.$k, fn () => $survey->save($actor, $this->centerId, $id, $this->survey, $source($survey->previous($this->centerId, $visit))));
        $forms = [];
        foreach ($ids as $i => $who) {
            $forms["members.$i.survey."] = [$who, $this->members[$i]['survey'], null];
        }
        foreach ($this->answers as $who => $form) {
            $forms["answers.$who."] = [(int) $who, $form, (int) $who];
        }
        foreach ($forms as $prefix => [$who, $form, $registered]) {
            if ($form != $this->blankAnswers($registered)) {
                $this->within(fn ($k) => $prefix.$k, fn () => $person->save($actor, $this->centerId, $id, $who, $form, $source($person->previous($this->centerId, $visit, $who))));
            }
        }
    }

    /** Runs a service and names its errors after the fields of this page. */
    private function within(callable $key, callable $run): mixed
    {
        try {
            return $run();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($messages, $k) => [$key($k) => $messages])->all());
        }
    }

    /** Opens the parts that hold an error, so none stays hidden. */
    private function showErrors(array $keys): void
    {
        foreach ($keys as $key) {
            $part = match (true) {
                preg_match('/\Ahousehold\.(booklet_number|building_no|floor|latitude|longitude|mobile_2|landline|notes|partner_notes|visit_suitable|lives_with_other_family)\z/', $key) === 1 => 'home',
                preg_match('/\Amembers\.(\d+)\.survey\./', $key, $m) === 1 => "m$m[1]-survey",
                preg_match('/\Amembers\.(\d+)\.(identity\.(first_name_en|father_name_en|last_name_en|notes)|status\.(?!person_status_id)|educations\.(2|1\.(education_field_id|note)))/', $key, $m) === 1 => "m$m[1]-more",
                preg_match('/\Aanswers\.(\d+)\./', $key, $m) === 1 => 'a'.$m[1],
                default => null,
            };
            if ($part !== null && ! in_array($part, $this->open, true)) {
                $this->open[] = $part;
            }
        }
        $this->dispatch('form-errors');
    }

    /** The sections beside the form. */
    private function rail(): array
    {
        $sections = [];
        if ($this->familyId === null) {
            $sections[] = ['anchor' => 'step-family', 'title' => __('entry.family'), 'fields' => collect(['code', 'city_id', 'area_id', 'denomination_id', 'address', 'mobile'])
                ->filter(fn ($f) => array_key_exists($f, $this->household))->mapWithKeys(fn ($f) => ['household.'.$f => $this->household[$f]])->all()];
        }
        $fields = [];
        foreach ($this->members as $i => $m) {
            foreach (['first_name', 'father_name', 'last_name', 'sex', 'birth_date', 'nationality_id', 'is_educated'] as $f) {
                $fields["members.$i.identity.$f"] = $m['identity'][$f];
            }
            $fields["members.$i.status.person_status_id"] = $m['status']['person_status_id'];
            $fields["members.$i.marital.marital_status_id"] = $m['marital']['marital_status_id'];
            if (! $m['membership']['is_receiver']) {
                $fields["members.$i.membership.relation_id"] = $m['membership']['relation_id'];
            }
        }
        if ($this->familyId !== null || $this->can('people.manage')) {
            $sections[] = ['anchor' => 'step-members', 'title' => __('entry.members'), 'fields' => $fields];
        }
        if ($this->visit !== []) {
            $sections[] = ['anchor' => 'step-visit', 'title' => __('entry.visit'), 'fields' => ['visit.now' => $this->visit['now']] + ($this->recording() ? ['visit.visited_on' => $this->visit['visited_on']] : [])];
            if ($this->recording()) {
                $sections[] = ['anchor' => 'step-survey', 'title' => __('entry.survey'), 'fields' => []];
            }
        }

        return $this->guide($sections);
    }

    public function render()
    {
        $actor = auth()->user();
        $people = $this->can('people.manage');
        $visits = $this->visit !== [] && $this->can('visits.manage');
        $recording = $visits && $this->recording();
        $data = ['guide' => $this->rail(), 'contacts' => $this->can('contacts.view'), 'canPeople' => $people, 'canVisit' => $visits, 'recording' => $recording,
            'centers' => $this->familyId === null ? app(AccountAccess::class)->centers($actor, 'families.manage') : collect(),
            'homeLists' => $this->familyId === null ? app(FamilyService::class)->lookups($actor, $this->centerId) : [],
            'personLists' => $people ? app(PersonProfile::class)->lookups($actor, $this->centerId) : [],
            'fixed' => $this->familyId === null ? null : app(FixedLine::class)->family($actor, $this->centerId, $this->familyId),
            'registered' => $this->familyId !== null && $this->can('people.view') ? app(PersonProfile::class)->members($actor, $this->centerId, $this->familyId) : [],
            'visitors' => [], 'today' => null];
        if ($visits) {
            $service = app(VisitService::class);
            $data['visitors'] = $service->lookups($actor, $this->centerId, $this->visitId === null ? null : $service->find($actor, $this->centerId, $this->visitId))['visitors'];
            $data['today'] = $this->familyId === null ? null : DB::table('visits')->where('center_id', $this->centerId)->where('family_id', $this->familyId)->where('visit_type_id', $this->meType())
                ->where('state', 'done')->where('visited_on', now()->toDateString())->whereNull('deleted_at')->value('id');
        }

        return view('livewire.entry.family-entry', $data + ($recording ? $this->questions() : []))
            ->layout('components.layouts.hc', ['title' => __($this->familyId === null ? 'entry.title_new' : 'entry.title_family')]);
    }

    /** What the questionnaire parts need: lists, rules, and the copied visit to compare with. */
    private function questions(): array
    {
        [$survey, $person, $actor] = [app(FamilySurvey::class), app(PersonSurvey::class), auth()->user()];
        $lists = $comparePeople = [];
        foreach (self::LISTS as $table) {
            $lists[$table] = DB::table($table)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])->map(fn ($r) => (array) $r)->keyBy('id')->all();
        }
        if ($this->copiedFrom !== null) {
            foreach (array_intersect(array_keys($this->answers), $this->answeredOn($this->copiedFrom), $this->people()) as $id) {
                $comparePeople[$id] = $person->form($person->load($actor, $this->centerId, $this->copiedFrom, (int) $id), false);
            }
        }

        return ['lists' => $lists, 'comparePeople' => $comparePeople, 'rules' => $survey->housingRules($this->centerId), 'working' => $this->working(),
            'stored' => $this->visitId === null ? FamilySurvey::blank() : $survey->load($actor, $this->centerId, $this->visitId),
            'compare' => $this->copiedFrom === null ? null : $survey->form($survey->load($actor, $this->centerId, $this->copiedFrom), false),
            'previous' => $this->copiedFrom === null && ! $this->answered() ? $this->previous() : null];
    }
}
