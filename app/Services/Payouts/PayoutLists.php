<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Budgets\PartnerBalances;
use App\Services\Distributions\Contents\Contents;
use App\Services\Distributions\Contents\Entitlement;
use App\Services\Distributions\Setup\PayoutScales;
use App\Services\People\MemberCounts;
use App\Support\DataScope;
use App\Support\FamilyCodes;
use App\Support\Text;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T16: building a partner's payout list for a distribution (desktop signature list).
 *
 * Draft: `generate()` lists the families actively funded through the partner's program link, with their current member
 * count and the amount (cash: the distribution's scale; in kind: the items scaled per family or per member), and can be
 * repeated until approval (it refreshes the draft rows and adds newly eligible families).
 * Approval (`payouts.approve`) refreshes once more, then freezes: amount, member count and items are stored on the row and
 * never recomputed. After approval only `addLate()` can add a family (priced now, frozen the same way) until the receipt is approved.
 * A family appears once per distribution among new rows: rows of other partners' lists block it. Imported archive rows (legacy_id)
 * may contain duplicates; they are never touched or deleted here. Receiving (T17/T18) and money (T19) are not done here.
 * Every call re-checks the capability in the given center; one distribution is locked per call so partners can't race on duplicates.
 */
final class PayoutLists
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private PayoutScales $scales, private Contents $contents) {}

    private function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    /** @return array{distribution: object, partner: object} */
    private function load(int $center, int $partnerId, bool $lock = false): array
    {
        $partner = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
            ->where('dp.id', $partnerId)->where('dp.center_id', $center)->where('d.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->first(['dp.distribution_id']);
        abort_if($partner === null, 404);
        // The distribution row is locked first, then the partner row, so concurrent calls on any partner of it queue up.
        $distribution = DB::table('distributions')->where('id', $partner->distribution_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $row = DB::table('distribution_partners')->where('id', $partnerId)->whereNull('deleted_at')->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_if($distribution === null || $row === null, 404);

        // Changing or approving a list changes all of it: an account that sees only some of its families may read it, no more.
        if ($lock && DataScope::current() !== null) {
            $rows = fn () => DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at')->count();
            if ($rows() !== DataScope::everything($rows)) {
                throw ValidationException::withMessages(['state' => __('scope.partly')]);
            }
        }

        return ['distribution' => $distribution, 'partner' => $row];
    }

    /** Cash needs a scale, in kind needs items: otherwise nothing can be priced. */
    private function ready(int $center, object $distribution): array
    {
        if ($distribution->kind === 'cash') {
            $ok = $distribution->payout_scale_id !== null && DB::table('payout_scale_steps')->where('payout_scale_id', $distribution->payout_scale_id)->whereNull('deleted_at')->exists();

            return [$ok, $ok ? [] : ['not_ready' => __('payouts.errors.no_scale')]];
        }
        $items = DB::table('distribution_items')->where('distribution_id', $distribution->id)->whereNull('deleted_at')->exists();

        return [$items, $items ? [] : ['not_ready' => __('payouts.errors.no_items')]];
    }

    /**
     * The price of a family: cash from the scale, in kind the lines of its baskets and items. Null when an in-kind
     * distribution has nothing for a family of this size (schema v9).
     *
     * @return ?array{amount: ?string, items: ?array}
     */
    private function price(object $distribution, int $members, ?array $contents): ?array
    {
        if ($distribution->kind === 'cash') {
            return ['amount' => $this->scales->amountFor((int) $distribution->payout_scale_id, $members), 'items' => null];
        }
        $lines = Entitlement::lines($contents['items'], $contents['kits'], $members);

        return $lines === [] ? null : ['amount' => null, 'items' => $lines];
    }

    private function contentsOf(object $distribution): ?array
    {
        return $distribution->kind === 'in_kind' ? $this->contents->of((int) $distribution->id) : null;
    }

    /** Families funded now through this partner's program link; for a titled list (no partner), the families chosen for it. */
    private function candidates(int $center, object $distribution, object $partner): Builder
    {
        if ($partner->partner_program_id === null) {
            return DB::table('families as f')->join('distribution_targets as t', 't.family_id', '=', 'f.id')
                ->where('f.center_id', $center)->where('t.distribution_partner_id', $partner->id)->whereNull('t.deleted_at')->whereNull('f.deleted_at')
                ->orderBy('f.code')->select(['f.id', 'f.code']);
        }

        return DB::table('family_enrollments as fe')->join('families as f', 'f.id', '=', 'fe.family_id')
            ->where('fe.center_id', $center)->where('f.center_id', $center)->where('fe.partner_program_id', $partner->partner_program_id)
            ->where('fe.is_active', true)->whereNull('fe.deleted_at')->whereNull('f.deleted_at')->orderBy('f.code')->select(['f.id', 'f.code']);
    }

    /** Family already on a (non-deleted) list of this distribution, in any partner's list other than `$exceptPartner`'s own draft rows. */
    private function listedElsewhere(int $distribution, int $family, int $partnerId): bool
    {
        return DataScope::everything(fn () => DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
            ->where('dp.distribution_id', $distribution)->where('pl.family_id', $family)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')
            ->where('pl.distribution_partner_id', '!=', $partnerId)->exists());
    }

    /** @return array{state: string, rows: int, total: string, eligible: int, can_generate: bool, can_approve: bool, can_late: bool} */
    public function overview(Account $actor, int $center, int $partnerId): array
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'distributions.view') || app(PartnerScope::class)->allowsList($actor, $center, $partnerId), 403);
        ['distribution' => $d, 'partner' => $p] = $this->load($center, $partnerId);
        $rows = DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at');
        $state = $p->receipt_approved ? 'receipt_approved' : ($p->list_approved ? 'approved' : 'draft');

        $open = $d->audience === 'open_event';
        $manage = $this->access->check($actor, $center, 'distributions.manage');

        return [
            'state' => $state,
            'open_event' => $open,
            'titled' => $p->partner_program_id === null,
            'can_register' => $open && $state === 'approved' && $this->access->check($actor, $center, 'payouts.receive'),
            'rows' => (clone $rows)->count(),
            'total' => (string) ((clone $rows)->sum('amount') ?? '0'),
            'eligible' => $this->candidates($center, $d, $p)->count(),
            'can_generate' => ! $open && $state === 'draft' && $manage,
            'can_approve' => $state === 'draft' && $this->access->check($actor, $center, 'payouts.approve'),
            'can_unapprove' => $state === 'approved' && $this->access->check($actor, $center, 'payouts.approve')
                && ! (clone $rows)->where('is_received', true)->exists(),
            'can_late' => ! $open && $state === 'approved' && $manage,
        ];
    }

    /**
     * Builds or refreshes the draft: existing draft rows are re-priced (and dropped if the family is no longer funded or has no price),
     * and newly eligible families are added. Imported archive rows are left alone.
     *
     * @return array{added: int, updated: int, removed: int, skipped: array<string, int>}
     */
    public function generate(Account $actor, int $center, int $partnerId): array
    {
        $this->authorize($actor, $center, 'distributions.manage');

        return DB::transaction(function () use ($actor, $center, $partnerId) {
            $result = $this->sync($actor, $center, $partnerId);
            $this->audit->record($actor->id, 'payouts.generated', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['added' => $result['added'], 'updated' => $result['updated'], 'removed' => $result['removed'], 'skipped' => array_sum($result['skipped'])]));

            return $result;
        });
    }

    /** Must run inside a transaction. */
    private function sync(Account $actor, int $center, int $partnerId, bool $add = true): array
    {
        ['distribution' => $d, 'partner' => $p] = $this->load($center, $partnerId, true);
        if ($p->list_approved) {
            throw ValidationException::withMessages(['locked' => __('payouts.errors.frozen')]);
        }
        [$ok, $errors] = $this->ready($center, $d);
        if (! $ok) {
            throw ValidationException::withMessages($errors);
        }
        $items = $this->contentsOf($d);
        $now = now();
        $result = ['added' => 0, 'updated' => 0, 'removed' => 0, 'skipped' => []];
        $eligible = [];
        // Kept off this distribution on purpose (R18): refreshing the names does not bring them back. A titled list says so by its chosen families.
        $off = $p->partner_program_id === null ? collect() : DB::table('distribution_marks')->where('distribution_id', $d->id)->where('mark', 'skipped')->pluck('id', 'family_id');

        foreach ($this->candidates($center, $d, $p)->get() as $family) {
            if ($off->has($family->id)) {
                $result['skipped']['excluded'] = ($result['skipped']['excluded'] ?? 0) + 1;

                continue;
            }
            $members = MemberCounts::count($family->id)['members'];
            $price = $members > 0 ? $this->price($d, $members, $items) : null;
            if ($price === null) {
                $why = $members > 0 ? 'no_entitlement' : 'no_members';
                $result['skipped'][$why] = ($result['skipped'][$why] ?? 0) + 1;

                continue;
            }
            if ($d->kind === 'cash' && $price['amount'] === null) {
                $result['skipped']['no_step'] = ($result['skipped']['no_step'] ?? 0) + 1;

                continue;
            }
            $eligible[$family->id] = [$members, $price];
        }

        $drafts = DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at')->whereNull('legacy_id')->lockForUpdate()->get()->keyBy('family_id');
        $legacyListed = DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at')->whereNotNull('legacy_id')->whereNotNull('family_id')->pluck('family_id')->flip();

        foreach ($drafts as $familyId => $row) {
            if (! isset($eligible[$familyId])) {
                DB::table('payout_list_items')->where('id', $row->id)->update(['deleted_at' => $now, 'updated_at' => $now, 'updated_by' => $actor->id]);
                $result['removed']++;

                continue;
            }
            [$members, $price] = $eligible[$familyId];
            if ((int) $row->members_count !== $members || $row->amount !== $price['amount'] || json_decode((string) $row->items, true) != $price['items']) {
                DB::table('payout_list_items')->where('id', $row->id)->update(['members_count' => $members, 'amount' => $price['amount'], 'items' => $price['items'] === null ? null : json_encode($price['items'], JSON_UNESCAPED_UNICODE), 'updated_at' => $now, 'updated_by' => $actor->id]);
                $result['updated']++;
            }
        }

        foreach ($eligible as $familyId => [$members, $price]) {
            if (! $add || $drafts->has($familyId) || $legacyListed->has($familyId)) {
                continue;
            }
            if ($this->listedElsewhere((int) $d->id, $familyId, $partnerId)) {
                $result['skipped']['already_listed'] = ($result['skipped']['already_listed'] ?? 0) + 1;

                continue;
            }
            $this->insertRow($actor, $center, $partnerId, $familyId, $members, $price);
            $result['added']++;
        }

        return $result;
    }

    private function insertRow(Account $actor, int $center, int $partnerId, int $familyId, int $members, array $price): void
    {
        DB::table('payout_list_items')->insert([
            'center_id' => $center, 'distribution_partner_id' => $partnerId, 'family_id' => $familyId, 'members_count' => $members, 'amount' => $price['amount'],
            'items' => $price['items'] === null ? null : json_encode($price['items'], JSON_UNESCAPED_UNICODE), 'is_received' => false,
            'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Takes a family off the draft (before approval only) and keeps it off this distribution until putBack(). */
    public function removeFromDraft(Account $actor, int $center, int $partnerId, int $familyId): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $partnerId, $familyId) {
            ['partner' => $p] = $this->load($center, $partnerId, true);
            if ($p->list_approved) {
                throw ValidationException::withMessages(['locked' => __('payouts.errors.frozen')]);
            }
            $row = DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->where('family_id', $familyId)->whereNull('deleted_at')->whereNull('legacy_id')->lockForUpdate()->first();
            abort_if($row === null, 404);
            DB::table('payout_list_items')->where('id', $row->id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            // On a titled list the family also stops being chosen, or the next generate would bring it back.
            if ($p->partner_program_id === null) {
                DB::table('distribution_targets')->where('distribution_id', $p->distribution_id)->where('family_id', $familyId)->whereNull('deleted_at')
                    ->update(['deleted_at' => now(), 'note' => 'removed', 'updated_at' => now(), 'updated_by' => $actor->id]);
            }
            DB::table('distribution_marks')->upsert([['center_id' => $center, 'distribution_id' => $p->distribution_id, 'family_id' => $familyId, 'distribution_partner_id' => $partnerId, 'mark' => 'skipped',
                'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]], ['distribution_id', 'family_id', 'mark'], ['distribution_partner_id', 'updated_by', 'updated_at']);
            $this->audit->record($actor->id, 'payouts.removed', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId]));
        });
    }

    /** Returns a family that was taken off a draft of this distribution to the list it was on, priced now. */
    public function putBack(Account $actor, int $center, int $distribution, int $familyId): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $distribution, $familyId) {
            $mark = DB::table('distribution_marks')->where('center_id', $center)->where('distribution_id', $distribution)->where('family_id', $familyId)->where('mark', 'skipped')->first(['id', 'distribution_partner_id']);
            abort_if($mark === null, 404);
            $partnerId = (int) $mark->distribution_partner_id;
            ['distribution' => $d, 'partner' => $p] = $this->load($center, $partnerId, true);
            abort_unless((int) $d->id === $distribution, 404);
            if ($p->list_approved) {
                throw ValidationException::withMessages(['locked' => __('payouts.errors.frozen')]);
            }
            if ($p->partner_program_id !== null && ! $this->candidates($center, $d, $p)->where('f.id', $familyId)->exists()) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.not_funded')]);
            }
            if (($other = $this->onAList($distribution, $familyId)) !== null) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.already_listed_on', ['partner' => $other])]);
            }
            if ($p->partner_program_id === null) {
                $this->target($actor, $center, $distribution, $partnerId, $familyId, 'manual');
            }
            DB::table('distribution_marks')->where('id', $mark->id)->delete();
            $this->priceAndInsert($actor, $center, $d, $partnerId, $familyId);
            $this->audit->record($actor->id, 'payouts.put_back', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId]));
        });
    }

    /** Re-prices the families already on the draft one last time (dropping any no longer funded; nobody new is added), then freezes it: approved, with who and when. Atomic: nothing changes if it fails. */
    public function approve(Account $actor, int $center, int $partnerId): array
    {
        $this->authorize($actor, $center, 'payouts.approve');

        return DB::transaction(function () use ($actor, $center, $partnerId) {
            $result = $this->sync($actor, $center, $partnerId, false);
            $rows = DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at')->count();
            // An open event is approved empty: families are added as they come.
            if ($rows === 0 && DB::table('distributions as d')->join('distribution_partners as dp', 'dp.distribution_id', '=', 'd.id')->where('dp.id', $partnerId)->value('d.audience') !== 'open_event') {
                throw ValidationException::withMessages(['rows' => __('payouts.errors.empty')]);
            }
            DB::table('distribution_partners')->where('id', $partnerId)->update(['list_approved' => true, 'list_approved_at' => now(), 'list_approved_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'payouts.approved', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['rows' => $rows]));

            return $result + ['rows' => $rows];
        });
    }

    /**
     * Takes an approval back: the list is a draft again and can be refreshed and corrected. Only while nobody has received from it,
     * its receipt is not closed and its partner's year is open. The reason stays in the audit log.
     */
    public function unapprove(Account $actor, int $center, int $partnerId, mixed $reason): void
    {
        $this->authorize($actor, $center, 'payouts.approve');
        $reason = Text::line($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['undo_reason' => __('payouts.errors.reopen_reason')]);
        }
        DB::transaction(function () use ($actor, $center, $partnerId, $reason) {
            ['partner' => $p] = $this->load($center, $partnerId, true);
            if (! $p->list_approved || $p->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.unapprove_state')]);
            }
            if (DB::table('payout_list_items')->where('distribution_partner_id', $partnerId)->whereNull('deleted_at')->where('is_received', true)->exists()) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.unapprove_received')]);
            }
            if (app(PartnerBalances::class)->isClosedFor($center, $partnerId)) {
                throw ValidationException::withMessages(['state' => __('balances.errors.closed')]);
            }
            DB::table('distribution_partners')->where('id', $partnerId)->update(['list_approved' => false, 'list_approved_at' => null, 'list_approved_by' => null,
                'submitted_at' => null, 'submitted_by' => null, 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'payouts.unapproved', 'succeeded', $center, 'distribution_partners', $partnerId, [
                ['field' => 'list_approved', 'before' => '1', 'after' => '0'],
                ['field' => 'reason', 'before' => null, 'after' => $reason],
                ['field' => 'approved_by', 'before' => (string) $p->list_approved_by, 'after' => null],
            ]);
        });
    }

    /**
     * Adds a family to an approved list that has not had its receipt approved, priced now and frozen like the rest.
     * The family must be funded through this partner's link, not already on any list of the distribution, and have a price.
     */
    public function addLate(Account $actor, int $center, int $partnerId, int $familyId): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $partnerId, $familyId) {
            ['distribution' => $d, 'partner' => $p] = $this->load($center, $partnerId, true);
            if (! $p->list_approved || $p->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.late_state')]);
            }
            // Receipts are refused in a closed year, so a late family cannot be added to such a list either.
            if (app(PartnerBalances::class)->isClosedFor($center, $partnerId)) {
                throw ValidationException::withMessages(['state' => __('balances.errors.closed')]);
            }
            // A titled list takes any family of the center; a partner list only the families it funds.
            $family = $p->partner_program_id === null
                ? ($d->audience === 'open_event' ? null : DB::table('families')->where('id', $familyId)->where('center_id', $center)->whereNull('deleted_at')->first(['id']))
                : $this->candidates($center, $d, $p)->where('f.id', $familyId)->first();
            if ($family === null) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.not_funded')]);
            }
            if (($other = $this->onAList((int) $d->id, $familyId)) !== null) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.already_listed_on', ['partner' => $other])]);
            }
            $this->priceAndInsert($actor, $center, $d, $partnerId, $familyId);
            DB::table('distribution_marks')->where('distribution_id', $d->id)->where('family_id', $familyId)->where('mark', 'skipped')->delete();
            if ($p->partner_program_id === null) {
                $this->target($actor, $center, (int) $d->id, $partnerId, $familyId, 'manual');
            }
            $this->audit->record($actor->id, 'payouts.late_added', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId]));
        });
    }

    /** The family id of a code in the center, for the screens where staff type it. */
    public function familyByCode(int $center, string $code): int
    {
        // As it is stored, or as it is shown and printed, with the letter of its city.
        $id = FamilyCodes::resolve($center, mb_substr($code, 0, 20));
        if ($id === null) {
            throw ValidationException::withMessages(['family_id' => __('payouts.errors.unknown_code')]);
        }

        return (int) $id;
    }

    /** Open event: the family that came is added to the list, priced now and frozen; the receipt is then recorded as usual. */
    public function register(Account $actor, int $center, int $partnerId, string $code): int
    {
        $this->authorize($actor, $center, 'payouts.receive');

        return DB::transaction(function () use ($actor, $center, $partnerId, $code) {
            ['distribution' => $d, 'partner' => $p] = $this->load($center, $partnerId, true);
            if ($d->audience !== 'open_event' || ! $p->list_approved || $p->receipt_approved) {
                throw ValidationException::withMessages(['state' => __('payouts.errors.register_state')]);
            }
            $familyId = $this->familyByCode($center, $code);
            if (($other = $this->onAList((int) $d->id, $familyId)) !== null) {
                throw ValidationException::withMessages(['family_id' => __('payouts.errors.already_listed_on', ['partner' => $other])]);
            }
            $this->priceAndInsert($actor, $center, $d, $partnerId, $familyId);
            $this->target($actor, $center, (int) $d->id, $partnerId, $familyId, 'open_event');
            $this->audit->record($actor->id, 'payouts.registered', 'succeeded', $center, 'distribution_partners', $partnerId, AccountAuditTrail::changes([], ['family_id' => $familyId]));

            return $familyId;
        });
    }

    /** The name of the partner whose list of this distribution already carries the family, or null when it is on none. */
    private function onAList(int $distribution, int $familyId): ?string
    {
        $row = DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
            ->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.distribution_id', $distribution)->where('pl.family_id', $familyId)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')
            ->first([DB::raw('COALESCE(pa.name_ar, dp.title) as name')]);

        return $row === null ? null : (string) ($row->name ?? '');
    }

    private function priceAndInsert(Account $actor, int $center, object $distribution, int $partnerId, int $familyId): void
    {
        $members = MemberCounts::count($familyId)['members'];
        $price = $members > 0 ? $this->price($distribution, $members, $this->contentsOf($distribution)) : null;
        if ($price === null || ($distribution->kind === 'cash' && $price['amount'] === null)) {
            throw ValidationException::withMessages(['family_id' => __($distribution->kind === 'in_kind' && $members > 0 ? 'payouts.errors.no_entitlement' : 'payouts.errors.no_price')]);
        }
        $this->insertRow($actor, $center, $partnerId, $familyId, $members, $price);
    }

    /** Records a family added to a titled list among the chosen families of the distribution. */
    private function target(Account $actor, int $center, int $distribution, int $partnerId, int $familyId, string $source): void
    {
        $data = ['distribution_partner_id' => $partnerId, 'deleted_at' => null, 'note' => null, 'updated_at' => now(), 'updated_by' => $actor->id];
        $old = DB::table('distribution_targets')->where('distribution_id', $distribution)->where('family_id', $familyId)->lockForUpdate()->value('id');
        $old ? DB::table('distribution_targets')->where('id', $old)->update($data)
            : DB::table('distribution_targets')->insert($data + ['center_id' => $center, 'distribution_id' => $distribution, 'family_id' => $familyId, 'source' => $source, 'created_at' => now(), 'created_by' => $actor->id]);
    }

    /** Funded families through this partner's link that are on no list of the distribution yet (for late additions), at most 100. */
    public function lateCandidates(Account $actor, int $center, int $partnerId): array
    {
        $this->authorize($actor, $center, 'distributions.view');
        ['distribution' => $d, 'partner' => $p] = $this->load($center, $partnerId);

        return $this->candidates($center, $d, $p)
            ->whereNotExists(fn ($q) => $q->from('payout_list_items as pl')->join('distribution_partners as dp2', 'dp2.id', '=', 'pl.distribution_partner_id')
                ->whereColumn('pl.family_id', 'f.id')->where('dp2.distribution_id', $d->id)->whereNull('pl.deleted_at')->whereNull('dp2.deleted_at'))
            ->limit(100)->get()->map(fn ($r) => ['id' => (int) $r->id, 'code' => $r->code])->all();
    }
}
