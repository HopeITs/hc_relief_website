<?php

namespace App\Livewire\Families;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Families\FamilyCohabitations;
use App\Services\Families\FamilyFlags;
use App\Services\Families\FamilyService;
use App\Services\FamilyCards\FamilyCards;
use App\Services\FamilyScreens\Workspace;
use App\Services\Funding\FamilyFunding;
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

    /** The section an address asks for (?tab=visits); every section is on the page, so the browser only moves to it. */
    #[Url(except: 'overview')]
    public string $tab = 'overview';

    /** The open window: a follow-up flag, "link", or none. */
    #[Locked]
    public string $window = '';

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

    public function editFlag(string $flag): void
    {
        $this->manage();
        abort_unless(in_array($flag, FamilyFlags::FLAGS, true), 422);
        $this->loadFlags();
        $this->window = $flag;
    }

    public function openLink(): void
    {
        $this->manage();
        $this->window = 'link';
    }

    public function close(): void
    {
        $this->window = '';
        $this->resetValidation();
        $this->reset(['otherFamily', 'relatedSearch', 'cohabitationNote']);
        $this->loadFlags();
    }

    private function manage(): void
    {
        $this->profile();
        abort_unless(app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'families.manage'), 403);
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
        $this->close();
        session()->flash('family_saved', __('family-ui.flag_saved'));
    }

    public function linkFamily(): void
    {
        $this->profile();
        $this->validate(['otherFamily' => ['required', 'integer', 'min:1']], ['otherFamily.min' => __('family-ui.choose_family')]);
        app(FamilyCohabitations::class)->set(auth()->user(), $this->centerId, $this->familyId, $this->otherFamily, ['is_on' => true, 'note' => $this->cohabitationNote]);
        $this->close();
        session()->flash('family_saved', __('family-ui.link_saved'));
    }

    public function unlinkFamily(int $other): void
    {
        $this->profile();
        app(FamilyCohabitations::class)->set(auth()->user(), $this->centerId, $this->familyId, $other, ['is_on' => false]);
        session()->flash('family_saved', __('family-ui.link_removed'));
    }

    /** A file was added or removed, or the funding changed: refresh what the head of the page says. */
    #[On('attachments-changed')]
    #[On('funding-changed')]
    public function attachmentsChanged(): void {}

    public function render()
    {
        $actor = auth()->user();
        $profile = $this->profile();
        $workspace = app(Workspace::class);
        $sections = $workspace->tabs($actor, $this->centerId);
        $rows = [];
        foreach (array_intersect(['people', 'visits', 'payouts', 'complaints'], $sections) as $section) {
            $rows[$section] = $workspace->rows($actor, $this->centerId, $this->familyId, $section);
        }
        $access = app(AccountAccess::class);
        $may = fn (string $capability) => $access->check($actor, $this->centerId, $capability);
        $can = ['manage' => $may('families.manage'), 'fill' => $may('visits.view') && $may('visits.manage'), 'visits' => $may('visits.manage'),
            'people' => $may('people.manage'), 'complaints' => $may('complaints.manage'), 'card' => app(FamilyCards::class)->eligible($this->centerId, $this->familyId)];
        $history = app(FamilyFlags::class)->history($actor, $this->centerId, $this->familyId);
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $family = $profile['family'];
        $accounts = collect($history->items())->pluck('account_id')->merge(collect($profile['flags'])->pluck('set_by_account_id'))->filter()->unique();

        return view('livewire.families.profile', [
            'profile' => $profile, 'family' => $family, 'sections' => $sections, 'rows' => $rows, 'can' => $can, 'history' => $history,
            'candidates' => $can['manage'] && $this->window === 'link' ? $workspace->candidates($actor, $this->centerId, $this->familyId, $this->relatedSearch) : [],
            'labels' => ['denomination_id' => DB::table('denominations')->where('id', $family['denomination_id'])->value($name),
                'city_id' => DB::table('cities')->where('id', $family['city_id'])->value($name),
                'area_id' => DB::table('areas')->where('center_id', $this->centerId)->where('id', $family['area_id'])->value($name)],
            'actors' => DB::table('accounts')->whereIn('id', $accounts)->pluck('name', 'id')->all(),
            'funding' => app(FamilyFunding::class)->overview($actor, $this->centerId, $this->familyId)['active'],
            'membersCount' => isset($rows['people']) ? DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.center_id', $this->centerId)
                ->where('m.family_id', $this->familyId)->whereNull('m.left_on')->whereNull('m.deleted_at')->whereNull('p.deleted_at')->count() : null,
            'attachmentCount' => app(AttachmentStore::class)->counts($actor, $this->centerId, 'family', [$this->familyId])[$this->familyId] ?? 0,
        ])->layout('components.layouts.hc', ['title' => __('family-ui.file').' · '.($family['full_code'] ?? $family['code'])]);
    }
}
