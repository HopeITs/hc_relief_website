<?php

namespace App\Livewire\Complaints;

use App\Services\AccountAccess;
use App\Services\Complaints\ComplaintReport;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T23: complaint figures by status, criteria decision, month and assignee. Rules are in ComplaintReport. */
class Report extends Component
{
    public int $centerId = 0;

    #[Url]
    public string $year = '';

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

    public function render(): mixed
    {
        $user = auth()->user();
        $service = app(ComplaintReport::class);
        $access = app(AccountAccess::class);

        return view('livewire.complaints.report', [
            'report' => $service->report($user, $this->centerId, filled($this->year) ? (int) $this->year : null),
            'years' => $service->years($user, $this->centerId),
            'centers' => $access->centers($user, 'complaints.view')->filter(fn ($c) => $access->check($user, (int) $c->id, 'reports.view')),
        ])->layout('components.layouts.hc', ['title' => __('complaints.report_title')]);
    }
}
