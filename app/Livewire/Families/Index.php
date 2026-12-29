<?php

namespace App\Livewire\Families;

use App\Livewire\Concerns\WithSummary;
use App\Livewire\Concerns\WithTable;
use App\Services\AccountAccess;
use App\Services\Visits\BulkAppointment;
use App\Services\Visits\VisitService;
use App\Support\Ago;
use App\Support\TableTools\TableQuery;
use App\Tables\FamiliesTable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    use WithSummary;
    use WithTable {
        tableInput as private listInput;
    }

    protected $queryString = [
        'filters' => ['except' => []],
        'columns' => ['except' => []],
        'sort' => ['except' => null],
        'dir' => ['except' => 'asc'],
    ];

    /** @var array{from: string, to: string} the months receipts are counted within (Y-m); checked by FamiliesTable::with() */
    #[Url(except: ['from' => '', 'to' => ''])]
    public array $period = ['from' => '', 'to' => ''];

    #[Locked]
    public bool $appointing = false;

    /** @var array{type: string, date: string, time: string} */
    public array $appointment = ['type' => '', 'date' => '', 'time' => ''];

    /** @var array{saved: int, left: array<string, list<string>>}|null */
    #[Locked]
    public ?array $appointed = null;

    public function mount(): void
    {
        abort_if(app(TableQuery::class)->centers(auth()->user(), app(FamiliesTable::class)) === [], 403);
        if (request()->routeIs('families.active')) {
            $this->filters['active'] ??= 'yes';
        }
    }

    protected function tableDefinition(): string
    {
        return FamiliesTable::class;
    }

    protected function tableInput(): array
    {
        return ['period' => $this->period] + $this->listInput();
    }

    /** Counts within the chosen months, and shows the columns that count when none of them is in the table. */
    public function applyPeriod(): void
    {
        $table = $this->preparedTable();
        $shown = $table->state->columns;
        if (array_intersect($shown, ['aid_count', 'aid_total']) === []) {
            $keys = array_map(fn ($column) => $column->key, $table->columns);
            $this->columns = array_values(array_filter($keys, fn ($key) => in_array($key, [...$shown, 'aid_count', 'aid_total'], true)));
        }
        $this->resetPage();
    }

    public function clearPeriod(): void
    {
        $this->reset('period');
        $this->resetPage();
    }

    private function visitCenters(): Collection
    {
        return app(AccountAccess::class)->centers(auth()->user(), 'visits.manage');
    }

    public function openAppointment(): void
    {
        abort_if($this->visitCenters()->isEmpty(), 403);
        abort_if($this->picked === [], 422);
        $this->resetValidation();
        $this->appointed = null;
        $this->appointment = ['type' => (string) DB::table('visit_types')->where('is_active', true)->orderByRaw("code = 'follow_up' DESC")->orderBy('sort_order')->value('id'), 'date' => now()->addDay()->format('Y-m-d'), 'time' => ''];
        $this->appointing = true;
    }

    public function saveAppointment(BulkAppointment $appointments): void
    {
        $form = $this->validate(['appointment.type' => 'required|integer', 'appointment.date' => 'required|date_format:Y-m-d|after_or_equal:today', 'appointment.time' => 'nullable|date_format:H:i'],
            ['appointment.date.*' => __('visits.errors.date'), 'appointment.time.*' => __('visits.errors.time'), 'appointment.type.*' => __('visits.errors.type')])['appointment'];
        $this->appointed = $appointments->save(auth()->user(), $this->picked, ['time' => (string) ($form['time'] ?? '')] + $form);
        $this->appointing = false;
        $this->picked = [];
    }

    public function close(): void
    {
        $this->appointing = false;
        $this->resetValidation();
    }

    private function cell(object $column, object $row): ?HtmlString
    {
        if ($column->key === 'code') {
            return new HtmlString('<a class="row-link ltr" href="'.e(route('families.show', ['locale' => app()->getLocale(), 'center' => $row->center_id, 'family' => $row->id])).'">'.e($row->code).'</a>');
        }
        if ($column->key === 'last_visit') {
            if ($row->last_visit === null) {
                return new HtmlString('<span class="hc-muted">'.e(__('family-ui.never_visited')).'</span>');
            }
            $words = Ago::words($row->last_visit);
            $late = $row->active && Ago::olderThan($row->last_visit, FamiliesTable::LATE_MONTHS);

            return new HtmlString('<span class="hc-when"><span class="hc-when-words">'.e($words).($late ? '<span class="hc-late">'.view('components.hc.icon', ['name' => 'warning', 'size' => 16])->render().e(__('family-ui.late')).'</span>' : '').'</span>'
                .($words === $row->last_visit ? '' : '<small class="ltr">'.e($row->last_visit).'</small>').'</span>');
        }

        return null;
    }

    public function render()
    {
        $data = $this->table();
        $this->period = $data['table']->definition->period();
        $access = app(AccountAccess::class);

        return view('livewire.families.index', $data + ['cell' => $this->cell(...), 'summary' => $this->shape === 'summary' ? $this->summary($data['table']) : null,
            'canCreate' => $access->centers(auth()->user(), 'families.manage')->isNotEmpty(), 'canAppoint' => $this->visitCenters()->isNotEmpty(), 'canAid' => $access->centers(auth()->user(), 'distributions.view')->isNotEmpty(),
            'visitTypes' => $this->appointing ? app(VisitService::class)->lookups(auth()->user(), (int) $this->visitCenters()->first()->id)['types'] : []])
            ->layout('components.layouts.hc', ['title' => __('family-ui.title')]);
    }
}
