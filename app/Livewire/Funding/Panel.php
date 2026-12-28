<?php

namespace App\Livewire\Funding;

use App\Services\Funding\FamilyFunding;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * T11: a family's funding — the active partner/program, its dates and history, activation and deactivation.
 * Embeddable in the family profile (T08): <livewire:funding.panel :center-id="$center" :family-id="$family->id" />
 */
class Panel extends Component
{
    #[Locked]
    public int $centerId;

    #[Locked]
    public int $familyId;

    /** The funder's program code, chosen first; it narrows the partners offered in $link. */
    public string $program = '';

    public string $link = '';

    public string $activatedOn = '';

    public string $deactivatedOn = '';

    #[Locked]
    public bool $confirmSwitch = false;

    #[Locked]
    public bool $ending = false;

    public function mount(int $centerId, int $familyId): void
    {
        $this->centerId = $centerId;
        $this->familyId = $familyId;
        $this->service()->overview(auth()->user(), $centerId, $familyId);
        $this->activatedOn = $this->deactivatedOn = today()->toDateString();
    }

    private function service(): FamilyFunding
    {
        return app(FamilyFunding::class);
    }

    public function updatedProgram(): void
    {
        $this->link = '';
        $this->updatedLink();
    }

    public function updatedLink(): void
    {
        $this->confirmSwitch = false;
        $this->resetValidation();
    }

    public function activate(bool $switch = false): void
    {
        $this->resetValidation();
        try {
            $this->service()->activate(auth()->user(), $this->centerId, $this->familyId, $this->link === '' ? null : $this->link, $this->activatedOn, $switch && $this->confirmSwitch);
        } catch (ValidationException $exception) {
            // Offer "stop it there and activate it here" only after the server named the current funding.
            $this->confirmSwitch = array_key_exists('conflict', $exception->errors());
            throw $exception;
        }
        $this->reset('program', 'link', 'confirmSwitch');
        session()->flash('funding_status', __('funding.activated'));
        $this->dispatch('funding-changed', familyId: $this->familyId);
    }

    public function startEnding(): void
    {
        $this->resetValidation();
        $this->ending = true;
    }

    public function cancelEnding(): void
    {
        $this->ending = false;
        $this->resetValidation();
    }

    public function deactivate(int $enrollment): void
    {
        $this->resetValidation();
        $this->service()->deactivate(auth()->user(), $this->centerId, $enrollment, $this->deactivatedOn);
        $this->ending = false;
        session()->flash('funding_status', __('funding.deactivated'));
        $this->dispatch('funding-changed', familyId: $this->familyId);
    }

    public function render(): mixed
    {
        return view('livewire.funding.panel', $this->service()->overview(auth()->user(), $this->centerId, $this->familyId));
    }
}
