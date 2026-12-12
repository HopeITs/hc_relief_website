<?php

namespace App\Services\Distributions\Setup;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Transfer\Transforms;
use App\Support\TableTools\ArabicSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T15: setting a distribution up (desktop Distribution_Form): name, program, date, kind, and then either a payout scale
 * (cash, with the exchange rate) or items with unit/quantity/basis (in kind), the partners taking part and their slots.
 * Cash and in-kind are kept apart (schema v5). Generating, approving and receiving lists belong to T16/T17.
 * Once any list exists for the distribution (or a partner's list is approved/received), what the lists were built from
 * (kind, program, scale, rate, items) is locked; name, date, notes, partners without lists and slots stay editable.
 * Every call checks distributions.view / distributions.manage in the given center again. No hard deletes.
 */
final class DistributionSetup
{
    public const KINDS = ['cash', 'in_kind'];

    public const BASES = ['per_family', 'per_member'];

    public const MAX_ITEMS = 40;

    /** Who receives (schema v8). `roster` waits for the upload of phase 4. */
    public const AUDIENCES = ['program_partners', 'selected_partners', 'criteria', 'manual', 'open_event'];

    /** Audiences whose lists belong to partners; the others have lists with a title of their own. */
    public const PARTNER_AUDIENCES = ['program_partners', 'selected_partners'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    public function authorize(Account $actor, int $center, string $capability = 'distributions.view'): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function canManage(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'distributions.manage');
    }

    private function distributions(int $center): Builder
    {
        return DB::table('distributions')->where('distributions.center_id', $center)->whereNull('distributions.deleted_at');
    }

    /** Lists exist, or a partner's list is approved / its receipt approved / money recorded: the money side is fixed. */
    public function isLocked(int $distribution): bool
    {
        return DB::table('distribution_partners as dp')->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')
            ->where(fn ($q) => $q->where('dp.list_approved', true)->orWhere('dp.receipt_approved', true)->orWhereNotNull('dp.received_amount')->orWhereNotNull('dp.admin_cost')
                ->orWhereExists(fn ($e) => $e->from('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')))
            ->exists();
    }

    /** @param array{search?: string, kind?: string, program?: int|string|null, year?: int|string|null} $filters */
    public function list(Account $actor, int $center, array $filters = []): LengthAwarePaginator
    {
        $this->authorize($actor, $center);
        $search = trim((string) ($filters['search'] ?? ''));
        $kind = in_array($filters['kind'] ?? '', self::KINDS, true) ? $filters['kind'] : null;

        return $this->distributions($center)->leftJoin('programs as p', 'p.id', '=', 'distributions.program_id')->leftJoin('payout_scales as s', 's.id', '=', 'distributions.payout_scale_id')
            ->select(['distributions.id', 'distributions.name', 'distributions.kind', 'distributions.audience', 'distributions.distributed_on', 'distributions.exchange_rate', 'distributions.legacy_id',
                'p.code as program_code', 'p.name_ar as program_ar', 'p.name_en as program_en', 's.name as scale_name'])
            ->selectSub(DB::table('distribution_partners as dp')->whereColumn('dp.distribution_id', 'distributions.id')->whereNull('dp.deleted_at')->selectRaw('COUNT(*)'), 'partners_count')
            ->selectSub(DB::table('distribution_items as di')->whereColumn('di.distribution_id', 'distributions.id')->whereNull('di.deleted_at')->selectRaw('COUNT(*)'), 'items_count')
            ->when($search !== '', fn (Builder $q) => $q->where(ArabicSearch::column('distributions.name'), 'like', '%'.ArabicSearch::fold($search).'%'))
            ->when($kind, fn (Builder $q) => $q->where('distributions.kind', $kind))
            ->when(filled($filters['program'] ?? null), fn (Builder $q) => $q->where('distributions.program_id', (int) $filters['program']))
            ->when(filled($filters['year'] ?? null), fn (Builder $q) => $q->whereYear('distributions.distributed_on', (int) $filters['year']))
            ->orderByRaw('distributions.distributed_on IS NULL')->orderByDesc('distributions.distributed_on')->orderByDesc('distributions.id')->paginate(25);
    }

    /** Years that have distributions, for the filter. */
    public function years(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        return $this->distributions($center)->whereNotNull('distributed_on')->selectRaw('DISTINCT YEAR(distributed_on) as y')->orderByDesc('y')->pluck('y');
    }

    public function find(Account $actor, int $center, int $id): object
    {
        $this->authorize($actor, $center);
        $row = $this->distributions($center)->where('id', $id)->first();
        abort_if($row === null, 404);
        $row->locked = $this->isLocked($id);
        $row->items = DB::table('distribution_items')->where('distribution_id', $id)->whereNull('deleted_at')->orderBy('id')->get(['id', 'item_name', 'unit', 'quantity', 'basis']);
        $row->partners = $this->partnerRows($id);
        $row->criteria = $row->audience_criteria === null ? [] : (json_decode((string) $row->audience_criteria, true) ?: []);

        return $row;
    }

    private function partnerRows(int $distribution): Collection
    {
        // Left joins: a list without a partner is named by its title.
        $rows = fn () => DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at');
        $partners = DB::table('distribution_partners as dp')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->leftJoin('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('dp.id')
            ->selectRaw('dp.id, dp.partner_program_id, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, dp.title) as name_en, pr.code as program_code, dp.list_approved, dp.receipt_approved, dp.admin_cost, dp.received_amount')
            ->selectSub($rows()->selectRaw('COUNT(*)'), 'list_items')
            ->selectSub($rows()->where(fn ($q) => $q->whereNotNull('pl.legacy_id')->orWhere('pl.is_received', true))->selectRaw('COUNT(*)'), 'kept_items')
            ->get();
        $slots = DB::table('distribution_slots')->whereIn('distribution_partner_id', $partners->pluck('id')->all() ?: [0])->whereNull('deleted_at')
            ->orderByRaw('slot_date IS NULL')->orderBy('slot_date')->orderBy('id')->get(['id', 'distribution_partner_id', 'slot_date', 'slot_time', 'cancelled_at'])->groupBy('distribution_partner_id');
        foreach ($partners as $p) {
            $p->slots = $slots->get($p->id, collect());
            // A draft list goes with its partner; approved lists, money, receipts and desktop rows keep it.
            $p->removable = ! $p->list_approved && ! $p->receipt_approved && ! $p->kept_items && $p->admin_cost === null && $p->received_amount === null;
        }

        return $partners;
    }

    // Reference data for the form -----------------------------------------------------------------------------------

    public function scales(int $center): Collection
    {
        return DB::table('payout_scales')->where('center_id', $center)->whereNull('deleted_at')->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default']);
    }

    /** Partner links that can join: active partner, active link, and the distribution's program when it has one. */
    public function availableLinks(int $center, int $distribution): Collection
    {
        $program = $this->distributions($center)->where('id', $distribution)->value('program_id');

        return DB::table('partner_programs as pp')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('pp.center_id', $center)->where('pp.is_active', true)->where('pa.is_active', true)->whereNull('pp.deleted_at')->whereNull('pa.deleted_at')
            ->when($program, fn ($q) => $q->where('pp.program_id', $program))
            ->whereNotIn('pp.id', DB::table('distribution_partners')->where('distribution_id', $distribution)->whereNull('deleted_at')->whereNotNull('partner_program_id')->select('partner_program_id'))
            ->orderBy('pa.name_ar')->orderBy('pr.sort_order')->get(['pp.id', 'pa.name_ar', 'pa.name_en', 'pr.code as program_code']);
    }

    /** Active partner links of a program with the families each funds now, for choosing partners of a new distribution. */
    public function linkOptions(int $center, ?int $program): Collection
    {
        return DB::table('partner_programs as pp')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('pp.center_id', $center)->where('pp.is_active', true)->where('pa.is_active', true)->whereNull('pp.deleted_at')->whereNull('pa.deleted_at')
            ->when($program, fn ($q) => $q->where('pp.program_id', $program))->orderBy('pa.name_ar')->orderBy('pr.sort_order')->orderBy('pp.id')
            ->select(['pp.id', 'pa.name_ar', 'pa.name_en', 'pr.code as program_code'])
            ->selectSub(DB::table('family_enrollments as fe')->join('families as f', 'f.id', '=', 'fe.family_id')->whereColumn('fe.partner_program_id', 'pp.id')
                ->where('fe.is_active', true)->whereNull('fe.deleted_at')->whereNull('f.deleted_at')->selectRaw('COUNT(*)'), 'families')
            ->get();
    }

    /** Partners of the program that have families but are not in the distribution yet (added to the program later, or removed). */
    public function missingLinks(int $center, int $distribution): Collection
    {
        $available = $this->availableLinks($center, $distribution)->pluck('id')->flip();
        $program = $this->distributions($center)->where('id', $distribution)->value('program_id');

        return $this->linkOptions($center, $program === null ? null : (int) $program)->filter(fn ($l) => $l->families > 0 && $available->has($l->id))->values();
    }

    public function addMissingPartners(Account $actor, int $center, int $distribution): int
    {
        $this->authorize($actor, $center, 'distributions.manage');

        return DB::transaction(function () use ($actor, $center, $distribution) {
            abort_if($this->distributions($center)->where('id', $distribution)->lockForUpdate()->first() === null, 404);
            $links = $this->missingLinks($center, $distribution);
            foreach ($links as $link) {
                $this->addPartner($actor, $center, $distribution, $link->id);
            }

            return $links->count();
        });
    }

    /** Budgets a distribution can be put on. */
    public function budgetOptions(int $center): Collection
    {
        return DB::table('budgets')->where('center_id', $center)->whereNull('deleted_at')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name', 'currency']);
    }

    // The distribution ----------------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $input  name, kind, program_id, distributed_on, exchange_rate, payout_scale_id, notes, items[];
     *                                       audience, budget_id, in_kind_cost; links[] = partner links to attach (new distributions)
     */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $v = $this->clean($input);

        return DB::transaction(function () use ($actor, $center, $id, $v, $input) {
            $before = $id === null ? null : $this->distributions($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            $locked = $id !== null && $this->isLocked($id);
            $errors = $v['errors'];
            $values = $v['values'];

            // The name is unique per center even among deleted rows (the schema's unique index), so a deleted name stays taken.
            if (DB::table('distributions')->where('center_id', $center)->where('name', $values['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                $errors['name'] = __('distributions.errors.duplicate');
            }
            // The desktop asks for the date of a new distribution; an imported one without a date stays editable.
            if ($before === null && $values['distributed_on'] === null && ! isset($errors['distributed_on'])) {
                $errors['distributed_on'] = __('entry.required', ['field' => __('entry.distributed_on')]);
            }
            if ($values['program_id'] !== null && ! DB::table('programs')->where('id', $values['program_id'])->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $before?->program_id))->exists()) {
                $errors['program_id'] = __('distributions.errors.program');
            }
            if ($values['kind'] === 'cash' && ($values['payout_scale_id'] === null || ! DB::table('payout_scales')->where('id', $values['payout_scale_id'])->where('center_id', $center)
                ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $before?->payout_scale_id))->exists())) {
                $errors['payout_scale_id'] = __('distributions.errors.scale_required');
            }
            $audience = array_key_exists('audience', $input) ? $input['audience'] : ($before->audience ?? 'program_partners');
            if (! in_array($audience, self::AUDIENCES, true) && $audience !== $before?->audience) {
                $errors['audience'] = __('distributions.errors.audience');
            }
            $values['audience'] = $audience;
            $links = $before === null && in_array($audience, self::PARTNER_AUDIENCES, true) && is_array($input['links'] ?? null) ? array_values(array_unique(array_map('intval', $input['links']))) : null;
            if ($links !== null && $audience === 'program_partners' && $values['program_id'] === null) {
                $errors['program_id'] = __('distributions.errors.program_required');
            }
            $this->checkBudget($actor, $center, $before, $input, $values, $errors);
            $existing = $id === null ? collect() : DB::table('distribution_items')->where('distribution_id', $id)->lockForUpdate()->get()->keyBy('id');
            $items = $this->checkItems($v['items'], $values['kind'], $errors);
            if ($locked && $before) {
                // A rate that was never really entered (empty or 1) may still be filled in: it changes no payout, only how a budget converts.
                $rateChanged = (float) $before->exchange_rate > 1 && (float) $before->exchange_rate !== (float) $values['exchange_rate'];
                if ($before->kind !== $values['kind'] || (int) $before->program_id !== (int) $values['program_id'] || (int) $before->payout_scale_id !== (int) $values['payout_scale_id']
                    || $before->audience !== $values['audience'] || $rateChanged || $this->itemChanges($existing, $items) !== []) {
                    $errors['locked'] = __('distributions.errors.locked');
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $changes = AccountAuditTrail::changes($before ?? [], $values);
            $itemChanges = $this->itemChanges($existing, $items);
            if ($before && $changes === null && $itemChanges === []) {
                return $id;
            }
            $data = $values + ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('distributions')->insertGetId($data + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('distributions')->where('id', $id)->update($data);
            }
            $this->writeItems($actor, $center, $id, $existing, $items);
            $this->audit->record($actor->id, $before ? 'distributions.updated' : 'distributions.created', 'succeeded', $center, 'distributions', $id, array_merge($changes ?? [], $itemChanges));
            if ($before !== null && ! $locked) {
                $this->realign($actor, $center, $before, $values);
            }
            foreach ($links ?? [] as $link) {
                $this->addPartner($actor, $center, $id, $link);
            }
            if ($values['audience'] === 'open_event' && ! DB::table('distribution_partners')->where('distribution_id', $id)->whereNull('deleted_at')->exists()) {
                DB::table('distribution_partners')->insert(['center_id' => $center, 'distribution_id' => $id, 'title' => __('distributions.open_event_list'),
                    'created_at' => now(), 'created_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);
            }

            return $id;
        });
    }

    /** @return array{values: array<string, mixed>, items: list<mixed>, errors: array<string, string>} */
    private function clean(array $input): array
    {
        $errors = [];
        $name = is_string($input['name'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $input['name'])) : '';
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = __('distributions.errors.name');
        }
        $kind = $input['kind'] ?? null;
        if (! in_array($kind, self::KINDS, true)) {
            $errors['kind'] = __('distributions.errors.kind');
            $kind = 'cash';
        }
        $date = trim((string) ($input['distributed_on'] ?? ''));
        if ($date !== '' && ! self::validDate($date)) {
            $errors['distributed_on'] = __('distributions.errors.date');
        }
        $rate = null;
        if ($kind === 'cash' || (filled($input['budget_id'] ?? null) && filled($input['exchange_rate'] ?? null))) {
            $raw = is_string($input['exchange_rate'] ?? null) ? trim(str_replace(',', '', $input['exchange_rate'])) : ($input['exchange_rate'] ?? null);
            if ($raw !== null && $raw !== '') {
                if (! is_numeric($raw) || (float) $raw <= 0 || (float) $raw > 9999999999.9999 || preg_match('/^\d+(\.\d{1,4})?$/', (string) $raw) !== 1) {
                    $errors['exchange_rate'] = __('distributions.errors.rate');
                } else {
                    $rate = number_format((float) $raw, 4, '.', '');
                }
            }
        } elseif (filled($input['payout_scale_id'] ?? null) || (filled($input['exchange_rate'] ?? null) && ! filled($input['budget_id'] ?? null))) {
            // An in-kind distribution carries a rate only to convert it into its budget's currency.
            $errors['kind'] = __('distributions.errors.kind_mix');
        }
        $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
        if (strlen($notes) > 65000) {
            $errors['notes'] = __('distributions.errors.notes');
        }
        $program = filled($input['program_id'] ?? null) ? (is_numeric($input['program_id']) ? (int) $input['program_id'] : -1) : null;
        $scale = $kind === 'cash' && filled($input['payout_scale_id'] ?? null) ? (is_numeric($input['payout_scale_id']) ? (int) $input['payout_scale_id'] : -1) : null;

        return ['errors' => $errors, 'items' => is_array($input['items'] ?? null) ? array_values($input['items']) : [], 'values' => [
            'name' => $name, 'kind' => $kind, 'program_id' => $program, 'distributed_on' => $date === '' ? null : $date, 'exchange_rate' => $rate,
            'payout_scale_id' => $scale, 'notes' => $notes === '' ? null : $notes,
        ]];
    }

    /** The budget link and the in-kind cost. Without balances.view the account cannot see budgets, so both stay as they are. */
    private function checkBudget(Account $actor, int $center, ?object $before, array $input, array &$values, array &$errors): void
    {
        $sees = $this->access->check($actor, $center, 'balances.view');
        $budgetId = $sees && array_key_exists('budget_id', $input) ? (filled($input['budget_id']) ? (int) $input['budget_id'] : null) : ($before->budget_id ?? null);
        $budget = $budgetId === null ? null : DB::table('budgets')->where('id', $budgetId)->where('center_id', $center)->whereNull('deleted_at')->first(['id', 'currency']);
        if ($budgetId !== null && $budget === null) {
            $errors['budget_id'] = __('distributions.errors.budget');
        }
        $values['budget_id'] = $budget?->id;
        if ($budget && $budget->currency !== 'SYP' && $values['kind'] === 'cash' && (float) $values['exchange_rate'] <= 1 && ! isset($errors['exchange_rate'])) {
            $errors['exchange_rate'] = __('distributions.errors.rate_for_budget', ['currency' => __('budgets.currencies.'.$budget->currency)]);
        }
        $raw = array_key_exists('in_kind_cost', $input) ? str_replace(',', '', trim((string) $input['in_kind_cost'])) : (string) ($before->in_kind_cost ?? '');
        if ($values['kind'] !== 'in_kind') {
            $raw = '';
        }
        if ($raw !== '' && preg_match('/\A\d{1,12}(\.\d{1,2})?\z/', $raw) !== 1) {
            $errors['in_kind_cost'] = __('distributions.errors.cost');
            $raw = '';
        }
        $values['in_kind_cost'] = $raw === '' ? null : number_format((float) $raw, 2, '.', '');
    }

    /** Before any list has a row: partners that no longer fit the audience or program leave, with their slots and chosen families. */
    private function realign(Account $actor, int $center, object $before, array $values): void
    {
        $wasPartners = in_array($before->audience, self::PARTNER_AUDIENCES, true);
        $isPartners = in_array($values['audience'], self::PARTNER_AUDIENCES, true);
        $typeChanged = $wasPartners !== $isPartners || (! $isPartners && $before->audience !== $values['audience']);
        $programChanged = $isPartners && $values['program_id'] !== null && (int) $before->program_id !== (int) $values['program_id'];
        if (! $typeChanged && ! $programChanged) {
            return;
        }
        $leaving = DB::table('distribution_partners as dp')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->where('dp.distribution_id', $before->id)->whereNull('dp.deleted_at')
            ->when(! $typeChanged, fn ($q) => $q->where('pp.program_id', '!=', $values['program_id']))->pluck('dp.id')->all();
        $stamp = ['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id];
        DB::table('distribution_slots')->whereIn('distribution_partner_id', $leaving ?: [0])->whereNull('deleted_at')->update($stamp);
        DB::table('distribution_partners')->whereIn('id', $leaving ?: [0])->update($stamp);
        if ($typeChanged) {
            DB::table('distribution_targets')->where('distribution_id', $before->id)->whereNull('deleted_at')->update($stamp + ['note' => 'auto']);
        }
        if ($typeChanged || $leaving !== []) {
            $this->audit->record($actor->id, 'distributions.lists_replaced', 'succeeded', $center, 'distributions', $before->id,
                [['field' => 'audience', 'before' => $before->audience, 'after' => $values['audience']], ['field' => 'lists_removed', 'before' => count($leaving), 'after' => 0]]);
        }
        if ($programChanged && $values['audience'] === 'program_partners') {
            foreach ($this->linkOptions($center, (int) $values['program_id'])->where('families', '>', 0) as $link) {
                $this->addPartner($actor, $center, (int) $before->id, $link->id);
            }
        }
    }

    private static function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date && $parsed->format('Y') >= '2000' && $parsed->format('Y') <= '2100';
    }

    /** @return array<int|string, array<string, mixed>> keyed by existing item id (int) or "new-N" */
    private function checkItems(array $rows, string $kind, array &$errors): array
    {
        $filled = fn ($r) => is_array($r) && (filled($r['item_name'] ?? null) || filled($r['unit'] ?? null) || filled($r['quantity'] ?? null));
        if ($kind === 'cash') {
            if (collect($rows)->contains($filled)) {
                $errors['items'] = __('distributions.errors.items_on_cash');
            }

            return [];
        }
        if (count($rows) > self::MAX_ITEMS) {
            $errors['items'] = __('distributions.errors.too_many_items', ['max' => self::MAX_ITEMS]);

            return [];
        }
        $out = [];
        $names = [];
        foreach ($rows as $i => $row) {
            $row = is_array($row) ? $row : [];
            if (! $filled($row)) {
                continue; // an untouched blank row
            }
            $item = trim(preg_replace('/\s+/u', ' ', (string) ($row['item_name'] ?? '')));
            $unit = trim(preg_replace('/\s+/u', ' ', (string) ($row['unit'] ?? '')));
            $qty = is_string($row['quantity'] ?? null) ? trim(str_replace(',', '', $row['quantity'])) : ($row['quantity'] ?? null);
            $basis = $row['basis'] ?? null;
            if ($item === '' || mb_strlen($item) > 150) {
                $errors["items.$i.item_name"] = __('distributions.errors.item_name');
            } elseif (isset($names[mb_strtolower($item)])) {
                $errors["items.$i.item_name"] = __('distributions.errors.item_duplicate');
            }
            $names[mb_strtolower($item)] = true;
            if ($unit === '' || mb_strlen($unit) > 40) {
                $errors["items.$i.unit"] = __('distributions.errors.item_unit');
            }
            $qtyOk = is_numeric($qty) && (float) $qty > 0 && (float) $qty <= 99999999.99 && preg_match('/^\d+(\.\d{1,2})?$/', (string) $qty) === 1;
            if (! $qtyOk) {
                $errors["items.$i.quantity"] = __('distributions.errors.item_quantity');
            }
            if (! in_array($basis, self::BASES, true)) {
                $errors["items.$i.basis"] = __('distributions.errors.item_basis');
            }
            $id = isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null;
            $key = $id !== null && ! isset($out[$id]) ? $id : "new-$i";
            $out[$key] = ['item_name' => $item, 'unit' => $unit, 'quantity' => $qtyOk ? number_format((float) $qty, 2, '.', '') : null, 'basis' => $basis];
        }
        if ($out === [] && ! $errors) {
            $errors['items'] = __('distributions.errors.items_required');
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function itemChanges(Collection $existing, array $items): array
    {
        $text = fn ($i) => $i->quantity.' '.$i->unit.' / '.$i->basis;
        $out = [];
        foreach ($items as $key => $item) {
            $old = is_int($key) ? $existing->get($key) : null;
            if ($old === null || $old->deleted_at !== null) {
                $out[] = ['field' => 'item.'.$item['item_name'], 'before' => null, 'after' => $item['quantity'].' '.$item['unit'].' / '.$item['basis']];
            } elseif ($old->item_name !== $item['item_name'] || $old->unit !== $item['unit'] || (string) $old->quantity !== $item['quantity'] || $old->basis !== $item['basis']) {
                $out[] = ['field' => 'item.'.$item['item_name'], 'before' => $text($old), 'after' => $item['quantity'].' '.$item['unit'].' / '.$item['basis']];
            }
        }
        foreach ($existing as $old) {
            if ($old->deleted_at === null && ! array_key_exists($old->id, $items)) {
                $out[] = ['field' => 'item.'.$old->item_name, 'before' => $text($old), 'after' => null];
            }
        }

        return $out;
    }

    private function writeItems(Account $actor, int $center, int $distribution, Collection $existing, array $items): void
    {
        foreach ($items as $key => $item) {
            $old = is_int($key) ? $existing->get($key) : null;
            if ($old === null || $old->deleted_at !== null) {
                DB::table('distribution_items')->insert($item + ['center_id' => $center, 'distribution_id' => $distribution, 'created_at' => now(), 'created_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);
            } elseif ($old->item_name !== $item['item_name'] || $old->unit !== $item['unit'] || (string) $old->quantity !== $item['quantity'] || $old->basis !== $item['basis']) {
                DB::table('distribution_items')->where('id', $key)->update($item + ['updated_at' => now(), 'updated_by' => $actor->id]);
            }
        }
        foreach ($existing as $old) {
            if ($old->deleted_at === null && ! array_key_exists($old->id, $items)) {
                DB::table('distribution_items')->where('id', $old->id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            }
        }
    }

    /** Soft delete a distribution nothing was ever built on: no lists, approvals, money or attachments. */
    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $before = $this->distributions($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($before === null, 404);
            if ($this->isLocked($id) || DB::table('attachments')->where('distribution_id', $id)->whereNull('deleted_at')->exists()) {
                throw ValidationException::withMessages(['record' => __('distributions.errors.in_use')]);
            }
            $stamp = ['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id];
            $partnerIds = DB::table('distribution_partners')->where('distribution_id', $id)->whereNull('deleted_at')->pluck('id')->all();
            DB::table('distribution_slots')->whereIn('distribution_partner_id', $partnerIds ?: [0])->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_partners')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_targets')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_items')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distributions')->where('id', $id)->update($stamp);
            $this->audit->record($actor->id, 'distributions.deleted', 'succeeded', $center, 'distributions', $id, [['field' => 'name', 'before' => $before->name, 'after' => null]]);
        });
    }

    // Partners ------------------------------------------------------------------------------------------------------

    /** Adds the partner link to the distribution; a link removed earlier comes back (the pair is unique). */
    public function addPartner(Account $actor, int $center, int $distribution, mixed $link): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        if (! is_numeric($link)) {
            throw ValidationException::withMessages(['partner_program_id' => __('distributions.errors.partner')]);
        }
        $link = (int) $link;

        return DB::transaction(function () use ($actor, $center, $distribution, $link) {
            $dist = $this->distributions($center)->where('id', $distribution)->lockForUpdate()->first();
            abort_if($dist === null, 404);
            if (! in_array($dist->audience, self::PARTNER_AUDIENCES, true)) {
                throw ValidationException::withMessages(['partner_program_id' => __('distributions.errors.no_partners_audience')]);
            }
            $row = DB::table('partner_programs as pp')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')
                ->where('pp.id', $link)->where('pp.center_id', $center)->where('pp.is_active', true)->where('pa.is_active', true)->whereNull('pp.deleted_at')->whereNull('pa.deleted_at')
                ->first(['pp.id', 'pp.program_id']);
            if ($row === null) {
                throw ValidationException::withMessages(['partner_program_id' => __('distributions.errors.partner')]);
            }
            if ($dist->program_id !== null && (int) $dist->program_id !== (int) $row->program_id) {
                throw ValidationException::withMessages(['partner_program_id' => __('distributions.errors.partner_program')]);
            }
            $old = DB::table('distribution_partners')->where('distribution_id', $distribution)->where('partner_program_id', $link)->lockForUpdate()->first();
            if ($old && $old->deleted_at === null) {
                throw ValidationException::withMessages(['partner_program_id' => __('distributions.errors.partner_added')]);
            }
            $stamp = ['deleted_at' => null, 'updated_at' => now(), 'updated_by' => $actor->id];
            if ($old) {
                DB::table('distribution_partners')->where('id', $old->id)->update($stamp);
                $id = (int) $old->id;
            } else {
                $id = (int) DB::table('distribution_partners')->insertGetId($stamp + ['center_id' => $center, 'distribution_id' => $distribution, 'partner_program_id' => $link, 'created_at' => now(), 'created_by' => $actor->id]);
            }
            $this->audit->record($actor->id, 'distributions.partner_added', 'succeeded', $center, 'distribution_partners', $id,
                [['field' => 'partner_program_id', 'before' => null, 'after' => $link], ['field' => 'distribution_id', 'before' => null, 'after' => $distribution]]);

            return $id;
        });
    }

    private function lockPartner(int $center, int $id): object
    {
        $row = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->where('dp.id', $id)->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->lockForUpdate()->first(['dp.*']);
        abort_if($row === null, 404);

        return $row;
    }

    /** A partner (or a titled list) can leave until its list is approved or has money or receipts; a draft list and slots go with it. */
    public function removePartner(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $row = $this->lockPartner($center, $id);
            $used = $row->list_approved || $row->receipt_approved || $row->admin_cost !== null || $row->received_amount !== null
                || DB::table('payout_list_items')->where('distribution_partner_id', $id)->where(fn ($q) => $q->whereNotNull('legacy_id')->orWhere('is_received', true))->exists();
            if ($used) {
                throw ValidationException::withMessages(['partner' => __('distributions.errors.partner_in_use')]);
            }
            $stamp = ['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id];
            DB::table('distribution_slots')->where('distribution_partner_id', $id)->whereNull('deleted_at')->update($stamp);
            $drafts = DB::table('payout_list_items')->where('distribution_partner_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_targets')->where('distribution_partner_id', $id)->whereNull('deleted_at')->update($stamp + ['note' => 'auto']);
            DB::table('distribution_partners')->where('id', $id)->update($stamp);
            $this->audit->record($actor->id, 'distributions.partner_removed', 'succeeded', $center, 'distribution_partners', $id,
                [['field' => 'partner_program_id', 'before' => $row->partner_program_id, 'after' => null], ['field' => 'draft_rows', 'before' => $drafts, 'after' => 0]]);
        });
    }

    // Slots ---------------------------------------------------------------------------------------------------------

    /** @param array{slot_date?: mixed, slot_time?: mixed} $input */
    public function saveSlot(Account $actor, int $center, int $distributionPartner, ?int $slot, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $date = trim((string) ($input['slot_date'] ?? ''));
        $time = trim(preg_replace('/\s+/u', ' ', (string) ($input['slot_time'] ?? '')));
        $errors = [];
        if ($date === '' && $time === '') {
            $errors['slot_date'] = __('distributions.errors.slot_empty');
        } elseif ($date !== '' && ! self::validDate($date)) {
            $errors['slot_date'] = __('distributions.errors.date');
        }
        if (mb_strlen($time) > 100) {
            $errors['slot_time'] = __('distributions.errors.slot_time');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $data = ['slot_date' => $date === '' ? null : $date, 'slot_time' => $time === '' ? null : $time, 'start_time' => Transforms::clock($time)];

        return DB::transaction(function () use ($actor, $center, $distributionPartner, $slot, $data) {
            $this->lockPartner($center, $distributionPartner);
            $before = $slot === null ? null : DB::table('distribution_slots')->where('id', $slot)->where('distribution_partner_id', $distributionPartner)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($slot !== null && $before === null, 404);
            $changes = AccountAuditTrail::changes($before ?? [], $data);
            if ($before && $changes === null) {
                return $slot;
            }
            $data += ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $slot = (int) DB::table('distribution_slots')->insertGetId($data + ['center_id' => $center, 'distribution_partner_id' => $distributionPartner, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('distribution_slots')->where('id', $slot)->update($data);
            }
            $this->audit->record($actor->id, $before ? 'distributions.slot_updated' : 'distributions.slot_added', 'succeeded', $center, 'distribution_slots', $slot, $changes);

            return $slot;
        });
    }

    public function deleteSlot(Account $actor, int $center, int $distributionPartner, int $slot): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $distributionPartner, $slot) {
            $this->lockPartner($center, $distributionPartner);
            $before = DB::table('distribution_slots')->where('id', $slot)->where('distribution_partner_id', $distributionPartner)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($before === null, 404);
            DB::table('distribution_slots')->where('id', $slot)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'distributions.slot_removed', 'succeeded', $center, 'distribution_slots', $slot,
                [['field' => 'slot_date', 'before' => $before->slot_date, 'after' => null], ['field' => 'slot_time', 'before' => $before->slot_time, 'after' => null]]);
        });
    }
}
