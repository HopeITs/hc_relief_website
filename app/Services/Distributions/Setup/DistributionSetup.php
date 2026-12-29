<?php

namespace App\Services\Distributions\Setup;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Budgets\Budgets;
use App\Services\Distributions\Contents\Contents;
use App\Services\Transfer\Transforms;
use App\Support\DataScope;
use App\Support\Filters\Multi;
use App\Support\TableTools\ArabicSearch;
use App\Support\Text;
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

    /** Who receives (schema v8). `roster` waits for the upload of phase 4. */
    public const AUDIENCES = ['program_partners', 'selected_partners', 'criteria', 'manual', 'open_event'];

    /** Audiences whose lists belong to partners; the others have lists with a title of their own. */
    public const PARTNER_AUDIENCES = ['program_partners', 'selected_partners'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private Contents $contents) {}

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
        return DataScope::everything(fn () => DB::table('distribution_partners as dp')->where('dp.distribution_id', $distribution)->whereNull('dp.deleted_at')
            ->where(fn ($q) => $q->where('dp.list_approved', true)->orWhere('dp.receipt_approved', true)->orWhereNotNull('dp.received_amount')->orWhereNotNull('dp.admin_cost')
                ->orWhereExists(fn ($e) => $e->from('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')))
            ->exists());
    }

    /**
     * @param  array{search?: string, kind?: mixed, program?: mixed, year?: mixed, city?: mixed, finished?: bool}  $filters  kind, program, year and city: one value or several;
     *                                                                                                                       finished: true = every list is closed, false = the others
     */
    public function list(Account $actor, int $center, array $filters = []): LengthAwarePaginator
    {
        $this->authorize($actor, $center);
        $search = trim((string) ($filters['search'] ?? ''));
        $kinds = array_values(array_intersect(Multi::clean($filters['kind'] ?? null), self::KINDS));
        $programs = Multi::ids($filters['program'] ?? null);
        $years = Multi::ids($filters['year'] ?? null);
        $cities = Multi::ids($filters['city'] ?? null);

        return $this->distributions($center)->leftJoin('programs as p', 'p.id', '=', 'distributions.program_id')->leftJoin('payout_scales as s', 's.id', '=', 'distributions.payout_scale_id')
            ->select(['distributions.id', 'distributions.name', 'distributions.kind', 'distributions.audience', 'distributions.distributed_on', 'distributions.exchange_rate', 'distributions.legacy_id',
                'p.code as program_code', 'p.name_ar as program_ar', 'p.name_en as program_en', 's.name as scale_name'])
            ->selectSub(DB::table('distribution_partners as dp')->whereColumn('dp.distribution_id', 'distributions.id')->whereNull('dp.deleted_at')->selectRaw('COUNT(*)'), 'partners_count')
            ->selectSub(DB::table('distribution_items as di')->whereColumn('di.distribution_id', 'distributions.id')->whereNull('di.deleted_at')->selectRaw('COUNT(*)'), 'items_count')
            ->when($search !== '', fn (Builder $q) => $q->where(ArabicSearch::column('distributions.name'), 'like', '%'.ArabicSearch::fold($search).'%'))
            ->when($kinds !== [], fn (Builder $q) => $q->whereIn('distributions.kind', $kinds))
            ->when($programs !== [], fn (Builder $q) => $q->whereIn('distributions.program_id', $programs))
            ->when($cities !== [], fn (Builder $q) => $q->whereIn('distributions.city_id', $cities))
            ->when($years !== [], fn (Builder $q) => $q->whereIn(DB::raw('YEAR(distributions.distributed_on)'), $years))
            ->when(isset($filters['finished']), function (Builder $q) use ($filters) {
                $lists = fn () => DB::table('distribution_partners as fl')->whereColumn('fl.distribution_id', 'distributions.id')->whereNull('fl.deleted_at');
                $filters['finished'] ? $q->whereExists($lists())->whereNotExists($lists()->where('fl.receipt_approved', false))
                    : $q->where(fn ($w) => $w->whereNotExists($lists())->orWhereExists($lists()->where('fl.receipt_approved', false)));
            })
            ->orderByRaw('distributions.distributed_on IS NULL')->orderByDesc('distributions.distributed_on')->orderByDesc('distributions.id')
            ->paginate(($filters['finished'] ?? true) ? 25 : 10, ['*'], ($filters['finished'] ?? false) ? 'finished' : 'page');
    }

    /** R17: the families of approved lists that did not receive. */
    public function missed(Account $actor, int $center, int $id): LengthAwarePaginator
    {
        $this->authorize($actor, $center);
        abort_unless($this->distributions($center)->where('id', $id)->exists(), 404);
        $receiver = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereColumn('fm.family_id', 'pl.family_id')->where('fm.is_receiver', true)
            ->whereNull('fm.deleted_at')->whereNull('p.deleted_at')->limit(1);

        return DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->leftJoin('families as fa', 'fa.id', '=', 'pl.family_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.center_id', $center)->where('dp.distribution_id', $id)->where('dp.list_approved', true)->whereNull('dp.deleted_at')->whereNull('pl.deleted_at')->where('pl.is_received', false)
            ->select(['pl.id', 'pl.family_id', 'fa.code', 'pl.members_count', 'dp.id as list_id'])->selectRaw('COALESCE(pa.name_ar, dp.title) as list_ar, COALESCE(pa.name_en, pa.name_ar, dp.title) as list_en')
            ->selectSub($receiver->selectRaw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name))"), 'receiver')
            ->orderBy('list_ar')->orderBy('fa.code')->orderBy('pl.id')->paginate(25, ['*'], 'missed');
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
        ['items' => $row->items, 'kits' => $row->kits] = $this->contents->of($id);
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

    /**
     * For information only: partners of this distribution that already have one of the same program in a later month. A list already
     * closed has nothing left to put right, so it is not mentioned. Each partner is named once, with its nearest later distribution.
     *
     * @param  list<int|string>  $links  the partner links ticked on a new distribution
     * @return Collection<int, object> name, month, partners_ar, partners_en
     */
    public function laterMonths(int $center, ?int $distribution, string $month, array $links = []): Collection
    {
        if (preg_match('/\A\d{4}-\d{2}/', $month) !== 1) {
            return collect();
        }
        if ($distribution !== null) {
            $links = DB::table('distribution_partners')->where('distribution_id', $distribution)->whereNull('deleted_at')->where('receipt_approved', false)->whereNotNull('partner_program_id')->pluck('partner_program_id')->all();
        }
        $rows = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('d.center_id', $center)->whereNull('d.deleted_at')->whereNull('dp.deleted_at')->whereIn('dp.partner_program_id', array_map('intval', $links))
            ->whereRaw("DATE_FORMAT(d.distributed_on, '%Y-%m') > ?", [substr($month, 0, 7)])->orderBy('d.distributed_on')->orderBy('d.id')->orderBy('pa.name_ar')
            ->get(['dp.partner_program_id', 'd.id', 'd.name', 'd.distributed_on', 'pa.name_ar', 'pa.name_en']);

        return $rows->unique('partner_program_id')->groupBy('id')->map(fn (Collection $g) => (object) ['name' => $g[0]->name, 'month' => substr((string) $g[0]->distributed_on, 0, 7),
            'partners_ar' => $g->pluck('name_ar')->all(), 'partners_en' => $g->map(fn ($r) => $r->name_en ?: $r->name_ar)->all()])->values();
    }

    /** Budgets a distribution can be put on. */
    public function budgetOptions(int $center): Collection
    {
        return DB::table('budgets')->where('center_id', $center)->whereNull('deleted_at')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name', 'currency', 'program_id', 'kind', 'city_id', 'payout_scale_id', 'kit_id']);
    }

    // The distribution ----------------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $input  name, kind, program_id, distributed_on, exchange_rate, payout_scale_id, notes, items[];
     *                                       audience, budget_id, in_kind_cost, kits[]; links[] = partner links to attach (new distributions)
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
            DataScope::checkCity($values['city_id'] ?? null, $before === null || ($before->city_id !== null && array_key_exists('city_id', $values)));
            if (DataScope::everything(fn () => DB::table('distributions')->where('center_id', $center)->where('name', $values['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists())) {
                $errors['name'] = __('distributions.errors.duplicate');
            }
            // The desktop asks for the date of a new distribution; an imported one without a date stays editable.
            if ($before === null && $values['distributed_on'] === null && ! isset($errors['distributed_on'])) {
                $errors['distributed_on'] = __('entry.required', ['field' => __('entry.distributed_on')]);
            }
            // The budget comes first: a new distribution takes its funder from it.
            $this->checkBudget($actor, $center, $before, $input, $values, $errors);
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
            // The distribution row is locked above, so its contents cannot change under us.
            $existing = $id === null ? ['items' => collect(), 'kits' => collect()] : $this->contents->of($id);
            $contents = $this->contents->check($v['items'], $v['kits'], $values['kind'], $errors);
            $this->contents->keepCategories($existing, $contents);
            $itemChanges = $this->contents->changes($existing, $contents);
            if ($locked && $before) {
                // A rate that was never really entered (empty or 1) may still be filled in: it changes no payout, only how a budget converts.
                // It only matters for a budget in a foreign currency, so only then may a never-entered rate be filled in; otherwise it stays as approved.
                $foreignBudget = $before->budget_id !== null && DB::table('budgets')->where('id', $before->budget_id)->where('currency', '!=', 'SYP')->exists();
                $neverEntered = (float) $before->exchange_rate <= 1 && $foreignBudget;
                $rateChanged = ! $neverEntered && (float) $before->exchange_rate !== (float) $values['exchange_rate'];
                if ($before->kind !== $values['kind'] || (int) $before->program_id !== (int) $values['program_id'] || (int) $before->payout_scale_id !== (int) $values['payout_scale_id']
                    || $before->audience !== $values['audience'] || $rateChanged || $itemChanges !== []) {
                    $errors['locked'] = __('distributions.errors.locked');
                }
            }
            // Saving the same month again keeps the stored day (older distributions have real days).
            if ($v['month'] && $before && substr((string) $before->distributed_on, 0, 7) === substr((string) $values['distributed_on'], 0, 7)) {
                $values['distributed_on'] = substr((string) $before->distributed_on, 0, 10);
            }
            // Moving a distribution to another year would move its delivered cash out of (or into) a year already closed for one of its partners.
            if ($before && ($values['distributed_on'] ?? null) !== null && ! isset($errors['distributed_on'])) {
                $oldYear = (int) substr((string) ($before->distributed_on ?: $before->created_at), 0, 4);
                $newYear = (int) substr((string) $values['distributed_on'], 0, 4);
                if ($oldYear !== $newYear && DataScope::everything(fn () => DB::table('partner_year_closings as c')->join('partner_programs as pp', 'pp.partner_id', '=', 'c.partner_id')
                    ->join('distribution_partners as dp', 'dp.partner_program_id', '=', 'pp.id')->where('dp.distribution_id', $id)->whereNull('dp.deleted_at')
                    ->where('c.center_id', $center)->whereNull('c.deleted_at')->whereIn('c.fiscal_year', [$oldYear, $newYear])->exists())) {
                    $errors['distributed_on'] = __('distributions.errors.year_closed');
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $changes = AccountAuditTrail::changes($before ?? [], $values);
            if ($before && $changes === null && $itemChanges === []) {
                return $id;
            }
            $data = $values + ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('distributions')->insertGetId($data + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('distributions')->where('id', $id)->update($data);
            }
            if ($itemChanges !== []) {
                $this->contents->write($actor, $center, $id, $contents);
            }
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

    /** @return array{values: array<string, mixed>, items: list<mixed>, kits: list<mixed>, errors: array<string, string>} */
    private function clean(array $input): array
    {
        $errors = [];
        $name = Text::line($input['name'] ?? null);
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = __('distributions.errors.name');
        }
        $kind = $input['kind'] ?? null;
        if (! in_array($kind, self::KINDS, true)) {
            $errors['kind'] = __('distributions.errors.kind');
            $kind = 'cash';
        }
        $date = trim((string) ($input['distributed_on'] ?? ''));
        // The screen asks for the month only; it is stored as the first day of it.
        $month = preg_match('/\A\d{4}-\d{2}\z/', $date) === 1;
        $date = $month ? $date.'-01' : $date;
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
            } elseif ($kind === 'cash') {
                // A cash distribution with no rate typed is in the center's own currency: rate 1, never an empty rate.
                $rate = '1.0000';
            }
        } elseif (filled($input['payout_scale_id'] ?? null) || (filled($input['exchange_rate'] ?? null) && ! filled($input['budget_id'] ?? null))) {
            // An in-kind distribution carries a rate only to convert it into its budget's currency.
            $errors['kind'] = __('distributions.errors.kind_mix');
        }
        $notes = is_string($input['notes'] ?? null) ? trim($input['notes']) : '';
        $location = Text::line($input['location'] ?? null);
        if (mb_strlen($location) > 150) {
            $errors['location'] = __('distributions.errors.location');
        }
        if (filled($input['city_id'] ?? null) && ! DB::table('cities')->where('id', (int) $input['city_id'])->exists()) {
            $errors['city_id'] = __('distributions.errors.city');
        }
        if (strlen($notes) > 65000) {
            $errors['notes'] = __('distributions.errors.notes');
        }
        $program = filled($input['program_id'] ?? null) ? (is_numeric($input['program_id']) ? (int) $input['program_id'] : -1) : null;
        $scale = $kind === 'cash' && filled($input['payout_scale_id'] ?? null) ? (is_numeric($input['payout_scale_id']) ? (int) $input['payout_scale_id'] : -1) : null;

        return ['errors' => $errors, 'month' => $month, 'items' => is_array($input['items'] ?? null) ? array_values($input['items']) : [], 'kits' => is_array($input['kits'] ?? null) ? array_values($input['kits']) : [], 'values' => [
            'name' => $name, 'kind' => $kind, 'program_id' => $program, 'distributed_on' => $date === '' ? null : $date, 'exchange_rate' => $rate,
            'payout_scale_id' => $scale, 'notes' => $notes === '' ? null : $notes,
            'city_id' => filled($input['city_id'] ?? null) && is_numeric($input['city_id']) ? (int) $input['city_id'] : null, 'location' => $location === '' ? null : $location,
        ]];
    }

    /** The budget link and the in-kind cost. Without balances.view the account cannot see budgets, so both stay as they are. */
    private function checkBudget(Account $actor, int $center, ?object $before, array $input, array &$values, array &$errors): void
    {
        $sees = $this->access->check($actor, $center, 'balances.view');
        $budgetId = $sees && array_key_exists('budget_id', $input) ? (filled($input['budget_id']) ? (int) $input['budget_id'] : null) : ($before->budget_id ?? null);
        $budget = $budgetId === null ? null : DB::table('budgets')->where('id', $budgetId)->where('center_id', $center)->whereNull('deleted_at')->first(['id', 'currency', 'program_id', 'kind']);
        if ($budgetId !== null && $budget === null) {
            $errors['budget_id'] = __('distributions.errors.budget');
        }
        // Every new distribution comes from a budget (owner, 2026-12-23). Older ones without one stay editable as they are.
        if ($before === null && $budgetId === null) {
            $errors['budget_id'] = __('distributions.errors.budget_required');
        }
        if ($budget && $before === null && $budget->program_id !== null) {
            $values['program_id'] = (int) $budget->program_id;
        }
        if ($budget && ($why = Budgets::mismatch($budget, $values['kind'], $values['program_id'])) !== null) {
            $errors['budget_id'] = __('distributions.errors.budget_'.$why);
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

    /** Soft delete a distribution nothing was ever built on: no lists, approvals, money or attachments. */
    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $before = $this->distributions($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($before === null, 404);
            if ($this->isLocked($id) || DataScope::everything(fn () => DB::table('attachments')->where('distribution_id', $id)->whereNull('deleted_at')->exists())) {
                throw ValidationException::withMessages(['record' => __('distributions.errors.in_use')]);
            }
            $stamp = ['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id];
            $partnerIds = DataScope::everything(fn () => DB::table('distribution_partners')->where('distribution_id', $id)->whereNull('deleted_at')->pluck('id')->all());
            DB::table('distribution_slots')->whereIn('distribution_partner_id', $partnerIds ?: [0])->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_partners')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_targets')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_items')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('distribution_kits')->where('distribution_id', $id)->whereNull('deleted_at')->update($stamp);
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
                || DataScope::everything(fn () => DB::table('payout_list_items')->where('distribution_partner_id', $id)->where(fn ($q) => $q->whereNotNull('legacy_id')->orWhere('is_received', true))->exists());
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
        $time = Text::line((string) ($input['slot_time'] ?? ''));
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
                $same = DB::table('distribution_slots')->where('distribution_partner_id', $distributionPartner)->whereNull('deleted_at')
                    ->where('slot_date', $data['slot_date'])->where('slot_time', $data['slot_time'])->value('id');
                if ($same !== null) {
                    return (int) $same;
                }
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
