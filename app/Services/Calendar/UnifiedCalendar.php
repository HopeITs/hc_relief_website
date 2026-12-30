<?php

namespace App\Services\Calendar;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Distributions\Calendar as Slots;
use App\Services\Payouts\PartnerScope;
use App\Services\Transfer\Transforms;
use App\Support\FamilyCodes;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One calendar for every date (R23): distribution dates, scheduled visits, complaint follow-ups, reminders, and the days the program
 * itself sets. Each kind is read with the capability of its own page and changed by its own service, so this class only gathers.
 * A partner's own staff see their partner's distribution dates and their own reminders.
 */
final class UnifiedCalendar
{
    /** kind => icon */
    public const KINDS = ['slot' => 'wallet', 'visit' => 'home-heart', 'complaint' => 'mail', 'reminder' => 'bell', 'deadline' => 'flag'];

    /** What each filter can be asked of; a kind that has no such thing leaves the calendar while the filter is on. */
    private const FILTERS = ['slot' => ['program', 'partner', 'distribution'], 'visit' => ['program', 'partner', 'visitor'], 'complaint' => ['program', 'partner'], 'reminder' => [], 'deadline' => []];

    public function __construct(private AccountAccess $access, private PartnerScope $scope, private Slots $slots, private Reminders $reminders) {}

    /** @return list<string> the kinds this account may see here */
    public function kinds(Account $actor, int $center): array
    {
        $can = fn (string $c) => $this->access->check($actor, $center, $c);

        return array_keys(array_filter([
            'slot' => $can('distributions.view') || $can('payouts.partner'), 'visit' => $can('visits.view'), 'complaint' => $can('complaints.view'),
            'reminder' => true, 'deadline' => $can('balances.view') || $can('criteria.manage'),
        ]));
    }

    /** @return list<string> the kinds it may add */
    public function addable(Account $actor, int $center): array
    {
        return array_keys(array_filter(['slot' => $this->access->check($actor, $center, 'distributions.manage'), 'visit' => $this->access->check($actor, $center, 'visits.manage'), 'reminder' => true]));
    }

    /**
     * Every date of the period, by day and time.
     *
     * @param  array{program?: mixed, partner?: mixed, distribution?: mixed, visitor?: mixed}  $filters
     * @return Collection<int, object{key: string, kind: string, id: int, date: string, time: ?string, clock: string, title: string, sub: string, late: bool, off: bool, clash: bool, odd: bool, movable: bool, url: ?string, slot: ?object}>
     */
    public function events(Account $actor, int $center, string $from, string $to, array $filters = []): Collection
    {
        $this->reminders->authorize($actor, $center);
        $asked = array_keys(array_filter(array_map(fn ($v) => Multi::ids($v) !== [], $filters)));
        $all = collect();
        foreach ($this->kinds($actor, $center) as $kind) {
            if (array_diff($asked, self::FILTERS[$kind]) === []) {
                $all = $all->concat($this->{$kind.'s'}($actor, $center, $from, $to, $filters));
            }
        }

        return $all->sortBy([['date', 'asc'], [fn ($a, $b) => ($a->time ?? '') <=> ($b->time ?? ''), 'asc'], ['title', 'asc']])->values();
    }

    private function event(string $kind, int|string $id, string $date, ?string $time, string $title, string $sub, array $more = []): object
    {
        return (object) ($more + ['key' => $kind.'-'.$id.'-'.$date, 'kind' => $kind, 'id' => (int) $id, 'date' => $date, 'time' => $time, 'clock' => $time === null ? '' : Slots::label($time),
            'title' => $title, 'sub' => $sub, 'late' => false, 'off' => false, 'clash' => false, 'odd' => false, 'movable' => false, 'url' => null, 'slot' => null]);
    }

    private static function name(object $row): string
    {
        return (string) (app()->getLocale() === 'ar' ? $row->name_ar : ($row->name_en ?: $row->name_ar));
    }

