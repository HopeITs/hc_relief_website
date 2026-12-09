<?php

namespace App\Livewire\People;

use App\Services\AccountAccess;
use App\Services\People\PeopleAccess;
use App\Services\People\PersonData;
use App\Services\People\PersonProfile;
use App\Services\People\PersonService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a person to a family or edit one, in the desktop's field order. Every save goes through PersonService, which re-checks the
 * permissions and the lists; the properties here are only the form.
 */
class Editor extends Component
{
    #[Locked]
    public ?int $centerId = null;

    #[Locked]
    public ?int $personId = null;

    #[Locked]
    public ?int $familyId = null;

    public string $familySearch = '';

    /** The person's own fields (named apart from the {person} route parameter). */
    public array $identity = [];

    public array $membership = [];

    public array $status = [];

    public bool $givesSupport = false;

    public array $marital = [];

    public array $educations = [1 => [], 2 => []];

    public function mount(?int $center = null, ?int $person = null, ?int $family = null): void
    {
        $actor = auth()->user();
        if ($person !== null) {
            $this->centerId = (int) $center;
            $this->personId = $person;
            app(PeopleAccess::class)->person($actor, $this->centerId, $person, 'people.manage');
            $this->fillFrom(app(PersonProfile::class)->show($actor, $this->centerId, $person));
        } elseif ($family !== null) {
            $this->pickFamily($family);
        } else {
            abort_if(app(AccountAccess::class)->centers($actor, 'people.manage')->isEmpty(), 403);
        }
    }

    public function pickFamily(int $id): void
    {
        abort_if($this->personId !== null, 403);
        $this->centerId = app(PeopleAccess::class)->centerOfFamily(auth()->user(), $id);
        $this->familyId = $id;
        $this->membership = ['relation_id' => null, 'is_receiver' => false, 'joined_on' => now()->toDateString()];
    }

    private function fillFrom(array $profile): void
    {
        $this->identity = array_intersect_key($profile['person'], array_flip(PersonData::PERSON));
        $this->identity['is_educated'] = $this->identity['is_educated'] === null ? '' : (string) (int) $this->identity['is_educated'];
        unset($this->identity['national_number']);
        if ($profile['can']['view_contacts']) {
            $this->identity['national_number'] = $profile['person']['national_number'];
        }
        $this->familyId = $profile['family_id'];
        $member = collect($profile['memberships'])->firstWhere('current', true);
        $this->membership = $member ? ['relation_id' => $member['relation_id'], 'is_receiver' => $member['is_receiver'], 'joined_on' => $member['joined_on']] : [];
        $current = collect($profile['statuses'])->first(fn ($s) => $s['is_current'] && $s['family_id'] === $this->familyId);
        $this->status = array_intersect_key($current ?? [], array_flip(PersonData::STATUS));
        $this->givesSupport = ($this->status['support_source_id'] ?? null) !== null || ($this->status['support_amount'] ?? null) !== null;
        $this->marital = ['marital_status_id' => collect($profile['marital'])->firstWhere('is_current', true)['marital_status_id'] ?? null];
        foreach ([1, 2] as $position) {
            $this->educations[$position] = array_intersect_key($profile['educations'][$position] ?? [], array_flip(PersonData::EDUCATION));
        }
    }

    public function save(): void
    {
        abort_if($this->centerId === null || ($this->personId === null && $this->familyId === null), 422);
        $actor = auth()->user();
        $status = $this->status;
        if (! $this->givesSupport) {
            $status = array_merge($status, ['support_source_id' => null, 'support_amount' => null, 'support_period_id' => null, 'support_note' => null]);
        }
        $person = $this->identity;
        $person['is_educated'] = ($person['is_educated'] ?? '') === '' ? null : (bool) (int) $person['is_educated'];
        if (! app(PeopleAccess::class)->canSeeContacts($actor, $this->centerId)) {
            unset($person['national_number']);
        }
        $input = ['person' => $person, 'marital' => $this->marital, 'educations' => $this->educations];
        if ($this->familyId !== null) {
            $input['membership'] = ['relation_id' => $this->membership['relation_id'] ?? null, 'is_receiver' => (bool) ($this->membership['is_receiver'] ?? false),
                'joined_on' => $this->membership['joined_on'] ?? null];
            $input['status'] = $status;
        }
        if ($this->personId === null) {
            $id = app(PersonService::class)->create($actor, $this->centerId, $this->familyId, $input);
            session()->flash('people_saved', __('people.created'));
        } else {
            app(PersonService::class)->update($actor, $this->centerId, $this->personId, $input);
            $id = $this->personId;
            session()->flash('people_saved', __('people.saved'));
        }
        $this->redirectRoute('people.show', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'person' => $id]);
    }

    public function render()
    {
        $actor = auth()->user();
        $family = $this->familyId === null ? null : DB::table('families')->where('id', $this->familyId)->first(['id', 'code']);
        $profile = $this->personId === null ? null : app(PersonProfile::class)->show($actor, $this->centerId, $this->personId);
        $lists = $this->centerId === null ? [] : app(PersonProfile::class)->lookups($actor, $this->centerId, $profile);
        $receiver = $this->familyId === null ? null : DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')
            ->where('m.family_id', $this->familyId)->where('m.is_receiver', true)->whereNull('m.deleted_at')->whereNull('p.deleted_at')
            ->when($this->personId !== null, fn ($q) => $q->where('p.id', '!=', $this->personId))->first(['p.first_name', 'p.father_name', 'p.last_name']);
        $candidates = [];
        if ($this->familyId === null && $this->personId === null) {
            $centers = app(AccountAccess::class)->centers($actor, 'people.manage')->pluck('id')->all();
            $term = mb_substr(trim($this->familySearch), 0, 10);
            $candidates = DB::table('families')->whereIn('center_id', $centers)->whereNull('deleted_at')
                ->when($term !== '', fn ($q) => $q->where('code', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%'))
                ->orderBy('code')->limit(12)->get(['id', 'code'])->all();
        }
        $contacts = $this->centerId !== null && app(PeopleAccess::class)->canSeeContacts($actor, $this->centerId);
        $title = $this->personId === null ? ($family ? __('people.new_in_family', ['code' => $family->code]) : __('people.new')) : __('people.edit_title');

        return view('livewire.people.editor', compact('family', 'profile', 'lists', 'receiver', 'candidates', 'contacts', 'title'))
            ->layout('components.layouts.hc', ['title' => $title]);
    }
}
