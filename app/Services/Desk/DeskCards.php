<?php

namespace App\Services\Desk;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Distributions\Calendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * T26: "My desk" — the work waiting for this account in the current center, one card per task, each shown only when the account holds
 * the capability that opens its page. A card is a count and a link; it never changes a statistic's definition.
 */
final class DeskCards
{
    public function __construct(private AccountAccess $access, private Calendar $calendar) {}

    /** The next appointments, listed under the cards. Empty without distributions.view. */
    public function appointments(Account $actor, int $center, int $limit = 5): Collection
    {
        return $this->access->check($actor, $center, 'distributions.view') ? $this->calendar->reminders($actor, $center)['upcoming']->take($limit) : collect();
    }

    /** @return list<array{key: string, count: int, route: string, tone: string}> */
    public function for(Account $actor, int $center): array
    {
        AccountAccess::forget();
        $can = fn (string $capability) => $this->access->check($actor, $center, $capability);
        $today = now()->toDateString();
        $month = now()->startOfMonth()->toDateString();
        $open = fn () => DB::table('complaints')->where('center_id', $center)->whereNull('deleted_at')->whereIn('status', ['new', 'under_review']);
        $cards = [];

        if ($can('complaints.view')) {
            $cards[] = ['my_complaints', $open()->where('assigned_to', $actor->id)->count(), 'complaints.index', 'brand'];
        }
        if ($can('complaints.manage')) {
            $cards[] = ['unassigned_complaints', $open()->whereNull('assigned_to')->count(), 'complaints.index', 'warn'];
        }
        if ($can('visits.view')) {
            $cards[] = ['visits_due', DB::table('visits')->where('center_id', $center)->whereNull('deleted_at')->where('state', 'scheduled')->where('scheduled_on', '<=', $today)->count(), 'visits.index', 'warn'];
            $cards[] = ['visits_upcoming', DB::table('visits')->where('center_id', $center)->whereNull('deleted_at')->where('state', 'scheduled')->whereBetween('scheduled_on', [$today, now()->addDays(7)->toDateString()])->count(), 'visits.index', 'brand'];
        }
        if ($can('distributions.view')) {
            $cards[] = ['lists_pending', DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.center_id', $center)
                ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('dp.list_approved', false)->count(), 'distributions.index', 'warn'];
            $cards[] = ['receipts_month', DB::table('payout_list_items')->where('center_id', $center)->whereNull('deleted_at')->where('is_received', true)->where('received_at', '>=', $month.' 00:00:00')->count(), 'families.aid', 'neutral'];
        }
        if ($can('distributions.view')) {
            $due = $this->calendar->reminders($actor, $center);
            $cards[] = ['slots_upcoming', $due['upcoming']->count(), 'distributions.calendar', 'brand'];
            $cards[] = ['slots_unapproved', $due['unapproved']->count(), 'distributions.calendar', 'warn'];
            $cards[] = ['slots_overdue', $due['overdue']->count(), 'distributions.calendar', 'danger'];
        }
        if ($can('families.view')) {
            $cards[] = ['active_families', DB::table('family_enrollments')->where('center_id', $center)->where('is_active', true)->whereNull('deleted_at')->distinct()->count('family_id'), 'families.active', 'neutral'];
            $cards[] = ['suitable_unvisited', DB::table('families as fa')->where('fa.center_id', $center)->whereNull('fa.deleted_at')->where('fa.visit_suitable', true)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('visits as v')->whereColumn('v.family_id', 'fa.id')->whereNull('v.deleted_at')->where('v.state', 'done')->where('v.visited_on', '>=', now()->subYear()->toDateString()))->count(), 'families.index', 'warn'];
            $cards[] = ['new_families', DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->where('created_at', '>=', $month.' 00:00:00')->count(), 'families.index', 'neutral'];
        }
        if ($can('audit.view')) {
            $cards[] = ['denied_today', DB::table('account_audit_events')->where('center_id', $center)->where('outcome', 'denied')->where('occurred_at', '>=', $today.' 00:00:00')->count(), 'admin.audit', 'danger'];
        }

        return array_map(fn ($c) => ['key' => $c[0], 'count' => (int) $c[1], 'route' => $c[2], 'tone' => $c[3]], $cards);
    }

    /**
     * The records waiting longest: visits due and open complaints (mine, and the unassigned ones for who manages them).
     *
     * @return list<array{type: string, id: int, code: string, since: ?string, days: ?int}>
     */
    public function waiting(Account $actor, int $center, int $limit = 10): array
    {
        $can = fn (string $capability) => $this->access->check($actor, $center, $capability);
        $today = now()->startOfDay();
        $rows = collect();
        $read = fn (string $table, string $date, string $type) => DB::table($table.' as t')->join('families as f', 'f.id', '=', 't.family_id')
            ->where('t.center_id', $center)->whereNull('t.deleted_at')->whereNull('f.deleted_at')->orderByRaw("t.$date IS NULL")->orderBy("t.$date")->orderBy('t.id')->limit($limit)
            ->select(['t.id', 'f.code', "t.$date as since", DB::raw("'$type' as type")]);

        if ($can('visits.view')) {
            $rows = $rows->concat($read('visits', 'scheduled_on', 'visit')->where('t.state', 'scheduled')->where('t.scheduled_on', '<=', $today->toDateString())->get());
        }
        if ($can('complaints.view')) {
            $unassigned = $can('complaints.manage');
            $rows = $rows->concat($read('complaints', 'received_on', 'complaint')->whereIn('t.status', ['new', 'under_review'])
                ->where(fn ($q) => $q->where('t.assigned_to', $actor->id)->when($unassigned, fn ($w) => $w->orWhereNull('t.assigned_to')))->get());
        }

        return $rows->sortBy(fn ($r) => $r->since ?? '9999')->take($limit)->map(fn ($r) => ['type' => $r->type, 'id' => (int) $r->id, 'code' => (string) $r->code,
            'since' => $r->since, 'days' => $r->since === null ? null : max(0, (int) Carbon::parse($r->since)->diffInDays($today))])->values()->all();
    }
}
