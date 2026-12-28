<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payout rows that came from the desktop without a family (the link was lost there). They stay in their lists and in the
 * totals; the team looks at them here, enters the family code (one by one or from an Excel/CSV file) and the row becomes a normal one.
 * Each choice is also kept in `payout_family_fixes` by the desktop row id, so a later data reload can re-apply it.
 */
class OrphanRows
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    private function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    private function base(int $center): Builder
    {
        return DB::table('payout_list_items as pl')
            ->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
            ->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('pl.center_id', $center)->whereNull('pl.family_id')->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at');
    }

    public function count(int $center): int
    {
        return $this->base($center)->count();
    }

    /** @return array{count: int, received: int, amount: string} */
    public function totals(Account $actor, int $center): array
    {
        $this->authorize($actor, $center, 'distributions.view');
        $row = $this->base($center)->selectRaw('COUNT(*) AS n, COALESCE(SUM(pl.is_received), 0) AS r, COALESCE(SUM(pl.amount), 0) AS a')->first();

        return ['count' => (int) $row->n, 'received' => (int) $row->r, 'amount' => (string) $row->a];
    }

    /** @return LengthAwarePaginator<object> */
    public function page(Account $actor, int $center, ?int $year, string $search, int $per = 50): LengthAwarePaginator
    {
        $this->authorize($actor, $center, 'distributions.view');

        return $this->select($center, $year, $search)->paginate($per);
    }

    private function select(int $center, ?int $year, string $search): Builder
    {
        return $this->base($center)
            ->when($year, fn ($q) => $q->whereRaw('YEAR(COALESCE(d.distributed_on, d.created_at)) = ?', [$year]))
            ->when(trim($search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('pa.name_ar', 'like', '%'.trim($search).'%')->orWhere('d.name', 'like', '%'.trim($search).'%')->orWhere('dp.title', 'like', '%'.trim($search).'%')))
            ->select('pl.id', 'pl.legacy_id', 'pl.distribution_partner_id', 'pl.members_count', 'pl.amount', 'pl.is_received', 'pl.manual_reason', 'd.name as distribution_name', 'd.distributed_on',
                DB::raw('COALESCE(pa.name_ar, dp.title) as partner_name'), DB::raw('(SELECT f.family_code FROM payout_family_fixes f WHERE f.center_id = pl.center_id AND f.legacy_id = pl.legacy_id) AS pending_code'))
            ->orderByRaw('COALESCE(d.distributed_on, d.created_at)')->orderBy('pl.distribution_partner_id')->orderBy('pl.id');
    }

    /** @return list<int> the years that still have such rows */
    public function years(int $center): array
    {
        return $this->base($center)->selectRaw('DISTINCT YEAR(COALESCE(d.distributed_on, d.created_at)) AS y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y)->all();
    }

    /** Puts a family on one such row. Throws a validation error naming what is wrong. */
    public function assign(Account $actor, int $center, int $rowId, string $code): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $rowId, $code) {
            $this->apply($actor->id, $center, $rowId, $code, true);
        });
    }

    private function apply(?int $actorId, int $center, int $rowId, string $code, bool $remember): void
    {
        $code = trim($code);
        $row = DB::table('payout_list_items')->where('id', $rowId)->where('center_id', $center)->whereNull('deleted_at')->whereNull('family_id')->lockForUpdate()->first();
        if ($row === null) {
            throw ValidationException::withMessages(['row' => __('orphans.errors.row')]);
        }
        $family = DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->where('code', $code)->value('id');
        if ($family === null) {
            throw ValidationException::withMessages(['code' => __('orphans.errors.family', ['code' => $code])]);
        }
        if (DB::table('payout_list_items')->where('distribution_partner_id', $row->distribution_partner_id)->where('family_id', $family)->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['code' => __('orphans.errors.twice', ['code' => $code])]);
        }
        DB::table('payout_list_items')->where('id', $rowId)->update(['family_id' => $family, 'updated_by' => $actorId, 'updated_at' => now()]);
        if ($remember && $row->legacy_id !== null) {
            DB::table('payout_family_fixes')->updateOrInsert(['center_id' => $center, 'legacy_id' => $row->legacy_id], ['family_code' => $code, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->audit->record($actorId, 'payouts.family_filled', 'succeeded', $center, 'payout_list_items', $rowId, AccountAuditTrail::changes(['family_id' => null], ['family_id' => $family]));
    }

    /** The file the team fills in: one line per row, an empty last column for the family code. */
    public function csv(Account $actor, int $center): string
    {
        $this->authorize($actor, $center, 'distributions.view');
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['row_id', 'distribution', 'date', 'partner', 'members', 'amount', 'received', 'family_code']);
        foreach ($this->select($center, null, '')->cursor() as $r) {
            fputcsv($out, [$r->id, $r->distribution_name, $r->distributed_on, $r->partner_name, $r->members_count, $r->amount, $r->is_received ? 1 : 0, $r->pending_code ?? '']);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * Fills rows from the file (columns row_id and family_code; other columns are ignored). Lines that cannot be applied are listed, the rest are saved.
     *
     * @return array{done: int, errors: list<string>}
     */
    public function import(Account $actor, int $center, string $path): array
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $handle = fopen($path, 'r');
        abort_if($handle === false, 422);
        $head = fgetcsv($handle);
        $head = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head ?: []);
        $id = array_search('row_id', $head, true);
        $code = array_search('family_code', $head, true);
        if ($id === false || $code === false) {
            throw ValidationException::withMessages(['file' => __('orphans.errors.columns')]);
        }
        $done = 0;
        $errors = [];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            $value = trim((string) ($cells[$code] ?? ''));
            if ($value === '') {
                continue;
            }
            try {
                DB::transaction(fn () => $this->apply($actor->id, $center, (int) ($cells[$id] ?? 0), $value, true));
                $done++;
            } catch (ValidationException $e) {
                $errors[] = __('orphans.line', ['line' => $line]).': '.collect($e->errors())->flatten()->first();
            }
        }
        fclose($handle);

        return ['done' => $done, 'errors' => $errors];
    }

    /**
     * Re-applies the saved choices after a data reload (the rows come back without a family). Rows that cannot take the choice are counted.
     *
     * @return array{done: int, failed: int}
     */
    public function reapply(?int $center = null, bool $dry = false): array
    {
        $done = $failed = 0;
        foreach (DB::table('payout_family_fixes')->when($center, fn ($q) => $q->where('center_id', $center))->orderBy('id')->get() as $fix) {
            $row = DB::table('payout_list_items')->where('center_id', $fix->center_id)->where('legacy_id', $fix->legacy_id)->whereNull('deleted_at')->whereNull('family_id')->value('id');
            if ($row === null) {
                continue;
            }
            try {
                DB::transaction(function () use ($fix, $row, $dry) {
                    $this->apply(null, (int) $fix->center_id, (int) $row, $fix->family_code, false);
                    if ($dry) {
                        throw new \RuntimeException('dry');
                    }
                });
                $done++;
            } catch (ValidationException) {
                $failed++;
            } catch (\RuntimeException $e) {
                if ($e->getMessage() !== 'dry') {
                    throw $e;
                }
                $done++;
            }
        }

        return ['done' => $done, 'failed' => $failed];
    }
}
