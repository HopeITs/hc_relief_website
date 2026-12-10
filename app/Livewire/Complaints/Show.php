<?php

namespace App\Livewire\Complaints;

use App\Services\Attachments\AttachmentStore;
use App\Services\Complaints\ComplaintService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** T23: one complaint: details, edit, status changes with the decision note, assignment, follow-up notes, timeline and attachments. Rules are in ComplaintService. */
class Show extends Component
{
    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $complaintId = 0;

    public bool $editing = false;

    public array $form = [];

    public string $note = '';

    public string $statusNote = '';

    public string $assignTo = '';

    public function mount(int $center, int $complaint): void
    {
        $row = $this->service()->find(auth()->user(), $center, $complaint);
        $this->centerId = $center;
        $this->complaintId = $complaint;
        $this->assignTo = (string) ($row->assigned_to ?? '');
    }

    private function service(): ComplaintService
    {
        return app(ComplaintService::class);
    }

    public function edit(): void
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $this->complaintId, 'complaints.manage');
        abort_if($row->status === 'closed', 422);
        $this->form = ['received_on' => (string) $row->received_on, 'description' => (string) $row->description, 'is_priority' => (bool) $row->is_priority, 'within_criteria' => $row->within_criteria, 'outcome' => (string) $row->outcome];
        $this->resetValidation();
        $this->editing = true;
    }

    public function save(): void
    {
        $this->resetValidation();
        $this->service()->update(auth()->user(), $this->centerId, $this->complaintId, $this->form);
        $this->editing = false;
        session()->flash('complaints_status', __('complaints.saved'));
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->resetValidation();
    }

    public function changeStatus(string $status): void
    {
        $this->resetValidation();
        $this->service()->transition(auth()->user(), $this->centerId, $this->complaintId, $status, $this->statusNote);
        $this->statusNote = '';
        session()->flash('complaints_status', __('complaints.status_changed'));
    }

    public function addNote(): void
    {
        $this->resetValidation();
        $this->service()->addNote(auth()->user(), $this->centerId, $this->complaintId, $this->note);
        $this->note = '';
    }

    public function assign(): void
    {
        $this->resetValidation();
        $this->service()->assign(auth()->user(), $this->centerId, $this->complaintId, $this->assignTo);
        session()->flash('complaints_status', __('complaints.assigned'));
    }

    #[On('attachments-changed')]
    public function attachmentsChanged(): void {}

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();
        $row = $service->find($user, $this->centerId, $this->complaintId);
        $canManage = $service->can($user, $this->centerId);

        return view('livewire.complaints.show', [
            'c' => $row, 'canManage' => $canManage, 'updates' => $service->updates($user, $this->centerId, $this->complaintId),
            'assignees' => $canManage ? $service->assignees($user, $this->centerId) : collect(),
            'next' => $canManage ? array_values(array_filter(ComplaintService::STATUSES, fn ($s) => in_array($s, ['new' => ['under_review', 'closed'], 'under_review' => ['closed'], 'closed' => ['under_review']][$row->status], true))) : [],
            'attachmentCount' => app(AttachmentStore::class)->counts($user, $this->centerId, 'complaint', [$this->complaintId])[$this->complaintId] ?? 0,
        ])->layout('components.layouts.hc', ['title' => __('complaints.title')]);
    }
}
