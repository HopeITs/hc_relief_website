<?php

namespace App\Console\Commands;

use App\Services\AccountAuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-23: old distributions came from budgets too. One budget per center, funder, year and kind, worth what its distributions
 * took: the money that came in, or the lists plus admin costs where that is more. Run it after every data reload; it never touches a
 * distribution that has a budget, nor the figures of a budget somebody has edited since. --undo takes back only what it did.
 */
class BudgetsFromHistory extends Command
{
    protected $signature = 'budgets:from-history {--dry-run : show the budgets, change nothing} {--undo : remove the budgets this command made and unlink what it linked}';

    protected $description = 'Give the distributions that have no budget a yearly budget of their funder, with amounts from their own lists';

    private const EVENT = 'budgets.history_linked';

    public function handle(AccountAuditTrail $audit): int
    {
        return $this->option('undo') ? $this->undo($audit) : $this->build($audit);
    }

    private function build(AccountAuditTrail $audit): int
    {
        $dry = (bool) $this->option('dry-run');
        $table = [];
        DB::transaction(function () use ($audit, $dry, &$table) {
            $rows = DB::table('distributions as d')->leftJoin('programs as p', 'p.id', '=', 'd.program_id')->whereNull('d.deleted_at')->whereNull('d.budget_id')->orderBy('d.distributed_on')->orderBy('d.id')
                ->when(! $dry, fn ($q) => $q->lockForUpdate())->get(['d.id', 'd.center_id', 'd.program_id', 'd.kind', 'p.code', DB::raw('YEAR(COALESCE(d.distributed_on, d.created_at)) as year')]);
            foreach ($rows->groupBy(fn ($d) => implode('|', [$d->center_id, $d->program_id, $d->year, $d->kind])) as $group) {
                $d = $group->first();
                if ($d->program_id === null || $d->year === null) {
                    $table[] = ['—', $d->year, $d->kind, $group->count(), '', 'skipped: no funder'];

                    continue;
                }
                $name = 'ميزانية '.$d->code.' '.$d->year.($d->kind === 'cash' ? '' : ' (عيني)');
                $budget = DB::table('budgets')->where('center_id', $d->center_id)->where('name', $name)->first();
                $usable = $budget === null || ((int) $budget->program_id === (int) $d->program_id && $budget->kind === $d->kind && $budget->currency === 'SYP' && ($budget->deleted_at === null || $budget->updated_by === null));
                if (! $usable) {
                    $table[] = [$name, $d->year, $d->kind, $group->count(), '', 'skipped: the name is taken'];

                    continue;
                }
                $all = $group->pluck('id')->all();
                if ($budget !== null) {
                    $all = array_merge($all, DB::table('distributions')->where('budget_id', $budget->id)->whereNull('deleted_at')->pluck('id')->all());
                }
                $amount = $this->worth($all);
                // Somebody corrected the budget: its figures are theirs now.
                $theirs = $budget !== null && $budget->updated_by !== null;
                $table[] = [$name, $d->year, $d->kind, $group->count(), $theirs ? $budget->amount : $amount, $theirs ? 'linked, amount kept' : ($budget === null ? 'new' : 'updated')];
                if ($dry) {
                    continue;
                }
                $data = ['amount' => $amount, 'deleted_at' => null, 'updated_at' => now()];
                if ($budget === null) {
                    $id = (int) DB::table('budgets')->insertGetId($data + ['center_id' => $d->center_id, 'name' => $name, 'program_id' => $d->program_id, 'kind' => $d->kind, 'currency' => 'SYP',
                        'starts_on' => $d->year.'-01-01', 'ends_on' => $d->year.'-12-31', 'notes' => 'المبلغ محسوب من قوائم توزيعات السنة نفسها. عدّله إذا كان المبلغ الفعلي مختلفاً.', 'created_at' => now()]);
                } else {
                    $id = (int) $budget->id;
                    if (! $theirs) {
                        DB::table('budgets')->where('id', $id)->update($data);
                    }
                }
                DB::table('distributions')->whereIn('id', $group->pluck('id')->all())->update(['budget_id' => $id, 'updated_at' => now()]);
                // One event per distribution, so undo knows exactly which links are its own.
                foreach ($group as $one) {
                    $audit->record(null, self::EVENT, 'succeeded', (int) $d->center_id, 'distributions', (int) $one->id, [['field' => 'budget_id', 'before' => null, 'after' => $id]]);
                }
            }
        });
        $this->table(['budget', 'year', 'kind', 'distributions', 'amount (SYP)', $dry ? 'would be' : 'result'], $table);

        return self::SUCCESS;
    }

    /** @param list<int> $distributions */
    private function worth(array $distributions): string
    {
        $lists = DB::table('distribution_partners')->whereIn('distribution_id', $distributions)->whereNull('deleted_at');
        $in = (float) (clone $lists)->sum('received_amount');
        $out = (float) (clone $lists)->sum('admin_cost') + (float) DB::table('payout_list_items')->whereIn('distribution_partner_id', (clone $lists)->select('id'))->whereNull('deleted_at')->sum('amount');

        return number_format(max($in, $out), 2, '.', '');
    }

    private function undo(AccountAuditTrail $audit): int
    {
        $links = 0;
        $budgets = 0;
        $dry = (bool) $this->option('dry-run');
        DB::transaction(function () use ($audit, $dry, &$links, &$budgets) {
            $made = [];
            foreach (DB::table('account_audit_events')->where('event_type', self::EVENT)->orderBy('id')->get(['subject_id', 'center_id', 'details']) as $e) {
                $made[(int) $e->subject_id] = [(int) (json_decode((string) $e->details, true)[0]['after'] ?? 0), (int) $e->center_id];
            }
            foreach ($made as $distribution => [$budget, $center]) {
                $on = DB::table('distributions')->where('id', $distribution)->where('budget_id', $budget);
                if (! $on->exists()) {
                    continue;
                }
                $links++;
                if (! $dry) {
                    $on->update(['budget_id' => null, 'updated_at' => now()]);
                    $audit->record(null, 'budgets.history_unlinked', 'succeeded', $center, 'distributions', $distribution, [['field' => 'budget_id', 'before' => $budget, 'after' => null]]);
                }
            }
            // A budget somebody edited, or that has other distributions, stays.
            $empty = DB::table('budgets')->whereIn('id', array_unique(array_column($made, 0)) ?: [0])->whereNull('deleted_at')->whereNull('created_by')->whereNull('updated_by');
            foreach ((clone $empty)->pluck('id') as $id) {
                if (! $dry && DB::table('distributions')->where('budget_id', $id)->whereNull('deleted_at')->exists()) {
                    continue;
                }
                $budgets++;
                $dry || DB::table('budgets')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->info(($dry ? 'Would unlink ' : 'Unlinked ').$links.' distributions; '.($dry ? 'would remove up to ' : 'removed ').$budgets.' budgets.');

        return self::SUCCESS;
    }
}
