<?php

namespace App\Livewire\Complaints;

use App\Livewire\Concerns\KeepsOthersEdits;
use App\Services\Attachments\AttachmentStore;
use App\Services\Complaints\ComplaintService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** T23: one complaint: details, edit, status changes with the decision note, assignment, follow-up notes, timeline and attachments. Rules are in ComplaintService. */
class Show extends Component
{
    use KeepsOthersEdits;

    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $complaintId = 0;

    public bool $editing = false;

    public array $form = [];

    public string $note = '';

    public string $statusNote = '';

    public string $assignTo = '';

    public string $followUpOn = '';

    public function mount(int $center, int $complaint): void
    {
        $row = $this->service()->find(auth()->user(), $center, $complaint);
        $this->centerId = $center;
        $this->complaintId = $complaint;
        $this->assignTo = (string) ($row->assigned_to ?? '');
        $this->followUpOn = (string) $row->follow_up_on;
    }

    private function service(): ComplaintService
    {
        return app(ComplaintService::class);
    }

    public function edit(): void
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $this->complaintId, 'complaints.manage');
        abort_if($row->status === 'closed', 422);
        $this->form = $this->seen = $this->storedForm();
        $this->clashes = [];
        $this->resetValidation();
        $this->editing = true;
    }

    protected function storedForm(): array
    {
        $row = $this->service()->find(auth()->user(), $this->centerId, $this->complaintId, 'complaints.manage');

        return ['received_on' => (string) $row->received_on, 'description' => (string) $row->description, 'is_priority' => (bool) $row->is_priority, 'within_criteria' => $row->within_criteria, 'outcome' => (string) $row->outcome];
    }

    protected function typedForm(): array
    {
        return $this->form;
    }

    protected function putForm(array $form): void
    {
        $this->form = $form;
    }

    protected function editedRecord(): array
    {
        return ['locks' => ['complaints' => $this->complaintId], 'subject' => ['complaints', $this->complaintId]];
    }

    protected function clashLabel(string $path): string
    {
        return __('complaints.'.($path === 'is_priority' ? 'priority' : $path));
    }

    public function save(): void
    {
        $this->resetValidation();
        if (! $this->saveOver(fn () => $this->service()->update(auth()->user(), $this->centerId, $this->complaintId, $this->form))) {
            return;
        }
        $this->editing = false;
        session()->flash('complaints_status', __('complaints.saved'));
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->clashes = [];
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

    public function saveFollowUp(): void
    {
        $this->resetValidation();
        $this->service()->followUp(auth()->user(), $this->centerId, $this->complaintId, $this->followUpOn);
        session()->flash('complaints_status', __('complaints.follow_up_saved'));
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
            'clashRows' => $this->clashRows(), 'late' => $row->status !== 'closed' && $row->follow_up_on !== null && $row->follow_up_on < now()->toDateString(),
            'c' => $row, 'canManage' => $canManage, 'updates' => $service->updates($user, $this->centerId, $this->complaintId),
            'assignees' => $canManage ? $service->assignees($user, $this->centerId) : collect(),
            'next' => $canManage ? array_values(array_filter(ComplaintService::STATUSES, fn ($s) => in_array($s, ['new' => ['under_review', 'closed'], 'under_review' => ['closed'], 'closed' => ['under_review']][$row->status], true))) : [],
            'attachmentCount' => app(AttachmentStore::class)->counts($user, $this->centerId, 'complaint', [$this->complaintId])[$this->complaintId] ?? 0,
        ])->layout('components.layouts.hc', ['title' => __('complaints.title')]);
    }
}
