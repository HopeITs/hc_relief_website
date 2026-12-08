<?php

namespace App\Livewire\Attachments;

use App\Services\AccountAccess;
use App\Services\Attachments\AttachmentStore;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * T05: one logo (partner or program), embeddable in the owner's form:
 * <livewire:attachments.logo owner="partner" :owner-id="$partner->id" :center-id="$partner->center_id" />
 * For a program, center-id is the center whose lookups.manage grant is used.
 */
class Logo extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $owner;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $centerId;

    public mixed $upload = null;

    public function mount(string $owner, int $ownerId, int $centerId): void
    {
        abort_unless(isset(AttachmentStore::LOGOS[$owner]), 404);
        $this->owner = $owner;
        $this->ownerId = $ownerId;
        $this->centerId = $centerId;
        $this->path();
    }

    private function path(): ?string
    {
        $definition = AttachmentStore::LOGOS[$this->owner];
        $row = DB::table($definition['table'])->where('id', $this->ownerId)
            ->when($definition['scoped'], fn ($q) => $q->where('center_id', $this->centerId)->whereNull('deleted_at'))->first(['logo_path']);
        abort_if($row === null, 404);
        if ($definition['scoped']) {
            AccountAccess::forget();
            abort_unless(app(AccountAccess::class)->check(auth()->user(), $this->centerId, $definition['view']), 403);
        }

        return $row->logo_path;
    }

    public function updatedUpload(): void
    {
        $this->resetValidation();
        app(AttachmentStore::class)->storeLogo(auth()->user(), $this->owner, $this->ownerId, $this->centerId, $this->upload);
        $this->upload = null;
        session()->flash('logo_status', __('attachments.logo_saved'));
    }

    public function remove(): void
    {
        app(AttachmentStore::class)->removeLogo(auth()->user(), $this->owner, $this->ownerId, $this->centerId);
        session()->flash('logo_status', __('attachments.logo_removed'));
    }

    public function render(): mixed
    {
        AccountAccess::forget();

        return view('livewire.attachments.logo', [
            'url' => AttachmentStore::logoUrl($this->owner, $this->ownerId, $this->path()),
            'canManage' => app(AccountAccess::class)->check(auth()->user(), $this->centerId, AttachmentStore::LOGOS[$this->owner]['manage']),
            'maxMb' => AttachmentStore::LOGO_MAX_KB / 1024,
        ]);
    }
}
