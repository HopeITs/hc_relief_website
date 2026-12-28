<?php

namespace App\Livewire\Forms;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Forms\Forms;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The forms of a center and the page that builds one. Rules live in Forms. */
class Index extends Component
{
    use AsksFilters;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $kind = [];

    #[Locked]
    #[Url(as: 'form')]
    public ?int $formId = null;

    #[Locked]
    public bool $editing = false;

    public array $form = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'families.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
        if ($this->formId !== null) {
            $this->edit($this->formId);
        }
    }

    private function service(): Forms
    {
        return app(Forms::class);
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        return ['kind' => ['model' => 'kind', 'label' => __('forms.kind'), 'chosen' => $this->kind, 'options' => __('forms.kinds')]];
    }

    protected function searchProperty(): ?string
    {
        return 'search';
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->back();
        }
    }

    public function back(): void
    {
        $this->reset('formId', 'editing', 'form');
        $this->resetValidation();
    }

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return ['uid' => 'n'.Str::lower(Str::random(8)), 'id' => null, 'label' => '', 'hint' => '', 'type' => 'text', 'options' => '', 'is_required' => false, 'show_if' => '', 'show_if_value' => ''];
    }

    public function create(): void
    {
        abort_unless($this->service()->canManage(auth()->user(), $this->centerId), 403);
        $this->back();
        $this->editing = true;
        $this->form = ['name' => '', 'kind' => 'relief', 'target' => 'family', 'description' => '', 'is_active' => true, 'questions' => [$this->blank()]];
    }

    /** Opens a form in the builder; a copy starts as a new form with the same questions. */
    public function edit(int $id, bool $copy = false): void
    {
        $f = $this->service()->find(auth()->user(), $this->centerId, $id);
        abort_if($copy && ! $this->service()->canManage(auth()->user(), $this->centerId), 403);
        $this->resetValidation();
        $this->formId = $copy ? null : $id;
        $this->editing = true;
        $this->form = ['name' => $copy ? mb_substr(__('forms.copy_name', ['name' => $f->name]), 0, 100) : $f->name, 'kind' => $f->kind, 'target' => $f->target, 'description' => (string) $f->description, 'is_active' => (bool) $f->is_active,
            'questions' => $f->questions->map(fn ($q) => ['uid' => 'q'.$q->id, 'id' => $copy ? null : (int) $q->id, 'label' => $q->label, 'hint' => (string) $q->hint, 'type' => $q->type, 'options' => implode("\n", $q->options),
                'is_required' => (bool) $q->is_required, 'show_if' => $q->show_if_question_id === null ? '' : 'q'.$q->show_if_question_id, 'show_if_value' => (string) $q->show_if_value])->values()->all()];
    }

    public function addQuestion(): void
    {
        abort_unless($this->editing && count($this->form['questions'] ?? []) < Forms::MAX_QUESTIONS, 422);
        $this->form['questions'][] = $this->blank();
    }

    public function removeQuestion(int $index): void
    {
        abort_unless($this->editing, 422);
        $uid = $this->form['questions'][$index]['uid'] ?? null;
        unset($this->form['questions'][$index]);
        $this->form['questions'] = array_values(array_map(fn ($q) => ($q['show_if'] ?? '') === $uid ? ['show_if' => '', 'show_if_value' => ''] + $q : $q, $this->form['questions'] ?? []));
        $this->resetValidation();
    }

    public function move(int $index, int $by): void
    {
        abort_unless($this->editing && in_array($by, [-1, 1], true), 422);
        $list = $this->form['questions'] ?? [];
        if (isset($list[$index], $list[$index + $by])) {
            [$list[$index], $list[$index + $by]] = [$list[$index + $by], $list[$index]];
            $this->form['questions'] = $list;
            $this->resetValidation();
        }
    }

    public function save(): void
    {
        abort_unless($this->editing, 422);
        $this->resetValidation();
        $this->service()->save(auth()->user(), $this->centerId, $this->formId, $this->form);
        $this->back();
        session()->flash('forms_status', __('forms.saved'));
    }

    public function delete(): void
    {
        abort_unless($this->formId !== null, 422);
        $this->resetValidation();
        $this->service()->delete(auth()->user(), $this->centerId, $this->formId);
        $this->back();
        session()->flash('forms_status', __('forms.deleted'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();
        $service->authorize($user, $this->centerId);

        return view('livewire.forms.index', [
            'canManage' => $service->canManage($user, $this->centerId),
            'centers' => app(AccountAccess::class)->centers($user, 'families.view'),
            'fields' => $this->editing ? [] : $this->askFields(),
            'rows' => $this->editing ? collect() : $service->list($user, $this->centerId, ['search' => $this->search, 'kind' => $this->kind]),
        ])->layout('components.layouts.hc', ['title' => __('forms.title')]);
    }
}
