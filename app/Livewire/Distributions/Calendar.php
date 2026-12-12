<?php

namespace App\Livewire\Distributions;

use App\Services\AccountAccess;
use App\Services\Distributions\Calendar as CalendarService;
use App\Services\Distributions\Setup\DistributionSetup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The distribution calendar: month and agenda, adding, moving and cancelling appointments. All checks live in the service. */
class Calendar extends Component
{
    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: 'month')]
    public string $view = 'month';

    #[Url(except: '')]
    public string $month = '';

    #[Url(except: '30')]
    public string $days = '30';

    #[Url(except: '')]
    public string $program = '';

    #[Url(except: '')]
    public string $partner = '';

    #[Url(except: '')]
    public string $distribution = '';

    #[Locked]
    public ?string $day = null;

    #[Locked]
    public ?int $slotId = null;

    public array $form = [];

    public array $edit = [];

    public string $reason = '';

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'distributions.view')->first()?->id;
        $this->service()->authorize(auth()->user(), $this->centerId);
        $this->normalise();
    }

    private function service(): CalendarService
    {
        return app(CalendarService::class);
    }

    private function normalise(): void
    {
        $this->view = in_array($this->view, ['month', 'agenda'], true) ? $this->view : 'month';
        $this->days = in_array($this->days, ['7', '30', '90'], true) ? $this->days : '30';
        if (preg_match('/\A20\d{2}-(0[1-9]|1[0-2])\z/', $this->month) !== 1) {
            $this->month = '';
        }
    }

    public function updated(string $property): void
    {
        $this->normalise();
        if ($property === 'centerId') {
            $this->service()->authorize(auth()->user(), $this->centerId);
            $this->reset('program', 'partner', 'distribution');
            $this->close();
        }
        if ($property === 'form.distribution') {
            $this->form['lists'] = $this->allLists();
        }
    }

    private function first(): CarbonImmutable
    {
        return $this->month === '' ? CarbonImmutable::today()->startOfMonth() : CarbonImmutable::parse($this->month.'-01');
    }

    public function shift(int $months): void
    {
        $month = $this->first()->addMonths($months <=> 0);
        $this->month = $month->isSameMonth(CarbonImmutable::today()) ? '' : $month->format('Y-m');
    }

    public function today(): void
    {
        $this->month = '';
    }

    private function allLists(): array
    {
        $distribution = (int) ($this->form['distribution'] ?? 0);

        return $distribution ? $this->service()->lists(auth()->user(), $this->centerId, $distribution)->map(fn ($l) => (string) $l->id)->all() : [];
    }

    public function openDay(string $day): void
    {
        abort_unless(preg_match('/\A20\d{2}-\d{2}-\d{2}\z/', $day) === 1, 422);
        $this->close();
        $this->day = $day;
        $this->form = ['distribution' => $this->distribution, 'lists' => [], 'start' => '10:00', 'end' => '', 'location' => '', 'note' => '', 'gap' => '0'];
        $this->form['lists'] = $this->allLists();
    }

    public function openSlot(int $id): void
    {
        $slot = $this->service()->slot(auth()->user(), $this->centerId, $id);
        $this->close();
        $this->slotId = $id;
        $this->edit = ['date' => (string) $slot->slot_date, 'start' => (string) $slot->start_time, 'end' => (string) $slot->end_time,
            'location' => (string) $slot->location, 'note' => (string) $slot->note];
    }

    public function close(): void
    {
        $this->reset('day', 'slotId', 'form', 'edit', 'reason');
        $this->resetValidation();
    }

    public function add(): void
    {
        abort_unless($this->day !== null, 422);
        $this->resetValidation();
        $count = $this->service()->add(auth()->user(), $this->centerId, $this->form + ['date' => $this->day]);
        $this->close();
        session()->flash('calendar_status', trans_choice('calendar.added', $count, ['count' => $count]));
    }

    public function save(): void
    {
        abort_unless($this->slotId !== null, 422);
        $this->resetValidation();
        $this->service()->update(auth()->user(), $this->centerId, $this->slotId, $this->edit);
        $this->close();
        session()->flash('calendar_status', __('calendar.saved'));
    }

    public function move(int $id, string $date): void
    {
        $this->resetValidation();
        $this->service()->move(auth()->user(), $this->centerId, $id, $date);
        session()->flash('calendar_status', __('calendar.moved', ['date' => $date]));
    }

    public function cancelSlot(): void
    {
        abort_unless($this->slotId !== null, 422);
        $this->resetValidation();
        $this->service()->cancel(auth()->user(), $this->centerId, $this->slotId, $this->reason);
        $this->close();
        session()->flash('calendar_status', __('calendar.cancelled_done'));
    }

    public function restoreSlot(): void
    {
        abort_unless($this->slotId !== null, 422);
        $this->service()->restore(auth()->user(), $this->centerId, $this->slotId);
        $this->close();
        session()->flash('calendar_status', __('calendar.saved'));
    }

    public function remove(): void
    {
        abort_unless($this->slotId !== null, 422);
        $slot = $this->service()->slot(auth()->user(), $this->centerId, $this->slotId);
        app(DistributionSetup::class)->deleteSlot(auth()->user(), $this->centerId, (int) $slot->distribution_partner_id, $this->slotId);
        $this->close();
        session()->flash('calendar_status', __('calendar.removed'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $service = $this->service();
        $filters = ['program' => $this->program, 'partner' => $this->partner, 'distribution' => $this->distribution];
        $first = $this->first();
        if ($this->view === 'month') {
            // The week starts on Saturday.
            $from = $first->startOfWeek(CarbonImmutable::SATURDAY);
            $to = $first->endOfMonth()->endOfWeek(CarbonImmutable::FRIDAY)->startOfDay();
        } else {
            $from = CarbonImmutable::today();
            $to = $from->addDays((int) $this->days);
        }
        $slots = $service->slots($user, $this->centerId, $from->toDateString(), $to->toDateString(), $filters);
        // Two appointments on the same day and time are flagged, never refused.
        $clashes = $slots->whereNull('cancelled_at')->whereNotNull('start_time')->groupBy(fn ($s) => $s->slot_date.' '.$s->start_time)
            ->filter(fn ($group) => $group->count() > 1)->flatten(1)->pluck('id')->flip();

        return view('livewire.distributions.calendar', [
            'first' => $first,
            'from' => $from,
            'to' => $to,
            'byDay' => $slots->groupBy('slot_date'),
            'clashes' => $clashes,
            'reminders' => $service->reminders($user, $this->centerId),
            'daySlots' => $this->day ? $service->slots($user, $this->centerId, $this->day, $this->day) : collect(),
            'editing' => $this->slotId ? $service->slot($user, $this->centerId, $this->slotId) : null,
            'formLists' => $this->day && ($this->form['distribution'] ?? '') ? $service->lists($user, $this->centerId, (int) $this->form['distribution']) : collect(),
            'canManage' => app(AccountAccess::class)->check($user, $this->centerId, 'distributions.manage'),
            'centers' => app(AccountAccess::class)->centers($user, 'distributions.view'),
            'programs' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en']),
            'partners' => DB::table('partners')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']),
            'distributions' => $service->distributions($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('calendar.title')]);
    }
}
