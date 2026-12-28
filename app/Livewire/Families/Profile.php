<?php

namespace App\Livewire\Families;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Families\FamilyCohabitations;
use App\Services\Families\FamilyFlags;
use App\Services\Families\FamilyService;
use App\Services\FamilyCards\FamilyCards;
use App\Services\FamilyScreens\Workspace;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\VisitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Profile extends Component
{
    use WithPagination;

    #[Locked]
    public int $centerId;

    #[Locked]
    public int $familyId;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    public array $flagStates = [];

    public array $flagNotes = [];

    public string $relatedSearch = '';

    public int $otherFamily = 0;

    public string $cohabitationNote = '';

    public function mount(int $center, int $family): void
    {
        $this->centerId = $center;
        $this->familyId = $family;
        $this->loadFlags();
    }

    private function profile(): array
    {
        return app(FamilyService::class)->profile(auth()->user(), $this->centerId, $this->familyId);
    }

    private function loadFlags(): void
    {
        $flags = collect($this->profile()['flags'])->keyBy('flag');
        foreach (FamilyFlags::FLAGS as $flag) {
            $this->flagStates[$flag] = (bool) ($flags[$flag]['is_on'] ?? false);
            $this->flagNotes[$flag] = $flags[$flag]['note'] ?? '';
        }
    }

    public function selectTab(string $tab): void
    {
        $this->profile();
        abort_unless(in_array($tab, app(Workspace::class)->tabs(auth()->user(), $this->centerId), true), 403);
        $this->tab = $tab;
        $this->resetPage('tabPage');
        $this->resetPage();
    }

    /** Opens the family questionnaire on today's M&E visit, recording the visit first when there is none. */
    public function startSurvey(): void
    {
        $this->profile();
        $visits = app(VisitService::class);
        $visits->authorize(auth()->user(), $this->centerId, 'visits.manage');
        $me = collect($visits->lookups(auth()->user(), $this->centerId)['types'])->firstWhere('code', 'me');
        abort_if($me === null, 409);
        $mine = DB::table('visits')->where('center_id', $this->centerId)->where('family_id', $this->familyId)->where('visit_type_id', $me['id'])->whereNull('deleted_at');
        $today = now()->format('Y-m-d');
        $id = (clone $mine)->where('state', 'done')->where('visited_on', $today)->max('id');
        if ($id === null) {
            $round = (clone $mine)->max('me_round');
            $id = $visits->save(auth()->user(), $this->centerId, null, ['family_id' => $this->familyId, 'visit_type_id' => (string) $me['id'], 'name' => '',
                'me_round' => (string) min(max(VisitService::ME_ROUNDS), $round === null ? 0 : $round + 1), 'state' => 'done',
                'scheduled_on' => $today, 'scheduled_time' => '', 'visited_on' => $today, 'cancel_reason' => '', 'story' => '',
                'visitor_1' => '', 'visitor_2' => '', 'other_visitors' => '', 'link_1' => '', 'link_2' => '', 'link_3' => '']);
        }
        $this->redirectRoute('visits.show', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'visit' => $id, 'tab' => 'family']);
    }

    public function saveFlag(string $flag): void
    {
        $this->profile();
        abort_unless(in_array($flag, FamilyFlags::FLAGS, true), 422);
        try {
            app(FamilyFlags::class)->set(auth()->user(), $this->centerId, $this->familyId, ['flag' => $flag, 'is_on' => $this->flagStates[$flag] ?? null, 'note' => $this->flagNotes[$flag] ?? null]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['flag_'.$flag => $e->validator->errors()->first()]);
        }
        $this->loadFlags();
        session()->flash('family_saved', __('family-ui.flag_saved'));
    }

    public function linkFamily(): void
    {
        $this->profile();
        $this->validate(['otherFamily' => ['required', 'integer', 'min:1']], ['otherFamily.min' => __('family-ui.choose_family')]);
        app(FamilyCohabitations::class)->set(auth()->user(), $this->centerId, $this->familyId, $this->otherFamily, ['is_on' => true, 'note' => $this->cohabitationNote]);
        $this->reset(['otherFamily', 'relatedSearch', 'cohabitationNote']);
        session()->flash('family_saved', __('family-ui.link_saved'));
    }

    public function unlinkFamily(int $other): void
    {
        $this->profile();
        app(FamilyCohabitations::class)->set(auth()->user(), $this->centerId, $this->familyId, $other, ['is_on' => false]);
        session()->flash('family_saved', __('family-ui.link_removed'));
    }

    /** The attachments drawer added or removed a file: refresh the count on the button. */
    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render()
    {
        $profile = $this->profile();
        $workspace = app(Workspace::class);
        $tabs = $workspace->tabs(auth()->user(), $this->centerId);
        abort_unless(in_array($this->tab, $tabs, true), 403);
        $canManage = app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'families.manage');
        $rows = in_array($this->tab, ['overview', 'history', 'funding', 'forms'], true) ? null : $workspace->rows(auth()->user(), $this->centerId, $this->familyId, $this->tab);
        $history = $this->tab === 'history' ? app(FamilyFlags::class)->history(auth()->user(), $this->centerId, $this->familyId) : null;
        $candidates = $canManage && $this->tab === 'overview' ? $workspace->candidates(auth()->user(), $this->centerId, $this->familyId, $this->relatedSearch) : [];
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $labels = ['denomination_id' => DB::table('denominations')->where('id', $profile['family']['denomination_id'])->value($name),
            'area_id' => DB::table('areas')->where('center_id', $this->centerId)->where('id', $profile['family']['area_id'])->value($name)];
        $actors = $history ? DB::table('accounts')->whereIn('id', collect($history->items())->pluck('account_id')->filter())->pluck('name', 'id')->all() : [];

        $attachmentCount = app(AttachmentStore::class)->counts(auth()->user(), $this->centerId, 'family', [$this->familyId])[$this->familyId] ?? 0;
        $canCard = app(FamilyCards::class)->eligible($this->centerId, $this->familyId);
        $access = app(AccountAccess::class);
        $canSurveys = $this->tab === 'overview' && $access->check(auth()->user(), $this->centerId, 'visits.view');
        $survey = $canSurveys ? app(FamilySurvey::class)->latest(auth()->user(), $this->centerId, $this->familyId) : null;
        $canFill = $canSurveys && $access->check(auth()->user(), $this->centerId, 'visits.manage');
        $canAddMember = $this->tab === 'overview' && $access->check(auth()->user(), $this->centerId, 'people.manage');

        return view('livewire.families.profile', compact('profile', 'tabs', 'canManage', 'rows', 'history', 'candidates', 'labels', 'actors', 'attachmentCount', 'canCard', 'canSurveys', 'survey', 'canFill', 'canAddMember') + ['canAddPerson' => $this->tab === 'people' && app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'people.manage'),
            'canAddVisit' => $this->tab === 'visits' && app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'visits.manage'),
            'canAddComplaint' => $this->tab === 'complaints' && app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'complaints.manage')])
            ->layout('components.layouts.hc', ['title' => __('family-ui.file').' · '.($profile['family']['full_code'] ?? $profile['family']['code'])]);
    }
}
