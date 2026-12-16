<?php

namespace App\Livewire\Distributions;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Distributions\ListDirectory;
use App\Services\Payouts\PartnerScope;
use App\Support\Filters\Multi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Directory extends Component
{
    use AsksFilters;
    use WithPagination;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url(as: 'partner')]
    public $partner = [];

    /** @var list<string>|string */
    #[Url(as: 'distribution')]
    public $distribution = [];

    /** @var list<string>|string */
    #[Url]
    public $year = [];

    /** @var list<string>|string */
    #[Url]
    public $state = [];

    /** @var list<string>|string */
    #[Url]
    public $month = [];

    /** Which families go into the exported file: '', 'received' or 'pending'. */
    public string $rowsOnly = '';

    /** @var list<string> the lists picked for a partial export */
    public array $selected = [];

    public function mount(): void
    {
        $access = app(AccountAccess::class);
        $this->centerId = $this->centerId ?: (int) ($access->centers(auth()->user(), 'distributions.view')->first()?->id ?? $access->centers(auth()->user(), 'payouts.partner')->first()?->id);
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
        $month = Multi::ids($this->month);
        $scope = $picked ? ['lists' => $this->selected] : array_filter([
            'distribution' => Multi::ids($this->distribution), 'partner' => Multi::ids($this->partner),
            // a month without a year means this year's
            'year' => Multi::ids($this->year) ?: ($month !== [] ? [(int) now()->year] : []),
            'month' => $month,
        ]);
        if (! $picked && ! isset($scope['distribution']) && ! isset($scope['year'])) {
            $scope['all'] = 1;
        }
        $this->redirect(route('reports.finance.export', ['locale' => app()->getLocale(), 'center' => $this->centerId, 'format' => $format] + $scope + array_filter(['rows' => $this->rowsOnly])));
    }

    public function clearFilters(): void
    {
        app(ListDirectory::class)->authorize(auth()->user(), $this->centerId);
        $this->reset('partner', 'distribution', 'year', 'state', 'month', 'selected', 'ask', 'askUnknown', 'askDone');
        $this->resetPage();
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        app(ListDirectory::class)->authorize(auth()->user(), $this->centerId);
        $name = fn ($row) => app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar);
        $scope = app(PartnerScope::class);
        $mine = $scope->restricted(auth()->user(), $this->centerId) ? ($scope->partners(auth()->user(), $this->centerId) ?: [0]) : null;
        $rows = fn (string $table) => DB::table($table)->where('center_id', $this->centerId)->whereNull('deleted_at')
            ->when($mine !== null && $table === 'partners', fn ($q) => $q->whereIn('id', $mine))
            ->when($mine !== null && $table === 'distributions', fn ($q) => $q->whereExists(fn ($e) => $e->from('distribution_partners as x')->join('partner_programs as xp', 'xp.id', '=', 'x.partner_program_id')->whereColumn('x.distribution_id', 'distributions.id')->whereNull('x.deleted_at')->whereIn('xp.partner_id', $mine)));
        $years = $rows('distributions')->selectRaw('DISTINCT YEAR(COALESCE(distributed_on, created_at)) as y')->orderByDesc('y')->pluck('y');
        $month = fn (int $m) => Carbon::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F');
        $field = fn (string $key, string $label, array $options, array $more = []) => ['model' => $key, 'label' => $label, 'options' => $options, 'chosen' => $this->{$key}] + $more;

        return [
            'partner' => $field('partner', __('hc.nav_partners'), $rows('partners')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en', 'is_active'])
                ->mapWithKeys(fn ($p) => [$p->id => $name($p).($p->is_active ? '' : ' — '.__('partners.statuses.inactive'))])->all()),
            'distribution' => $field('distribution', __('distributions.distribution_filter'), $rows('distributions')->orderByDesc('distributed_on')->orderByDesc('id')->pluck('name', 'id')->all()),
            'year' => $field('year', __('distributions.year'), $years->mapWithKeys(fn ($y) => [$y => (string) $y])->all()),
            'month' => $field('month', __('distributions.month'), collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => $month($m).' ('.$m.')'])->all(),
                ['words' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => [$month($m)]])->all()]),
            'state' => $field('state', __('distributions.list_state'), collect(ListDirectory::STATES)->mapWithKeys(fn ($s) => [$s => __('payouts.state_'.$s)])->all()),
        ];
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $access = app(AccountAccess::class);

        return view('livewire.distributions.directory', app(ListDirectory::class)->view($user, $this->centerId, [
            'partner' => $this->partner, 'distribution' => $this->distribution, 'year' => $this->year, 'state' => $this->state, 'month' => $this->month,
        ]) + [
            'fields' => $this->askFields(),
            'filtered' => array_filter(array_map(Multi::clean(...), [$this->partner, $this->distribution, $this->year, $this->state, $this->month])) !== [],
            'canExport' => $access->check($user, $this->centerId, 'reports.export'),
            'centers' => $access->centers($user, 'distributions.view')->whenEmpty(fn () => $access->centers($user, 'payouts.partner')),
            'canCreate' => $access->check($user, $this->centerId, 'distributions.manage'),
            'canDistributions' => $access->check($user, $this->centerId, 'distributions.view'),
            'canPartners' => $access->check($user, $this->centerId, 'partners.view'),
            'canBalances' => $access->check($user, $this->centerId, 'balances.view'),
        ])->layout('components.layouts.hc', ['title' => __('distributions.lists_title')]);
    }
}
