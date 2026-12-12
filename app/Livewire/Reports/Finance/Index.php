<?php

namespace App\Livewire\Reports\Finance;

use App\Services\AccountAccess;
use App\Services\Reports\Finance\FinanceReport;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T20: finance report by partner, program or year, with the payout-list workbook export. Rules and checks are in FinanceReport and PayoutExport. */
class Index extends Component
{
    public int $centerId = 0;

    #[Url]
    public string $by = 'partner';

    #[Url]
    public string $year = '';

    #[Url]
    public string $program = '';

    #[Url]
    public string $budget = '';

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
            $this->reset('year', 'program', 'budget', 'exportDistribution');
        }
        if (in_array($property, ['year', 'by', 'program', 'budget'], true)) {
            $this->by = in_array($this->by, FinanceReport::GROUPS, true) ? $this->by : 'partner';
            $this->exportDistribution = '';
        }
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $r = $this->report();
        $year = filled($this->year) ? (int) $this->year : null;
        $filters = ['year' => $year, 'program' => $this->program, 'budget' => $this->budget];
        $report = $r->report($user, $this->centerId, $this->by, $filters);

        return view('livewire.reports.finance.index', [
            'report' => $report,
            'years' => $r->years($user, $this->centerId),
            'programs' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en']),
            'centers' => app(AccountAccess::class)->centers($user, 'balances.view'),
            'budgets' => DB::table('budgets')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name']),
            'distributions' => $r->distributions($user, $this->centerId, $year),
            'mismatches' => $year === null ? null : $r->reconcile($user, $this->centerId, $year),
            'canExport' => $r->canExport($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('finance.title')]);
    }
}
