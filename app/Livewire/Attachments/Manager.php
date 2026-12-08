<?php

namespace App\Livewire\Attachments;

use App\Services\Attachments\AttachmentStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * T05: the files of one distribution (or one partner of it), embeddable in any page:
 * <livewire:attachments.manager :center-id="$center" :distribution-id="$id" :distribution-partner-id="$partner" />
 * Every read and write goes back through AttachmentStore, so a forged request gets the same checks.
 */
class Manager extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $centerId;

    #[Locked]
    public int $distributionId;

    #[Locked]
    public ?int $distributionPartnerId = null;

    /** @var array<int, mixed> */
    public array $uploads = [];

    public function mount(int $centerId, int $distributionId, ?int $distributionPartnerId = null): void
    {
        $this->centerId = $centerId;
        $this->distributionId = $distributionId;
        $this->distributionPartnerId = $distributionPartnerId;
        $this->store()->list(auth()->user(), $centerId, $distributionId, $distributionPartnerId);
    }

    private function store(): AttachmentStore
    {
        return app(AttachmentStore::class);
    }

    public function save(): void
    {
        $this->resetValidation();
        $this->validate(['uploads' => ['required', 'array', 'min:1', 'max:10']], [
            'uploads.required' => __('attachments.errors.required'), 'uploads.min' => __('attachments.errors.required'), 'uploads.max' => __('attachments.errors.too_many'),
        ]);
        $saved = 0;
        foreach (array_values($this->uploads) as $index => $file) {
            try {
                $this->store()->store(auth()->user(), $this->centerId, $this->distributionId, $this->distributionPartnerId, $file);
                $saved++;
            } catch (ValidationException $exception) {
                $name = is_object($file) && method_exists($file, 'getClientOriginalName') ? $file->getClientOriginalName() : '#'.($index + 1);
                foreach ($exception->errors() as $messages) {
                    foreach ($messages as $message) {
                        $this->addError('uploads.'.$index, $name.': '.$message);
                    }
                }
            }
        }
        $this->uploads = [];
        if ($saved > 0) {
            session()->flash('attachments_status', trans_choice('attachments.uploaded', $saved, ['count' => $saved]));
        }
    }

    public function delete(int $id): void
    {
        abort_unless($this->store()->list(auth()->user(), $this->centerId, $this->distributionId, $this->distributionPartnerId)->contains('id', $id), 404);
        $this->store()->delete(auth()->user(), $id);
        session()->flash('attachments_status', __('attachments.deleted'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $partners = DB::table('distribution_partners as dp')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->join('partners as p', 'p.id', '=', 'pp.partner_id')->where('dp.distribution_id', $this->distributionId)->where('dp.center_id', $this->centerId)
            ->pluck(app()->getLocale() === 'ar' ? 'p.name_ar' : DB::raw('COALESCE(p.name_en, p.name_ar)'), 'dp.id');

        return view('livewire.attachments.manager', [
            'files' => $this->store()->list($user, $this->centerId, $this->distributionId, $this->distributionPartnerId),
            'canManage' => $this->store()->canManage($user, $this->centerId),
            'partners' => $partners,
            'types' => implode(', ', array_map('strtoupper', array_unique(AttachmentStore::DOCUMENT_TYPES))),
            'maxMb' => AttachmentStore::DOCUMENT_MAX_KB / 1024,
        ]);
    }
}
