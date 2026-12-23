<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every list of one distribution on one page, and the same action for one list or many. Nothing is decided here: each list goes
 * through PayoutLists or PayoutReceipts on its own, with their checks, so one that fails does not stop the others. The host has no
 * queue, so the page asks for one list per request and shows the progress.
 */
final class DistributionBoard
{
    public const ACTIONS = ['prepare', 'approve', 'unapprove', 'close', 'reopen', 'return'];

    public function __construct(private AccountAccess $access, private PayoutLists $lists, private PayoutReceipts $receipts, private Budgets $budgets) {}

    /** @return array{lists: Collection, budget: ?array, can: array<string, bool>, kind: string, open: bool} */
    public function view(Account $actor, int $center, int $distribution): array
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'distributions.view'), 403);
        $d = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->first(['id', 'kind', 'audience']);
        abort_if($d === null, 404);
        $can = ['prepare' => $this->access->check($actor, $center, 'distributions.manage'), 'approve' => $this->access->check($actor, $center, 'payouts.approve'),
            'reopen' => $this->access->check($actor, $center, 'accounts.manage')];
        $open = $d->audience === 'open_event';

        $rows = DB::table('payout_list_items')->where('center_id', $center)->whereNull('deleted_at')
            ->whereIn('distribution_partner_id', DB::table('distribution_partners')->where('distribution_id', $distribution)->whereNull('deleted_at')->select('id'))
            ->groupBy('distribution_partner_id')->selectRaw('distribution_partner_id, COUNT(*) as n, COALESCE(SUM(is_received), 0) as got, COALESCE(SUM(amount), 0) as total')->get()->keyBy('distribution_partner_id');
        $slots = DB::table('distribution_slots')->where('center_id', $center)->whereNull('deleted_at')->whereNull('cancelled_at')->whereNotNull('slot_date')
            ->whereIn('distribution_partner_id', DB::table('distribution_partners')->where('distribution_id', $distribution)->whereNull('deleted_at')->select('id'))
            ->groupBy('distribution_partner_id')->selectRaw('distribution_partner_id, MIN(CASE WHEN slot_date >= ? THEN slot_date END) as next_on, MAX(slot_date) as last_on', [now()->toDateString()])->get()->keyBy('distribution_partner_id');

        $ar = app()->getLocale() === 'ar';
        $lists = DB::table('distribution_partners as dp')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.distribution_id', $distribution)->where('dp.center_id', $center)->whereNull('dp.deleted_at')->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('dp.id')
            ->selectRaw('dp.id, COALESCE(pa.name_ar, dp.title) as name_ar, COALESCE(pa.name_en, pa.name_ar, dp.title) as name_en, dp.list_approved, dp.receipt_approved, dp.submitted_at')->get()
            ->map(function ($l) use ($rows, $slots, $can, $open, $ar) {
                $r = $rows->get($l->id);
                $s = $slots->get($l->id);
                $state = $l->receipt_approved ? 'receipt_approved' : ($l->list_approved ? 'approved' : 'draft');
                $n = (int) ($r->n ?? 0);
                $got = (int) ($r->got ?? 0);
                // What this account can do to this list now; the services check it again.
                $do = array_keys(array_filter([
                    'prepare' => $can['prepare'] && $state === 'draft' && ! $open,
                    'approve' => $can['approve'] && $state === 'draft' && ($n > 0 || $open),
                    'unapprove' => $can['approve'] && $state === 'approved' && $got === 0,
                    'close' => $can['approve'] && $state === 'approved',
                    'return' => $can['approve'] && $state === 'approved' && $l->submitted_at !== null,
                    'reopen' => $can['reopen'] && $state === 'receipt_approved',
                ]));

                return (object) ['id' => (int) $l->id, 'name' => (string) ($ar ? $l->name_ar : $l->name_en), 'state' => $state, 'submitted' => $l->submitted_at !== null && $state === 'approved',
                    'rows' => $n, 'received' => $got, 'total' => (float) ($r->total ?? 0), 'slot' => ($date = $s->next_on ?? $s->last_on ?? null) === null ? null : substr((string) $date, 0, 10), 'do' => $do];
            });

        return ['lists' => $lists, 'budget' => $this->budgets->position($actor, $center, $distribution), 'can' => $can, 'kind' => $d->kind, 'open' => $open];
    }

    /** One action on one list of this distribution. A refusal by the rules comes back as a message, so a run over many lists goes on. @return array{ok: bool, message: string} */
    public function run(Account $actor, int $center, int $distribution, string $action, int $list, string $reason = ''): array
    {
        abort_unless(in_array($action, self::ACTIONS, true), 422);
        abort_unless(DB::table('distribution_partners')->where('id', $list)->where('distribution_id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->exists(), 404);
        try {
            $message = match ($action) {
                'prepare' => self::prepared($this->lists->generate($actor, $center, $list)),
                'approve' => $this->approved($actor, $center, $list),
                'unapprove' => $this->done(fn () => $this->lists->unapprove($actor, $center, $list, $reason)),
                'close' => $this->done(fn () => $this->receipts->approveReceipt($actor, $center, $list)),
                'reopen' => $this->done(fn () => $this->receipts->reopenReceipt($actor, $center, $list, $reason)),
                'return' => $this->done(fn () => $this->receipts->unsubmit($actor, $center, $list)),
            };
        } catch (ValidationException $e) {
            return ['ok' => false, 'message' => (string) collect($e->errors())->flatten()->first()];
        }

        return ['ok' => true, 'message' => $message];
    }

    private function done(callable $work): string
    {
        $work();

        return '';
    }

    /** Approval prices the names again; a family that stopped being funded since leaves, and that is worth saying. */
    private function approved(Account $actor, int $center, int $list): string
    {
        $r = $this->lists->approve($actor, $center, $list);

        return $r['removed'] > 0 || $r['updated'] > 0 ? self::prepared($r) : '';
    }

    /** @param array{added: int, updated: int, removed: int, skipped: array<string, int>} $r */
    public static function prepared(array $r): string
    {
        $message = __('payouts.generated', ['added' => $r['added'], 'updated' => $r['updated'], 'removed' => $r['removed']]);
        if ($r['skipped']) {
            $message .= ' '.__('payouts.skipped', ['list' => collect($r['skipped'])->map(fn ($n, $key) => __('payouts.skip_'.$key, ['n' => $n]))->implode('، ')]);
        }

        return $message;
    }
}
