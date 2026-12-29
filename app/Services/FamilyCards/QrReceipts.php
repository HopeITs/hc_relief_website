<?php

namespace App\Services\FamilyCards;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Payouts\PartnerScope;
use App\Services\Payouts\PayoutReceipts;
use App\Support\FamilyCodes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Receipt by scanning a family card. The scan gives a token (the link in the QR), a link, or a typed family code. The family is found, the
 * list it is collecting from is chosen (the one picked on screen, else the lists with an appointment today, else this month's distributions,
 * else any open list) and, when that is one list, the receipt is recorded exactly as the manual confirmation does (same checks, same audit).
 * With `dry` nothing is recorded: the answer says what would happen.
 */
final class QrReceipts
{
    public function __construct(private AccountAccess $access, private PayoutReceipts $receipts, private PartnerScope $scope) {}

    /**
     * The staff of a partner scan for their own lists only: the others are not named to them, on the picker or after a scan.
     *
     * @param  iterable<int, int>  $centers
     */
    private function own(Builder $q, Account $actor, iterable $centers): Builder
    {
        return $q->where(function (Builder $w) use ($actor, $centers) {
            $w->whereRaw('1 = 0');
            foreach ($centers as $center) {
                $w->orWhere(fn (Builder $c) => $c->where('dp.center_id', $center)->when($this->scope->restricted($actor, $center), fn (Builder $r) => $r->whereIn('pp.partner_id', $this->scope->partners($actor, $center) ?: [0])));
            }
        });
    }

    /** The token inside a scanned link, or the text itself. */
    public static function payload(string $text): string
    {
        $text = trim($text);
        if (preg_match('#/scan/([A-Za-z0-9]+)#', $text, $m) === 1) {
            return $m[1];
        }

        return $text;
    }

    /** @return array{0: int, 1: int}|null center id and family id */
    private function find(Account $actor, string $payload): ?array
    {
        if (preg_match('/\A[A-Za-z0-9]{24}\z/', $payload) === 1) {
            $row = DB::table('families')->where('qr_token', $payload)->whereNull('deleted_at')->first(['id', 'center_id']);

            return $row === null ? null : [(int) $row->center_id, (int) $row->id];
        }
        AccountAccess::forget();
        foreach ($this->centers($actor) as $center) {
            $id = FamilyCodes::resolve((int) $center, $payload);
            if ($id !== null) {
                return [(int) $center, $id];
            }
        }

        return null;
    }

    public function canScan(Account $actor): bool
    {
        AccountAccess::forget();

        return $this->centers($actor)->isNotEmpty();
    }

    /** @return Collection<int, int> centers where the account can record receipts */
    private function centers(Account $actor): Collection
    {
        return $this->access->centers($actor, 'payouts.receive')->pluck('id')->merge($this->access->centers($actor, 'payouts.partner')->pluck('id'))->unique()->values();
    }

    /** The lists of the account's centers that can still receive, for the picker on the scan page. @return Collection<int, object> */
    public function openLists(Account $actor): Collection
    {
        AccountAccess::forget();
        $centers = $this->centers($actor);
        $name = app()->getLocale() === 'ar' ? 'pa.name_ar' : "COALESCE(NULLIF(pa.name_en, ''), pa.name_ar)";

        return $this->own(DB::table('distribution_partners as dp'), $actor, $centers)->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.list_approved', true)->where('dp.receipt_approved', false)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->where(fn ($q) => $q->whereNull('d.distributed_on')->orWhere('d.distributed_on', '>=', now()->subDays(90)->toDateString()))
            ->orderByRaw('COALESCE(d.distributed_on, d.created_at) DESC')->limit(60)
            ->get(['dp.id', 'd.name', 'd.distributed_on', DB::raw('COALESCE('.$name.', dp.title) as partner')]);
    }

    /**
     * @return array{status: string, code?: string, receiver?: string, list?: string, target?: int, choices?: list<array{id: int, name: string}>, center?: int, family?: int, message?: string}
     */
    public function scan(Account $actor, string $text, int $list = 0, bool $dry = false): array
    {
        $found = $this->find($actor, self::payload($text));
        if ($found === null) {
            return ['status' => 'unknown'];
        }
        [$center, $family] = $found;
        AccountAccess::forget();
        if (! $this->centers($actor)->contains($center)) {
            return ['status' => 'forbidden'];
        }
        $row = DB::table('families')->where('id', $family)->first(['code', 'city_id']);
        $receiver = (string) DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->where('fm.family_id', $family)->where('fm.is_receiver', true)->whereNull('fm.deleted_at')->whereNull('fm.left_on')
            ->selectRaw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as n")->value('n');
        $base = ['code' => FamilyCodes::show($row->code, $row->city_id), 'receiver' => $receiver, 'center' => $center, 'family' => $family];

        $rows = $this->own(DB::table('payout_list_items as pl'), $actor, [$center])->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
            ->where('pl.family_id', $family)->where('pl.center_id', $center)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')->whereNull('d.deleted_at')
            ->where('dp.list_approved', true)->where('dp.receipt_approved', false)
            ->get(['pl.is_received', 'dp.id as dp', 'd.name', 'd.distributed_on']);
        if ($rows->isEmpty() && $this->scope->restricted($actor, $center)) {
            return ['status' => 'none'];
        }
        $narrowed = $this->narrow($rows, $list);
        $open = $narrowed->where('is_received', false)->values();
        if ($open->isEmpty()) {
            return $base + ($narrowed->isEmpty() ? ['status' => 'none'] : ['status' => 'already', 'list' => (string) $narrowed->first()->name, 'target' => (int) $narrowed->first()->dp]);
        }
        if ($open->count() > 1) {
            return $base + ['status' => 'choose', 'choices' => $open->map(fn ($r) => ['id' => (int) $r->dp, 'name' => $r->name.($r->distributed_on ? ' · '.substr($r->distributed_on, 0, 7) : '')])->all()];
        }
        $target = $open->first();
        if ($dry) {
            return $base + ['status' => 'ready', 'list' => (string) $target->name, 'target' => (int) $target->dp];
        }
        try {
            $this->receipts->receive($actor, $center, (int) $target->dp, $family, ['method' => 'manual', 'date' => now()->toDateString()]);
        } catch (ValidationException $e) {
            return $base + ['status' => 'error', 'message' => (string) collect($e->errors())->flatten()->first()];
        } catch (HttpException $e) {
            return $base + ['status' => $e->getStatusCode() === 403 ? 'forbidden' : 'none'];
        }

        return $base + ['status' => 'received', 'list' => (string) $target->name, 'target' => (int) $target->dp];
    }

    /** The chosen list, else lists with an appointment today, else this month's distributions, else everything open. */
    private function narrow(Collection $rows, int $list): Collection
    {
        if ($list > 0) {
            return $rows->where('dp', $list)->values();
        }
        $today = DB::table('distribution_slots')->whereIn('distribution_partner_id', $rows->pluck('dp')->all() ?: [0])->where('slot_date', now()->toDateString())->whereNull('deleted_at')->whereNull('cancelled_at')->pluck('distribution_partner_id')->all();
        $withSlot = $rows->filter(fn ($r) => in_array((int) $r->dp, array_map('intval', $today), true))->values();
        if ($withSlot->isNotEmpty()) {
            return $withSlot;
        }
        $month = $rows->filter(fn ($r) => $r->distributed_on !== null && substr($r->distributed_on, 0, 7) === now()->format('Y-m'))->values();

        return $month->isNotEmpty() ? $month : $rows->values();
    }
}
