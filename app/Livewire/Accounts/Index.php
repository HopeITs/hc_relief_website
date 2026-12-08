<?php

namespace App\Livewire\Accounts;

use App\Services\AccessRoles;
use App\Services\Accounts\AccountManager;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public int $centerFilter = 0;

    #[Locked]
    public ?int $editingId = null;

    public bool $showEditor = false;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public bool $is_active = true;

    public string $password = '';

    public string $password_confirmation = '';

    public array $grants = [];

    public bool $profileEditable = true;

    public function mount(): void
    {
        app(AccountManager::class)->query(auth()->user());
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'status', 'centerFilter'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $manager = app(AccountManager::class);
        $manager->query(auth()->user());
        $this->reset(['editingId', 'name', 'username', 'email', 'password', 'password_confirmation', 'grants', 'is_active', 'profileEditable']);
        foreach ($manager->centers(auth()->user()) as $center) {
            $this->grants[$center->id] = [];
        }
        $this->resetValidation();
        $this->showEditor = true;
    }

    public function edit(int $id): void
    {
        $data = app(AccountManager::class)->edit(auth()->user(), $id);
        $this->fill($data);
        $this->editingId = $id;
        $this->reset(['password', 'password_confirmation']);
        $this->resetValidation();
        $this->showEditor = true;
    }

    public function cancel(): void
    {
        $this->reset(['password', 'password_confirmation', 'showEditor']);
        $this->resetValidation();
    }

    public function save(): void
    {
        $credentialsChanged = $this->password !== '';
        $account = app(AccountManager::class)->save(auth()->user(), $this->editingId, $this->only(['name', 'username', 'email', 'is_active', 'password', 'password_confirmation', 'grants']));
        $this->cancel();
        session()->flash('accounts_saved', __('accounts.saved'));
        if ($account->id === auth()->id()) {
            if (! $account->is_active || $credentialsChanged) {
                Auth::logout();
                session()->invalidate();
                session()->regenerateToken();
                $this->redirectRoute('auth.login', ['locale' => app()->getLocale()]);
            } elseif (app(AccountManager::class)->centers($account)->isEmpty()) {
                $this->redirectRoute('home', ['locale' => app()->getLocale()]);
            }
        }
    }

    public function render()
    {
        $manager = app(AccountManager::class);
        $centers = $manager->centers(auth()->user());
        $ids = $centers->pluck('id')->all();
        $query = $manager->query(auth()->user());
        $search = mb_substr(trim($this->search), 0, 100);
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('username', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
        }
        if (in_array($this->status, ['active', 'inactive'], true)) {
            $query->where('is_active', $this->status === 'active');
        }
        if ($this->centerFilter !== 0) {
            abort_unless(in_array($this->centerFilter, array_map('intval', $ids), true), 403);
            $query->whereHas('accountCenterRoles', fn ($q) => $q->where('center_id', $this->centerFilter)->whereNull('revoked_at'));
        }
        $accounts = $query->with(['accountCenterRoles' => fn ($q) => $q->whereIn('center_id', $ids)->whereNull('revoked_at')->with('center')])->orderBy('username')->paginate(15);

        return view('livewire.accounts.index', ['accounts' => $accounts, 'centers' => $centers, 'roles' => array_keys(AccessRoles::ROLES)])
            ->layout('components.layouts.hc', ['title' => __('accounts.title')]);
    }
}
