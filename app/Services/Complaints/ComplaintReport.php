<?php

namespace App\Services\Complaints;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\Filters\Multi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * T23: complaint figures of a center and year (by the date the complaint was received): totals by status, by "within criteria" and by month,
 * the load of each assignee, the average days to resolve and the complaints that ended in a benefit. Every table is a breakdown of the same
 * set of complaints, so each one adds up to the total. Needs complaints.view and reports.view in the center; checked on every call.
 */
final class ComplaintReport
{
    public function __construct(private AccountAccess $access) {}

    private function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'complaints.view') && $this->access->check($actor, $center, 'reports.view'), 403);
    }

    /** @return Collection<int, int> years that have complaints, newest first */
    public function years(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('complaints')->where('center_id', $center)->whereNull('deleted_at')->whereNotNull('received_on')->selectRaw('DISTINCT YEAR(received_on) y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y);
    }

    /** @return array{total:int, priority_open:int, benefited:int, avg_days: ?float, by_status: array<string,int>, by_within: array<string,int>, by_month: array<int,int>, by_assignee: Collection} */
    public function report(Account $actor, int $center, int|array|null $year): array
    {
        $this->authorize($actor, $center);
        $years = Multi::ids($year);
        $base = fn () => DB::table('complaints as c')->where('c.center_id', $center)->whereNull('c.deleted_at')->when($years !== [], fn ($q) => $q->whereIn(DB::raw('YEAR(c.received_on)'), $years));
        $byStatus = array_fill_keys(ComplaintService::STATUSES, 0);
        foreach ($base()->selectRaw('c.status, COUNT(*) n')->groupBy('c.status')->get() as $r) {
            $byStatus[$r->status] = (int) $r->n;
        }
        $byWithin = array_fill_keys(ComplaintService::WITHIN, 0);
        foreach ($base()->selectRaw('c.within_criteria w, COUNT(*) n')->groupBy('c.within_criteria')->get() as $r) {
            $byWithin[$r->w] = (int) $r->n;
        }
        $byMonth = array_fill(1, 12, 0);
        foreach ($base()->whereNotNull('c.received_on')->selectRaw('MONTH(c.received_on) m, COUNT(*) n')->groupBy('m')->get() as $r) {
            $byMonth[(int) $r->m] = (int) $r->n;
        }
        $avg = $base()->where('c.status', 'closed')->whereNotNull('c.resolved_at')->whereNotNull('c.received_on')->selectRaw('AVG(DATEDIFF(c.resolved_at, c.received_on)) d')->value('d');

        $assignees = $base()->leftJoin('accounts as a', 'a.id', '=', 'c.assigned_to')
            ->selectRaw("a.id, a.name, COUNT(*) total, SUM(c.status <> 'closed') open_count, SUM(c.status = 'closed') closed_count, AVG(CASE WHEN c.status = 'closed' THEN DATEDIFF(c.resolved_at, c.received_on) END) avg_days")
            ->groupBy('a.id', 'a.name')->orderByRaw('a.id IS NULL')->orderBy('a.name')->get()
            ->map(fn ($r) => (object) ['id' => $r->id, 'name' => $r->name, 'total' => (int) $r->total, 'open' => (int) $r->open_count, 'closed' => (int) $r->closed_count, 'avg_days' => $r->avg_days === null ? null : round((float) $r->avg_days, 1)]);

        return [
            'total' => array_sum($byStatus),
            'priority_open' => (int) $base()->where('c.is_priority', true)->where('c.status', '<>', 'closed')->count(),
            'benefited' => (int) $base()->whereNotNull('c.outcome')->where('c.outcome', '<>', '')->count(),
            'avg_days' => $avg === null ? null : round((float) $avg, 1),
            'by_status' => $byStatus, 'by_within' => $byWithin, 'by_month' => $byMonth, 'by_assignee' => $assignees,
        ];
    }
}
