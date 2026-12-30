<?php

namespace App\Livewire\Visits;

use App\Livewire\Concerns\KeepsOthersEdits;
use App\Services\AccountAccess;
use App\Services\Entry\Drafts;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\PersonSurvey;
use App\Services\Visits\VisitService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The member pages of a visit's questionnaire: pick a member, then their questions in the desktop order; draft per member. */
class PersonSurveyForm extends Component
{
    use KeepsOthersEdits;

    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $visitId = 0;

    #[Locked]
    #[Url(as: 'person')]
    public ?int $personId = null;

    public array $form = [];

    #[Locked]
    public ?int $copiedFrom = null;

    #[Locked]
    public ?string $draftAt = null;

    public bool $dirty = false;

    public function mount(int $center, int $visit): void
    {
        $this->centerId = $center;
        $this->visitId = $visit;
        $people = app(PersonSurvey::class)->people(auth()->user(), $center, $visit);
        if (! in_array($this->personId, array_column($people, 'id'), true)) {
            $this->personId = $people[0]['id'] ?? null;
        }
        $this->open();
    }

    private function survey(): PersonSurvey
    {
        return app(PersonSurvey::class);
    }

    protected function storedForm(): array
    {
        return $this->survey()->form($this->survey()->load(auth()->user(), $this->centerId, $this->visitId, (int) $this->personId));
    }

    protected function typedForm(): array
    {
        return $this->form;
    }

    protected function putForm(array $form): void
    {
        $this->form = $form;
    }

    protected function editedRecord(): array
    {
        return ['locks' => ['visits' => $this->visitId], 'subject' => ['visits', $this->visitId]];
    }

    protected function clashLabel(string $path): string
    {
        return PersonSurvey::label($path);
    }

    private function draftKey(): string
    {
        return 'visit-person-draft:'.auth()->id().':'.$this->centerId.':'.$this->visitId.':'.$this->personId;
    }

    private function editable(): bool
    {
        return app(FamilySurvey::class)->editable(auth()->user(), $this->centerId, app(VisitService::class)->find(auth()->user(), $this->centerId, $this->visitId));
    }

    /** Loads the chosen member's answers, or their unsaved draft. */
    private function open(): void
    {
        $this->resetValidation();
        $this->form = $this->seen = $this->clashes = [];
        $this->copiedFrom = $this->draftAt = null;
        $this->dirty = false;
        if ($this->personId === null) {
            return;
        }
        $this->form = $this->seen = $this->storedForm();
        $draft = Cache::get($this->draftKey());
        if (is_array($draft) && $this->editable() && $draft['form'] !== $this->form) {
            $this->form = $draft['form'];
            $this->seen = $draft['seen'] ?? $this->seen;
            $this->copiedFrom = $draft['copied_from'];
            $this->draftAt = $draft['at'];
            $this->dirty = true;
        }
    }

    public function choose(int $person): void
    {
        abort_unless(in_array($person, array_column($this->survey()->people(auth()->user(), $this->centerId, $this->visitId), 'id'), true), 404);
        $this->personId = $person;
        $this->open();
    }

    public function updatedForm(): void
    {
        if ($this->personId === null || ! $this->editable()) {
            return;
        }
        $this->dirty = true;
        Drafts::put((int) auth()->id(), $this->draftKey(), ['form' => $this->form, 'seen' => $this->seen, 'copied_from' => $this->copiedFrom, 'at' => now()->format('Y-m-d H:i')],
            ['kind' => 'person', 'center' => $this->centerId, 'visit' => $this->visitId, 'person' => $this->personId]);
    }

    public function discardDraft(): void
    {
        Drafts::forget((int) auth()->id(), $this->draftKey());
        $this->open();
    }

    public function copyPrevious(): void
    {
        abort_unless($this->personId !== null && $this->editable(), 403);
        $s = $this->survey();
        abort_if($s->answered($s->load(auth()->user(), $this->centerId, $this->visitId, $this->personId)), 409);
        $previous = $s->previous($this->centerId, app(VisitService::class)->find(auth()->user(), $this->centerId, $this->visitId), $this->personId);
        abort_if($previous === null, 404);
        $this->form = $s->form($s->load(auth()->user(), $this->centerId, (int) $previous->id, $this->personId), false);
        $this->copiedFrom = (int) $previous->id;
        $this->updatedForm();
        session()->flash('survey_status', __('survey.copied', ['name' => $previous->name ?: $previous->visited_on]));
    }

    public function addRow(string $grid): void
    {
        abort_unless(isset(PersonSurvey::GRIDS[$grid]) && $this->editable(), 403);
        $this->form['grids'][$grid][] = $this->survey()->blankRow($grid);
        $this->updatedForm();
    }

    public function removeRow(string $grid, int $index): void
    {
        abort_unless(isset(PersonSurvey::GRIDS[$grid]) && $this->editable(), 403);
        unset($this->form['grids'][$grid][$index]);
        $this->form['grids'][$grid] = array_values($this->form['grids'][$grid]);
        $this->updatedForm();
    }

    public function save(): void
    {
        abort_if($this->personId === null, 404);
        $this->resetValidation();
        try {
            $changed = 0;
            $saved = $this->saveOver(function () use (&$changed): void {
                $changed = $this->survey()->save(auth()->user(), $this->centerId, $this->visitId, $this->personId, $this->form, $this->copiedFrom);
            });
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError('form.'.$key, $messages[0]);
            }
            session()->flash('survey_error', __('survey.errors.summary'));

            return;
        }
        if (! $saved) {
            $this->updatedForm();

            return;
        }
        Drafts::forget((int) auth()->id(), $this->draftKey());
        $this->open();
        session()->flash('survey_status', $changed ? __('survey.saved') : __('survey.nothing'));
    }

    public function render()
    {
        $s = $this->survey();
        $people = $s->people(auth()->user(), $this->centerId, $this->visitId);
        $visit = app(VisitService::class)->find(auth()->user(), $this->centerId, $this->visitId);
        $editable = app(FamilySurvey::class)->editable(auth()->user(), $this->centerId, $visit);
        $data = $this->personId ? $s->load(auth()->user(), $this->centerId, $this->visitId, $this->personId) : null;
        $source = $this->copiedFrom ?? $visit->copied_from_visit_id;
        $compare = null;
        if ($data && $source && DB::table('person_visit_records')->where('visit_id', $source)->where('person_id', $this->personId)->whereNull('deleted_at')->exists()) {
            $compare = $s->form($s->load(auth()->user(), $this->centerId, (int) $source, $this->personId), false);
        }
        $previous = $data && $editable && ! $s->answered($data) && ! $this->copiedFrom ? $s->previous($this->centerId, $visit, $this->personId) : null;
        $lists = [];
        foreach (['aid_sources', 'aid_periods', 'diseases', 'need_types', 'work_kinds', 'work_positions', 'work_sectors', 'employment_types', 'experience_levels', 'work_places'] as $table) {
            $lists[$table] = DB::table($table)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])->map(fn ($r) => (array) $r)->keyBy('id')->all();
        }

        $canEditPerson = app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'people.manage');

        return view('livewire.visits.person-survey', ['clashRows' => $this->clashRows()] + compact('canEditPerson', 'people', 'data', 'editable', 'compare', 'previous', 'lists', 'visit'));
    }
}
