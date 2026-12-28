<?php

namespace App\Livewire\Reports\Finance;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\ReportCache;
use App\Support\Cities;
use App\Support\Filters\Multi;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T20: finance report by partner, program or year, with the payout-list workbook export. Rules and checks are in FinanceReport and PayoutExport. */
class Index extends Component
{
    use AsksFilters;

    public int $centerId = 0;

    #[Url]
    public string $by = 'partner';

    /** The second grouping, inside each row; empty = none. */
    #[Url(except: '')]
    public string $then = '';

    /** @var list<string>|string */
    #[Url]
    public $kind = [];

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $year = [];

    /** @var list<string>|string */
    #[Url]
    public $program = [];

    /** @var list<string>|string */
    #[Url]
    public $budget = [];

    /** @var list<string>|string */
    #[Url]
    public $partner = [];

    /** @var list<string>|string */
    #[Url]
    public $city = [];

    /** @var list<string>|string */
    #[Url]
    public $place = [];

    public string $exportDistribution = '';

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'balances.view')->first()?->id;
        $this->report()->years(auth()->user(), $this->centerId);
        $this->by = in_array($this->by, FinanceReport::GROUPS, true) ? $this->by : 'partner';
    }

    private function report(): FinanceReport
    {
        return app(FinanceReport::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->report()->years(auth()->user(), $this->centerId);
            $this->reset('kind', 'year', 'program', 'budget', 'partner', 'city', 'place', 'exportDistribution');
        }
        if (in_array($property, ['year', 'by', 'then', 'kind', 'program', 'budget', 'partner', 'city', 'place'], true)) {
            $this->by = in_array($this->by, FinanceReport::GROUPS, true) ? $this->by : 'partner';
            $this->then = $this->then !== $this->by && in_array($this->then, FinanceReport::GROUPS, true) ? $this->then : '';
            $this->exportDistribution = '';
        }
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $user = auth()->user();
        $ar = app()->getLocale() === 'ar';
        $name = fn ($row) => $ar ? $row->name_ar : ($row->name_en ?: $row->name_ar);
        $years = $this->report()->years($user, $this->centerId)->mapWithKeys(fn ($y) => [$y => (string) $y])->all();

        return [
            'by' => ['model' => 'by', 'label' => __('finance.by'), 'single' => true, 'options' => collect(FinanceReport::GROUPS)->mapWithKeys(fn ($g) => [$g => __('finance.by_'.$g)])->all(),
                'words' => ['partner' => ['حسب الجهة', 'حسب الشريك', 'by partner'], 'program' => ['حسب الممول', 'حسب البرنامج', 'by funder', 'by program'], 'kind' => ['حسب نوع التمويل', 'حسب النوع', 'by kind'], 'year' => ['حسب السنة', 'حسب السنوات', 'by year'], 'budget' => ['حسب الميزانية', 'by budget']]],
            'year' => ['model' => 'year', 'label' => __('finance.year'), 'options' => $years, 'chosen' => $this->year],
            'partner' => ['model' => 'partner', 'label' => __('operations.partner'), 'chosen' => $this->partner,
                'options' => DB::table('partners')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all()],
            'kind' => ['model' => 'kind', 'label' => __('finance.kind'), 'options' => __('distributions.kinds'), 'chosen' => $this->kind],
            'city' => ['model' => 'city', 'label' => __('finance.city'), 'chosen' => $this->city, 'options' => Cities::options()],
            'place' => ['model' => 'place', 'label' => __('finance.place'), 'chosen' => $this->place, 'options' => $this->report()->places($user, $this->centerId)->mapWithKeys(fn ($p) => [$p => $p])->all()],
            'program' => ['model' => 'program', 'label' => __('finance.program'), 'chosen' => $this->program,
                'options' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()],
            'budget' => ['model' => 'budget', 'label' => __('finance.budget'), 'chosen' => $this->budget,
                'options' => DB::table('budgets')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderByDesc('starts_on')->orderByDesc('id')->pluck('name', 'id')->all()],
        ];
    }

    public function recalculate(): void
    {
        ReportCache::forget($this->cacheKey());
    }

    /** @return array<mixed> */
    private function cacheKey(): array
    {
        return ['finance', $this->centerId, $this->by, $this->then, Multi::clean($this->kind), Multi::ids($this->year), Multi::ids($this->program), Multi::ids($this->budget), Multi::ids($this->partner), Multi::ids($this->city), Multi::clean($this->place)];
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $r = $this->report();
        // years() checks access, before a kept result is handed out
        $years = $r->years($user, $this->centerId);
        $chosenYears = Multi::ids($this->year);
        $year = count($chosenYears) === 1 ? $chosenYears[0] : null;
        $filters = ['kind' => $this->kind, 'year' => $this->year, 'program' => $this->program, 'budget' => $this->budget, 'partner' => $this->partner, 'city' => $this->city, 'place' => $this->place];
        ['data' => $report, 'at' => $at] = ReportCache::remember($this->cacheKey(), fn () => $r->report($user, $this->centerId, $this->by, $filters, $this->then));

        return view('livewire.reports.finance.index', [
            'report' => $report,
            'at' => $at,
            'fields' => $this->askFields(),
            'oneYear' => $year,
            'years' => $years,
            'centers' => app(AccountAccess::class)->centers($user, 'balances.view'),
            'distributions' => $r->distributions($user, $this->centerId, $chosenYears),
            'mismatches' => $year === null ? null : $r->reconcile($user, $this->centerId, $year),
            'canExport' => $r->canExport($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('finance.title')]);
    }
}
