<?php

namespace App\Livewire\Visits;

use App\Services\Visits\FamilySurvey;
use App\Services\Visits\VisitService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The family page of a visit's questionnaire: desktop order, section bar, draft kept per account, copy of the previous visit. */
class FamilySurveyForm extends Component
{
    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $visitId = 0;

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
        $survey = app(FamilySurvey::class);
        $this->form = $survey->form($survey->load(auth()->user(), $center, $visit));
        $draft = Cache::get($this->draftKey());
        if (is_array($draft) && $this->editable() && $draft['form'] !== $this->form) {
            $this->form = $draft['form'];
            $this->copiedFrom = $draft['copied_from'];
            $this->draftAt = $draft['at'];
            $this->dirty = true;
        }
    }

    private function draftKey(): string
    {
        return 'visit-survey-draft:'.auth()->id().':'.$this->centerId.':'.$this->visitId;
    }

    private function editable(): bool
    {
        $visit = app(VisitService::class)->find(auth()->user(), $this->centerId, $this->visitId);

        return app(FamilySurvey::class)->editable(auth()->user(), $this->centerId, $visit);
    }

    /** Every change is kept as a draft for this account (7 days) until it is saved or discarded. */
    public function updatedForm(): void
    {
        if (! $this->editable()) {
            return;
        }
        $this->dirty = true;
        Cache::put($this->draftKey(), ['form' => $this->form, 'copied_from' => $this->copiedFrom, 'at' => now()->format('Y-m-d H:i')], now()->addDays(7));
    }

    public function discardDraft(): void
    {
        Cache::forget($this->draftKey());
        $survey = app(FamilySurvey::class);
        $this->form = $survey->form($survey->load(auth()->user(), $this->centerId, $this->visitId));
        $this->copiedFrom = $this->draftAt = null;
        $this->dirty = false;
        $this->resetValidation();
    }

    public function copyPrevious(): void
    {
        abort_unless($this->editable(), 403);
        $survey = app(FamilySurvey::class);
        $visit = app(VisitService::class)->find(auth()->user(), $this->centerId, $this->visitId);
        abort_if($survey->answered($survey->load(auth()->user(), $this->centerId, $this->visitId)), 409);
        $previous = $survey->previous($this->centerId, $visit);
        abort_if($previous === null, 404);
        $this->form = $survey->form($survey->load(auth()->user(), $this->centerId, $previous->id), false);
        $this->copiedFrom = (int) $previous->id;
        $this->updatedForm();
        session()->flash('survey_status', __('survey.copied', ['name' => $previous->name ?: $previous->visited_on]));
    }

    public function addRow(string $grid): void
    {
        abort_unless(isset(FamilySurvey::GRIDS[$grid]) && $this->editable(), 403);
        $this->form['grids'][$grid][] = ['id' => ''] + array_fill_keys(array_keys(FamilySurvey::GRIDS[$grid][1]), '');
        $this->updatedForm();
    }

    public function removeRow(string $grid, int $index): void
    {
        abort_unless(isset(FamilySurvey::GRIDS[$grid]) && $this->editable(), 403);
        unset($this->form['grids'][$grid][$index]);
        $this->form['grids'][$grid] = array_values($this->form['grids'][$grid]);
        $this->updatedForm();
    }

    public function useWorkingMembers(): void
    {
        $this->form['h']['working_members_count'] = (string) app(FamilySurvey::class)->workingMembers($this->centerId, $this->visitId);
        $this->updatedForm();
    }

    public function save(): void
    {
        $this->resetValidation();
        try {
            $changed = app(FamilySurvey::class)->save(auth()->user(), $this->centerId, $this->visitId, $this->form, $this->copiedFrom);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError('form.'.$key, $messages[0]);
            }
            session()->flash('survey_error', __('survey.errors.summary'));

            return;
        }
        Cache::forget($this->draftKey());
        $survey = app(FamilySurvey::class);
        $this->form = $survey->form($survey->load(auth()->user(), $this->centerId, $this->visitId));
        $this->copiedFrom = $this->draftAt = null;
        $this->dirty = false;
        session()->flash('survey_status', $changed ? __('survey.saved') : __('survey.nothing'));
    }

    public function render()
    {
        $survey = app(FamilySurvey::class);
        $data = $survey->load(auth()->user(), $this->centerId, $this->visitId);
        $visit = (object) $data['visit'];
        $editable = $survey->editable(auth()->user(), $this->centerId, $visit);
        $source = $this->copiedFrom ?? $visit->copied_from_visit_id;
        $compare = $source ? $survey->form($survey->load(auth()->user(), $this->centerId, (int) $source), false) : null;
        $previous = $editable && ! $survey->answered($data) && ! $this->copiedFrom ? $survey->previous($this->centerId, $visit) : null;
        $lists = [];
        foreach (['home_types', 'denominations', 'living_room_statuses', 'bed_statuses', 'relations', 'aid_periods', 'aid_sources', 'asset_types', 'income_types', 'displacement_statuses'] as $table) {
            $lists[$table] = DB::table($table)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active'])->map(fn ($r) => (array) $r)->keyBy('id')->all();
        }

        return view('livewire.visits.family-survey', ['data' => $data, 'editable' => $editable, 'compare' => $compare, 'previous' => $previous, 'lists' => $lists,
            'working' => $editable ? $survey->workingMembers($this->centerId, $this->visitId) : 0]);
    }
}
