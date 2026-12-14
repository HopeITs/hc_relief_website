<?php

namespace App\Livewire\Complaints;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Complaints\ComplaintReport;
use App\Support\Filters\Multi;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T23: complaint figures by status, criteria decision, month and assignee. Rules are in ComplaintReport. */
class Report extends Component
{
    use AsksFilters;

    public int $centerId = 0;

    /** @var list<string>|string */
    #[Url]
    public $year = [];

    public function mount(): void
    {
        $user = auth()->user();
        $centers = app(AccountAccess::class)->centers($user, 'complaints.view')->filter(fn ($c) => app(AccountAccess::class)->check($user, (int) $c->id, 'reports.view'));
        abort_if($centers->isEmpty(), 403);
        $this->centerId = (int) $centers->first()->id;
    }

    public function updated(string $property): void
    {
        $property === 'centerId' && $this->reset('year');
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $years = app(ComplaintReport::class)->years(auth()->user(), $this->centerId)->mapWithKeys(fn ($y) => [$y => (string) $y])->all();

        return ['year' => ['model' => 'year', 'label' => __('complaints.year'), 'options' => $years, 'chosen' => $this->year]];
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = app(ComplaintReport::class);
        $access = app(AccountAccess::class);

        return view('livewire.complaints.report', [
            'report' => $service->report($user, $this->centerId, Multi::ids($this->year)),
            'fields' => $this->askFields(),
            'centers' => $access->centers($user, 'complaints.view')->filter(fn ($c) => $access->check($user, (int) $c->id, 'reports.view')),
        ])->layout('components.layouts.hc', ['title' => __('complaints.report_title')]);
    }
}
