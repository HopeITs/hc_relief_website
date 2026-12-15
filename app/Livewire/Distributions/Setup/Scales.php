<?php

namespace App\Livewire\Distributions\Setup;

use App\Services\AccountAccess;
use App\Services\Distributions\Setup\PayoutScales;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** T15: payout scales (family size -> cash amount) of a center. All checks live in PayoutScales. */
class Scales extends Component
{
    public int $centerId = 0;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $open = false;

    public array $form = [];

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
    }

    private function service(): PayoutScales
    {
        return app(PayoutScales::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->close();
        }
    }

    public function create(): void
    {
        $this->service()->authorize(auth()->user(), $this->centerId, 'distributions.manage');
        $this->close();
        $this->form = ['name' => '', 'is_default' => false, 'steps' => [['members_count' => '1', 'amount' => '']]];
        $this->open = true;
    }

    public function edit(int $id): void
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $id);
        $this->close();
        $this->form = ['name' => $row->name, 'is_default' => (bool) $row->is_default,
            'steps' => $row->steps->map(fn ($s) => ['members_count' => (string) $s->members_count, 'amount' => rtrim(rtrim((string) $s->amount, '0'), '.')])->all()];
        $this->editingId = $id;
        $this->open = true;
    }

    public function close(): void
    {
        $this->reset('editingId', 'open', 'form');
        $this->resetValidation();
    }

    public function addStep(): void
    {
        abort_unless($this->open, 422);
        $last = collect($this->form['steps'] ?? [])->pluck('members_count')->filter(fn ($v) => is_numeric($v))->max();
        $this->form['steps'][] = ['members_count' => (string) (($last ?? 0) + 1), 'amount' => ''];
    }

    public function removeStep(int $index): void
    {
        abort_unless($this->open, 422);
        unset($this->form['steps'][$index]);
        $this->form['steps'] = array_values($this->form['steps'] ?? []);
    }

    public function save(): void
    {
        abort_unless($this->open, 422);
        $this->resetValidation();
        $created = $this->editingId === null;
        $service = $this->service();
        $id = $service->save(auth()->user(), $this->centerId, $this->editingId, $this->form);
        $forked = $service->forked;
        session()->flash('scales_status', $forked ? __('distributions.scale_forked', ['name' => $forked[1]]) : __($created ? 'distributions.scale_created' : 'distributions.scale_saved'));
        $this->close();
    }

    public function delete(int $id): void
    {
        $this->resetValidation();
        $this->service()->delete(auth()->user(), $this->centerId, $id);
        $this->close();
        session()->flash('scales_status', __('distributions.scale_deleted'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();

        return view('livewire.distributions.setup.scales', [
            'rows' => $service->list($user, $this->centerId),
            'canManage' => $service->canManage($user, $this->centerId),
            'centers' => app(AccountAccess::class)->centers($user, 'distributions.view'),
            'editing' => $this->editingId ? $service->find($user, $this->centerId, $this->editingId) : null,
        ])->layout('components.layouts.hc', ['title' => __('distributions.scales_title')]);
    }
}
