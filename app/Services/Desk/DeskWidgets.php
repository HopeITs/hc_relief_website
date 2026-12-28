<?php

namespace App\Services\Desk;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Distributions\Calendar;
use App\Services\Distributions\DistributionSteps;
use App\Services\Payouts\OrphanRows;
use App\Services\Payouts\PartnerScope;
use App\Support\Navigation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "My desk": the catalogue of everything an account can put on its home page, and the data of each piece. A widget shows only when the
 * account holds the capability that opens its page; it is a count, a list or a link and never changes a statistic's definition.
 * The account picks and orders its own widgets (account_desk_layouts); the defaults below apply until it does.
 */
final class DeskWidgets
{
    /** key => [group, kind, size, capability|null, icon, route|null]. Titles and notes: lang desk.w.<key> and desk.wd.<key>. */
    public const CATALOG = [
        'tasks' => ['work', 'tasks', 'l', null, 'task', null],
        'stage' => ['distributions', 'stage', 'l', 'distributions.view', 'wallet', 'distributions.index'],
        'attention' => ['work', 'attention', 'm', null, 'bell', null],
        'week' => ['distributions', 'week', 'm', 'distributions.view', 'calendar', 'distributions.calendar'],
        'activity' => ['admin', 'activity', 'm', 'audit.view', 'clock', 'admin.audit'],
        'partner_lists' => ['distributions', 'partner_lists', 'l', 'payouts.partner', 'clipboard', 'distribution-lists.index'],

        'visits_due' => ['visits', 'stat', 's', 'visits.view', 'calendar', 'visits.index'],
        'visits_week' => ['visits', 'stat', 's', 'visits.view', 'calendar', 'visits.index'],
        'visits_month' => ['visits', 'stat', 's', 'visits.view', 'check', 'visits.index'],
        'my_complaints' => ['complaints', 'stat', 's', 'complaints.view', 'clipboard', 'complaints.index'],
        'unassigned_complaints' => ['complaints', 'stat', 's', 'complaints.manage', 'clipboard', 'complaints.index'],
        'open_complaints' => ['complaints', 'stat', 's', 'complaints.view', 'clipboard', 'complaints.index'],
        'active_families' => ['families', 'stat', 's', 'families.view', 'home-heart', 'families.active'],
        'new_families' => ['families', 'stat', 's', 'families.view', 'plus', 'families.index'],
        'suitable_unvisited' => ['visits', 'stat', 's', 'families.view', 'home-heart', 'families.index'],
        'families_total' => ['families', 'stat', 's', 'families.view', 'home-heart', 'families.index'],
        'people_total' => ['families', 'stat', 's', 'people.view', 'user', 'people.index'],
        'lists_pending' => ['distributions', 'stat', 's', 'distributions.view', 'clipboard', 'distribution-lists.index'],
        'receipts_month' => ['distributions', 'stat', 's', 'distributions.view', 'check', 'families.aid'],
        'slots_upcoming' => ['distributions', 'stat', 's', 'distributions.view', 'calendar', 'distributions.calendar'],
        'slots_unapproved' => ['distributions', 'stat', 's', 'distributions.view', 'calendar', 'distributions.calendar'],
        'slots_overdue' => ['distributions', 'stat', 's', 'distributions.view', 'calendar', 'distributions.calendar'],
        'orphan_payouts' => ['distributions', 'stat', 's', 'distributions.view', 'clipboard', 'distributions.orphans'],
        'distributions_year' => ['distributions', 'stat', 's', 'distributions.view', 'wallet', 'distributions.index'],
        'denied_today' => ['admin', 'stat', 's', 'audit.view', 'shield', 'admin.audit'],
    ];

    public const GROUPS = ['work', 'families', 'visits', 'complaints', 'distributions', 'admin', 'shortcuts'];

    private ?array $memoTasks = null;

    private ?array $memoSlots = null;

    public function __construct(private AccountAccess $access, private Calendar $calendar, private DistributionSteps $steps, private OrphanRows $orphans, private PartnerScope $scope) {}

