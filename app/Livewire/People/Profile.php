<?php

namespace App\Livewire\People;

use App\Services\Attachments\AttachmentStore;
use App\Services\People\PeopleAccess;
use App\Services\People\PersonProfile;
use App\Services\People\PersonService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The person's file: identity, education, families, status and marital history, and work/health from visits; move and archive. */
class Profile extends Component
{
    #[Locked]
    public int $centerId;

    #[Locked]
    public int $personId;

    public bool $moving = false;

    public string $familySearch = '';

    public ?int $toFamilyId = null;

    public ?int $moveStatusId = null;

    public ?int $moveRelationId = null;

    public function mount(int $center, int $person): void
    {
        $this->centerId = $center;
        $this->personId = $person;
        app(PersonProfile::class)->show(auth()->user(), $center, $person);
    }

    public function openMove(): void
    {
        app(PeopleAccess::class)->person(auth()->user(), $this->centerId, $this->personId, 'people.manage');
        $current = collect(app(PersonProfile::class)->show(auth()->user(), $this->centerId, $this->personId)['statuses'])->firstWhere('is_current', true);
        $this->reset(['familySearch', 'toFamilyId', 'moveRelationId']);
        $this->moveStatusId = $current['person_status_id'] ?? null;
        $this->resetValidation();
        $this->moving = true;
    }

    public function close(): void
    {
        $this->moving = false;
        $this->resetValidation();
    }

    public function chooseFamily(int $id): void
    {
        $this->toFamilyId = $id;
    }

    public function move(): void
    {
        abort_if($this->toFamilyId === null, 422);
        app(PersonService::class)->move(auth()->user(), $this->centerId, $this->personId, $this->toFamilyId,
            ['person_status_id' => $this->moveStatusId, 'relation_id' => $this->moveRelationId]);
        $code = DB::table('families')->where('id', $this->toFamilyId)->value('code');
        $this->moving = false;
        session()->flash('people_saved', __('people.moved', ['code' => $code]));
    }

    public function archive(): void
    {
        app(PersonService::class)->delete(auth()->user(), $this->centerId, $this->personId);
        session()->flash('people_saved', __('people.deleted'));
        $this->redirectRoute('people.index', ['locale' => app()->getLocale()]);
    }

    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render()
    {
        $profile = app(PersonProfile::class)->show(auth()->user(), $this->centerId, $this->personId);
        $candidates = [];
        $lists = [];
        if ($this->moving) {
            $lists = app(PersonProfile::class)->lookups(auth()->user(), $this->centerId, $profile);
            $term = mb_substr(trim($this->familySearch), 0, 10);
            $candidates = DB::table('families')->where('center_id', $this->centerId)->whereNull('deleted_at')
                ->when($profile['family_id'] !== null, fn ($q) => $q->where('id', '!=', $profile['family_id']))
                ->when($term !== '', fn ($q) => $q->where('code', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%'))
                ->orderBy('code')->limit(12)->get(['id', 'code'])->all();
        }

        $attachmentCount = app(AttachmentStore::class)->counts(auth()->user(), $this->centerId, 'person', [$this->personId])[$this->personId] ?? 0;

        $rest = $profile['family_id'] === null ? [] : array_filter(app(PersonProfile::class)->members(auth()->user(), $this->centerId, $profile['family_id']), fn ($m) => $m['id'] !== $this->personId);

        return view('livewire.people.profile', compact('profile', 'candidates', 'lists', 'attachmentCount', 'rest'))
            ->layout('components.layouts.hc', ['title' => $profile['name'] ?: __('people.title')]);
    }
}
