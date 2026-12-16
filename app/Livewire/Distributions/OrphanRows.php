<?php

namespace App\Livewire\Distributions;

use App\Services\AccountAccess;
use App\Services\Payouts\OrphanRows as Service;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Payout rows that came from the desktop without a family: the team fills the family code in (here or from a file). */
class OrphanRows extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: '')]
    public string $year = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var array<int, string> row id => family code typed */
    public array $codes = [];

    public $upload = null;

    public ?string $message = null;

    /** @var list<string> */
    public array $problems = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        app(Service::class)->totals(auth()->user(), $this->centerId);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['year', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function save(int $rowId): void
    {
        $this->message = null;
        $this->problems = [];
        try {
            app(Service::class)->assign(auth()->user(), $this->centerId, $rowId, (string) ($this->codes[$rowId] ?? ''));
            unset($this->codes[$rowId]);
            $this->message = __('orphans.saved');
        } catch (ValidationException $e) {
            $this->problems = collect($e->errors())->flatten()->all();
        }
    }

    public function import(): void
    {
        $this->message = null;
        $this->problems = [];
        $this->validate(['upload' => ['required', 'file', 'max:4096', 'extensions:csv,txt']]);
        try {
            $r = app(Service::class)->import(auth()->user(), $this->centerId, $this->upload->getRealPath());
            $this->message = __('orphans.imported', ['n' => $r['done']]);
            $this->problems = array_slice($r['errors'], 0, 30);
        } catch (ValidationException $e) {
            $this->problems = collect($e->errors())->flatten()->all();
        }
        $this->reset('upload');
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $svc = app(Service::class);

        return view('livewire.distributions.orphan-rows', [
            'totals' => $svc->totals($user, $this->centerId),
            'rows' => $svc->page($user, $this->centerId, $this->year === '' ? null : (int) $this->year, $this->search),
            'years' => $svc->years($this->centerId),
            'canManage' => app(AccountAccess::class)->check($user, $this->centerId, 'distributions.manage'),
        ])->layout('components.layouts.hc', ['title' => __('orphans.title')]);
    }
}
