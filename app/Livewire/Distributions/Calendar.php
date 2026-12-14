<?php

namespace App\Livewire\Distributions;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Distributions\Calendar as CalendarService;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Support\Filters\Multi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The distribution calendar: month and agenda, adding, moving and cancelling appointments. All checks live in the service. */
class Calendar extends Component
{
    use AsksFilters;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: 'month')]
    public string $view = 'month';

    #[Url(except: '')]
    public string $month = '';

    #[Url(except: '30')]
    public string $days = '30';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $program = [];

    /** @var list<string>|string */
    #[Url]
    public $partner = [];

    /** @var list<string>|string */
    #[Url]
    public $distribution = [];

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

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $this->service()->authorize(auth()->user(), $this->centerId);
        $name = fn ($row) => app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar);

        return [
            'program' => ['model' => 'program', 'label' => __('distributions.fields.program_id'), 'chosen' => $this->program,
                'options' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()],
            'partner' => ['model' => 'partner', 'label' => __('calendar.partner'), 'chosen' => $this->partner,
                'options' => DB::table('partners')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all()],
            'distribution' => ['model' => 'distribution', 'label' => __('calendar.distribution'), 'chosen' => $this->distribution,
                'options' => $this->service()->distributions(auth()->user(), $this->centerId)->pluck('name', 'id')->all()],
        ];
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
            $this->form['lists'] = $this->defaultList();
        }
        if ($property === 'form.many' && ! $this->form['many']) {
            $this->form['lists'] = array_slice($this->form['lists'], 0, 1);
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

    /** One partner at a time: chosen for the user only when there is no other choice (one list, or the partner filter). */
    private function defaultList(): array
    {
        $distribution = (int) ($this->form['distribution'] ?? 0);
        if (! $distribution) {
            return [];
        }
        $lists = $this->service()->lists(auth()->user(), $this->centerId, $distribution);
        $partners = Multi::ids($this->partner);
        if ($partners !== []) {
            $lists = $lists->whereIn('partner_id', $partners);
        }

        return $lists->count() === 1 ? [(string) $lists->first()->id] : [];
    }

    private function row(string $date, string $start = '10:00', string $end = ''): array
    {
        return ['key' => uniqid(), 'date' => $date, 'start' => $start, 'end' => $end];
    }

    public function openDay(string $day): void
    {
        abort_unless(preg_match('/\A20\d{2}-\d{2}-\d{2}\z/', $day) === 1, 422);
        $this->close();
        $this->day = $day;
        // the filtered distribution is preselected only when it is the only one
        $chosen = Multi::clean($this->distribution);
        $this->form = ['distribution' => count($chosen) === 1 ? $chosen[0] : '', 'lists' => [], 'many' => false, 'times' => [$this->row($day)], 'location' => '', 'note' => '', 'gap' => '0'];
        $this->form['lists'] = $this->defaultList();
    }

    public function pick(int $list): void
    {
        $id = (string) $list;
        $this->resetValidation();
        if (! $this->form['many']) {
            $this->form['lists'] = [$id];

            return;
        }
        $this->form['lists'] = in_array($id, $this->form['lists'], true) ? array_values(array_diff($this->form['lists'], [$id])) : [...$this->form['lists'], $id];
    }

    /** Another time for the same partner: later the same day, or the same hour on the following day. */
    public function addTime(bool $nextDay = false): void
    {
        $last = end($this->form['times']) ?: $this->row((string) $this->day);
        if (count($this->form['times']) >= CalendarService::MAX_TIMES) {
            return;
        }
        $valid = preg_match('/\A20\d{2}-\d{2}-\d{2}\z/', (string) $last['date']) === 1;
        if ($nextDay) {
            $this->form['times'][] = $this->row($valid ? CarbonImmutable::parse($last['date'])->addDay()->toDateString() : (string) $this->day, (string) $last['start'], (string) $last['end']);

            return;
        }
        $from = $last['end'] ?: $last['start'];
        $later = preg_match('/\A(\d{2}):(\d{2})/', (string) $from, $m) === 1 ? min(23, (int) $m[1] + ($last['end'] ? 0 : 1)).':'.$m[2] : '10:00';
        $this->form['times'][] = $this->row((string) $last['date'], str_pad($later, 5, '0', STR_PAD_LEFT));
    }

    public function removeTime(int $index): void
    {
        if (count($this->form['times']) > 1) {
            array_splice($this->form['times'], $index, 1);
            $this->resetValidation();
        }
    }

    /** "Another date for this partner", from an appointment or from the day's list. */
    public function addFor(int $slot): void
    {
        $s = $this->service()->slot(auth()->user(), $this->centerId, $slot);
        $this->openDay($this->day ?? (string) ($s->slot_date ?? now()->toDateString()));
        $this->form['distribution'] = (string) $s->distribution_id;
        $this->form['lists'] = [(string) $s->distribution_partner_id];
        $this->form['location'] = (string) $s->location;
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
        $count = $this->service()->add(auth()->user(), $this->centerId, ['gap' => $this->form['many'] ? $this->form['gap'] : 0] + $this->form);
        // The drawer stays open on the same day, ready for the next partner.
        $this->form = array_merge($this->form, ['lists' => [], 'times' => [$this->row($this->day)], 'note' => '']);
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

        $adding = $this->day ? (int) ($this->form['distribution'] ?? 0) : 0;
        // What is already booked at the hours being typed, so a clash is seen before saving.
        $busy = [];
        if ($this->day) {
            $dates = array_values(array_filter(array_column($this->form['times'] ?? [], 'date'), fn ($d) => preg_match('/\A20\d{2}-\d{2}-\d{2}\z/', (string) $d) === 1));
            $booked = $dates ? $service->slots($user, $this->centerId, min($dates), max($dates))->whereNull('cancelled_at') : collect();
            foreach ($this->form['times'] ?? [] as $n => $row) {
                $busy[$n] = $booked->where('slot_date', $row['date'])->where('start_time', $row['start'])->values();
            }
        }

        return view('livewire.distributions.calendar', [
            'booked' => $adding ? $service->dates($user, $this->centerId, $adding) : collect(),
            'busy' => $busy,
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
            'fields' => $this->askFields(),
            'distributions' => $service->distributions($user, $this->centerId),
        ])->layout('components.layouts.hc', ['title' => __('calendar.title')]);
    }
}
