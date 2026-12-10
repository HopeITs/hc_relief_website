<?php

namespace App\Livewire\Distributions;

use App\Services\AccountAccess;
use App\Services\Distributions\ListDirectory;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Directory extends Component
{
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(as: 'partner', except: '')]
    public string $partner = '';

    #[Url(as: 'distribution', except: '')]
    public string $distribution = '';

    #[Url(except: '')]
    public string $year = '';

    #[Url(except: '')]
    public string $state = '';

    #[Url(except: '')]
    public string $month = '';

    /** Which families go into the exported file: '', 'received' or 'pending'. */
    public string $rowsOnly = '';

    /** @var list<string> the lists picked for a partial export */
    public array $selected = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        app(ListDirectory::class)->authorize(auth()->user(), $this->centerId);
    }

    public function updated(string $property): void
    {
        app(ListDirectory::class)->authorize(auth()->user(), $this->centerId);
        if (str_starts_with($property, 'selected') || $property === 'rowsOnly') {
            return;
        }
        if ($property === 'centerId') {
            $this->reset('partner', 'distribution', 'year', 'state', 'month');
        }
        $this->reset('selected');
        $this->resetPage();
    }

    /** @param list<int> $ids the approved lists of the page */
    public function selectPage(array $ids): void
    {
        $this->selected = array_values(array_unique([...$this->selected, ...array_map(fn ($i) => (string) (int) $i, $ids)]));
    }

    /** Excel or PDF of the picked lists, or else of everything the filters show. The export itself re-checks every permission. */
    public function export(string $format, bool $picked = false): void
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true) && (! $picked || $this->selected !== []), 422);
        $scope = $picked ? ['lists' => $this->selected] : array_filter([
            'distribution' => $this->distribution, 'partner' => $this->partner, 'year' => $this->year !== '' ? $this->year : ($this->month !== '' ? (string) now()->year : ''),
            'month' => $this->month,
        ]);
        if (! $picked && ! isset($scope['distribution']) && ! isset($scope['year'])) {
            $scope['all'] = 1;
        }
        $this->redirect(route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'format' => $format] + $scope + array_filter(['rows' => $this->rowsOnly])));
    }

    public function clearFilters(): void
    {
        app(ListDirectory::class)->authorize(auth()->user(), $this->centerId);
        $this->reset('partner', 'distribution', 'year', 'state', 'month', 'selected');
        $this->resetPage();
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $access = app(AccountAccess::class);

        return view('livewire.distributions.directory', app(ListDirectory::class)->view($user, $this->centerId, [
            'partner' => $this->partner, 'distribution' => $this->distribution, 'year' => $this->year, 'state' => $this->state, 'month' => $this->month,
        ]) + [
            'canExport' => $access->check($user, $this->centerId, 'reports.export'),
            'centers' => $access->centers($user, 'distributions.view'),
            'canCreate' => $access->check($user, $this->centerId, 'distributions.manage'),
            'canPartners' => $access->check($user, $this->centerId, 'partners.view'),
            'canBalances' => $access->check($user, $this->centerId, 'balances.view'),
        ])->layout('components.layouts.hc', ['title' => __('distributions.lists_title')]);
    }
}
