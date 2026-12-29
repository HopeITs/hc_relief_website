<?php

namespace App\Livewire\Complaints;

use App\Livewire\Concerns\WithTable;
use App\Services\AccountAccess;
use App\Services\Complaints\ComplaintService;
use App\Support\DataScope;
use App\Support\FamilyCodes;
use App\Support\TableTools\TableQuery;
use App\Tables\ComplaintsTable;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** T23: the complaints list with a tab and a counter per status, a "mine" filter and a quick start from a family code. Rules are in ComplaintService. */
class Index extends Component
{
    use WithTable;

    public int $startCenter = 0;

    public string $startCode = '';

    /** The window of a new complaint is open. */
    #[Locked]
    public bool $adding = false;

    public function mount(): void
    {
        abort_if(app(TableQuery::class)->centers(auth()->user(), app(ComplaintsTable::class)) === [], 403);
        $this->startCenter = (int) app(AccountAccess::class)->centers(auth()->user(), 'complaints.manage')->first()?->id;
    }

    protected function tableDefinition(): string
    {
        return ComplaintsTable::class;
    }

    public function showStatus(string $status): void
    {
        abort_unless($status === '' || in_array($status, ComplaintService::STATUSES, true), 422);
        $status === '' ? $this->reset('filters') : $this->filters = ['status' => $status] + array_diff_key($this->filters, ['status' => 1]);
        $this->resetPage();
    }

    public function openNew(): void
    {
        abort_unless(app(ComplaintService::class)->can(auth()->user(), $this->startCenter), 403);
        $this->resetErrorBag('startCode');
        $this->startCode = '';
        $this->adding = true;
    }

    public function close(): void
    {
        $this->adding = false;
    }

    public function start(): void
    {
        $this->resetErrorBag('startCode');
        abort_unless(app(ComplaintService::class)->can(auth()->user(), $this->startCenter), 403);
        $family = FamilyCodes::resolve($this->startCenter, $this->startCode);
        if ($family === null) {
            $this->adding = true; // the message stands in the window
            $this->addError('startCode', __(DataScope::everything(fn () => FamilyCodes::resolve($this->startCenter, $this->startCode)) !== null ? 'scope.family_registered' : 'complaints.family_not_found'));

            return;
        }
        $this->redirect(route('complaints.create', ['locale' => app()->getLocale(), 'center' => $this->startCenter, 'family' => $family]));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $input = ['search' => $this->search, 'filters' => array_diff_key($this->filters, ['status' => 1])];
        $counts = [];
        foreach (ComplaintService::STATUSES as $status) {
            $counts[$status] = app(TableQuery::class)->prepare($user, app(ComplaintsTable::class), ['filters' => $input['filters'] + ['status' => $status]] + $input)->query()->count();
        }
        $access = app(AccountAccess::class);

        return view('livewire.complaints.index', $this->table() + [
            'counts' => $counts, 'manageCenters' => $access->centers($user, 'complaints.manage'),
            'canReport' => $access->centers($user, 'reports.view')->isNotEmpty(),
        ])->layout('components.layouts.hc', ['title' => __('complaints.title')]);
    }
}
