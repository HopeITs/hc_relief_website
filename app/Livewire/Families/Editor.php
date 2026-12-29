<?php

namespace App\Livewire\Families;

use App\Livewire\Concerns\GuidedForm;
use App\Livewire\Concerns\KeepsOthersEdits;
use App\Services\AccountAccess;
use App\Services\Entry\DesktopRules;
use App\Services\Families\FamilyData;
use App\Services\Families\FamilyService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Editor extends Component
{
    use GuidedForm, KeepsOthersEdits;

    #[Locked]
    public ?int $familyId = null;

    #[Locked]
    public int $centerId = 0;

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
        $this->form['city_id'] = (string) (DB::table('cities')->where('is_active', true)->orderBy('id')->value('id') ?? '');
        if ($family !== null) {
            $this->form = $this->seen = $this->storedForm();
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
            unset($this->form['mobile'], $this->form['mobile_2'], $this->form['landline'], $this->seen['mobile'], $this->seen['mobile_2'], $this->seen['landline']);
        }

        return $allowed;
    }

    protected function storedForm(): array
    {
        $family = app(FamilyService::class)->profile(auth()->user(), $this->centerId, $this->familyId)['family'];
        $form = [];
        foreach (FamilyData::FIELDS as $field) {
            $form[$field] = $family[$field] ?? '';
        }
        $form['lives_with_other_family'] = (bool) $form['lives_with_other_family'];

        return $form;
    }

    protected function typedForm(): array
    {
        return $this->form;
    }

    protected function putForm(array $form): void
    {
        $this->form = $form;
        $this->guardContacts();
    }

    protected function editedRecord(): array
    {
        return ['locks' => ['families' => $this->familyId], 'subject' => ['families', (int) $this->familyId]];
    }

    protected function clashLabel(string $path): string
    {
        return __('families.fields.'.$path);
    }

    public function save(): void
    {
        $center = $this->familyId ? $this->centerId : $this->selectedCenter;
        $this->guardContacts();
        $this->guardEntry();
        $id = $this->familyId;
        $write = function () use (&$id, $center): void {
            $data = $this->form;
            if ($this->familyId) {
                $data = array_filter($data, fn ($v, $k) => (string) (FamilyData::clean([$v])[0] ?? '') !== (string) (FamilyData::clean([$this->seen[$k] ?? null])[0] ?? ''), ARRAY_FILTER_USE_BOTH);
            }
            $id = app(FamilyService::class)->save(auth()->user(), $center, $this->familyId, $data);
        };
        if ($this->familyId === null) {
            $write();
        } elseif (! $this->saveOver($write)) {
            return;
        }
        session()->flash('family_saved', __('family-ui.saved'));
        $this->redirectRoute('families.show', ['locale' => app()->getLocale(), 'center' => $center, 'family' => $id]);
    }

    public function clearCoordinates(): void
    {
        $this->form['latitude'] = $this->form['longitude'] = '';
        $this->dispatch('family-map-clear');
    }

    protected function errorKey(string $property): ?string
    {
        return str_starts_with($property, 'form.') ? substr($property, 5) : null;
    }

    protected function entryIssues(): array
    {
        return app(DesktopRules::class)->family($this->form, $this->familyId ? $this->seen : null, $this->familyId ? $this->centerId : $this->selectedCenter, $this->familyId);
    }

    private function rail(bool $contacts): array
    {
        $fields = fn (array $names) => array_combine($names, array_map(fn ($f) => $this->form[$f] ?? '', $names));
        $sections = [
            ['anchor' => 'step-basics', 'title' => __('family-ui.basics'), 'fields' => $fields(['code', 'booklet_number', 'denomination_id', 'area_id'])],
            ['anchor' => 'step-location', 'title' => __('family-ui.location'), 'fields' => $fields(['address', 'building_no', 'floor', 'latitude', 'longitude'])],
        ];
        if ($contacts) {
            $sections[] = ['anchor' => 'step-contact', 'title' => __('family-ui.contact'), 'fields' => $fields(['mobile', 'mobile_2', 'landline'])];
        }
        $sections[] = ['anchor' => 'step-notes', 'title' => __('family-ui.notes'), 'fields' => $fields(['notes', 'partner_notes'])];
        $guide = $this->guide($sections);
        if ($this->familyId !== null) {
            if (! DB::table('family_enrollments')->where('family_id', $this->familyId)->whereNull('deleted_at')->exists()) {
                $guide['issues']['warnings']['partner'] = __('entry.no_partner');
            }
            if (! DB::table('family_members')->where('family_id', $this->familyId)->where('is_receiver', true)->whereNull('deleted_at')->exists()) {
                $guide['issues']['warnings']['receiver'] = __('entry.no_receiver');
            }
        }

        return $guide;
    }

    public function render()
    {
        $center = $this->familyId ? $this->centerId : $this->selectedCenter;
        $lookups = app(FamilyService::class)->lookups(auth()->user(), $center, $this->familyId);

        $contacts = $this->guardContacts();

        return view('livewire.families.editor', ['lookups' => $lookups, 'clashRows' => $this->clashRows(), 'canContacts' => $contacts, 'guide' => $this->rail($contacts), 'centers' => app(AccountAccess::class)->centers(auth()->user(), 'families.manage')])
            ->layout('components.layouts.hc', ['title' => __($this->familyId ? 'family-ui.edit' : 'family-ui.create')]);
    }
}
