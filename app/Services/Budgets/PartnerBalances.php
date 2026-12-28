<?php

namespace App\Services\Budgets;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Payouts\PartnerScope;
use App\Support\DataScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T19: a partner's money per fiscal year. Remaining = opening + incoming (received_amount of its distributions' lists)
 * + manual adjustments − delivered (cash receipts confirmed on those lists) − admin costs. A distribution belongs to the
 * year of its date (its creation date when undated). Opening of a year = what the previous year's closing carried over.
 * Closing a year (balances.close_year) fixes it: the closing row stores opening, closing, the carried part (moves into the next
 * year's opening) and the kept part (stays in the closed year); after it figures, adjustments and receipts of that year are refused.
 * One closing per partner and year; a year can be closed only after every earlier year with activity is closed.
 * Reading needs balances.view; entering figures distributions.manage; adjustments and closing balances.close_year.
 * Money is handled in cents (integers) so nothing drifts. Every call re-checks the capability in the given center.
 */
final class PartnerBalances
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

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

    private static function cents(mixed $v): int
    {
        return $v === null || $v === '' ? 0 : (int) round(((float) $v) * 100);
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private const YEAR = 'YEAR(COALESCE(d.distributed_on, d.created_at))';

    /** Distribution lists of the partner in the year, with the money recorded on each. */
    private function lines(int $center, int $partnerId, int $year): Collection
    {
        $delivered = DB::table('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->where('pl.is_received', true)->selectRaw('COALESCE(SUM(pl.amount), 0)');

        return DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->join('programs as pr', 'pr.id', '=', 'pp.program_id')
            ->where('dp.center_id', $center)->where('d.center_id', $center)->where('pp.partner_id', $partnerId)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->whereRaw(self::YEAR.' = ?', [$year])->orderByRaw('d.distributed_on IS NULL')->orderBy('d.distributed_on')->orderBy('dp.id')
            ->select(['dp.id', 'd.name', 'd.kind', 'd.distributed_on', 'pr.code as program_code', 'dp.received_amount', 'dp.admin_cost', 'dp.list_approved', 'dp.receipt_approved'])
            ->selectSub($delivered, 'delivered')->get();
    }

    private function closing(int $center, int $partnerId, int $year): ?object
    {
        return DB::table('partner_year_closings')->where('center_id', $center)->where('partner_id', $partnerId)->where('fiscal_year', $year)->whereNull('deleted_at')->first();
    }

    private function adjustments(int $center, int $partnerId, int $year): Collection
    {
        return DB::table('partner_balance_adjustments as a')->leftJoin('accounts as ac', 'ac.id', '=', 'a.account_id')->where('a.center_id', $center)->where('a.partner_id', $partnerId)
            ->where('a.fiscal_year', $year)->whereNull('a.deleted_at')->orderBy('a.id')->get(['a.id', 'a.amount', 'a.reason', 'a.created_at', 'ac.name as by']);
    }

    private function opening(int $center, int $partnerId, int $year): int
    {
        return self::cents($this->closing($center, $partnerId, $year - 1)?->carried_amount);
    }

    /** @return array<string, mixed> cents are exposed as decimal strings */
    public function year(Account $actor, int $center, int $partnerId, int $year): array
    {
        $this->authorize($actor, $center, 'balances.view');
        abort_unless(DB::table('partners')->where('id', $partnerId)->where('center_id', $center)->whereNull('deleted_at')->exists(), 404);

        return $this->compute($center, $partnerId, $year);
    }

    /** The same figures for the staff of the partner itself; the scope is checked here, and manual adjustments stay a single total. @return array<string, mixed> */
    public function ownYear(Account $actor, int $center, int $partnerId, int $year): array
    {
        AccountAccess::forget();
        abort_unless(in_array($partnerId, app(PartnerScope::class)->partners($actor, $center), true), 403);
        $all = $this->compute($center, $partnerId, $year);
        unset($all['lines'], $all['adjustments'], $all['closed']);

        return $all;
    }

    private function compute(int $center, int $partnerId, int $year): array
    {
        // Closings and manual adjustments are for the partner's whole year: a limited account sees only the movements of its own lists.
        $limited = DataScope::current() !== null;
        $opening = $limited ? 0 : $this->opening($center, $partnerId, $year);
        $running = $opening;
        $incoming = $delivered = $admin = 0;
        $lines = $this->lines($center, $partnerId, $year)->map(function ($l) use (&$running, &$incoming, &$delivered, &$admin) {
            $in = self::cents($l->received_amount);
            $out = self::cents($l->delivered);
            $cost = self::cents($l->admin_cost);
            $running += $in - $out - $cost;
            $incoming += $in;
            $delivered += $out;
            $admin += $cost;
            $l->running = self::money($running);
            $l->delivered = self::money($out);

            return $l;
        });
        $adjustments = $limited ? collect() : $this->adjustments($center, $partnerId, $year);
        $adj = $adjustments->sum(fn ($a) => self::cents($a->amount));
        $closing = $opening + $incoming + $adj - $delivered - $admin;
        $closed = $limited ? null : $this->closing($center, $partnerId, $year);

        return [
            'year' => $year, 'opening' => self::money($opening), 'incoming' => self::money($incoming), 'delivered' => self::money($delivered), 'admin' => self::money($admin),
            'adjustments_total' => self::money($adj), 'closing' => self::money($closing), 'lines' => $lines, 'adjustments' => $adjustments, 'closed' => $closed,
        ];
    }

    /** Partners with activity (or a closing) in the year, with their totals. */
    public function overview(Account $actor, int $center, int $year): Collection
    {
        $this->authorize($actor, $center, 'balances.view');
        $ids = DB::table('partners')->where('center_id', $center)->whereNull('deleted_at')->where(function ($q) use ($center, $year) {
            $q->whereIn('id', DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
                ->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->whereRaw(self::YEAR.' = ?', [$year])->select('pp.partner_id'))
                ->orWhereIn('id', DB::table('partner_balance_adjustments')->where('center_id', $center)->where('fiscal_year', $year)->whereNull('deleted_at')->select('partner_id'))
                ->orWhereIn('id', DB::table('partner_year_closings')->where('center_id', $center)->whereIn('fiscal_year', [$year, $year - 1])->whereNull('deleted_at')->select('partner_id'));
        })->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);

        return $ids->map(function ($p) use ($center, $year) {
            $c = $this->compute($center, $p->id, $year);
            unset($c['lines'], $c['adjustments']);

            return (object) ($c + ['id' => $p->id, 'name_ar' => $p->name_ar, 'name_en' => $p->name_en]);
        });
    }

    /** Years with any money activity, newest first; always includes the current year. */
    public function years(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center, 'balances.view');
        $y = self::YEAR;
        $fromDistributions = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->selectRaw("DISTINCT $y as y")->pluck('y');
        $others = DB::table('partner_year_closings')->where('center_id', $center)->pluck('fiscal_year')->merge(DB::table('partner_balance_adjustments')->where('center_id', $center)->pluck('fiscal_year'));

        return $fromDistributions->merge($others)->push((int) now()->year)->map(fn ($v) => (int) $v)->unique()->sortDesc()->values();
    }

    /** Is the year of this list closed for its partner? Used by the receipt contract. */
    public function isClosedFor(int $center, int $distributionPartnerId): bool
    {
        $row = DataScope::everything(fn () => DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->where('dp.id', $distributionPartnerId)->where('dp.center_id', $center)->selectRaw(self::YEAR.' as y, pp.partner_id as partner_id')->first());

        return $row !== null && $this->closing($center, (int) $row->partner_id, (int) $row->y) !== null;
    }

    private function amount(mixed $v, string $key, bool $signed = false): ?int
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        $s = str_replace(',', '', trim((string) $v));
        if (preg_match($signed ? '/\A-?\d{1,12}(\.\d{1,2})?\z/' : '/\A\d{1,12}(\.\d{1,2})?\z/', $s) !== 1) {
            throw ValidationException::withMessages([$key => __('balances.errors.amount')]);
        }

        return self::cents($s);
    }

    /**
     * Records the money received from the donor for a list and the admin cost spent on it. Either may be cleared with an empty value.
     *
     * @param  array{received_amount?: mixed, admin_cost?: mixed}  $input
     */
    public function setFigures(Account $actor, int $center, int $distributionPartnerId, array $input): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $errors = [];
        $values = [];
        foreach (['received_amount', 'admin_cost'] as $key) {
            if (! array_key_exists($key, $input)) {
                continue;
            }
            try {
                $c = $this->amount($input[$key], $key);
                $values[$key] = $c === null ? null : self::money($c);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        DB::transaction(function () use ($actor, $center, $distributionPartnerId, $values) {
            $row = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.id', $distributionPartnerId)->where('dp.center_id', $center)
                ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->lockForUpdate()->first(['dp.*']);
            abort_if($row === null, 404);
            if ($this->isClosedFor($center, $distributionPartnerId)) {
                throw ValidationException::withMessages(['year' => __('balances.errors.closed')]);
            }
            // A titled list has no donor money of its own: what came in is the amount of its budget.
            if ($row->partner_program_id === null && ($values['received_amount'] ?? null) !== null) {
                throw ValidationException::withMessages(['received_amount' => __('balances.errors.no_incoming')]);
            }
            $changes = AccountAuditTrail::changes($row, $values);
            if ($changes === null) {
                return;
            }
            DB::table('distribution_partners')->where('id', $distributionPartnerId)->update($values + ['updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'balances.figures_changed', 'succeeded', $center, 'distribution_partners', $distributionPartnerId, $changes);
        });
    }

    /** A signed manual adjustment with a reason. An identical one (same year, amount and reason) is refused as a duplicate. */
    public function adjust(Account $actor, int $center, int $partnerId, int $year, mixed $amount, mixed $reason): int
    {
        $this->authorize($actor, $center, 'balances.close_year');
        $errors = [];
        $cents = null;
        try {
            $cents = $this->amount($amount, 'amount', true);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        if ($cents === null || $cents === 0) {
            $errors['amount'] = __('balances.errors.amount');
        }
        $reason = is_string($reason) ? trim(preg_replace('/\s+/u', ' ', $reason)) : '';
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            $errors['reason'] = __('balances.errors.reason');
        }
        if ($year < 2000 || $year > (int) now()->year + 1) {
            $errors['year'] = __('balances.errors.year');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($actor, $center, $partnerId, $year, $cents, $reason) {
            abort_unless(DB::table('partners')->where('id', $partnerId)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->exists(), 404);
            if ($this->closing($center, $partnerId, $year) !== null) {
                throw ValidationException::withMessages(['year' => __('balances.errors.closed')]);
            }
            if (DB::table('partner_balance_adjustments')->where('center_id', $center)->where('partner_id', $partnerId)->where('fiscal_year', $year)->whereNull('deleted_at')->where('amount', self::money($cents))->where('reason', $reason)->exists()) {
                throw ValidationException::withMessages(['reason' => __('balances.errors.duplicate')]);
            }
            $id = (int) DB::table('partner_balance_adjustments')->insertGetId(['center_id' => $center, 'partner_id' => $partnerId, 'fiscal_year' => $year, 'amount' => self::money($cents), 'reason' => $reason,
                'account_id' => $actor->id, 'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($actor->id, 'balances.adjusted', 'succeeded', $center, 'partners', $partnerId, AccountAuditTrail::changes([], ['fiscal_year' => $year, 'amount' => self::money($cents), 'reason' => $reason]));

            return $id;
        });
    }

    /**
     * Closes the year for the partner. `$carry` is the part of the remaining that moves into next year's opening (null = all of a positive remaining);
     * the rest is kept in the closed year. A negative remaining carries nothing.
     */
    public function closeYear(Account $actor, int $center, int $partnerId, int $year, mixed $carry = null, ?string $note = null): int
    {
        $this->authorize($actor, $center, 'balances.close_year');
        if ($year < 2000 || $year > (int) now()->year) {
            throw ValidationException::withMessages(['year' => __('balances.errors.year')]);
        }
        $note = $note === null ? null : mb_substr(trim($note), 0, 255);
        $carryCents = $this->amount($carry, 'carry');

        return DB::transaction(function () use ($actor, $center, $partnerId, $year, $carryCents, $note) {
            abort_unless(DB::table('partners')->where('id', $partnerId)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->exists(), 404);
            // Receipts and figure changes lock their list: taking every list of the partner first makes them finish before the totals
            // are read, or wait and then find the year closed. This must stay ahead of any plain read of the transaction.
            DB::table('distribution_partners as dp')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->where('pp.partner_id', $partnerId)->where('dp.center_id', $center)->lockForUpdate()->pluck('dp.id');
            if ($this->closing($center, $partnerId, $year) !== null) {
                throw ValidationException::withMessages(['year' => __('balances.errors.closed')]);
            }
            $earlier = $this->earliestActivity($center, $partnerId);
            for ($y = $earlier ?? $year; $y < $year; $y++) {
                if ($this->closing($center, $partnerId, $y) === null) {
                    throw ValidationException::withMessages(['year' => __('balances.errors.previous_open', ['year' => $y])]);
                }
            }
            $c = $this->compute($center, $partnerId, $year);
            $closing = self::cents($c['closing']);
            $carry = $carryCents ?? max($closing, 0);
            if ($carry > max($closing, 0)) {
                throw ValidationException::withMessages(['carry' => __('balances.errors.carry', ['max' => self::money(max($closing, 0))])]);
            }
            $id = (int) DB::table('partner_year_closings')->insertGetId(['center_id' => $center, 'partner_id' => $partnerId, 'fiscal_year' => $year, 'opening_balance' => $c['opening'], 'closing_balance' => self::money($closing),
                'carried_amount' => self::money($carry), 'kept_amount' => self::money($closing - $carry), 'closed_at' => now(), 'closed_by' => $actor->id, 'note' => $note ?: null,
                'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($actor->id, 'balances.year_closed', 'succeeded', $center, 'partners', $partnerId, AccountAuditTrail::changes([], ['fiscal_year' => $year, 'closing_balance' => self::money($closing), 'carried_amount' => self::money($carry)]));

            return $id;
        });
    }

    private function earliestActivity(int $center, int $partnerId): ?int
    {
        $years = DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->where('dp.center_id', $center)->where('pp.partner_id', $partnerId)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->where(fn ($q) => $q->whereNotNull('dp.received_amount')->orWhereNotNull('dp.admin_cost')->orWhereExists(fn ($e) => $e->from('payout_list_items as pl')->whereColumn('pl.distribution_partner_id', 'dp.id')->whereNull('pl.deleted_at')->where('pl.is_received', true)))
            ->selectRaw('MIN('.self::YEAR.') as y')->value('y');
        $adj = DB::table('partner_balance_adjustments')->where('center_id', $center)->where('partner_id', $partnerId)->whereNull('deleted_at')->min('fiscal_year');

        $all = array_filter([$years === null ? null : (int) $years, $adj === null ? null : (int) $adj]);

        return $all === [] ? null : min($all);
    }
}
