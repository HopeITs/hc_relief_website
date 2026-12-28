<?php

namespace App\Livewire\Accounts;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccessRoles;
use App\Services\Accounts\AccountManager;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use AsksFilters;
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    /** @var list<string>|string|int one center or several; always read through Multi */
    public $centerFilter = [];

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

    /** center id => partner ids, for the partner_staff role. */
    public array $partnerLinks = [];

    /** @var list<string> governorates and funders the account is limited to; both empty means all data */
    public array $scopeCities = [];

    public array $scopePrograms = [];

    /** @var array<int, list<string>> center id => a role of a joined choice that this account holds alone, so it can still be kept or removed */
    #[Locked]
    public array $alone = [];

    public bool $profileEditable = true;

    public function mount(): void
    {
        app(AccountManager::class)->query(auth()->user());
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $ar = app()->getLocale() === 'ar';

        return ['centerFilter' => ['model' => 'centerFilter', 'label' => __('accounts.centers'), 'chosen' => $this->centerFilter,
            'options' => app(AccountManager::class)->centers(auth()->user())->mapWithKeys(fn ($c) => [$c->id => $ar ? $c->name_ar : $c->name_en])->all()]];
    }

    protected function searchProperty(): ?string
    {
        return 'search';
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
        $this->reset(['editingId', 'name', 'username', 'email', 'password', 'password_confirmation', 'grants', 'partnerLinks', 'scopeCities', 'scopePrograms', 'alone', 'is_active', 'profileEditable']);
        foreach ($manager->centers(auth()->user()) as $center) {
            $this->grants[$center->id] = [];
            $this->partnerLinks[$center->id] = [];
        }
        $this->resetValidation();
        $this->showEditor = true;
    }

    public function edit(int $id): void
    {
        $data = app(AccountManager::class)->edit(auth()->user(), $id);
        $joined = array_merge(...array_values(AccessRoles::TOGETHER));
        foreach ($data['grants'] as $center => $roles) {
            $data['grants'][$center] = AccessRoles::choices($roles);
            $data['alone'][$center] = array_values(array_intersect($data['grants'][$center], $joined));
        }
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
        $account = app(AccountManager::class)->save(auth()->user(), $this->editingId, ['grants' => array_map(fn ($roles) => AccessRoles::stored((array) $roles), $this->grants)]
            + $this->only(['name', 'username', 'email', 'is_active', 'password', 'password_confirmation']) + ['partner_links' => $this->partnerLinks, 'scope_cities' => $this->scopeCities, 'scope_programs' => $this->scopePrograms]);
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
        $chosen = Multi::ids($this->centerFilter);
        if ($chosen !== []) {
            abort_unless(array_diff($chosen, array_map('intval', $ids)) === [], 403);
            $query->whereHas('accountCenterRoles', fn ($q) => $q->whereIn('center_id', $chosen)->whereNull('revoked_at'));
        }
        $accounts = $query->with(['accountCenterRoles' => fn ($q) => $q->whereIn('center_id', $ids)->whereNull('revoked_at')->with('center')])->orderBy('username')->paginate(15);

        $names = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $scopes = DB::table('account_data_scopes as s')->leftJoin('cities as c', 'c.id', '=', 's.city_id')->leftJoin('programs as p', 'p.id', '=', 's.program_id')
            ->whereIn('s.account_id', $accounts->pluck('id'))->orderBy('s.id')->selectRaw("s.account_id, COALESCE(c.$names, c.name_ar, p.code) as name")->get()->groupBy('account_id');

        return view('livewire.accounts.index', ['scopes' => $scopes, 'cities' => DB::table('cities')->orderBy('id')->get(), 'programs' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(),
            'fields' => $this->askFields(), 'accounts' => $accounts, 'centers' => $centers, 'partnersByCenter' => DB::table('partners')->whereIn('center_id', $centers->pluck('id'))->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'center_id', 'name_ar', 'name_en'])->groupBy('center_id'), 'roles' => AccessRoles::choices(array_keys(AccessRoles::ROLES))])
            ->layout('components.layouts.hc', ['title' => __('accounts.title')]);
    }
}