    private function slots(Account $actor, int $center, string $from, string $to, array $filters): Collection
    {
        $rows = $this->slots->slots($actor, $center, $from, $to, $filters);
        // Two appointments on the same day and time are flagged, never refused.
        $clashes = $rows->whereNull('cancelled_at')->whereNotNull('start_time')->groupBy(fn ($s) => $s->slot_date.' '.$s->start_time)
            ->filter(fn ($group) => $group->count() > 1)->flatten(1)->pluck('id')->flip();
        $manage = $this->access->check($actor, $center, 'distributions.manage');

        return $rows->map(fn ($s) => $this->event('slot', $s->id, $s->slot_date, $s->start_time, self::name($s), (string) $s->distribution, [
            'clock' => $s->start_time ? Slots::label($s->start_time) : (string) $s->slot_time, 'off' => $s->cancelled_at !== null, 'clash' => $clashes->has($s->id), 'odd' => $s->odd_hour && $s->cancelled_at === null,
            'movable' => $manage && $s->cancelled_at === null, 'slot' => $s,
            'url' => route('payouts.show', ['locale' => app()->getLocale(), 'center' => $center, 'partner' => $s->distribution_partner_id]),
        ]));
    }

    /** Only the families of these partners and funders, by the enrolment that is active now. */
    private function ofPartner(Builder $query, array $filters): Builder
    {
        [$programs, $partners] = [Multi::ids($filters['program'] ?? null), Multi::ids($filters['partner'] ?? null)];

        return $query->when($programs !== [] || $partners !== [], fn (Builder $q) => $q->whereExists(fn (Builder $e) => $e->selectRaw('1')->from('family_enrollments as fe')
            ->join('partner_programs as pp', 'pp.id', '=', 'fe.partner_program_id')->whereColumn('fe.family_id', 'f.id')->where('fe.is_active', true)->whereNull('fe.deleted_at')
            ->when($programs !== [], fn (Builder $w) => $w->whereIn('pp.program_id', $programs))->when($partners !== [], fn (Builder $w) => $w->whereIn('pp.partner_id', $partners))));
    }

    private function visits(Account $actor, int $center, string $from, string $to, array $filters): Collection
    {
        $visitors = Multi::ids($filters['visitor'] ?? null);
        $rows = $this->ofPartner(DB::table('visits as v')->join('families as f', 'f.id', '=', 'v.family_id')->join('visit_types as t', 't.id', '=', 'v.visit_type_id'), $filters)
            ->where('v.center_id', $center)->whereNull('v.deleted_at')->whereNull('f.deleted_at')->where('v.state', 'scheduled')->whereBetween('v.scheduled_on', [$from, $to])
            ->when($visitors !== [], fn (Builder $q) => $q->whereExists(fn (Builder $e) => $e->selectRaw('1')->from('visit_visitors as vv')->whereColumn('vv.visit_id', 'v.id')->whereNull('vv.deleted_at')->whereIn('vv.visitor_id', $visitors)))
            ->orderBy('v.id')->get(['v.id', 'v.scheduled_on', 'v.scheduled_time', 'v.name', 'f.code', 'f.city_id', 't.name_ar', 't.name_en']);
        $teams = DB::table('visit_visitors as vv')->join('visitors as s', 's.id', '=', 'vv.visitor_id')->whereIn('vv.visit_id', $rows->pluck('id')->all() ?: [0])->whereNull('vv.deleted_at')
            ->orderBy('vv.position')->get(['vv.visit_id', 's.name_ar', 's.name_en'])->groupBy('visit_id');
        $manage = $this->access->check($actor, $center, 'visits.manage');
        $today = now()->toDateString();

        return $rows->map(function ($v) use ($teams, $manage, $today, $center) {
            $day = substr((string) $v->scheduled_on, 0, 10);
            $team = $teams->get($v->id, collect())->map(self::name(...))->implode('، ');
            $time = Transforms::clock($v->scheduled_time);

            return $this->event('visit', $v->id, $day, $time, FamilyCodes::show($v->code, $v->city_id === null ? null : (int) $v->city_id), implode(' · ', array_filter([in_array($v->name, [null, '', $v->name_ar, $v->name_en], true) ? self::name($v) : $v->name, $team])),
                ['late' => $day < $today, 'movable' => $manage, 'clock' => $time === null ? (string) $v->scheduled_time : Slots::label($time), 'url' => route('visits.show', ['locale' => app()->getLocale(), 'center' => $center, 'visit' => $v->id])]);
        });
    }

