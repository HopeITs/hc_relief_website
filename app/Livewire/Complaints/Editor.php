<?php

namespace App\Livewire\Complaints;

use App\Services\Complaints\ComplaintService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** T23: a new complaint for one family. "Within criteria" starts from the eligibility suggestion and staff may change it. */
class Editor extends Component
{
    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $familyId = 0;

    public array $form = [];

    public string $suggestion = 'not_studied';

    public function mount(int $center, int $family): void
    {
        $service = app(ComplaintService::class);
        abort_unless($service->can(auth()->user(), $center), 403);
        abort_unless(DB::table('families')->where('id', $family)->where('center_id', $center)->whereNull('deleted_at')->exists(), 404);
        $this->centerId = $center;
        $this->familyId = $family;
        $this->suggestion = $service->suggest(auth()->user(), $center, $family);
        $this->form = ['received_on' => now()->toDateString(), 'description' => '', 'is_priority' => false, 'within_criteria' => $this->suggestion, 'assigned_to' => '', 'follow_up_on' => ''];
    }

    public function save(): mixed
    {
        $id = app(ComplaintService::class)->create(auth()->user(), $this->centerId, $this->form + ['family_id' => $this->familyId]);
        session()->flash('complaints_status', __('complaints.created'));

        return $this->redirect(route('complaints.show', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'complaint' => $id]));
    }

    public function render(): mixed
    {
        $service = app(ComplaintService::class);

        return view('livewire.complaints.editor', [
            'familyCode' => DB::table('families')->where('id', $this->familyId)->value('code'),
            'assignees' => $service->assignees(auth()->user(), $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('complaints.new')]);
    }
}