    /** What this account may add: key => meta, in catalogue order, then one link for every page of its sidebar. */
    public function available(Account $actor, int $center): array
    {
        $out = [];
        foreach (self::CATALOG as $key => [$group, $kind, $size, $capability, $icon, $route]) {
            if ($key === 'tasks' || $key === 'attention') {
                $ok = $this->access->check($actor, $center, 'visits.view') || $this->access->check($actor, $center, 'complaints.view') || $this->access->check($actor, $center, 'distributions.view');
            } else {
                $ok = $capability === null || $this->access->check($actor, $center, $capability);
            }
            if ($ok) {
                $out[$key] = compact('group', 'kind', 'size', 'icon', 'route');
            }
        }
        foreach (Navigation::for($actor) as $items) {
            foreach ($items as $item) {
                if ($item['key'] !== 'home') {
                    $out['go:'.$item['key']] = ['group' => 'shortcuts', 'kind' => 'link', 'size' => 's', 'icon' => $item['icon'], 'route' => null, 'url' => $item['url'], 'nav' => $item['key']];
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    public function defaults(Account $actor, int $center): array
    {
        $keys = $this->scope->restricted($actor, $center)
            ? ['partner_lists']
            : ['tasks', 'stage', 'attention', 'week', 'active_families', 'visits_month', 'receipts_month', 'open_complaints'];
        $available = $this->available($actor, $center);

        return array_values(array_filter($keys, fn ($k) => isset($available[$k])));
    }

    /** The account's saved order, or the defaults; only widgets it can still use. @return list<string> */
    public function layout(Account $actor, int $center): array
    {
        $saved = DB::table('account_desk_layouts')->where('account_id', $actor->id)->value('widgets');
        $keys = $saved === null ? $this->defaults($actor, $center) : (array) json_decode((string) $saved, true);
        $available = $this->available($actor, $center);

        return array_values(array_unique(array_filter($keys, fn ($k) => is_string($k) && isset($available[$k]))));
    }

    /**
     * Saves the new order of the widgets shown on the desk. A stored key that is not shown here (a card of a newer version, or one the
     * account may not open now) stays in the list, so working on this version never loses it; only a reset clears the list.
     *
     * @param  list<string>  $keys
     */
    public function save(Account $actor, int $center, array $keys): void
    {
        DB::transaction(function () use ($actor, $center, $keys): void {
            $saved = DB::table('account_desk_layouts')->where('account_id', $actor->id)->lockForUpdate()->value('widgets');
            $available = $this->available($actor, $center);
            $next = array_values($keys);
            $merged = [];
            // Each shown key takes the place of the shown one before it; what is not shown keeps its place between them.
            foreach ($saved === null ? [] : (array) json_decode((string) $saved, true) as $key) {
                if (! is_string($key) || ! isset($available[$key])) {
                    $merged[] = $key;
                } elseif ($next !== []) {
                    $merged[] = array_shift($next);
                }
            }
            DB::table('account_desk_layouts')->updateOrInsert(['account_id' => $actor->id], ['widgets' => json_encode([...$merged, ...$next]), 'updated_at' => now(), 'created_at' => now()]);
        });
    }

    public function reset(Account $actor): void
    {
        DB::table('account_desk_layouts')->where('account_id', $actor->id)->update(['widgets' => null, 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- data

    /** One stat: value, optional note, tone. @return array{value: int|string, note: ?string, tone: string} */
    public function stat(string $key, Account $actor, int $center): array
    {
        $today = now()->toDateString();
        $month = now()->startOfMonth()->toDateString();
        $prev = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $open = fn () => DB::table('complaints')->where('center_id', $center)->whereNull('deleted_at')->whereIn('status', ['new', 'under_review']);
        $visits = fn () => DB::table('visits')->where('center_id', $center)->whereNull('deleted_at');
        $families = fn () => DB::table('families')->where('center_id', $center)->whereNull('deleted_at');
        $receipts = fn () => DB::table('payout_list_items')->where('center_id', $center)->whereNull('deleted_at')->where('is_received', true);
        $vs = fn (int $before) => ['note' => $before === 0 ? null : trans('desk.vs_prev', ['n' => number_format($before)]), 'tone' => 'neutral'];
        $warn = fn (int $n, string $bad = 'warn') => $n > 0 ? $bad : 'ok';

        switch ($key) {
            case 'visits_due':
                $n = $visits()->where('state', 'scheduled')->where('scheduled_on', '<=', $today)->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n)];
            case 'visits_week':
                $n = $visits()->where('state', 'scheduled')->where('scheduled_on', '>', $today)->where('scheduled_on', '<=', now()->addDays(7)->toDateString())->count();

                return ['value' => $n, 'note' => null, 'tone' => 'neutral'];
            case 'visits_month':
                $n = $visits()->where('state', 'done')->where('visited_on', '>=', $month)->count();

                return ['value' => $n] + $vs($visits()->where('state', 'done')->where('visited_on', '>=', $prev)->where('visited_on', '<', $month)->count());
            case 'my_complaints':
                $n = $open()->where('assigned_to', $actor->id)->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n)];
            case 'unassigned_complaints':
                $n = $open()->whereNull('assigned_to')->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n)];
            case 'open_complaints':
                $n = $open()->count();

                return ['value' => $n, 'note' => $n === 0 ? trans('desk.all_closed') : null, 'tone' => $warn($n)];
            case 'active_families':
                // The same families the active page lists.
                return ['value' => DB::table('family_enrollments')->where('center_id', $center)->where('is_active', true)->whereNull('deleted_at')->whereIn('family_id', $families()->select('id'))->distinct()->count('family_id'), 'note' => null, 'tone' => 'neutral'];

            case 'suitable_unvisited':
                $n = $families()->where('visit_suitable', true)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('visits as v')->whereColumn('v.family_id', 'families.id')->whereNull('v.deleted_at')->where('v.state', 'done')->where('v.visited_on', '>=', now()->subYear()->toDateString()))->count();

                return ['value' => $n, 'note' => null, 'tone' => $n > 0 ? 'warn' : 'ok'];
            case 'new_families':
                $n = $families()->where('created_at', '>=', $month.' 00:00:00')->count();

                return ['value' => $n] + $vs($families()->where('created_at', '>=', $prev.' 00:00:00')->where('created_at', '<', $month.' 00:00:00')->count());
            case 'families_total':
                return ['value' => $families()->count(), 'note' => null, 'tone' => 'neutral'];
            case 'people_total':
                return ['value' => DB::table('people')->where('center_id', $center)->whereNull('deleted_at')->count(), 'note' => null, 'tone' => 'neutral'];
            case 'lists_pending':
                $n = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.center_id', $center)
                    ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('dp.list_approved', false)->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n)];
            case 'receipts_month':
                $n = $receipts()->where('received_at', '>=', $month.' 00:00:00')->count();

