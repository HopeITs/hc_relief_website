<?php

namespace App\Services\Payouts;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\ReceiptDay;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R18: what is different before the lists of a distribution are approved. Each partner's list is compared with that partner's last closed
 * list of the same kind; families with nothing new are only counted. The money adds up exactly: last time, plus what entered, minus what
 * left or was skipped, plus or minus the changed amounts (and archive rows without a family) is this time. Amounts are whole hundredths.
 * Reviewing is a reminder and never stops an approval. A review holds for what was seen: a new amount asks for a new look.
 */
final class MonthReview
{
    public const GROUPS = ['entered', 'left', 'amount', 'attention', 'skipped'];

    private const OLD_VISIT_MONTHS = 18;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private PayoutLists $lists) {}

    /**
     * @return array{compared: bool, cash: bool, since: list<string>, unready: int, same: int, money: array<string, int>, families: Collection<int, object>,
     *               reviewed: int, to_review: int, can_review: bool, can_skip: bool, partners: array<int, array{ar: string, en: string}>}
     */
    public function of(Account $actor, int $center, int $distribution): array
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'distributions.view'), 403);
        $d = DB::table('distributions')->where('id', $distribution)->where('center_id', $center)->whereNull('deleted_at')->first(['id', 'kind', 'distributed_on']);
        abort_if($d === null, 404);
        $cash = $d->kind === 'cash';

        $lists = DB::table('distribution_partners as dp')->leftJoin('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->leftJoin('partners as pa', 'pa.id', '=', 'pp.partner_id')
            ->where('dp.distribution_id', $distribution)->where('dp.center_id', $center)->whereNull('dp.deleted_at')->orderByRaw('COALESCE(pa.name_ar, dp.title)')->orderBy('dp.id')
            ->get(['dp.id', 'dp.partner_program_id', 'dp.list_approved', DB::raw('COALESCE(pa.name_ar, dp.title) as ar'), DB::raw('COALESCE(pa.name_en, pa.name_ar, dp.title) as en')])->keyBy('id');
        $marks = DB::table('distribution_marks')->where('distribution_id', $distribution)->get(['family_id', 'mark', 'seen_as', 'distribution_partner_id'])->groupBy('mark');
        $skipped = $marks->get('skipped', collect())->pluck('distribution_partner_id', 'family_id');

        $now = $this->rows($lists->keys()->all());
        $withRows = $now->pluck('list')->flip();
        // A list whose names were never prepared would make every family of its partner look gone.
        $ready = $lists->filter(fn ($l) => $l->list_approved || $withRows->has($l->id));
        $before = $this->previous($center, $d, $ready);
        $was = $this->rows($before->pluck('id')->all());
        $here = $before->pluck('for', 'id');
        $compared = $before->isNotEmpty();

        [$isBy, $wasBy] = [$this->byFamily($now), $this->byFamily($was)];
        $families = collect();
        foreach ($isBy as $id => $n) {
            $p = $wasBy->get($id);
            $kinds = [];
            if ($compared && $p === null) {
                $kinds[] = 'entered';
            } elseif ($compared && $cash && $p->amount !== $n->amount) {
                $kinds[] = 'amount';
            }
            $families[$id] = (object) ['id' => $id, 'list' => $n->list, 'was' => $p?->amount, 'is' => $n->amount, 'members' => $n->members, 'members_before' => $p?->members, 'groups' => $kinds, 'why' => [], 'seen_as' => $n->amount.'|'.$n->members];
        }
        foreach ($wasBy as $id => $p) {
            if (! $isBy->has($id)) {
                $families[$id] = (object) ['id' => $id, 'list' => (int) $here[$p->list], 'was' => $p->amount, 'is' => null, 'members' => $p->members, 'members_before' => $p->members, 'groups' => [$skipped->has($id) ? 'skipped' : 'left'], 'why' => [], 'seen_as' => 'left'];
            }
        }
        foreach ($skipped as $id => $list) {
            if (! $families->has($id)) {
                $families[$id] = (object) ['id' => (int) $id, 'list' => (int) $list, 'was' => null, 'is' => null, 'members' => null, 'members_before' => null, 'groups' => ['skipped'], 'why' => [], 'seen_as' => 'skipped'];
            }
        }

        $sum = fn (string $group, callable $of) => (int) $families->filter(fn ($f) => in_array($group, $f->groups, true))->sum($of);
        $money = [
            'was' => (int) $was->sum('amount'),
            'entered' => $sum('entered', fn ($f) => $f->is),
            'left' => -$sum('left', fn ($f) => $f->was),
            'skipped' => -$sum('skipped', fn ($f) => $f->was ?? 0),
            'amount' => $sum('amount', fn ($f) => $f->is - $f->was),
            'no_family' => (int) $now->whereNull('family_id')->sum('amount') - (int) $was->whereNull('family_id')->sum('amount'),
            'is' => (int) $now->sum('amount'),
        ];

        $this->explain($families, $lists);
        $this->attention($families);
        $same = $families->filter(fn ($f) => $f->groups === [])->count();
        $changed = $families->filter(fn ($f) => $f->groups !== []);
        $this->name($changed);
        $reviewed = $marks->get('reviewed', collect())->pluck('seen_as', 'family_id');
        foreach ($changed as $f) {
            $f->reviewed = $reviewed->get($f->id) === $f->seen_as;
            $f->open = ! (bool) ($lists->get($f->list)?->list_approved ?? true);
        }
        $ask = $changed->filter(fn ($f) => $f->groups !== ['skipped']);

        return [
            'compared' => $compared, 'cash' => $cash, 'since' => $before->pluck('month')->unique()->sort()->values()->all(), 'unready' => $lists->count() - $ready->count(),
            'same' => $same, 'money' => $money, 'families' => $changed->sortBy('code')->values(), 'reviewed' => $ask->where('reviewed', true)->count(), 'to_review' => $ask->count(),
            'can_review' => $this->access->check($actor, $center, 'payouts.approve'), 'can_skip' => $this->access->check($actor, $center, 'distributions.manage'),
            'partners' => $ready->map(fn ($l) => ['ar' => (string) $l->ar, 'en' => (string) $l->en])->all(),
        ];
    }

    /** Marks families as looked at, as they are now. @param list<int> $ids */
    public function review(Account $actor, int $center, int $distribution, array $ids): int
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'payouts.approve'), 403);
        $families = $this->of($actor, $center, $distribution)['families']->whereIn('id', array_map('intval', $ids))->filter(fn ($f) => $f->groups !== ['skipped']);
        if ($families->isEmpty()) {
            return 0;
        }
        DB::transaction(function () use ($actor, $center, $distribution, $families) {
            foreach ($families->chunk(500) as $chunk) {
                DB::table('distribution_marks')->upsert($chunk->map(fn ($f) => ['center_id' => $center, 'distribution_id' => $distribution, 'family_id' => $f->id, 'mark' => 'reviewed', 'seen_as' => $f->seen_as,
                    'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()])->values()->all(), ['distribution_id', 'family_id', 'mark'], ['seen_as', 'updated_by', 'updated_at']);
            }
            $this->audit->record($actor->id, 'payouts.month_reviewed', 'succeeded', $center, 'distributions', $distribution, AccountAuditTrail::changes([], ['families' => $families->count()]));
        });

        return $families->count();
    }

    /** Takes families off the draft lists of this distribution; each goes through the list's own rules. @param list<int> $ids @return array{done: int, refused: ?string} */
    public function skip(Account $actor, int $center, int $distribution, array $ids): array
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'distributions.manage'), 403);
        $done = 0;
        $refused = null;
        foreach ($this->of($actor, $center, $distribution)['families']->whereIn('id', array_map('intval', $ids))->whereNotNull('is') as $f) {
            try {
                $this->lists->removeFromDraft($actor, $center, $f->list, $f->id);
                $done++;
            } catch (ValidationException $e) {
                $refused ??= (string) collect($e->errors())->flatten()->first();
            }
        }

        return ['done' => $done, 'refused' => $refused];
    }

    /** The rows of some lists, amounts in hundredths. @param list<int> $lists */
    private function rows(array $lists): Collection
    {
        return $lists === [] ? collect() : DB::table('payout_list_items')->whereIn('distribution_partner_id', $lists)->whereNull('deleted_at')->orderBy('id')
            ->get(['distribution_partner_id as list', 'family_id', 'members_count', 'amount'])
            ->map(fn ($r) => (object) ['list' => (int) $r->list, 'family_id' => $r->family_id === null ? null : (int) $r->family_id, 'members' => (int) $r->members_count, 'amount' => (int) round((float) $r->amount * 100)]);
    }

    /** One entry for each family: an archive list may carry a family twice. @return Collection<int, object> */
    private function byFamily(Collection $rows): Collection
    {
        return $rows->whereNotNull('family_id')->groupBy('family_id')
            ->map(fn (Collection $g) => (object) ['list' => $g->last()->list, 'members' => (int) $g->max('members'), 'amount' => (int) $g->sum('amount')]);
    }

    /** For each partner list its partner's last closed list of the same kind before this one. @return Collection<int, object> */
    private function previous(int $center, object $d, Collection $lists): Collection
    {
        $links = $lists->whereNotNull('partner_program_id')->pluck('id', 'partner_program_id');
        if ($links->isEmpty()) {
            return collect();
        }
        $day = $d->distributed_on === null ? now()->toDateString() : substr((string) $d->distributed_on, 0, 10);

        return DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.center_id', $center)->whereIn('dp.partner_program_id', $links->keys()->all())
            ->where('dp.receipt_approved', true)->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('d.kind', $d->kind)->where('d.id', '!=', $d->id)->whereNotNull('d.distributed_on')->where('d.distributed_on', '<=', $day)
            ->orderByDesc('d.distributed_on')->orderByDesc('dp.id')->get(['dp.id', 'dp.partner_program_id', 'd.distributed_on'])->unique('partner_program_id')
            ->map(fn ($r) => (object) ['id' => (int) $r->id, 'for' => (int) $links[$r->partner_program_id], 'month' => substr((string) $r->distributed_on, 0, 7)])->values();
    }

    /** Why a family entered, left or changed. @param Collection<int, object> $families */
    private function explain(Collection $families, Collection $lists): void
    {
        $of = fn (string $group) => $families->filter(fn ($f) => in_array($group, $f->groups, true));
        foreach ($of('entered')->keys()->chunk(1000) as $ids) {
            $last = DB::table('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->whereIn('pli.family_id', $ids->all())->where('pli.is_received', true)->whereNull('pli.deleted_at')
                ->groupBy('pli.family_id')->selectRaw('pli.family_id, MAX('.ReceiptDay::sql('pli', null).') as at')->pluck('at', 'family_id');
            foreach ($ids as $id) {
                $families[$id]->why[] = ($at = $last->get($id)) === null ? ['first', []] : ['returned', ['month' => substr((string) $at, 0, 7)]];
            }
        }
        foreach ($of('left')->keys()->chunk(1000) as $ids) {
            $alive = DB::table('families')->whereIn('id', $ids->all())->whereNull('deleted_at')->pluck('id')->flip();
            $links = DB::table('family_enrollments')->whereIn('family_id', $ids->all())->where('is_active', true)->whereNull('deleted_at')->get(['family_id', 'partner_program_id'])->groupBy('family_id');
            foreach ($ids as $id) {
                $mine = $links->get($id, collect())->pluck('partner_program_id');
                $link = $lists->get($families[$id]->list)?->partner_program_id;
                $families[$id]->why[] = [match (true) {
                    ! $alive->has($id) => 'archived',
                    $mine->contains($link) => 'not_listed',
                    $mine->isNotEmpty() => 'other_partner',
                    default => 'not_funded',
                }, []];
            }
        }
        foreach ($of('amount') as $f) {
            $f->why[] = $f->members !== $f->members_before ? ['members', ['from' => $f->members_before, 'to' => $f->members]] : ['scale', []];
        }
        foreach ($of('skipped') as $f) {
            $f->why[] = ['skipped', []];
        }
    }

    /** Families on the lists that deserve a look: the same person twice, never visited, or not visited for long. @param Collection<int, object> $families */
    private function attention(Collection $families): void
    {
        $on = $families->filter(fn ($f) => $f->is !== null);
        $limit = now()->subMonths(self::OLD_VISIT_MONTHS)->toDateString();
        foreach ($on->keys()->chunk(1000) as $ids) {
            $twice = DB::table('family_members as a')->join('family_members as b', fn ($j) => $j->on('b.family_id', '=', 'a.family_id')->on('b.id', '>', 'a.id'))
                ->join('people as p', 'p.id', '=', 'a.person_id')->join('people as q', 'q.id', '=', 'b.person_id')->whereIn('a.family_id', $ids->all())
                ->whereNull('a.deleted_at')->whereNull('a.left_on')->whereNull('b.deleted_at')->whereNull('b.left_on')->whereNull('p.deleted_at')->whereNull('q.deleted_at')
                ->whereColumn('p.first_name', 'q.first_name')->whereColumn('p.last_name', 'q.last_name')->whereRaw("COALESCE(p.father_name, '') = COALESCE(q.father_name, '')")
                ->whereRaw('ABS(YEAR(p.birth_date) - YEAR(q.birth_date)) <= 2')->groupBy('a.family_id')->selectRaw('a.family_id, MIN(p.first_name) as name')->pluck('name', 'family_id');
            $visits = DB::table('visits')->whereIn('family_id', $ids->all())->whereNull('deleted_at')->where('state', 'done')->whereNotNull('visited_on')->groupBy('family_id')->selectRaw('family_id, MAX(visited_on) as at')->pluck('at', 'family_id');
            foreach ($ids as $id) {
                $f = $families[$id];
                $at = $visits->get($id);
                $why = array_filter([
                    $twice->has($id) ? ['twice', ['name' => $twice[$id]]] : null,
                    $at === null && in_array('entered', $f->groups, true) ? ['never_visited', []] : null,
                    $at !== null && (string) $at < $limit ? ['old_visit', ['month' => substr((string) $at, 0, 7)]] : null,
                ]);
                if ($why !== []) {
                    $f->groups[] = 'attention';
                    $f->why = [...$f->why, ...array_values($why)];
                }
            }
        }
    }

    /** Code and receiver of the families shown. @param Collection<int, object> $families */
    private function name(Collection $families): void
    {
        foreach ($families->pluck('id')->chunk(1000) as $ids) {
            $codes = DB::table('families')->whereIn('id', $ids->all())->pluck('code', 'id');
            $names = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereIn('fm.family_id', $ids->all())->where('fm.is_receiver', true)->whereNull('fm.deleted_at')->whereNull('p.deleted_at')
                ->selectRaw("fm.family_id, TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name)) as name")->pluck('name', 'family_id');
            foreach ($families->whereIn('id', $ids->all()) as $f) {
                $f->code = (string) $codes->get($f->id, '—');
                $f->receiver = (string) $names->get($f->id, '');
            }
        }
    }
}
