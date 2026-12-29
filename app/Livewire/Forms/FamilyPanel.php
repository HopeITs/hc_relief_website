<?php

namespace App\Livewire\Forms;

use App\Livewire\Concerns\KeepsOthersEdits;
use App\Services\Forms\FamilyForms;
use App\Services\Forms\Forms;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The forms of one family inside its file, or of one person inside theirs (personId): what was filled, and filling or correcting one. Rules live in FamilyForms. */
class FamilyPanel extends Component
{
    use KeepsOthersEdits;

    #[Locked]
    public int $centerId;

    #[Locked]
    public int $familyId;

    /** Set in the file of a person: only the forms filled about them, and only forms about a person can be filled. */
    #[Locked]
    public ?int $personId = null;

    /** The form being filled, and the filled one being corrected. */
    #[Locked]
    public ?int $formId = null;

    #[Locked]
    public ?int $submissionId = null;

    public array $input = [];

    public string $choose = '';

    public function mount(int $centerId, int $familyId, ?int $personId = null): void
    {
        $this->centerId = $centerId;
        $this->familyId = $familyId;
        $this->personId = $personId;
        $this->service()->of(auth()->user(), $centerId, $familyId);
    }

    /** What was filled; a person keeps the forms filled about them in an earlier family (read there, corrected in that family's file). */
    private function filled(): Collection
    {
        $user = auth()->user();
        if ($this->personId === null) {
            return $this->service()->of($user, $this->centerId, $this->familyId);
        }
        $families = DB::table('form_submissions as s')->join('families as f', 'f.id', '=', 's.family_id')->where('s.center_id', $this->centerId)->where('s.person_id', $this->personId)
            ->whereNull('s.deleted_at')->whereNull('f.deleted_at')->distinct()->pluck('s.family_id');

        return $families->flatMap(fn ($id) => $this->service()->of($user, $this->centerId, (int) $id)->where('person_id', $this->personId)->each(fn ($row) => $row->here = (int) $id === $this->familyId))
            ->sortByDesc('filled_on')->values();
    }

    /** The forms that can be filled here. */
    private function available(): Collection
    {
        $forms = $this->service()->available(auth()->user(), $this->centerId);

        return $this->personId === null ? $forms : $forms->where('target', 'person')->values();
    }

    private function service(): FamilyForms
    {
        return app(FamilyForms::class);
    }

    public function start(): void
    {
        abort_unless($this->service()->canFill(auth()->user(), $this->centerId), 403);
        $this->resetValidation();
        $form = $this->available()->firstWhere('id', (int) $this->choose);
        if ($form === null) {
            $this->addError('choose', __('forms.errors.choose'));

            return;
        }
        $this->formId = (int) $form->id;
        $this->submissionId = null;
        $this->input = ['filled_on' => today()->toDateString(), 'filled_by_name' => mb_substr((string) auth()->user()->name, 0, 100), 'person_id' => (string) $this->personId, 'distribution_id' => '', 'answers' => $this->blank($this->formId)];
    }

    /** Every question has a place in the answers, so a list of choices starts as a list. @return array<int, string|list<string>> */
    private function blank(int $form): array
    {
        return Forms::questions([$form])->map(fn ($q) => $q->type === 'multiple' ? [] : '')->all();
    }

    public function edit(int $id): void
    {
        abort_unless($this->service()->canFill(auth()->user(), $this->centerId), 403);
        $this->resetValidation();
        $this->clashes = [];
        $this->submissionId = $id;
        $this->input = $this->seen = $this->storedForm();
    }

    protected function storedForm(): array
    {
        $row = $this->service()->of(auth()->user(), $this->centerId, $this->familyId)->firstWhere('id', $this->submissionId);
        abort_if($row === null || ($this->personId !== null && (int) $row->person_id !== $this->personId), 404);
        $this->formId = (int) $row->form_id;
        $answers = $this->blank($this->formId);
        foreach ($row->answers as $a) {
            if (array_key_exists($a->id, $answers)) {
                $answers[$a->id] = $a->type === 'multiple' ? $a->values : $a->values[0];
            }
        }

        return ['filled_on' => substr($row->filled_on, 0, 10), 'filled_by_name' => (string) $row->filled_by_name, 'person_id' => (string) $row->person_id, 'distribution_id' => (string) $row->distribution_id, 'answers' => $answers];
    }

    protected function typedForm(): array
    {
        return $this->input;
    }

    protected function putForm(array $form): void
    {
        $this->input = $form;
    }

    protected function editedRecord(): array
    {
        return ['locks' => ['families' => $this->familyId, 'form_submissions' => $this->submissionId], 'subject' => ['form_submissions', (int) $this->submissionId]];
    }

    protected function clashLabel(string $path): string
    {
        if (str_starts_with($path, 'answers.')) {
            return (string) (Forms::questions([(int) $this->formId])[(int) substr($path, 8)]->label ?? '');
        }

        return __('forms.'.['filled_on' => 'filled_on', 'filled_by_name' => 'filled_by', 'person_id' => 'person', 'distribution_id' => 'distribution'][$path]);
    }

    public function cancel(): void
    {
        $this->reset('formId', 'submissionId', 'input', 'choose', 'seen', 'clashes');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->formId !== null, 422);
        $this->resetValidation();
        if ($this->personId !== null) {
            $this->input['person_id'] = (string) $this->personId;
        }
        $write = fn () => $this->service()->save(auth()->user(), $this->centerId, $this->familyId, $this->formId, $this->submissionId, $this->input);
        if ($this->submissionId === null) {
            $write();
        } elseif (! $this->saveOver($write)) {
            return;
        }
        $this->cancel();
        session()->flash('form_saved', __('forms.answers_saved'));
    }

    public function delete(int $id): void
    {
        abort_if($this->personId !== null && ! $this->filled()->contains('id', $id), 404);
        $this->service()->delete(auth()->user(), $this->centerId, $this->familyId, $id);
        $this->cancel();
        session()->flash('form_saved', __('forms.answers_deleted'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $s = $this->service();
        $form = $this->formId === null ? null : app(Forms::class)->find($user, $this->centerId, $this->formId);
        $answers = is_array($this->input['answers'] ?? null) ? $this->input['answers'] : [];

        return view('livewire.forms.family-panel', [
            'clashRows' => $this->clashRows(),
            'filled' => $this->filled(),
            'current' => $form,
            'visible' => $form === null ? [] : FamilyForms::visible($form->questions, $answers),
            'leads' => $form === null ? [] : $form->questions->pluck('show_if_question_id')->filter()->map(fn ($id) => (int) $id)->unique()->all(),
            'members' => $form?->target === 'person' && $this->personId === null ? $s->members($user, $this->centerId, $this->familyId) : collect(),
            'distributions' => $form === null ? collect() : $s->distributions($user, $this->centerId, $this->familyId),
            'available' => $form === null ? $this->available() : collect(),
            'canFill' => $s->canFill($user, $this->centerId),
        ]);
    }
}
