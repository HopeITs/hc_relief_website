<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Budgets\PartnerBalances;
use App\Services\Funding\FamilyFunding;
use App\Support\FamilyCodes;
use App\Support\Filters\Multi;
use App\Support\Text;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T17: reading a partner's payout list and recording receipt. This is the one receipt contract: T18 (signature) calls
 * `receive()` with method `signature` and the stored PNG path; the manual confirmation of the screen uses `manual` with a
 * mandatory reason. Receipt is allowed only on an approved list whose receipt is not yet approved, once per family row.
 * `approveReceipt()` (payouts.approve) closes the list: no more receipts and no late additions.
 * Checks distributions.view / payouts.receive / payouts.approve in the given center on every call.
 */
final class PayoutReceipts
{
    public const METHODS = ['manual', 'signature'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private FamilyFunding $funding, private PartnerBalances $balances) {}

    private function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function can(Account $actor, int $center, string $capability): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, $capability);
    }

    /** Like authorize(), and partner staff pass for reading and receiving on the lists of their own partners. */
    private function authorizeList(Account $actor, int $center, int $partnerId, string $capability): void
    {
        AccountAccess::forget();
        if ($this->access->check($actor, $center, $capability)) {
            return;
        }
        abort_unless(in_array($capability, ['distributions.view', 'payouts.receive'], true) && app(PartnerScope::class)->allowsList($actor, $center, $partnerId), 403);
    }

    /** Distribution, partner, program and counts of one list. */
    public function header(Account $actor, int $center, int $partnerId): object
    {
        $this->authorizeList($actor, $center, $partnerId, 'distributions.view');
        // Left joins: a titled list has no partner, and its distribution may have no program.
        $h = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')->leftJoin('programs as pr', 'pr.id', '=', DB::raw('COALESCE(pp.program_id, d.program_id)'))
            ->leftJoin('budgets as b', 'b.id', '=', 'd.budget_id')->leftJoin('partners as funder', 'funder.id', '=', 'b.funder_partner_id')->leftJoin('programs as bp', 'bp.id', '=', 'b.program_id')
            ->where('dp.id', $partnerId)->where('dp.center_id', $center)->where('d.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->selectRaw('dp.id, dp.partner_program_id, dp.admin_cost, dp.list_approved, dp.list_approved_at, dp.receipt_approved, dp.receipt_approved_at, dp.submitted_at, d.id as distribution_id, d.name, d.kind, d.audience, d.distributed_on, d.notes, d.location,
                COALESCE(pa.name_ar, dp.title) as partner_ar, COALESCE(pa.name_en, dp.title) as partner_en, pr.id as program_id, pr.code as program_code, pr.name_ar as program_ar, pr.name_en as program_en, pr.logo_path as program_logo,
                b.id as budget_id, b.name as budget_name, COALESCE(bp.code, funder.name_ar, b.funder_name) as budget_funder')
            ->first();
        abort_if($h === null, 404);
        $rows = $this->rows($center, $partnerId);
        $h->state = $h->receipt_approved ? 'receipt_approved' : ($h->list_approved ? 'approved' : 'draft');
        $h->rows = (clone $rows)->count();
        $h->received = (clone $rows)->where('pl.is_received', true)->count();
        $h->total = (string) ((clone $rows)->sum('pl.amount') ?? '0');
        $h->received_total = (string) ((clone $rows)->where('pl.is_received', true)->sum('pl.amount') ?? '0');
        $h->slots = DB::table('distribution_slots')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at')->whereNull('cancelled_at')->orderByRaw('slot_date IS NULL')->orderBy('slot_date')->orderBy('id')->get(['slot_date', 'slot_time']);
        $mine = app(PartnerScope::class)->allowsList($actor, $center, $partnerId);
        // Once the partner handed the list in, only the center can still record on it.
        $h->can_receive = $h->state === 'approved' && ($this->access->check($actor, $center, 'payouts.receive') || ($mine && $h->submitted_at === null));
        $h->can_submit = $h->state === 'approved' && $mine && $h->submitted_at === null;
        $h->can_return = $h->state === 'approved' && $h->submitted_at !== null && ($mine || $this->access->check($actor, $center, 'payouts.approve'));
        $h->can_approve_receipt = $h->state === 'approved' && $this->access->check($actor, $center, 'payouts.approve');
        $h->can_reopen = $h->state === 'receipt_approved' && $this->access->check($actor, $center, 'accounts.manage');

        return $h;
    }

    private function rows(int $center, int $partnerId): Builder
    {
        return DB::table('payout_list_items as pl')->where('pl.center_id', $center)->where('pl.distribution_partner_id', $partnerId)->whereNull('pl.deleted_at');
    }

    private function detailed(int $center, int $partnerId): Builder
    {
        $receiver = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereColumn('fm.family_id', 'pl.family_id')->where('fm.is_receiver', true)
            ->whereNull('fm.deleted_at')->whereNull('p.deleted_at')->limit(1);

        // Left join: an archived desktop row may have no family (schema v6); it still belongs to the list and its totals.
        return $this->rows($center, $partnerId)->leftJoin('families as f', 'f.id', '=', 'pl.family_id')->leftJoin('accounts as a', 'a.id', '=', 'pl.received_by')
            ->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')->select(['pl.id', 'pl.family_id', DB::raw(FamilyCodes::sql('f').' as code'), 'pl.members_count', 'pl.amount', 'pl.items', 'pl.is_received', 'pl.received_at', 'pl.receipt_method', 'pl.manual_reason', 'pl.proxy_name', 'pl.proxy_relation', 'pl.proxy_outside', 'pl.legacy_id', 'pl.received_by', 'pl.updated_at', 'a.name as received_by_name'])
            ->selectSub((clone $receiver)->selectRaw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name))"), 'receiver')
            ->orderBy('f.code')->orderBy('pl.id');
    }

    /** @param array{search?: string, status?: string, family_id?: int} $filters */
    public function page(Account $actor, int $center, int $partnerId, array $filters = []): LengthAwarePaginator
    {
        $this->authorizeList($actor, $center, $partnerId, 'distributions.view');
        $search = trim((string) ($filters['search'] ?? ''));
        $statuses = Multi::clean($filters['status'] ?? null);
        $status = count($statuses) === 1 ? $statuses[0] : '';

        return $this->detailed($center, $partnerId)
            ->when($search !== '', fn (Builder $q) => $this->matching($q, $search))
            ->when(isset($filters['family_id']), fn (Builder $q) => $q->where('pl.family_id', (int) $filters['family_id']))
            ->when($status === 'received', fn (Builder $q) => $q->where('pl.is_received', true))
            ->when($status === 'pending', fn (Builder $q) => $q->where('pl.is_received', false))
            ->paginate(50)->through(fn ($r) => $this->decode($r));
    }

    /**
     * Family ids still waiting for a receipt, under the same search as the page: what "select all" in the manual-confirmation bar picks.
     *
     * @return list<int>
     */
    public function pendingFamilyIds(Account $actor, int $center, int $partnerId, string $search = ''): array
    {
        $this->authorizeList($actor, $center, $partnerId, 'distributions.view');
        $search = trim($search);

        return $this->rows($center, $partnerId)->join('families as f', 'f.id', '=', 'pl.family_id')->leftJoin('cities as ci', 'ci.id', '=', 'f.city_id')->where('pl.is_received', false)
            ->when($search !== '', fn (Builder $q) => $this->matching($q, $search))
            ->orderBy('f.code')->pluck('pl.family_id')->map(fn ($id) => (int) $id)->all();
    }

    /** By the family's code or its receiver's name; each word of a name may be typed in any order. */
    private function matching(Builder $q, string $search): void
    {
        $like = fn (string $text) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
        $words = array_slice(preg_split('/\s+/u', mb_substr($search, 0, 60), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 4);
        $q->where(fn (Builder $w) => $w->where('f.code', 'like', $like(mb_substr($search, 0, 20)))->orWhereRaw(FamilyCodes::sql('f').' like ?', [$like(mb_substr($search, 0, 20))])
            ->orWhereExists(function (Builder $e) use ($words, $like) {
                $e->from('family_members as sm')->join('people as sp', 'sp.id', '=', 'sm.person_id')->whereColumn('sm.family_id', 'pl.family_id')->where('sm.is_receiver', true)->whereNull('sm.deleted_at')->whereNull('sp.deleted_at');
                foreach ($words as $word) {
                    $e->whereRaw("CONCAT_WS(' ', sp.first_name, sp.father_name, sp.last_name) like ?", [$like($word)]);
                }
            }));
    }

    /** Every row, for the A4 print. */
    public function all(Account $actor, int $center, int $partnerId): Collection
    {
        $this->authorizeList($actor, $center, $partnerId, 'distributions.view');

        return $this->detailed($center, $partnerId)->get()->map(fn ($r) => $this->decode($r));
    }

    private function decode(object $row): object
    {
        $row->lines = $row->items === null ? [] : (json_decode($row->items, true) ?: []);
        $row->code ??= __('payouts.no_family');

        return $row;
    }

    /**
     * Records the receipt of one family row. `proxy` is set only when someone other than the registered receiver came, this one
     * time: ['member' => family_members id] or ['name' => …, 'relation' => …]. Returns the proxy's name, if any.
     *
     * @param  array{method?: string, reason?: mixed, date?: mixed, signature_path?: mixed, proxy?: array<string, mixed>|null}  $how
     */
    public function receive(Account $actor, int $center, int $partnerId, int $familyId, array $how): ?string
    {
        $this->authorizeList($actor, $center, $partnerId, 'payouts.receive');
        $method = $how['method'] ?? 'manual';
        $errors = [];
        if (! in_array($method, self::METHODS, true)) {
            $errors['method'] = __('payouts.errors.method');
        }
        $reason = Text::line($how['reason'] ?? null);
        if ($method === 'manual' && mb_strlen($reason) > 255) {
            $errors['reason'] = __('payouts.errors.reason');
        }
        $path = $how['signature_path'] ?? null;
        if ($method === 'signature' && (! is_string($path) || $path === '' || mb_strlen($path) > 255)) {
            $errors['signature_path'] = __('payouts.errors.signature');
        }
        $date = $how['date'] ?? now()->toDateString();
        if (! is_string($date) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) !== 1 || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            || $date < '2000-01-01' || $date > now()->toDateString()) {
            $errors['date'] = __('payouts.errors.date');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($actor, $center, $partnerId, $familyId, $method, $reason, $path, $date, $how) {
            $partner = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.id', $partnerId)->where('dp.center_id', $center)
                ->where('d.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->lockForUpdate()->first(['dp.id', 'dp.partner_program_id', 'dp.list_approved', 'dp.receipt_approved', 'dp.submitted_at']);
            abort_if($partner === null, 404);
            if ($partner->submitted_at !== null && ! $this->access->check($actor, $center, 'payouts.receive')) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.submitted')]);
            }
            if (! $partner->list_approved || $partner->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.receive_state')]);
            }
            if ($this->balances->isClosedFor($center, $partnerId)) {
                throw ValidationException::withMessages(['state' => __('balances.errors.closed')]);
            }
            $row = $this->rows($center, $partnerId)->where('pl.family_id', $familyId)->lockForUpdate()->first(['pl.id', 'pl.is_received']);
            abort_if($row === null, 404);
            if ($row->is_received) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.already_received')]);
            }
            $proxy = $this->proxy($center, $familyId, $how['proxy'] ?? null);
            DB::table('payout_list_items')->where('id', $row->id)->update($proxy + [
                'is_received' => true, 'received_at' => $date.' '.now()->format('H:i:s'), 'received_by' => $actor->id, 'receipt_method' => $method,
                'manual_reason' => $method === 'manual' && $reason !== '' ? $reason : null, 'signature_path' => $method === 'signature' ? $path : null, 'updated_at' => now(), 'updated_by' => $actor->id,
            ]);
            if ($partner->partner_program_id !== null) {
                $this->funding->noteReceipt($center, $familyId, (int) $partner->partner_program_id, $date);
            }
            $this->audit->record($actor->id, 'payouts.received', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId, 'method' => $method, 'date' => $date] + array_filter($proxy, fn ($v) => $v !== null)));

            return $proxy['proxy_name'] ?? null;
        });
    }

    /** Current members of a family other than its registered receiver: who can be picked as the one who came instead. */
    public function proxyCandidates(Account $actor, int $center, int $familyId): Collection
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'payouts.receive') || app(PartnerScope::class)->allowsFamily($actor, $center, $familyId), 403);

        return $this->members($center, $familyId)->orderBy('fm.id')->get();
    }

    private function members(int $center, int $familyId): Builder
    {
        return DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->leftJoin('relations as r', 'r.id', '=', 'fm.relation_id')
            ->where('fm.center_id', $center)->where('fm.family_id', $familyId)->where('fm.is_receiver', false)->whereNull('fm.left_on')->whereNull('fm.deleted_at')->whereNull('p.deleted_at')
            ->selectRaw("fm.id, TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as name, r.name_ar as relation");
    }

    /**
     * The proxy columns for a receipt. A family member gives the name (and the relation on file); anyone else is typed in and
     * marked as from outside the family.
     *
     * @return array{proxy_name?: string, proxy_relation?: string, proxy_outside?: bool}
     */
    private function proxy(int $center, int $familyId, ?array $in): array
    {
        if ($in === null) {
            return [];
        }
        $text = fn ($v) => Text::line($v);
        $member = null;
        if (! empty($in['member'])) {
            $member = $this->members($center, $familyId)->where('fm.id', (int) $in['member'])->first();
            if ($member === null) {
                throw ValidationException::withMessages(['proxy_member' => __('payouts.errors.proxy_member')]);
            }
        }
        $name = $member ? $member->name : $text($in['name'] ?? null);
        $relation = $text($member?->relation) !== '' ? $member->relation : $text($in['relation'] ?? null);
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['proxy_name'] = __('payouts.errors.proxy_name');
        }
        if (mb_strlen($relation) < 2 || mb_strlen($relation) > 60) {
            $errors['proxy_relation'] = __('payouts.errors.proxy_relation');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['proxy_name' => mb_substr($name, 0, 100), 'proxy_relation' => $relation, 'proxy_outside' => $member === null];
    }

    /** "Collected by …" for the list, the sheet, the files and the family record; empty when the registered receiver came. */
    public static function proxyText(object $row): string
    {
        if (($row->proxy_name ?? null) === null) {
            return '';
        }

        return __('payouts.proxy_by', ['name' => $row->proxy_name, 'relation' => $row->proxy_relation]).($row->proxy_outside ? ' — '.__('payouts.proxy_outside') : '');
    }

    /** May this account take the receipt of this row back? Approvers always; whoever recorded it, on the same day. Desktop rows stay as they came. */
    public function mayUndo(Account $actor, int $center, object $row): bool
    {
        return $row->is_received && $row->legacy_id === null && ($this->access->check($actor, $center, 'payouts.approve')
            || ((int) $row->received_by === $actor->id && substr((string) $row->updated_at, 0, 10) === now()->toDateString()));
    }

    /** A receipt recorded by mistake goes back to "not received" while the list is open. What it said is kept in the audit log, and a signature file is not deleted. */
    public function undoReceive(Account $actor, int $center, int $partnerId, int $familyId, mixed $reason): void
    {
        $this->authorizeList($actor, $center, $partnerId, 'payouts.receive');
        $reason = Text::line($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['undo_reason' => __('payouts.errors.reopen_reason')]);
        }
        DB::transaction(function () use ($actor, $center, $partnerId, $familyId, $reason) {
            $list = $this->lockList($center, $partnerId);
            if (! $list->list_approved || $list->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.receive_state')]);
            }
            if ($list->submitted_at !== null && ! $this->access->check($actor, $center, 'payouts.receive')) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.submitted')]);
            }
            if ($this->balances->isClosedFor($center, $partnerId)) {
                throw ValidationException::withMessages(['state' => __('balances.errors.closed')]);
            }
            $row = $this->rows($center, $partnerId)->where('pl.family_id', $familyId)->lockForUpdate()->first(['pl.*']);
            abort_if($row === null, 404);
            if (! $row->is_received) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.not_received')]);
            }
            abort_unless($this->mayUndo($actor, $center, $row), 403);
            $empty = array_fill_keys(['received_at', 'received_by', 'receipt_method', 'signature_path', 'manual_reason', 'proxy_name', 'proxy_relation', 'proxy_outside'], null);
            DB::table('payout_list_items')->where('id', $row->id)->update(['is_received' => false, 'updated_at' => now(), 'updated_by' => $actor->id] + $empty);
            if ($list->partner_program_id !== null) {
                $this->funding->forgetReceipt($center, $familyId, (int) $list->partner_program_id, substr((string) $row->received_at, 0, 10));
            }
            $changes = [['field' => 'family_id', 'before' => null, 'after' => $familyId], ['field' => 'reason', 'before' => null, 'after' => $reason]];
            foreach (array_keys($empty) as $field) {
                if ($row->{$field} !== null) {
                    $changes[] = ['field' => $field, 'before' => (string) $row->{$field}, 'after' => null];
                }
            }
            $this->audit->record($actor->id, 'payouts.receipt_undone', 'succeeded', $center, 'distribution_partners', $partnerId, $changes);
        });
    }

    private function lockList(int $center, int $partnerId): object
    {
        $row = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.id', $partnerId)->where('dp.center_id', $center)
            ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->lockForUpdate()->first(['dp.*']);
        abort_if($row === null, 404);

        return $row;
    }

    /** The partner says "we are done": the list goes to the center, which closes it. Nothing is lost and it can come back until then. */
    public function submit(Account $actor, int $center, int $partnerId): void
    {
        $this->handIn($actor, $center, $partnerId, true);
    }

    /** Takes a handed-in list back: the partner itself, or the center returning it for a correction. */
    public function unsubmit(Account $actor, int $center, int $partnerId): void
    {
        $this->handIn($actor, $center, $partnerId, false);
    }

    private function handIn(Account $actor, int $center, int $partnerId, bool $in): void
    {
        AccountAccess::forget();
        abort_unless(app(PartnerScope::class)->allowsList($actor, $center, $partnerId) || (! $in && $this->access->check($actor, $center, 'payouts.approve')), 403);
        DB::transaction(function () use ($actor, $center, $partnerId, $in) {
            $list = $this->lockList($center, $partnerId);
            if (! $list->list_approved || $list->receipt_approved || ($list->submitted_at !== null) === $in) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.submit_state')]);
            }
            DB::table('distribution_partners')->where('id', $partnerId)->update(['submitted_at' => $in ? now() : null, 'submitted_by' => $in ? $actor->id : null, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, $in ? 'payouts.submitted' : 'payouts.returned', 'succeeded', $center, 'distribution_partners', $partnerId, null);
        });
    }

    /** Closes the list: receipts and late additions stop. */
    public function approveReceipt(Account $actor, int $center, int $partnerId): void
    {
        $this->authorize($actor, $center, 'payouts.approve');
        DB::transaction(function () use ($actor, $center, $partnerId) {
            $partner = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.id', $partnerId)->where('dp.center_id', $center)
                ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->lockForUpdate()->first(['dp.*']);
            abort_if($partner === null, 404);
            if (! $partner->list_approved || $partner->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.receipt_state')]);
            }
            DB::table('distribution_partners')->where('id', $partnerId)->update(['receipt_approved' => true, 'receipt_approved_at' => now(), 'receipt_approved_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'payouts.receipt_approved', 'succeeded', $center, 'distribution_partners', $partnerId, null);
        });
    }

    /** An administrator reopens a list whose receipt was approved by mistake: receipts and late families are possible again. The reason is kept in the audit log. */
    public function reopenReceipt(Account $actor, int $center, int $partnerId, string $reason): void
    {
        $this->authorize($actor, $center, 'accounts.manage');
        $reason = Text::line($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reopen_reason' => __('payouts.errors.reopen_reason')]);
        }
        DB::transaction(function () use ($actor, $center, $partnerId, $reason) {
            $partner = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.id', $partnerId)->where('dp.center_id', $center)
                ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->lockForUpdate()->first(['dp.id', 'dp.receipt_approved', 'dp.receipt_approved_at', 'dp.receipt_approved_by']);
            abort_if($partner === null, 404);
            if (! $partner->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.reopen_state')]);
            }
            if ($this->balances->isClosedFor($center, $partnerId)) {
                throw ValidationException::withMessages(['state' => __('balances.errors.closed')]);
            }
            DB::table('distribution_partners')->where('id', $partnerId)->update(['receipt_approved' => false, 'receipt_approved_at' => null, 'receipt_approved_by' => null, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'payouts.receipt_reopened', 'succeeded', $center, 'distribution_partners', $partnerId, [
                ['field' => 'receipt_approved', 'before' => '1', 'after' => '0'],
                ['field' => 'reason', 'before' => null, 'after' => $reason],
                ['field' => 'approved_by', 'before' => (string) $partner->receipt_approved_by, 'after' => null],
            ]);
        });
    }
}
