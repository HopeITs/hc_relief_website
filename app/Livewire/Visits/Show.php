<?php

namespace App\Livewire\Visits;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\FixedLine;
use App\Services\Visits\VisitService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $visitId = 0;

    #[Url(except: 'details')]
    public string $tab = 'details';

    public function mount(int $center, int $visit): void
    {
        $this->centerId = $center;
        $this->visitId = $visit;
        app(VisitService::class)->find(auth()->user(), $center, $visit);
    }

    /** The attachments drawer added or removed a file: refresh the count on the button. */
    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function delete(): void
    {
        $family = app(VisitService::class)->find(auth()->user(), $this->centerId, $this->visitId, 'visits.delete')->family_id;
        app(VisitService::class)->delete(auth()->user(), $this->centerId, $this->visitId);
        session()->flash('family_saved', __('visits.deleted'));
        $this->redirectRoute('families.show', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'family' => $family, 'tab' => 'visits']);
    }

    public function render()
    {
        $profile = app(VisitService::class)->profile(auth()->user(), $this->centerId, $this->visitId);
        $access = app(AccountAccess::class);
        $survey = app(FamilySurvey::class);
        $hasSurvey = ($profile['type']['code'] ?? null) === 'me' || $survey->answered($survey->load(auth()->user(), $this->centerId, $this->visitId))
            || DB::table('person_visit_records')->where('center_id', $this->centerId)->where('visit_id', $this->visitId)->whereNull('deleted_at')->exists();
        $answers = $this->tab === 'details' && $hasSurvey ? $survey->summary($survey->load(auth()->user(), $this->centerId, $this->visitId)) : [];
        if (! $hasSurvey) {
            $this->tab = 'details';
        }

        return view('livewire.visits.show', ['profile' => $profile, 'hasSurvey' => $hasSurvey, 'answers' => $answers,
            'canManage' => $access->check(auth()->user(), $this->centerId, 'visits.manage'),
            'canDelete' => $access->check(auth()->user(), $this->centerId, 'visits.delete'),
            'fixed' => app(FixedLine::class)->family(auth()->user(), $this->centerId, (int) $profile['visit']['family_id']),
            'attachmentCount' => app(AttachmentStore::class)->counts(auth()->user(), $this->centerId, 'visit', [$this->visitId])[$this->visitId] ?? 0])
            ->layout('components.layouts.hc', ['title' => __('visits.visit').' · '.($profile['family']['code'] ?? '')]);
    }
}
