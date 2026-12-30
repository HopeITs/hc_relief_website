<?php

namespace App\Livewire\Distributions;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Calendar\Reminders;
use App\Services\Calendar\UnifiedCalendar;
use App\Services\Complaints\ComplaintService;
use App\Services\Distributions\Calendar as CalendarService;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Visits\BulkAppointment;
use App\Services\Visits\VisitService;
use App\Support\FamilyCodes;
use App\Support\Filters\Multi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The calendar (R23): distribution dates, visits, complaint follow-ups, reminders and deadlines as a month, a week or a list.
 * What is shown comes from UnifiedCalendar; every change goes to the service of its own kind, where all checks live.
 */
class Calendar extends Component
{
    use AsksFilters;

    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: 'month')]
    public string $view = 'month';

    #[Url(except: '')]
    public string $month = '';

    /** The Saturday the week view starts on; empty means this week. */
    #[Url(except: '')]
    public string $week = '';

    #[Url(except: '30')]
    public string $days = '30';

    /** @var list<string>|string the kinds switched off */
    #[Url]
    public $hide = [];

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $program = [];

    /** @var list<string>|string */
    #[Url]
    public $partner = [];

    /** @var list<string>|string */
    #[Url]
    public $distribution = [];

    /** @var list<string>|string */
    #[Url]
    public $visitor = [];

    #[Locked]
    public ?string $day = null;

    /** What the window of the day is adding: slot, visit, reminder, or nothing yet. */
    #[Locked]
    public string $adding = '';

    /** The open visit, complaint or reminder. */
    #[Locked]
    public string $itemKind = '';

    #[Locked]
    public int $itemId = 0;

    #[Locked]
    public ?int $slotId = null;

    public array $form = [];

    public array $edit = [];

    public string $reason = '';

    /** The family a new visit is for: what is typed, then the one picked. */
    public string $familySearch = '';

    #[Locked]
    public int $familyId = 0;

    public array $visit = [];

    public array $reminder = [];

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) $this->centers()->first()?->id;
        $this->permit();
        $this->normalise();
    }

    private function centers(): Collection
    {
        return app(AccountAccess::class)->anyCenters(auth()->user());
    }

    private function can(string $capability): bool
    {
        return app(AccountAccess::class)->check(auth()->user(), $this->centerId, $capability);
    }

    private function permit(): void
    {
        app(Reminders::class)->authorize(auth()->user(), $this->centerId);
    }

    private function service(): CalendarService
    {
        return app(CalendarService::class);
    }

    private function normalise(): void
    {
        $this->view = in_array($this->view, ['month', 'week', 'agenda'], true) ? $this->view : 'month';
        $this->days = in_array($this->days, ['7', '30', '90'], true) ? $this->days : '30';
        if (preg_match('/\A20\d{2}-(0[1-9]|1[0-2])\z/', $this->month) !== 1) {
            $this->month = '';
        }
        if ($this->week !== '') {
            $start = Reminders::isDay($this->week) ? CarbonImmutable::parse($this->week)->startOfWeek(CarbonImmutable::SATURDAY) : null;
            $this->week = $start === null || $start->equalTo(CarbonImmutable::today()->startOfWeek(CarbonImmutable::SATURDAY)) ? '' : $start->toDateString();
        }
        $this->hide = array_values(array_intersect(Multi::clean($this->hide), array_keys(UnifiedCalendar::KINDS)));
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $this->permit();
        // A partner's own staff have one partner's dates in front of them: nothing to choose, and no names of others.
        if (app(UnifiedCalendar::class)->partnerOnly(auth()->user(), $this->centerId)) {
            return [];
        }
        $name = fn ($row) => app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar);
        $kinds = app(UnifiedCalendar::class)->kinds(auth()->user(), $this->centerId);
        $families = array_intersect(['slot', 'visit', 'complaint'], $kinds) !== [];

        return array_filter([
            'program' => ! $families ? null : ['model' => 'program', 'label' => __('distributions.fields.program_id'), 'chosen' => $this->program,
                'options' => DB::table('programs')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$name($p)])->all()],
            'partner' => ! $families ? null : ['model' => 'partner', 'label' => __('calendar.partner'), 'chosen' => $this->partner,
                'options' => DB::table('partners')->where('center_id', $this->centerId)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all()],
            'distribution' => ! $this->can('distributions.view') ? null : ['model' => 'distribution', 'label' => __('calendar.distribution'), 'chosen' => $this->distribution,
                'options' => $this->service()->distributions(auth()->user(), $this->centerId)->pluck('name', 'id')->all()],
            'visitor' => ! in_array('visit', $kinds, true) ? null : ['model' => 'visitor', 'label' => __('visits.fields.visitor'), 'chosen' => $this->visitor,
                'options' => DB::table('visitors')->where('center_id', $this->centerId)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($v) => [$v->id => $name($v)])->all()],
        ]);
    }

    public function updated(string $property): void
    {
        $this->normalise();
        if ($property === 'centerId') {
            $this->permit();
            $this->reset('program', 'partner', 'distribution', 'visitor');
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

    private function weekStart(): CarbonImmutable
    {
        return ($this->week === '' ? CarbonImmutable::today() : CarbonImmutable::parse($this->week))->startOfWeek(CarbonImmutable::SATURDAY);
    }

    /** One month or one week back or forward, whichever is on the page. */
    public function shift(int $months): void
    {
        if ($this->view === 'week') {
            $this->week = $this->weekStart()->addWeeks($months <=> 0)->toDateString();
            $this->normalise();

            return;
        }
        $month = $this->first()->addMonths($months <=> 0);
        $this->month = $month->isSameMonth(CarbonImmutable::today()) ? '' : $month->format('Y-m');
    }

    public function today(): void
    {
        $this->month = '';
        $this->week = '';
    }

    /** Month, week or list; the week opens inside the month that was on the page, and the other way round. */
    public function showView(string $view): void
    {
        if ($view === 'week' && $this->view === 'month') {
            $this->week = $this->month === '' ? '' : $this->month.'-01';
        } elseif ($view === 'month' && $this->view === 'week') {
            $middle = $this->weekStart()->addDays(3);
            $this->month = $this->week === '' ? '' : $middle->format('Y-m');
        }
        $this->view = $view;
        $this->normalise();
    }

    public function toggleKind(string $kind): void
    {
        $this->hide = in_array($kind, $this->hide, true) ? array_values(array_diff($this->hide, [$kind])) : [...$this->hide, $kind];
        $this->normalise();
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
        if ($this->can('distributions.manage')) {
            $this->form['lists'] = $this->defaultList();
        }
        $this->visit = ['type' => (string) DB::table('visit_types')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->value('id'), 'date' => $day, 'time' => ''];
        $this->reminder = ['title' => '', 'date' => $day, 'start' => '', 'repeats' => '', 'until' => '', 'audience' => 'me', 'note' => ''];
    }

    /** "New appointment": on an empty day, or from the top of the page, the form opens at once with the kind this account adds most. */
    public function startAdding(string $kind = '', string $day = ''): void
    {
        if ($this->day === null || $day !== '') {
            $this->openDay($day !== '' ? $day : CarbonImmutable::today()->toDateString());
        }
        $kinds = app(UnifiedCalendar::class)->addable(auth()->user(), $this->centerId);
        $shown = array_values(array_diff($kinds, $this->hide)) ?: $kinds;
        $this->adding = in_array($kind, $kinds, true) ? $kind : $shown[0];
        $this->resetValidation();
    }

    /** From "lists without a date": the form opens with the list already chosen. */
    public function addForList(int $list): void
    {
        $found = app(UnifiedCalendar::class)->undated(auth()->user(), $this->centerId)->firstWhere('id', $list);
        abort_if($found === null, 404);
        $this->startAdding('slot');
        $this->form['distribution'] = (string) $found->distribution_id;
        $this->form['lists'] = [(string) $list];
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
        $this->adding = 'slot';
    }

    public function pickFamily(int $id): void
    {
        abort_unless($this->can('visits.manage') && DB::table('families')->where('id', $id)->where('center_id', $this->centerId)->whereNull('deleted_at')->exists(), 404);
        $this->familyId = $id;
        $this->familySearch = '';
        $this->resetValidation();
    }

    public function changeFamily(): void
    {
        $this->familyId = 0;
    }

    public function addVisit(): void
    {
        abort_unless($this->day !== null, 422);
        $this->resetValidation();
        if ($this->familyId === 0) {
            throw ValidationException::withMessages(['family' => __('calendar.errors.family')]);
        }
        $result = app(BulkAppointment::class)->save(auth()->user(), [$this->familyId], ['type' => (string) $this->visit['type'], 'date' => (string) $this->visit['date'], 'time' => (string) $this->visit['time']]);
        if ($result['saved'] === 0) {
            throw ValidationException::withMessages(['family' => array_key_first($result['left']) ?? __('calendar.errors.family')]);
        }
        $this->close();
        session()->flash('calendar_status', __('calendar.visit_added'));
    }

    public function saveReminder(): void
    {
        abort_unless($this->day !== null || $this->itemKind === 'reminder', 422);
        $this->resetValidation();
        app(Reminders::class)->save(auth()->user(), $this->centerId, $this->itemKind === 'reminder' ? $this->itemId : null, $this->reminder);
        $this->close();
        session()->flash('calendar_status', __('calendar.reminder_saved'));
    }

    public function deleteReminder(): void
    {
        abort_unless($this->itemKind === 'reminder', 422);
        app(Reminders::class)->delete(auth()->user(), $this->centerId, $this->itemId);
        $this->close();
        session()->flash('calendar_status', __('calendar.reminder_deleted'));
    }

    /** Opens any date but a deadline, which is a link to its own page. */
    public function openItem(string $kind, int $id): void
    {
        if ($kind === 'slot') {
            $this->openSlot($id);

            return;
        }
        abort_unless(in_array($kind, ['visit', 'complaint', 'reminder'], true), 404);
        $this->close();
        [$user, $center] = [auth()->user(), $this->centerId];
        if ($kind === 'visit') {
            $visit = app(VisitService::class)->find($user, $center, $id);
            $this->edit = ['date' => substr((string) $visit->scheduled_on, 0, 10), 'start' => (string) $visit->scheduled_time];
        } elseif ($kind === 'complaint') {
            $this->edit = ['date' => substr((string) app(ComplaintService::class)->find($user, $center, $id)->follow_up_on, 0, 10)];
        } else {
            $r = app(Reminders::class)->find($user, $center, $id);
            $this->reminder = ['title' => $r->title, 'date' => $r->remind_on, 'start' => (string) $r->start_time, 'repeats' => (string) $r->repeats, 'until' => (string) $r->repeat_until, 'audience' => $r->audience, 'note' => (string) $r->note];
        }
        [$this->itemKind, $this->itemId] = [$kind, $id];
    }

    /** A new day (and hour) for the open visit or complaint. */
    public function saveItem(): void
    {
        $this->resetValidation();
        match ($this->itemKind) {
            'visit' => $this->changeVisit($this->itemId, ['scheduled_on' => (string) $this->edit['date'], 'scheduled_time' => (string) $this->edit['start']]),
            'complaint' => $this->followUp($this->itemId, (string) $this->edit['date']),
            default => abort(422),
        };
        $this->close();
        session()->flash('calendar_status', __('calendar.saved'));
    }

    public function cancelVisit(): void
    {
        abort_unless($this->itemKind === 'visit', 422);
        $this->resetValidation();
        if (trim($this->reason) === '') {
            throw ValidationException::withMessages(['reason' => __('calendar.errors.reason')]);
        }
        $this->changeVisit($this->itemId, ['state' => 'cancelled', 'cancel_reason' => $this->reason]);
        $this->close();
        session()->flash('calendar_status', __('calendar.visit_cancelled'));
    }

    /** Only a visit that is still to come is changed from here; everything else about it stays as it was. */
    private function changeVisit(int $id, array $changes): void
    {
        $service = app(VisitService::class);
        $service->authorize(auth()->user(), $this->centerId, 'visits.manage');
        DB::transaction(function () use ($service, $id, $changes): void {
            abort_unless($service->find(auth()->user(), $this->centerId, $id, 'visits.manage', true)->state === 'scheduled', 422);
            try {
                $service->save(auth()->user(), $this->centerId, $id, $changes + $service->form(auth()->user(), $this->centerId, $id));
            } catch (ValidationException $e) {
                $keys = ['scheduled_on' => 'date', 'scheduled_time' => 'start', 'cancel_reason' => 'reason'];
                throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => [$keys[$k] ?? 'date' => $m])->all());
            }
        });
    }

    private function followUp(int $id, string $date): void
    {
        if (! Reminders::isDay($date)) {
            throw ValidationException::withMessages(['date' => __('calendar.errors.date')]);
        }
        try {
            app(ComplaintService::class)->followUp(auth()->user(), $this->centerId, $id, $date);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['date' => $e->validator->errors()->first()]);
        }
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
        $this->reset('day', 'slotId', 'form', 'edit', 'reason', 'adding', 'itemKind', 'itemId', 'visit', 'reminder', 'familyId', 'familySearch');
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

    /** Dragged to another day. */
    public function move(int $id, string $date, string $kind = 'slot'): void
    {
        $this->resetValidation();
        match ($kind) {
            'slot' => $this->service()->move(auth()->user(), $this->centerId, $id, $date),
            'visit' => $this->changeVisit($id, ['scheduled_on' => $date]),
            'complaint' => $this->followUp($id, $date),
            'reminder' => app(Reminders::class)->move(auth()->user(), $this->centerId, $id, $date),
            default => abort(422),
        };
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
        $unified = app(UnifiedCalendar::class);
        $this->permit();
        $filters = ['program' => $this->program, 'partner' => $this->partner, 'distribution' => $this->distribution, 'visitor' => $this->visitor];
        $first = $this->first();
        if ($this->view === 'month') {
            // The week starts on Saturday.
            $from = $first->startOfWeek(CarbonImmutable::SATURDAY);
            $to = $first->endOfMonth()->endOfWeek(CarbonImmutable::FRIDAY)->startOfDay();
        } elseif ($this->view === 'week') {
            $from = $this->weekStart();
            $to = $from->addDays(6);
        } else {
            $from = CarbonImmutable::today();
            $to = $from->addDays((int) $this->days);
        }
        $all = $unified->events($user, $this->centerId, $from->toDateString(), $to->toDateString(), $filters);
        $events = $all->reject(fn ($e) => in_array($e->kind, $this->hide, true));
        $manages = $this->can('distributions.manage');
        $adding = $this->adding === 'slot' && $manages ? (int) ($this->form['distribution'] ?? 0) : 0;
        // What is already booked at the hours being typed, so a clash is seen before saving.
        $busy = [];
        if ($this->adding === 'slot' && $manages) {
            $dates = array_values(array_filter(array_column($this->form['times'] ?? [], 'date'), fn ($d) => preg_match('/\A20\d{2}-\d{2}-\d{2}\z/', (string) $d) === 1));
            $booked = $dates ? $service->slots($user, $this->centerId, min($dates), max($dates))->whereNull('cancelled_at') : collect();
            foreach ($this->form['times'] ?? [] as $n => $row) {
                $busy[$n] = $booked->where('slot_date', $row['date'])->where('start_time', $row['start'])->values();
            }
        }
        $views = $this->can('distributions.view');

        return view('livewire.distributions.calendar', [
            'booked' => $adding ? $service->dates($user, $this->centerId, $adding) : collect(),
            'busy' => $busy,
            'first' => $first,
            'from' => $from,
            'to' => $to,
            'byDay' => $events->groupBy('date'),
            // Counted inside the month itself, not in the days of its neighbours that fill the grid.
            'counts' => $all->when($this->view === 'month', fn ($c) => $c->filter(fn ($e) => str_starts_with($e->date, $first->format('Y-m'))))->where('off', false)->countBy('kind'),
            'kinds' => $unified->kinds($user, $this->centerId),
            'addable' => $unified->addable($user, $this->centerId),
            'alerts' => ($views ? array_diff_key($service->reminders($user, $this->centerId), ['upcoming' => 1]) : []) + ['undated' => $unified->undated($user, $this->centerId)],
            'dayEvents' => $this->day ? $unified->events($user, $this->centerId, $this->day, $this->day) : collect(),
            'editing' => $this->slotId ? $service->slot($user, $this->centerId, $this->slotId) : null,
            'item' => $this->item(),
            'formLists' => $adding ? $service->lists($user, $this->centerId, $adding) : collect(),
            'canManage' => $manages,
            'mayTell' => app(Reminders::class)->mayTell($user, $this->centerId),
            'visitTypes' => $this->adding === 'visit' ? app(VisitService::class)->lookups($user, $this->centerId)['types'] : [],
            'families' => $this->adding === 'visit' && $this->familyId === 0 && trim($this->familySearch) !== '' && $this->can('visits.manage') ? FamilyCodes::candidates([$this->centerId], $this->familySearch) : [],
            'familyCode' => $this->familyId ? $this->code($this->familyId) : '',
            'centers' => $this->centers(),
            'fields' => $this->askFields(),
            'distributions' => $this->adding === 'slot' && $manages ? $service->distributions($user, $this->centerId) : collect(),
        ])->layout('components.layouts.hc', ['title' => __('calendar.title')]);
    }

    private function code(int $family): string
    {
        $row = DB::table('families')->where('id', $family)->where('center_id', $this->centerId)->first(['code', 'city_id']);

        return $row === null ? '' : FamilyCodes::show($row->code, $row->city_id === null ? null : (int) $row->city_id);
    }

    /** The open visit, complaint or reminder as its window shows it. */
    private function item(): ?object
    {
        [$user, $center, $id, $route] = [auth()->user(), $this->centerId, $this->itemId, ['locale' => app()->getLocale(), 'center' => $this->centerId]];
        if ($this->itemKind === 'visit') {
            $p = app(VisitService::class)->profile($user, $center, $id);
            $code = $this->code((int) $p['visit']['family_id']);

            return (object) ['title' => $p['type']['name'] ?? __('calendar.kind.visit'), 'code' => $code, 'by' => implode('، ', array_column($p['visitors'], 'name')), 'can' => $this->can('visits.manage') && $p['visit']['state'] === 'scheduled',
                'date' => substr((string) $p['visit']['scheduled_on'], 0, 10), 'time' => (string) $p['visit']['scheduled_time'], 'late' => substr((string) $p['visit']['scheduled_on'], 0, 10) < now()->toDateString(), 'text' => DB::table('visit_types')->where('id', $p['visit']['visit_type_id'])->where(fn ($w) => $w->where('name_ar', $p['visit']['name'])->orWhere('name_en', $p['visit']['name']))->exists() ? '' : (string) $p['visit']['name'],
                'url' => route('visits.show', $route + ['visit' => $id]), 'family' => $this->can('families.view') ? route('families.show', $route + ['family' => $p['visit']['family_id']]) : null];
        }
        if ($this->itemKind === 'complaint') {
            $c = app(ComplaintService::class)->find($user, $center, $id);

            return (object) ['title' => __('calendar.kind.complaint'), 'code' => $this->code((int) $c->family_id), 'by' => $c->assignee_name ?? __('complaints.unassigned'), 'can' => $this->can('complaints.manage') && $c->status !== 'closed',
                'date' => substr((string) $c->follow_up_on, 0, 10), 'time' => '', 'late' => substr((string) $c->follow_up_on, 0, 10) < now()->toDateString(), 'text' => mb_strimwidth((string) $c->description, 0, 240, '…'),
                'url' => route('complaints.show', $route + ['complaint' => $id]), 'family' => $this->can('families.view') ? route('families.show', $route + ['family' => $c->family_id]) : null];
        }
        if ($this->itemKind === 'reminder') {
            $r = app(Reminders::class)->find($user, $center, $id);

            return (object) ['title' => $r->title, 'code' => '', 'by' => (string) $r->writer, 'can' => $r->own, 'date' => $r->remind_on, 'time' => (string) $r->start_time, 'late' => false, 'text' => (string) $r->note, 'url' => null, 'family' => null, 'row' => $r];
        }

        return null;
    }
}
