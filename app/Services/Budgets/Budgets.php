<?php

namespace App\Services\Budgets;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Exports\SpreadsheetWriter;
use App\Support\DataScope;
use App\Support\Filters\Multi;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Schema v8: what a funder gave for one distribution or a group of them, and what became of it. Nothing here moves money or
 * changes a partner's balance: it is a second view over the same lists.
 *
 * - planned = approved lists (drafts are shown aside), delivered = rows confirmed received, admin = the lists' admin costs;
 * - remaining = amount − delivered − admin, unallocated = amount − planned − admin;
 * - list amounts are Syrian pounds; a USD or EUR budget divides them by the distribution's own exchange rate (above 1);
 * - an in-kind distribution has no priced items: its `in_kind_cost`, entered in the budget's currency, is the planned money and
 *   the delivered part follows the share of families that received.
 * Money is summed in cents. Reading needs balances.view; changing needs distributions.manage as well; checked on every call.
 */
final class Budgets
{
    public const CURRENCIES = ['SYP', 'USD', 'EUR'];

    /** A budget pays for one or the other, never both (owner, 2026-12-23). Null only on budgets older than that rule. */
    public const KINDS = ['cash', 'in_kind'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private SpreadsheetWriter $writer) {}

    /** Stops with 403 when the account cannot see (or manage) the budgets of the center. */
    public function authorize(Account $actor, int $center, bool $manage = false): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'balances.view') && (! $manage || $this->access->check($actor, $center, 'distributions.manage')), 403);
    }

    public function canManage(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'balances.view') && $this->access->check($actor, $center, 'distributions.manage');
    }

    private static function cents(mixed $v): int
    {
        return $v === null || $v === '' ? 0 : (int) round(((float) $v) * 100);
    }

    /** @param array{year?: mixed, currency?: mixed, program?: mixed, kind?: mixed, city?: mixed} $filters */
    public function list(Account $actor, int $center, array $filters = []): Collection
    {
        $this->authorize($actor, $center);
        $years = Multi::ids($filters['year'] ?? null);
        $currencies = array_values(array_intersect(Multi::clean($filters['currency'] ?? null), self::CURRENCIES));

        $programs = Multi::ids($filters['program'] ?? null);
        $kinds = array_values(array_intersect(Multi::clean($filters['kind'] ?? null), self::KINDS));

        $cities = Multi::ids($filters['city'] ?? null);

        return $this->query($center)
            // A budget with no city of its own belongs to the cities of its distributions.
            ->when($cities !== [], fn ($q) => $q->where(fn ($w) => $w->whereIn('b.city_id', $cities)->orWhere(fn ($o) => $o->whereNull('b.city_id')
                ->whereExists(fn ($e) => $e->selectRaw('1')->from('distributions as cd')->whereColumn('cd.budget_id', 'b.id')->whereNull('cd.deleted_at')->whereIn('cd.city_id', $cities)))))
            // A budget belongs to every year its period touches; an open end runs on.
            ->when($years !== [], fn ($q) => $q->where(function ($w) use ($years) {
                foreach ($years as $year) {
                    $w->orWhereRaw('YEAR(b.starts_on) <= ? AND (b.ends_on IS NULL OR YEAR(b.ends_on) >= ?)', [$year, $year]);
                }
            }))
            ->when($currencies !== [], fn ($q) => $q->whereIn('b.currency', $currencies))
            ->when($programs !== [], fn ($q) => $q->whereIn('b.program_id', $programs))
            ->when($kinds !== [], fn ($q) => $q->whereIn('b.kind', $kinds))
            ->orderByDesc('b.starts_on')->orderByDesc('b.id')->get()
            ->map(fn ($b) => $this->withFigures($center, $b));
    }

    private function query(int $center): Builder
    {
        return DB::table('budgets as b')->leftJoin('partners as pa', 'pa.id', '=', 'b.funder_partner_id')->leftJoin('programs as pr', 'pr.id', '=', 'b.program_id')
            ->leftJoin('payout_scales as s', 's.id', '=', 'b.payout_scale_id')->leftJoin('kits as k', 'k.id', '=', 'b.kit_id')->leftJoin('cities as bc', 'bc.id', '=', 'b.city_id')
            ->where('b.center_id', $center)->whereNull('b.deleted_at')
            ->selectRaw('b.id, b.name, b.city_id, bc.name_ar as city_ar, bc.name_en as city_en, b.program_id, b.kind, b.payout_scale_id, b.kit_id, s.name as scale_name, k.name as kit_name, b.funder_partner_id, b.funder_name, COALESCE(CONCAT(pr.code, " — ", pr.name_ar), pa.name_ar, b.funder_name) as funder, b.amount, b.currency, b.starts_on, b.ends_on, b.notes');
    }

    public function find(Account $actor, int $center, int $id): object
    {
        $this->authorize($actor, $center);
        $row = $this->query($center)->where('b.id', $id)->first();
        abort_if($row === null, 404);

        return $this->withFigures($center, $row);
    }

    /** Adds `distributions` (each with its figures), the totals and `issues` (what the totals could not count). */
    private function withFigures(int $center, object $budget): object
    {
        $distributions = $this->distributions($center, $budget);
        // What is left of a budget is the same for everyone, also for an account that sees only part of what was spent.
        $budget->limited = DataScope::current() !== null;
        $all = $budget->limited ? DataScope::everything(fn () => $this->distributions($center, $budget)) : $distributions;
        $amount = self::cents($budget->amount);
        $sum = fn (string $k) => (int) $distributions->sum($k);
        $budget->distributions = $distributions;
        $budget->planned = $sum('planned');
        $budget->draft = $sum('draft');
        $budget->delivered = $sum('delivered');
        $budget->admin = $sum('admin');
        $budget->remaining = $amount - (int) $all->sum('delivered') - (int) $all->sum('admin');
        $budget->unallocated = $amount - (int) $all->sum('planned') - (int) $all->sum('admin');
        $budget->amount_cents = $amount;
        $budget->issues = $distributions->filter(fn ($d) => $d->issue !== null)->count();

        return $budget;
    }

    private function distributions(int $center, object $budget): Collection
    {
        $rows = DB::table('distributions as d')->where('d.center_id', $center)->where('d.budget_id', $budget->id)->whereNull('d.deleted_at')
            ->orderByRaw('d.distributed_on IS NULL')->orderByDesc('d.distributed_on')->orderByDesc('d.id')
            ->get(['d.id', 'd.name', 'd.kind', 'd.audience', 'd.distributed_on', 'd.exchange_rate', 'd.in_kind_cost']);
        $ids = $rows->pluck('id')->all() ?: [0];
        $lists = DB::table('distribution_partners')->whereIn('distribution_id', $ids)->whereNull('deleted_at')
            ->selectRaw('distribution_id, COUNT(*) as lists, COALESCE(SUM(admin_cost), 0) as admin')->groupBy('distribution_id')->get()->keyBy('distribution_id');
        $items = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
            ->whereIn('dp.distribution_id', $ids)->whereNull('dp.deleted_at')->whereNull('pl.deleted_at')
            ->selectRaw('dp.distribution_id, COUNT(*) as families, SUM(dp.list_approved) as approved_rows, COALESCE(SUM(pl.is_received), 0) as received_rows,
                COALESCE(SUM(CASE WHEN dp.list_approved = 1 THEN pl.amount END), 0) as planned, COALESCE(SUM(CASE WHEN dp.list_approved = 0 THEN pl.amount END), 0) as draft,
                COALESCE(SUM(CASE WHEN pl.is_received = 1 THEN pl.amount END), 0) as delivered')
            ->groupBy('dp.distribution_id')->get()->keyBy('distribution_id');

        // The cost of goods is one number for the whole distribution: an account that reads only some of its families sees their share.
        $whole = DataScope::current() === null ? null : DataScope::everything(fn () => DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
            ->whereIn('dp.distribution_id', $ids)->whereNull('dp.deleted_at')->whereNull('pl.deleted_at')
            ->selectRaw('dp.distribution_id, COUNT(*) as families, SUM(dp.list_approved) as approved_rows')->groupBy('dp.distribution_id')->get()->keyBy('distribution_id'));

        return $rows->map(function ($d) use ($budget, $lists, $items, $whole) {
            $i = $items->get($d->id);
            $d->lists = (int) ($lists->get($d->id)->lists ?? 0);
            $d->families = (int) ($i->families ?? 0);
            $d->received = (int) ($i->received_rows ?? 0);
            $adminSyp = self::cents($lists->get($d->id)->admin ?? 0);
            $rate = $budget->currency === 'SYP' ? 1.0 : ((float) $d->exchange_rate > 1 ? (float) $d->exchange_rate : null);
            $convert = fn (int $cents) => $rate === null ? 0 : (int) round($cents / $rate);
            $d->issue = null;
            if ($d->kind === 'cash') {
                $d->planned = $convert(self::cents($i->planned ?? 0));
                $d->draft = $convert(self::cents($i->draft ?? 0));
                $d->delivered = $convert(self::cents($i->delivered ?? 0));
            } else {
                $cost = self::cents($d->in_kind_cost);
                $approved = (int) ($i->approved_rows ?? 0);
                if ($all = $whole?->get($d->id)) {
                    [$mine, $of] = $all->approved_rows > 0 ? [$approved, (int) $all->approved_rows] : [$d->families, (int) $all->families];
                    $cost = (int) round($cost * $mine / $of);
                }
                $d->planned = $cost;
                $d->draft = 0;
                $d->delivered = $approved > 0 ? (int) round($cost * $d->received / $approved) : 0;
                $d->issue = $d->in_kind_cost === null ? 'no_cost' : null;
            }
            $d->admin = $convert($adminSyp);
            if ($rate === null && ($adminSyp > 0 || ($d->kind === 'cash' && $d->families > 0))) {
                $d->issue = 'no_rate';
            }
            $d->outside_period = $d->distributed_on !== null && (substr($d->distributed_on, 0, 7) < substr($budget->starts_on, 0, 7)
                || ($budget->ends_on !== null && substr($d->distributed_on, 0, 7) > substr($budget->ends_on, 0, 7)));

            return $d;
        });
    }

    /**
     * What the approval window needs about the budget of a distribution: what is still unallocated (cents) and the rate that turns
     * list pounds into the budget's currency (null when it is missing). Null when there is no budget or the account cannot see budgets.
     */
    public function position(Account $actor, int $center, int $distribution): ?array
    {
        AccountAccess::forget();
        if (! $this->access->check($actor, $center, 'balances.view')) {
            return null;
        }
        $row = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->first(['budget_id', 'exchange_rate']);
        $budget = $row?->budget_id === null ? null : $this->query($center)->where('b.id', $row->budget_id)->first();
        if ($budget === null) {
            return null;
        }
        $budget = $this->withFigures($center, $budget);

        return ['id' => (int) $budget->id, 'name' => $budget->name, 'currency' => $budget->currency, 'unallocated' => $budget->unallocated,
            'rate' => $budget->currency === 'SYP' ? 1.0 : ((float) $row->exchange_rate > 1 ? (float) $row->exchange_rate : null)];
    }

    /** How far the budget of a distribution is overdrawn once `$list` is approved too, in cents; null when it is not. */
    public function overrun(int $center, int $distribution, ?int $list = null): ?array
    {
        $budgetId = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->value('budget_id');
        $budget = $budgetId === null ? null : $this->query($center)->where('b.id', $budgetId)->first();
        if ($budget === null) {
            return null;
        }
        $budget = $this->withFigures($center, $budget);
        $extra = 0;
        if ($list !== null) {
            $d = $budget->distributions->firstWhere('id', $distribution);
            $draft = self::cents(DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->where('dp.id', $list)
                ->where('dp.list_approved', false)->whereNull('pl.deleted_at')->sum('pl.amount'));
            $rate = $budget->currency === 'SYP' ? 1.0 : ((float) $d?->exchange_rate > 1 ? (float) $d->exchange_rate : null);
            $extra = $d?->kind === 'cash' && $rate !== null ? (int) round($draft / $rate) : 0;
        }
        $over = $extra - $budget->unallocated;

        return $over > 0 ? ['name' => $budget->name, 'over' => PartnerBalances::money($over), 'currency' => $budget->currency] : null;
    }

    public function funders(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('partners')->where('center_id', $center)->whereNull('deleted_at')->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);
    }

    /** @param array<string, mixed> $input name, kind, program_id|funder_partner_id|funder_name, city_id, payout_scale_id (cash), kit_id (in kind), amount, currency, starts_on, ends_on, notes */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, true);
        $text = fn (string $k) => trim(preg_replace('/\s+/u', ' ', (string) ($input[$k] ?? '')));
        $errors = [];
        $name = $text('name');
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = __('budgets.errors.name');
        }
        $partner = filled($input['funder_partner_id'] ?? null) ? (int) $input['funder_partner_id'] : null;
        $funder = $text('funder_name');
        // One funder: one of our programs (CP, MCC), or else an existing partner, or else a name.
        $program = filled($input['program_id'] ?? null) ? (int) $input['program_id'] : null;
        if (count(array_filter([$program !== null, $partner !== null, $funder !== ''])) !== 1 || mb_strlen($funder) > 150) {
            $errors['funder_name'] = __('budgets.errors.funder');
        }
        $kind = $input['kind'] ?? null;
        if (! in_array($kind, self::KINDS, true)) {
            $errors['kind'] = __('budgets.errors.kind');
        }
        // The default of the other kind is dropped, not an error: switching the kind on the form may leave it behind.
        $scale = $kind === 'cash' && filled($input['payout_scale_id'] ?? null) ? (int) $input['payout_scale_id'] : null;
        $kit = $kind === 'in_kind' && filled($input['kit_id'] ?? null) ? (int) $input['kit_id'] : null;
        if ($partner !== null && ! DB::table('partners')->where('id', $partner)->where('center_id', $center)->whereNull('deleted_at')->exists()) {
            $errors['funder_partner_id'] = __('budgets.errors.funder');
        }
        $city = filled($input['city_id'] ?? null) ? (int) $input['city_id'] : null;
        if ($city !== null && ! DB::table('cities')->where('id', $city)->exists()) {
            $errors['city_id'] = __('distributions.errors.city');
        }
        $amount = str_replace(',', '', $text('amount'));
        if (preg_match('/\A\d{1,12}(\.\d{1,2})?\z/', $amount) !== 1 || (float) $amount <= 0) {
            $errors['amount'] = __('budgets.errors.amount');
        }
        $currency = $input['currency'] ?? null;
        if (! in_array($currency, self::CURRENCIES, true)) {
            $errors['currency'] = __('budgets.errors.currency');
        }
        $date = function (string $k, bool $required) use ($input, &$errors) {
            $v = trim((string) ($input[$k] ?? ''));
            if ($v === '' && ! $required) {
                return null;
            }
            $p = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            if ($p === false || $p->format('Y-m-d') !== $v || $v < '2000-01-01' || $v > '2100-12-31') {
                $errors[$k] = __('budgets.errors.date');

                return null;
            }

            return $v;
        };
        $from = $date('starts_on', true);
        $to = $date('ends_on', false);
        if ($from !== null && $to !== null && $to < $from) {
            $errors['ends_on'] = __('budgets.errors.period');
        }
        $notes = trim((string) ($input['notes'] ?? ''));
        if (mb_strlen($notes) > 5000) {
            $errors['notes'] = __('budgets.errors.notes');
        }

        return DB::transaction(function () use ($actor, $center, $id, $errors, $name, $program, $kind, $city, $scale, $kit, $partner, $funder, $amount, $currency, $from, $to, $notes) {
            $before = $id === null ? null : DB::table('budgets')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            DataScope::checkCity($city, $before === null || $before->city_id !== null);
            if ($program === null && (DataScope::current()?->programs ?? []) !== []) {
                $errors['program_id'] = __('scope.program');
            }
            // The name is unique per center even among deleted budgets, like distribution names.
            if ($name !== '' && DataScope::everything(fn () => DB::table('budgets')->where('center_id', $center)->where('name', $name)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists())) {
                $errors['name'] = __('budgets.errors.duplicate');
            }
            if ($program !== null && ! DB::table('programs')->where('id', $program)->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $before?->program_id))->exists()) {
                $errors['program_id'] = __('budgets.errors.funder');
            }
            foreach (['payout_scale_id' => ['payout_scales', $scale], 'kit_id' => ['kits', $kit]] as $field => [$table, $value]) {
                if ($value !== null && ! DB::table($table)->where('id', $value)->where('center_id', $center)->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $before?->{$field}))->exists()) {
                    $errors[$field] = __('budgets.errors.default_missing');
                }
            }
            // The budget may be corrected at any time, as long as it still fits the distributions already on it.
            if ($before) {
                $on = fn () => DB::table('distributions')->where('budget_id', $id)->whereNull('deleted_at');
                if ($kind !== null && DataScope::everything(fn () => $on()->where('kind', '!=', $kind)->exists())) {
                    $errors['kind'] = __('budgets.errors.kind_fixed');
                }
                if ($program !== null && DataScope::everything(fn () => $on()->whereNotNull('program_id')->where('program_id', '!=', $program)->exists())) {
                    $errors['program_id'] = __('budgets.errors.program_fixed');
                }
            }
            if ($before && $before->currency !== $currency && DataScope::everything(fn () => DB::table('distributions')->where('budget_id', $id)->whereNull('deleted_at')->whereNotNull('in_kind_cost')->exists())) {
                $errors['currency'] = __('budgets.errors.currency_fixed');
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $values = ['name' => $name, 'program_id' => $program, 'kind' => $kind, 'city_id' => $city, 'payout_scale_id' => $scale, 'kit_id' => $kit, 'funder_partner_id' => $partner, 'funder_name' => $funder === '' ? null : $funder, 'amount' => number_format((float) $amount, 2, '.', ''),
                'currency' => $currency, 'starts_on' => $from, 'ends_on' => $to, 'notes' => $notes === '' ? null : $notes];
            $changes = AccountAuditTrail::changes($before ?? [], $values);
            if ($before && $changes === null) {
                return $id;
            }
            $data = $values + ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('budgets')->insertGetId($data + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('budgets')->where('id', $id)->update($data);
            }
            $this->audit->record($actor->id, $before ? 'budgets.updated' : 'budgets.created', 'succeeded', $center, 'budgets', $id, $changes);

            return $id;
        });
    }

    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, true);
        DB::transaction(function () use ($actor, $center, $id) {
            $row = DB::table('budgets')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($row === null, 404);
            if (DataScope::everything(fn () => DB::table('distributions')->where('budget_id', $id)->whereNull('deleted_at')->exists())) {
                throw ValidationException::withMessages(['record' => __('budgets.errors.in_use')]);
            }
            // Deleted distributions keep no link to a deleted budget.
            DB::table('distributions')->where('budget_id', $id)->update(['budget_id' => null]);
            DB::table('budgets')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'budgets.deleted', 'succeeded', $center, 'budgets', $id, [['field' => 'name', 'before' => $row->name, 'after' => null]]);
        });
    }

    /** Distributions of the center that are on no budget and fit this one (same funder, same kind). */
    public function unlinked(Account $actor, int $center, ?object $budget = null): Collection
    {
        $this->authorize($actor, $center);

        return DB::table('distributions')->where('center_id', $center)->whereNull('deleted_at')->whereNull('budget_id')
            ->when($budget?->kind, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($budget?->program_id, fn ($q, $program) => $q->where(fn ($w) => $w->whereNull('program_id')->orWhere('program_id', $program)))
            ->orderByRaw('distributed_on IS NULL')->orderByDesc('distributed_on')->orderByDesc('id')->limit(100)->get(['id', 'name', 'distributed_on']);
    }

    /** Why a distribution of this kind and program cannot be on the budget: 'kind', 'program' or null when it fits. */
    public static function mismatch(object $budget, string $kind, mixed $program): ?string
    {
        if ($budget->kind !== null && $budget->kind !== $kind) {
            return 'kind';
        }

        return $budget->program_id !== null && $program !== null && (int) $budget->program_id !== (int) $program ? 'program' : null;
    }

    public function link(Account $actor, int $center, int $budget, int $distribution): void
    {
        $this->authorize($actor, $center, true);
        DB::transaction(function () use ($actor, $center, $budget, $distribution) {
            $b = DB::table('budgets')->where('id', $budget)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            $d = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($b === null || $d === null, 404);
            if ($d->budget_id !== null) {
                throw ValidationException::withMessages(['distribution' => __('budgets.errors.already_linked')]);
            }
            if (self::mismatch($b, $d->kind, $d->program_id) !== null) {
                throw ValidationException::withMessages(['distribution' => __('budgets.errors.mismatch', ['name' => $d->name])]);
            }
            if ($b->currency !== 'SYP' && $d->kind === 'cash' && (float) $d->exchange_rate <= 1) {
                throw ValidationException::withMessages(['distribution' => __('budgets.errors.needs_rate', ['name' => $d->name])]);
            }
            DB::table('distributions')->where('id', $distribution)->update(['budget_id' => $budget, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'budgets.linked', 'succeeded', $center, 'budgets', $budget, AccountAuditTrail::changes([], ['distribution_id' => $distribution]));
        });
    }

    /** An in-kind cost is in the budget's currency, so it leaves with the link. */
    public function unlink(Account $actor, int $center, int $budget, int $distribution): void
    {
        $this->authorize($actor, $center, true);
        DB::transaction(function () use ($actor, $center, $budget, $distribution) {
            $d = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->where('budget_id', $budget)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($d === null, 404);
            DB::table('distributions')->where('id', $distribution)->update(['budget_id' => null, 'in_kind_cost' => null, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'budgets.unlinked', 'succeeded', $center, 'budgets', $budget, AccountAuditTrail::changes([], ['distribution_id' => $distribution, 'in_kind_cost' => $d->in_kind_cost]));
        });
    }

    /** Excel, or the printable page saved as PDF, of one budget. Needs reports.export. */
    public function export(Account $actor, int $center, int $id, string $format): StreamedResponse
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);
        AccountAccess::forget();
        if (! $this->access->check($actor, $center, 'reports.export')) {
            $this->audit->record($actor->id, 'exports.budget', 'denied', $center);
            abort(403);
        }
        $b = $this->find($actor, $center, $id);
        $money = fn (int $cents) => PartnerBalances::money($cents);
        $this->audit->record($actor->id, 'exports.budget', 'succeeded', $center, 'budgets', $id, [['field' => 'format', 'after' => $format]]);
        $sheets = [
            ['sheet' => __('budgets.summary'), 'headings' => [__('budgets.field'), __('budgets.value')], 'rows' => [
                [__('budgets.fields.name'), $b->name], [__('budgets.fields.funder'), $b->funder], [__('budgets.fields.currency'), __('budgets.currencies.'.$b->currency)],
                [__('budgets.fields.period'), substr($b->starts_on, 0, 10).($b->ends_on ? ' — '.substr($b->ends_on, 0, 10) : '')],
                [__('budgets.fields.amount'), $money($b->amount_cents)], [__('budgets.planned'), $money($b->planned)], [__('budgets.delivered'), $money($b->delivered)],
                [__('budgets.admin'), $money($b->admin)], [__('budgets.remaining'), $money($b->remaining)], [__('budgets.unallocated'), $money($b->unallocated)],
            ], 'numeric' => [1]],
            ['sheet' => __('budgets.distributions'), 'headings' => [__('budgets.distribution'), __('budgets.date'), __('budgets.families'), __('budgets.received_families'), __('budgets.planned'), __('budgets.delivered'), __('budgets.admin'), __('budgets.note')],
                'rows' => $b->distributions->map(fn ($d) => [$d->name, $d->distributed_on ? substr($d->distributed_on, 0, 7) : '', $d->families, $d->received,
                    $money($d->planned), $money($d->delivered), $money($d->admin), $d->issue ? __('budgets.issues.'.$d->issue) : ''])->all(), 'numeric' => [2, 3, 4, 5, 6]],
        ];

        return $this->writer->streamWorkbook('budget-'.$id, $sheets, app()->getLocale() === 'ar', $format, $b->name);
    }
}
