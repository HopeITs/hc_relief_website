<?php

namespace App\Livewire\Reports\Operations;

use App\Services\AccountAccess;
use App\Services\Reports\Operations\OperationsReports;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/** T24: the operations reports (age and gender, distribution age and gender, comparison, work schedule, indicators, staff productivity). Rules are in OperationsReports. */
class Index extends Component
{
    public int $centerId = 0;

    #[Url]
    public string $report = 'age_gender';

    #[Url]
    public string $scope = 'all';

    #[Url]
    public string $program = '';

    #[Url]
    public string $distribution = '';

    #[Url]
    public string $partner = '';

    #[Url]
    public string $year = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'reports.view')->first()?->id;
        abort_if($this->centerId === 0, 403);
        $this->year = $this->year !== '' ? $this->year : (string) now()->year;
        $this->from = $this->from !== '' ? $this->from : now()->startOfMonth()->toDateString();
        $this->to = $this->to !== '' ? $this->to : now()->toDateString();
        $this->normalize();
    }

    private function service(): OperationsReports
    {
        return app(OperationsReports::class);
    }

    /** Only reports the account may open; a changed center starts from clean filters. */
    private function normalize(): void
    {
        $user = auth()->user();
        $this->service()->distributions($user, $this->centerId);
        $this->report = in_array($this->report, OperationsReports::REPORTS, true) && ($this->report !== 'productivity' || $this->service()->canProductivity($user, $this->centerId)) ? $this->report : 'age_gender';
        $this->scope = in_array($this->scope, ['all', 'active'], true) ? $this->scope : 'all';
        foreach (['from', 'to'] as $date) {
            if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $this->{$date}) || strtotime($this->{$date}) === false) {
                $this->{$date} = $date === 'from' ? now()->startOfMonth()->toDateString() : now()->toDateString();
            }
        }
        $this->year = preg_match('/\A\d{4}\z/', $this->year) ? $this->year : (string) now()->year;
    }

    public function updated(string $property): void
    {
        if ($property === 'centerId') {
            $this->reset('program', 'distribution', 'partner');
        }
        $this->normalize();
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $s = $this->service();
        $c = $this->centerId;
        $data = match ($this->report) {
            'age_gender' => $s->ageGender($user, $c, ['scope' => $this->scope, 'program' => $this->program]),
            'distribution_age_gender' => $this->distribution === '' ? null : $s->ageGender($user, $c, ['distribution' => $this->distribution, 'partner' => $this->partner]),
            'compare' => $this->distribution === '' ? null : $s->compare($user, $c, (int) $this->distribution, $this->partner === '' ? null : (int) $this->partner),
            'schedule' => $s->schedule($user, $c, (int) $this->year, $this->program === '' ? null : (int) $this->program),
            'indicators' => $s->indicators($user, $c, (int) $this->year),
            'productivity' => $s->productivity($user, $c, $this->from, $this->to),
        };

        return view('livewire.reports.operations.index', [
            'data' => $data, 'centers' => app(AccountAccess::class)->centers($user, 'reports.view'),
            'programs' => DB::table('programs')->orderBy('sort_order')->get(['id', 'code', 'name_ar', 'name_en']),
            'distributions' => $s->distributions($user, $c),
            'partners' => DB::table('partners')->where('center_id', $c)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']),
            'canExport' => $s->canExport($user, $c), 'canProductivity' => $s->canProductivity($user, $c),
        ])->layout('components.layouts.hc', ['title' => __('operations.title')]);
    }
}
