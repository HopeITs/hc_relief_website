<?php

namespace App\Livewire\Visits;

use App\Services\Families\FamilyAccess;
use App\Services\Visits\VisitService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Schedule a visit for a family, or edit one: type, M&E round, state and dates, volunteers, links and story. */
class Editor extends Component
{
    #[Locked]
    public ?int $visitId = null;

    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $familyId = 0;

    public array $form = [];

    public function mount(int $center, ?int $family = null, ?int $visit = null): void
    {
        $service = app(VisitService::class);
        $this->centerId = $center;
        if ($visit !== null) {
            $this->visitId = $visit;
            $this->form = $service->form(auth()->user(), $center, $visit);
            $this->familyId = $this->form['family_id'];
            $service->lookups(auth()->user(), $center, $service->find(auth()->user(), $center, $visit, 'visits.manage'));
        } else {
            abort_if($family === null, 404);
            $service->authorize(auth()->user(), $center, 'visits.manage');
            app(FamilyAccess::class)->find(auth()->user(), $center, $family);
            $this->familyId = $family;
            $types = $service->lookups(auth()->user(), $center)['types'];
            $me = collect($types)->firstWhere('code', 'me');
            $next = DB::table('visits')->where('center_id', $center)->where('family_id', $family)->where('visit_type_id', $me['id'] ?? 0)->whereNull('deleted_at')->max('me_round');
            $this->form = ['family_id' => $family, 'visit_type_id' => (string) ($me['id'] ?? ($types[0]['id'] ?? '')), 'name' => '',
                'me_round' => (string) min(max(VisitService::ME_ROUNDS), $next === null ? 0 : $next + 1), 'state' => 'scheduled',
                'scheduled_on' => now()->format('Y-m-d'), 'scheduled_time' => '', 'visited_on' => '', 'cancel_reason' => '', 'story' => '',
                'visitor_1' => '', 'visitor_2' => '', 'other_visitors' => '', 'link_1' => '', 'link_2' => '', 'link_3' => ''];
        }
    }

    public function updatedFormState(string $state): void
    {
        if ($state === 'done' && $this->form['visited_on'] === '') {
            $this->form['visited_on'] = now()->format('Y-m-d');
        }
        if ($state !== 'done') {
            $this->form['visited_on'] = '';
        }
        $this->resetValidation();
    }

    public function save(): void
    {
        $id = app(VisitService::class)->save(auth()->user(), $this->centerId, $this->visitId, $this->form);
        session()->flash('visit_saved', __('visits.saved'));
        $this->redirectRoute('visits.show', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'visit' => $id]);
    }

    public function render()
    {
        $service = app(VisitService::class);
        $lookups = $service->lookups(auth()->user(), $this->centerId, $this->visitId ? $service->find(auth()->user(), $this->centerId, $this->visitId) : null);
        $type = collect($lookups['types'])->firstWhere('id', (int) $this->form['visit_type_id']);
        $family = DB::table('families')->where('center_id', $this->centerId)->where('id', $this->familyId)->value('code');
        $rounds = VisitService::ME_ROUNDS;
        if ($this->form['me_round'] !== '' && ! in_array((int) $this->form['me_round'], $rounds, true)) {
            $rounds[] = (int) $this->form['me_round'];
        }

        return view('livewire.visits.editor', ['lookups' => $lookups, 'isMe' => ($type['code'] ?? null) === 'me', 'familyCode' => $family, 'rounds' => $rounds])
            ->layout('components.layouts.hc', ['title' => __($this->visitId ? 'visits.edit' : 'visits.create')]);
    }
}
