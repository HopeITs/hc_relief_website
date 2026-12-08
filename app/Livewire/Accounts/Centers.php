<?php

namespace App\Livewire\Accounts;

use App\Services\Accounts\AccountManager;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Centers extends Component
{
    #[Locked]
    public ?int $editingId = null;

    public bool $showEditor = false;

    public string $code = '';

    public string $name_ar = '';

    public string $name_en = '';

    public bool $is_active = true;

    public function mount(): void
    {
        app(AccountManager::class)->query(auth()->user());
    }

    public function create(): void
    {
        app(AccountManager::class)->query(auth()->user());
        $this->reset(['editingId', 'code', 'name_ar', 'name_en', 'is_active']);
        $this->resetValidation();
        $this->showEditor = true;
    }

    public function edit(int $id): void
    {
        $center = app(AccountManager::class)->centers(auth()->user(), true)->firstWhere('id', $id);
        abort_unless($center, 404);
        $this->editingId = $id;
        $this->code = $center->code;
        $this->name_ar = $center->name_ar;
        $this->name_en = $center->name_en;
        $this->is_active = (bool) $center->is_active;
        $this->resetValidation();
        $this->showEditor = true;
    }

    public function save(): void
    {
        app(AccountManager::class)->saveCenter(auth()->user(), $this->editingId, $this->only(['code', 'name_ar', 'name_en', 'is_active']));
        $this->showEditor = false;
        session()->flash('accounts_saved', __('accounts.center_saved'));
    }

    public function cancel(): void
    {
        $this->showEditor = false;
        $this->resetValidation();
    }

    public function render()
    {
        $manager = app(AccountManager::class);
        $manager->query(auth()->user());
        $centers = $manager->centers(auth()->user(), true);
        $counts = DB::table('account_center_roles')->whereIn('center_id', $centers->pluck('id'))->whereNull('revoked_at')->selectRaw('center_id, COUNT(DISTINCT account_id) AS total')->groupBy('center_id')->pluck('total', 'center_id');

        return view('livewire.accounts.centers', compact('centers', 'counts'))->layout('components.layouts.hc', ['title' => __('accounts.centers')]);
    }
}
