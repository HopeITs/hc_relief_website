<?php

namespace App\Livewire\Families;

use App\Services\AccountAccess;
use App\Services\Families\FamilyData;
use App\Services\Families\FamilyService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Editor extends Component
{
    #[Locked]
    public ?int $familyId = null;

    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public array $original = [];

    public int $selectedCenter = 0;

    public array $form = [];

    public function mount(?int $center = null, ?int $family = null): void
    {
        $centers = app(AccountAccess::class)->centers(auth()->user(), 'families.manage');
        abort_if($centers->isEmpty(), 403);
        $this->familyId = $family;
        $this->centerId = $center ?? (int) $centers->first()->id;
        $this->selectedCenter = $this->centerId;
        $this->form = array_fill_keys(FamilyData::FIELDS, '');
        $this->form['lives_with_other_family'] = false;
        if ($family !== null) {
            $profile = app(FamilyService::class)->profile(auth()->user(), $this->centerId, $family);
            foreach (FamilyData::FIELDS as $field) {
                $this->form[$field] = $profile['family'][$field] ?? '';
            }
            $this->form['lives_with_other_family'] = (bool) $this->form['lives_with_other_family'];
            $this->original = $this->form;
        }
        app(FamilyService::class)->lookups(auth()->user(), $this->centerId, $family);
        $this->guardContacts();
    }

    public function updatedSelectedCenter(): void
    {
        abort_if($this->familyId !== null, 403);
        app(FamilyService::class)->lookups(auth()->user(), $this->selectedCenter);
        $this->form['area_id'] = '';
        $this->resetValidation();
        $this->guardContacts();
    }

    private function guardContacts(): bool
    {
        $allowed = app(AccountAccess::class)->check(auth()->user(), $this->familyId ? $this->centerId : $this->selectedCenter, 'contacts.view');
        if (! $allowed) {
            unset($this->form['mobile'], $this->form['landline'], $this->original['mobile'], $this->original['landline']);
        }

        return $allowed;
    }

    public function save(): void
    {
        $center = $this->familyId ? $this->centerId : $this->selectedCenter;
        $this->guardContacts();
        $data = $this->form;
        if ($this->familyId) {
            $data = array_filter($data, fn ($v, $k) => (string) (FamilyData::clean([$v])[0] ?? '') !== (string) (FamilyData::clean([$this->original[$k] ?? null])[0] ?? ''), ARRAY_FILTER_USE_BOTH);
        }
        $id = app(FamilyService::class)->save(auth()->user(), $center, $this->familyId, $data);
        session()->flash('family_saved', __('family-ui.saved'));
        $this->redirectRoute('families.show', ['locale' => app()->getLocale(), 'center' => $center, 'family' => $id]);
    }

    public function clearCoordinates(): void
    {
        $this->form['latitude'] = $this->form['longitude'] = '';
        $this->dispatch('family-map-clear');
    }

    public function render()
    {
        $center = $this->familyId ? $this->centerId : $this->selectedCenter;
        $lookups = app(FamilyService::class)->lookups(auth()->user(), $center, $this->familyId);

        return view('livewire.families.editor', ['lookups' => $lookups, 'canContacts' => $this->guardContacts(), 'centers' => app(AccountAccess::class)->centers(auth()->user(), 'families.manage')])
            ->layout('components.layouts.hc', ['title' => __($this->familyId ? 'family-ui.edit' : 'family-ui.create')]);
    }
}