    private function complaints(Account $actor, int $center, string $from, string $to, array $filters): Collection
    {
        $rows = $this->ofPartner(DB::table('complaints as c')->join('families as f', 'f.id', '=', 'c.family_id')->leftJoin('accounts as a', 'a.id', '=', 'c.assigned_to'), $filters)
            ->where('c.center_id', $center)->whereNull('c.deleted_at')->whereNull('f.deleted_at')->where('c.status', '<>', 'closed')->whereBetween('c.follow_up_on', [$from, $to])
            ->orderBy('c.id')->get(['c.id', 'c.follow_up_on', 'f.code', 'f.city_id', 'a.name as assignee']);
        $manage = $this->access->check($actor, $center, 'complaints.manage');
        $today = now()->toDateString();

        return $rows->map(function ($c) use ($manage, $today, $center) {
            $day = substr((string) $c->follow_up_on, 0, 10);

            return $this->event('complaint', $c->id, $day, null, FamilyCodes::show($c->code, $c->city_id === null ? null : (int) $c->city_id), $c->assignee ?? __('complaints.unassigned'),
                ['late' => $day < $today, 'movable' => $manage, 'url' => route('complaints.show', ['locale' => app()->getLocale(), 'center' => $center, 'complaint' => $c->id])]);
        });
    }

    private function reminders(Account $actor, int $center, string $from, string $to, array $filters): Collection
    {
        return $this->reminders->between($actor, $center, $from, $to)->map(fn ($r) => $this->event('reminder', $r->id, $r->on, $r->start_time, $r->title,
            implode(' · ', array_filter([$r->audience === 'team' ? __('calendar.for_team') : __('calendar.for_me'), $r->repeats ? __('calendar.repeat.'.$r->repeats) : null])),
            ['movable' => $r->own && $r->repeats === null]));
    }

    /** The last day of a budget and of the criteria: set on their own pages, only shown here. */
    private function deadlines(Account $actor, int $center, string $from, string $to, array $filters): Collection
    {
        $out = collect();
        $route = ['locale' => app()->getLocale()];
        if ($this->access->check($actor, $center, 'balances.view')) {
            $out = $out->concat(DB::table('budgets')->where('center_id', $center)->whereNull('deleted_at')->whereBetween('ends_on', [$from, $to])->orderBy('id')->get(['id', 'name', 'ends_on'])
                ->map(fn ($b) => $this->event('deadline', $b->id, substr($b->ends_on, 0, 10), null, $b->name, __('calendar.budget_ends'), ['key' => 'budget-'.$b->id, 'url' => route('budgets.index', $route + ['center' => $center, 'budget' => $b->id])])));
        }
        if ($this->access->check($actor, $center, 'criteria.manage')) {
            $out = $out->concat(DB::table('eligibility_criteria')->where('is_active', true)->whereBetween('valid_to', [$from, $to])->groupBy('valid_to')->selectRaw('valid_to, COUNT(*) as n')->get()
                ->map(fn ($c) => $this->event('deadline', 0, substr($c->valid_to, 0, 10), null, __('calendar.criteria_end'), trans_choice('calendar.criteria_count', (int) $c->n, ['count' => $c->n]), ['key' => 'criteria-'.$c->valid_to, 'url' => route('criteria.index', $route)])));
        }

        return $out;
    }

    /** Partner lists with families and no date at all, of distributions of the last two months or later. */
    public function undated(Account $actor, int $center): Collection
    {
        return $this->access->check($actor, $center, 'distributions.manage') ? $this->slots->undated($actor, $center) : collect();
    }

    public function partnerOnly(Account $actor, int $center): bool
    {
        return $this->scope->restricted($actor, $center);
    }
}
