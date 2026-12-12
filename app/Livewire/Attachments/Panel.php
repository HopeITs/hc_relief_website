<?php

namespace App\Livewire\Attachments;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Schema v5: one attachments drawer per page. Each section shows <x-attachments.button owner=".." :id :center />,
 * which sends "attachments-open"; the central page sends "attachments-pick" to choose the record first.
 * Place once on a page: <livewire:attachments.panel />. Every read and write goes back through AttachmentStore,
 * which checks the capability of the record kind in its center, so a forged request gets the same checks.
 */
class Panel extends Component
{
    use WithFileUploads;

    public bool $open = false;

    public ?string $owner = null;

    public ?int $ownerId = null;

    public int $centerId = 0;

    public ?int $partnerId = null;

    /** Choosing the record (central page). */
    public bool $picking = false;

    public string $pickOwner = '';

    public string $pickTerm = '';

    /** @var array<int, mixed> */
    public array $uploads = [];

    /** @var array{category_id: mixed, title: string, note: string, document_date: string} */
    public array $form = ['category_id' => '', 'title' => '', 'note' => '', 'document_date' => ''];

    public ?int $editingId = null;

    /** @var array{category_id: mixed, title: string, note: string, document_date: string} */
    public array $edit = ['category_id' => '', 'title' => '', 'note' => '', 'document_date' => ''];

    private function store(): AttachmentStore
    {
        return app(AttachmentStore::class);
    }

    #[On('attachments-open')]
    public function openFor(string $owner, int $id, int $center, ?int $partner = null): void
    {
        $this->resetState();
        $this->store()->list(auth()->user(), $center, $owner, $id, $partner);
        [$this->owner, $this->ownerId, $this->centerId, $this->partnerId, $this->open] = [$owner, $id, $center, $partner, true];
    }

    #[On('attachments-pick')]
    public function pick(int $center, string $owner = ''): void
    {
        $this->resetState();
        $owners = $this->store()->manageableOwners(auth()->user(), $center);
        abort_if($owners === [], 403);
        [$this->centerId, $this->picking, $this->open] = [$center, true, true];
        $this->pickOwner = in_array($owner, $owners, true) ? $owner : $owners[0];
    }

    public function choose(int $id): void
    {
        abort_unless($this->picking && $this->store()->canManage(auth()->user(), $this->centerId, $this->pickOwner), 403);
        $center = $this->centerId; // openFor() checks that the record exists in this center
        $this->openFor($this->pickOwner, $id, $center);
    }

    public function close(): void
    {
        $this->resetState();
    }

    private function resetState(): void
    {
        $this->reset('open', 'owner', 'ownerId', 'partnerId', 'picking', 'pickOwner', 'pickTerm', 'uploads', 'form', 'editingId', 'edit');
        $this->resetValidation();
    }

    private function ready(): void
    {
        abort_unless($this->open && $this->owner !== null && $this->ownerId !== null, 404);
    }

    public function save(): void
    {
        $this->ready();
        $this->resetValidation();
        $this->validate(['uploads' => ['required', 'array', 'min:1', 'max:10']], [
            'uploads.required' => __('attachments.errors.required'), 'uploads.min' => __('attachments.errors.required'), 'uploads.max' => __('attachments.errors.too_many'),
        ]);
        $saved = 0;
        foreach (array_values($this->uploads) as $index => $file) {
            try {
                $this->store()->store(auth()->user(), $this->centerId, $this->owner, $this->ownerId, $file, $this->form, $this->partnerId);
                $saved++;
            } catch (ValidationException $exception) {
                $name = is_object($file) && method_exists($file, 'getClientOriginalName') ? $file->getClientOriginalName() : '#'.($index + 1);
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $this->addError($field === 'file' ? 'uploads.'.$index : 'form.'.$field, $field === 'file' ? $name.': '.$message : $message);
                    }
                }
                if (! array_key_exists('file', $exception->errors())) {
                    break; // the details are wrong for every file: say it once
                }
            }
        }
        $this->uploads = [];
        if ($saved > 0) {
            $this->reset('form');
            session()->flash('attachments_status', trans_choice('attachments.uploaded', $saved, ['count' => $saved]));
            $this->dispatch('attachments-changed');
        }
    }

    private function mine(int $id): object
    {
        $this->ready();
        $file = $this->store()->list(auth()->user(), $this->centerId, $this->owner, $this->ownerId, $this->partnerId)->firstWhere('id', $id);
        abort_if($file === null, 404);

        return $file;
    }

    public function startEdit(int $id): void
    {
        $file = $this->mine($id);
        $this->editingId = $id;
        $this->edit = ['category_id' => (string) ($file->category_id ?? ''), 'title' => (string) $file->title, 'note' => (string) $file->note, 'document_date' => (string) $file->document_date];
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'edit');
        $this->resetValidation();
    }

    public function update(): void
    {
        abort_if($this->editingId === null, 404);
        $this->mine($this->editingId);
        try {
            $this->store()->update(auth()->user(), $this->editingId, $this->edit);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('edit.'.$field, $messages[0]);
            }

            return;
        }
        $this->cancelEdit();
        session()->flash('attachments_status', __('attachments.updated'));
        $this->dispatch('attachments-changed');
    }

    public function delete(int $id): void
    {
        $this->mine($id);
        $this->store()->delete(auth()->user(), $id);
        session()->flash('attachments_status', __('attachments.deleted'));
        $this->dispatch('attachments-changed');
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $data = ['files' => collect(), 'canManage' => false, 'partners' => collect(), 'name' => null, 'categories' => collect(),
            'owners' => [], 'records' => collect(), 'centers' => collect(),
            'types' => implode(', ', array_map('strtoupper', array_unique(AttachmentStore::DOCUMENT_TYPES))), 'maxMb' => AttachmentStore::DOCUMENT_MAX_KB / 1024];
        if ($this->open && $this->picking) {
            $data['owners'] = $this->store()->manageableOwners($user, $this->centerId);
            abort_unless(in_array($this->pickOwner, $data['owners'], true), 403);
            $data['records'] = $this->store()->findRecords($user, $this->centerId, $this->pickOwner, $this->pickTerm);
            AccountAccess::forget();
        } elseif ($this->open && $this->owner !== null && $this->ownerId !== null) {
            $data['files'] = $this->store()->list($user, $this->centerId, $this->owner, $this->ownerId, $this->partnerId);
            $data['canManage'] = $this->store()->canManage($user, $this->centerId, $this->owner);
            $data['name'] = AttachmentStore::labels($this->owner, [$this->ownerId])[$this->ownerId] ?? '#'.$this->ownerId;
            $data['categories'] = $this->store()->categories($this->owner);
            if ($this->owner === 'distribution') {
                $data['partners'] = DB::table('distribution_partners as dp')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
                    ->leftJoin('partners as p', 'p.id', '=', 'pp.partner_id')->where('dp.distribution_id', $this->ownerId)->where('dp.center_id', $this->centerId)
                    ->select('dp.id')->selectRaw((app()->getLocale() === 'ar' ? 'COALESCE(p.name_ar, dp.title)' : 'COALESCE(p.name_en, p.name_ar, dp.title)').' as label')
                    ->pluck('label', 'id');
            }
        }

        return view('livewire.attachments.panel', $data);
    }
}
