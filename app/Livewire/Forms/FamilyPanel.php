<?php

namespace App\Livewire\Forms;

use App\Services\Forms\FamilyForms;
use App\Services\Forms\Forms;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The forms of one family, inside its file: what was filled, and filling or correcting one. Rules live in FamilyForms. */
class FamilyPanel extends Component
{
    #[Locked]
    public int $centerId;

    #[Locked]
    public int $familyId;

    /** The form being filled, and the filled one being corrected. */
    #[Locked]
    public ?int $formId = null;

    #[Locked]
    public ?int $submissionId = null;

    public array $input = [];

    public string $choose = '';

    public function mount(int $centerId, int $familyId): void
    {
        $this->centerId = $centerId;
        $this->familyId = $familyId;
        $this->service()->of(auth()->user(), $centerId, $familyId);
    }

    private function service(): FamilyForms
    {
        return app(FamilyForms::class);
    }

    public function start(): void
    {
        abort_unless($this->service()->canFill(auth()->user(), $this->centerId), 403);
        $this->resetValidation();
        $form = $this->service()->available(auth()->user(), $this->centerId)->firstWhere('id', (int) $this->choose);
        if ($form === null) {
            $this->addError('choose', __('forms.errors.choose'));

            return;
        }
        $this->formId = (int) $form->id;
        $this->submissionId = null;
        $this->input = ['filled_on' => today()->toDateString(), 'filled_by_name' => mb_substr((string) auth()->user()->name, 0, 100), 'person_id' => '', 'distribution_id' => '', 'answers' => $this->blank($this->formId)];
    }

    /** Every question has a place in the answers, so a list of choices starts as a list. @return array<int, string|list<string>> */
    private function blank(int $form): array
    {
        return Forms::questions([$form])->map(fn ($q) => $q->type === 'multiple' ? [] : '')->all();
    }

    public function edit(int $id): void
    {
        abort_unless($this->service()->canFill(auth()->user(), $this->centerId), 403);
        $row = $this->service()->of(auth()->user(), $this->centerId, $this->familyId)->firstWhere('id', $id);
        abort_if($row === null, 404);
        $this->resetValidation();
        $this->formId = (int) $row->form_id;
        $this->submissionId = $id;
        $answers = $this->blank($this->formId);
        foreach ($row->answers as $a) {
            if (array_key_exists($a->id, $answers)) {
                $answers[$a->id] = $a->type === 'multiple' ? $a->values : $a->values[0];
            }
        }
        $this->input = ['filled_on' => substr($row->filled_on, 0, 10), 'filled_by_name' => (string) $row->filled_by_name, 'person_id' => (string) $row->person_id, 'distribution_id' => (string) $row->distribution_id, 'answers' => $answers];
    }

    public function cancel(): void
    {
        $this->reset('formId', 'submissionId', 'input', 'choose');
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->formId !== null, 422);
        $this->resetValidation();
        $this->service()->save(auth()->user(), $this->centerId, $this->familyId, $this->formId, $this->submissionId, $this->input);
        $this->cancel();
        session()->flash('form_saved', __('forms.answers_saved'));
    }

    public function delete(int $id): void
    {
        $this->service()->delete(auth()->user(), $this->centerId, $this->familyId, $id);
        $this->cancel();
        session()->flash('form_saved', __('forms.answers_deleted'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $s = $this->service();
        $filled = $s->of($user, $this->centerId, $this->familyId);
        $form = $this->formId === null ? null : app(Forms::class)->find($user, $this->centerId, $this->formId);
        $answers = is_array($this->input['answers'] ?? null) ? $this->input['answers'] : [];

        return view('livewire.forms.family-panel', [
            'filled' => $filled,
            'current' => $form,
            'visible' => $form === null ? [] : FamilyForms::visible($form->questions, $answers),
            'leads' => $form === null ? [] : $form->questions->pluck('show_if_question_id')->filter()->map(fn ($id) => (int) $id)->unique()->all(),
            'members' => $form?->target === 'person' ? $s->members($user, $this->centerId, $this->familyId) : collect(),
            'distributions' => $form === null ? collect() : $s->distributions($user, $this->centerId, $this->familyId),
            'available' => $form === null ? $s->available($user, $this->centerId) : collect(),
            'canFill' => $s->canFill($user, $this->centerId),
        ]);
    }
}