                return ['value' => $n] + $vs($receipts()->where('received_at', '>=', $prev.' 00:00:00')->where('received_at', '<', $month.' 00:00:00')->count());
            case 'slots_upcoming':
                return ['value' => $this->slotReminders($actor, $center)['upcoming']->count(), 'note' => null, 'tone' => 'neutral'];
            case 'slots_unapproved':
                $n = $this->slotReminders($actor, $center)['unapproved']->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n)];
            case 'slots_overdue':
                $n = $this->slotReminders($actor, $center)['overdue']->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n, 'danger')];
            case 'orphan_payouts':
                $n = $this->orphans->count($center);

                return ['value' => $n, 'note' => null, 'tone' => $warn($n)];
            case 'distributions_year':
                return ['value' => DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->where('distributed_on', '>=', now()->startOfYear()->toDateString())->count(), 'note' => null, 'tone' => 'neutral'];
            case 'denied_today':
                $n = DB::table('account_audit_events')->where('center_id', $center)->where('outcome', 'denied')->where('occurred_at', '>=', $today.' 00:00:00')->count();

                return ['value' => $n, 'note' => null, 'tone' => $warn($n, 'danger')];
        }

        return ['value' => 0, 'note' => null, 'tone' => 'neutral'];
    }

    private function slotReminders(Account $actor, int $center): array
    {
        return $this->memoSlots ??= $this->calendar->reminders($actor, $center);
    }

    /**
     * Everything waiting for this account, most urgent first. Each item: type, icon, kind (the wording), title, sub, days, bucket (overdue|today|week), url, action.
     *
     * @return list<array<string, mixed>>
     */
    public function tasks(Account $actor, int $center): array
    {
        if ($this->memoTasks !== null) {
            return $this->memoTasks;
        }
        $can = fn (string $c) => $this->access->check($actor, $center, $c);
        $locale = app()->getLocale();
        $today = now()->startOfDay();
        $age = fn (?string $d) => $d === null ? null : max(0, (int) Carbon::parse($d)->diffInDays($today));
        $items = [];

        if ($can('payouts.approve')) {
            $lists = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
                ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
                ->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('dp.receipt_approved', false)
                ->selectRaw('dp.id, dp.list_approved, dp.submitted_at, d.name as distribution, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, pa.name_ar, dp.title) as name_en')
                ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->selectRaw('COUNT(*)'), 'rows')
                ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->where('pl.is_received', true)->selectRaw('COUNT(*)'), 'got')
                ->orderByDesc('d.distributed_on')->limit(60)->get();
            foreach ($lists as $l) {
                $rows = (int) $l->rows;
                $url = route('payouts.show', ['locale' => $locale, 'center' => $center, 'partner' => $l->id]);
                $name = $locale === 'ar' ? $l->name_ar : $l->name_en;
                if (! $l->list_approved && $rows > 0) {
                    $items[] = $this->task('approval', 'shield', 'approve_list', $name, $l->distribution, null, 'today', $url, 'review');
                } elseif ($l->list_approved && $rows > 0 && ((int) $l->got === $rows || $l->submitted_at !== null)) {
                    $items[] = $this->task('approval', 'check', 'close_receipt', $name, $l->distribution, null, 'today', $url, 'close');
                }
            }
        }
        if ($can('visits.view')) {
            $due = DB::table('visits as v')->join('families as f', 'f.id', '=', 'v.family_id')->where('v.center_id', $center)->whereNull('v.deleted_at')->whereNull('f.deleted_at')
                ->where('v.state', 'scheduled')->where('v.scheduled_on', '<=', now()->addDays(7)->toDateString())->orderBy('v.scheduled_on')->limit(30)->get(['v.id', 'f.code', 'v.scheduled_on']);
            foreach ($due as $v) {
                $d = substr((string) $v->scheduled_on, 0, 10);
                $bucket = $d < $today->toDateString() ? 'overdue' : ($d === $today->toDateString() ? 'today' : 'week');
                $items[] = $this->task('visit', 'calendar', $bucket === 'week' ? 'visit_soon' : 'visit_due', $v->code, null, $bucket === 'week' ? null : $age($d), $bucket,
                    route('visits.show', ['locale' => $locale, 'center' => $center, 'visit' => $v->id]), 'visit', $d);
            }
        }
        if ($can('complaints.view')) {
            $manage = $can('complaints.manage');
            $rows = DB::table('complaints as c')->join('families as f', 'f.id', '=', 'c.family_id')->where('c.center_id', $center)->whereNull('c.deleted_at')->whereNull('f.deleted_at')
                ->whereIn('c.status', ['new', 'under_review'])->where(fn ($q) => $q->where('c.assigned_to', $actor->id)->when($manage, fn ($w) => $w->orWhereNull('c.assigned_to')))
                ->orderBy('c.received_on')->limit(30)->get(['c.id', 'f.code', 'c.received_on', 'c.assigned_to']);
            foreach ($rows as $c) {
                $d = $c->received_on === null ? null : substr((string) $c->received_on, 0, 10);
                $days = $age($d);
                $items[] = $this->task('complaint', 'clipboard', $c->assigned_to === null ? 'complaint_unassigned' : 'complaint_mine', $c->code, null, $days, ($days ?? 0) > 30 ? 'overdue' : 'today',
                    route('complaints.show', ['locale' => $locale, 'center' => $center, 'complaint' => $c->id]), $c->assigned_to === null ? 'assign' : 'open', $d);
            }
        }
        if ($can('distributions.view')) {
            $due = $this->slotReminders($actor, $center);
            $name = fn ($s) => $locale === 'ar' ? $s->name_ar : ($s->name_en ?: $s->name_ar);
            $link = fn ($s) => route('payouts.show', ['locale' => $locale, 'center' => $center, 'partner' => $s->distribution_partner_id]);
            foreach ($due['overdue'] as $s) {
                $items[] = $this->task('slot', 'warning', 'slot_overdue', $name($s), $s->distribution, $age($s->slot_date), 'overdue', $link($s), 'open', $s->slot_date);
            }
            foreach ($due['upcoming'] as $s) {
                $kind = ! $s->list_approved && $s->slot_date <= now()->addDays(3)->toDateString() ? 'slot_unapproved' : 'slot_soon';
                $items[] = $this->task('slot', 'calendar', $kind, $name($s), $s->distribution, null, $s->slot_date <= $today->toDateString() ? 'today' : 'week', $link($s), 'open', $s->slot_date,
                    $s->start_time ? Calendar::label($s->start_time) : $s->slot_time);
            }
        }
        $rank = ['overdue' => 0, 'today' => 1, 'week' => 2];
        usort($items, fn ($a, $b) => [$rank[$a['bucket']], -($a['days'] ?? 0)] <=> [$rank[$b['bucket']], -($b['days'] ?? 0)]);

        return $this->memoTasks = $items;
    }

    private function task(string $type, string $icon, string $kind, string $title, ?string $sub, ?int $days, string $bucket, string $url, string $action, ?string $date = null, ?string $time = null): array
    {
        return compact('type', 'icon', 'kind', 'title', 'sub', 'days', 'bucket', 'url', 'action', 'date', 'time');
    }

    /** @return array{overdue: int, today: int, week: int} */
    public function buckets(Account $actor, int $center): array
    {
        $c = ['overdue' => 0, 'today' => 0, 'week' => 0];
        foreach ($this->tasks($actor, $center) as $t) {
            $c[$t['bucket']]++;
        }

        return $c;
    }

    /** The distribution to follow: the latest one still open, else the latest. @return ?array<string, mixed> */
    public function stage(Account $actor, int $center): ?array
    {
        $latest = fn () => DB::table('distributions as d')->where('d.center_id', $center)->whereNull('d.deleted_at')->orderByDesc('d.distributed_on')->orderByDesc('d.id');
        $row = $latest()->whereExists(fn ($q) => $q->select(DB::raw(1))->from('distribution_partners as dp')->whereColumn('dp.distribution_id', 'd.id')->whereNull('dp.deleted_at')->where('dp.receipt_approved', false))
            ->first(['d.id', 'd.name', 'd.distributed_on']) ?? $latest()->first(['d.id', 'd.name', 'd.distributed_on']);
        if ($row === null) {
            return null;
        }
        $ids = DB::table('distribution_partners')->where('center_id', $center)->where('distribution_id', $row->id)->whereNull('deleted_at')->pluck('id');
        $count = fn (bool $received) => $ids->isEmpty() ? 0 : DB::table('payout_list_items')->where('center_id', $center)->whereIn('distribution_partner_id', $ids)->whereNull('deleted_at')->when($received, fn ($q) => $q->where('is_received', true))->count();
        $steps = $this->steps->for($center, (int) $row->id, app()->getLocale());
        $current = collect($steps['items'])->firstWhere('state', 'current');

        return ['name' => $row->name, 'date' => $row->distributed_on === null ? null : substr((string) $row->distributed_on, 0, 7), 'steps' => $steps['items'], 'done' => $steps['done'],
            'current' => $current['key'] ?? null, 'rows' => $count(false), 'received' => $count(true), 'url' => $current['url'] ?? ($steps['items'][0]['url'] ?? null)];
    }

    /** Things that look wrong and have a page to fix them: only the non-zero ones. @return list<array{key: string, count: int, url: string, tone: string}> */
    public function attention(Account $actor, int $center): array
    {
        $out = [];
        $add = function (string $key, int $count, string $route, string $tone = 'warn') use (&$out): void {
            if ($count > 0) {
                $out[] = ['key' => $key, 'count' => $count, 'url' => route($route, ['locale' => app()->getLocale()]), 'tone' => $tone];
            }
        };
        $can = fn (string $c) => $this->access->check($actor, $center, $c);
        if ($can('distributions.view')) {
            $add('orphan_payouts', $this->orphans->count($center), 'distributions.orphans');
            $add('slots_overdue', $this->slotReminders($actor, $center)['overdue']->count(), 'distributions.calendar', 'danger');
            $add('slots_unapproved', $this->slotReminders($actor, $center)['unapproved']->count(), 'distributions.calendar');
        }
        if ($can('complaints.manage')) {
            $add('unassigned_complaints', DB::table('complaints')->where('center_id', $center)->whereNull('deleted_at')->whereIn('status', ['new', 'under_review'])->whereNull('assigned_to')->count(), 'complaints.index');
        }
        if ($can('audit.view')) {
            $add('denied_today', DB::table('account_audit_events')->where('center_id', $center)->where('outcome', 'denied')->where('occurred_at', '>=', now()->toDateString().' 00:00:00')->count(), 'admin.audit', 'danger');
        }

        return $out;
    }

    /** The next seven days with the distribution appointments of each. @return list<array{date: string, slots: list<object>}> */
    public function week(Account $actor, int $center): array
    {
        $slots = $this->calendar->slots($actor, $center, now()->toDateString(), now()->addDays(6)->toDateString())->whereNull('cancelled_at');
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = now()->addDays($i)->toDateString();
            $days[] = ['date' => $d, 'slots' => $slots->where('slot_date', $d)->values()->all()];
        }

        return $days;
    }

    /** The last events of the center's log. @return list<object> */
    public function activity(Account $actor, int $center, int $limit = 8): array
    {
        return DB::table('account_audit_events as e')->leftJoin('accounts as a', 'a.id', '=', 'e.account_id')->where('e.center_id', $center)->orderByDesc('e.occurred_at')->orderByDesc('e.id')->limit($limit)
            ->get(['e.event_type', 'e.outcome', 'e.occurred_at', 'a.name as who'])->all();
    }

    /** The payout lists of the account's own partners. @return list<array<string, mixed>> */
    public function partnerLists(Account $actor, int $center): array
    {
        $partners = $this->scope->partners($actor, $center);
        if ($partners === []) {
            return [];
        }
        $locale = app()->getLocale();
        $rows = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->where('dp.center_id', $center)->whereIn('pa.id', $partners)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->orderBy('dp.receipt_approved')->orderByDesc('d.distributed_on')->limit(12)
            ->selectRaw('dp.id, dp.list_approved, dp.receipt_approved, dp.submitted_at, d.name as distribution, pa.name_ar, pa.name_en')
            ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->selectRaw('COUNT(*)'), 'rows')
            ->selectSub(DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->where('pl.is_received', true)->selectRaw('COUNT(*)'), 'got')
            ->selectSub(DB::table('distribution_slots as s')->whereColumn('s.distribution_partner_id', 'dp.id')->whereNull('s.deleted_at')->whereNull('s.cancelled_at')->where('s.slot_date', '>=', now()->toDateString())->selectRaw('MIN(s.slot_date)'), 'next_slot')
            ->get();

        return $rows->map(fn ($r) => ['name' => $locale === 'ar' ? $r->name_ar : ($r->name_en ?: $r->name_ar), 'distribution' => $r->distribution, 'rows' => (int) $r->rows, 'received' => (int) $r->got,
            'state' => $r->receipt_approved ? 'receipt_approved' : ($r->list_approved ? ($r->submitted_at ? 'submitted' : 'approved') : 'draft'), 'next' => $r->next_slot === null ? null : substr((string) $r->next_slot, 0, 10),
            'url' => route('payouts.show', ['locale' => $locale, 'center' => $center, 'partner' => $r->id])])->all();
    }
}
