<?php

namespace App\Services\Desk;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use App\Services\Distributions\DistributionSteps;
use App\Support\FamilyCodes;
use App\Support\ReceiptDay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One record followed on the desk: a family, a partner, a distribution or a budget. It is an ordinary key of the desk ("f:12"), shown
 * only while the record exists and the account may open its page.
 */
final class DeskFollows
{
    /** letter => [type, table, capability, icon] */
    public const TYPES = [
        'f' => ['family', 'families', 'families.view', 'home-heart'],
        'p' => ['partner', 'partners', 'partners.view', 'users'],
        'd' => ['distribution', 'distributions', 'distributions.view', 'wallet'],
        'b' => ['budget', 'budgets', 'balances.view', 'coins'],
    ];

    private const RESULTS = 5;

    public function __construct(private AccountAccess $access, private DistributionSteps $steps, private Budgets $budgets) {}

    /** @return ?array{0: string, 1: int} */
    private static function parse(mixed $key): ?array
    {
        return is_string($key) && preg_match('/^([fpdb]):([1-9]\d{0,17})$/', $key, $m) ? [$m[1], (int) $m[2]] : null;
    }

    /** The cards of these keys that this account may see, with their names. @param array<mixed> $keys @return array<string, array<string, mixed>> */
    public function cards(Account $actor, int $center, array $keys): array
    {
        $asked = [];
        foreach ($keys as $key) {
            if ($parsed = self::parse($key)) {
                $asked[$parsed[0]][] = $parsed[1];
            }
        }
        $out = [];
        foreach ($asked as $letter => $ids) {
            foreach ($this->rows($actor, $center, $letter, fn (Builder $q) => $q->whereIn('r.id', $ids)) as $key => $label) {
                [$type, , , $icon] = self::TYPES[$letter];
                $out[$key] = ['group' => 'follow', 'kind' => 'follow', 'size' => 'm', 'icon' => $icon, 'route' => null, 'type' => $type, 'label' => $label, 'url' => $this->url($letter, $center, (int) substr($key, 2))];
            }
        }

        return $out;
    }

    /** May it follow anything here? */
    public function may(Account $actor, int $center): bool
    {
        return collect(self::TYPES)->contains(fn (array $type) => $this->access->check($actor, $center, $type[2]));
    }

    /** Records whose code or name holds what is typed, by type. @return array<string, array<string, string>> type => key => name */
    public function search(Account $actor, int $center, string $term): array
    {
        $term = mb_substr(trim($term), 0, 60);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $out = [];
        foreach (self::TYPES as $letter => [$type]) {
            $found = $this->rows($actor, $center, $letter, fn (Builder $q) => match ($letter) {
                'f' => $q->whereIn('r.id', array_column(FamilyCodes::candidates([$center], $term), 'id'))->orderBy('r.code'),
                'p' => $q->where(fn ($w) => $w->where('r.name_ar', 'like', $like)->orWhere('r.name_en', 'like', $like))->orderByDesc('r.is_active')->orderBy('r.name_ar'),
                default => $q->where('r.name', 'like', $like)->orderByDesc('r.id'),
            });
            $found = array_slice($found, 0, self::RESULTS, true);
            if ($found !== []) {
                $out[$type] = $found;
            }
        }

        return $out;
    }

    /** @return array<string, string> key => name */
    private function rows(Account $actor, int $center, string $letter, \Closure $narrow): array
    {
        [, $table, $capability] = self::TYPES[$letter];
        if (! $this->access->check($actor, $center, $capability)) {
            return [];
        }
        $name = fn (object $r) => match ($letter) {
            'f' => FamilyCodes::show($r->code, $r->city_id === null ? null : (int) $r->city_id),
            'p' => app()->getLocale() === 'ar' ? $r->name_ar : ($r->name_en ?: $r->name_ar),
            default => $r->name,
        };

        return DB::table($table.' as r')->where('r.center_id', $center)->whereNull('r.deleted_at')->tap($narrow)
            ->get(['r.id', ...match ($letter) {
                'f' => ['r.code', 'r.city_id'], 'p' => ['r.name_ar', 'r.name_en'], default => ['r.name']
            }])
            ->mapWithKeys(fn ($r) => [$letter.':'.$r->id => (string) $name($r)])->all();
    }

    private function url(string $letter, int $center, int $id): string
    {
        $at = ['locale' => app()->getLocale(), 'center' => $center];

        return match ($letter) {
            'f' => route('families.show', $at + ['family' => $id]),
            'p' => route('partners.index', $at + ['partner' => $id]),
            'd' => route('distributions.index', $at + ['distribution' => $id]),
            'b' => route('budgets.index', $at + ['budget' => $id]),
        };
    }

    /**
     * What the card says about its record, each fact only to an account that may read it on the record's own page.
     *
     * @return array{facts: list<array{0: string, 1: string}>, done: ?int, of: ?int}
     */
    public function data(Account $actor, int $center, string $key): array
    {
        [$letter, $id] = self::parse($key);
        $can = fn (string $c) => $this->access->check($actor, $center, $c);
        $day = fn (mixed $d) => $d === null ? '—' : substr((string) $d, 0, 10);
        $ar = app()->getLocale() === 'ar';
        $facts = [];
        $done = $of = null;
        if ($letter === 'f') {
            $with = DB::table('family_enrollments as e')->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')->join('partners as pa', 'pa.id', '=', 'pp.partner_id')
                ->where('e.family_id', $id)->where('e.center_id', $center)->where('e.is_active', true)->whereNull('e.deleted_at')->orderByDesc('e.id')->first(['pa.name_ar', 'pa.name_en']);
            $facts[] = ['active', $with === null ? __('desk.fact_inactive') : (string) ($ar ? $with->name_ar : ($with->name_en ?: $with->name_ar))];
            if ($can('visits.view')) {
                $visits = fn (string $state) => DB::table('visits')->where('family_id', $id)->where('center_id', $center)->whereNull('deleted_at')->where('state', $state);
                $facts[] = ['last_visit', $day($visits('done')->max('visited_on'))];
                $facts[] = ['next_visit', $day($visits('scheduled')->where('scheduled_on', '>=', now()->toDateString())->min('scheduled_on'))];
            }
            if ($can('distributions.view')) {
                $facts[] = ['last_aid', $day(DB::table('payout_list_items as pli')->join('distribution_partners as dp', 'dp.id', '=', 'pli.distribution_partner_id')->where('pli.family_id', $id)->where('pli.center_id', $center)->whereNull('pli.deleted_at')
                    ->where('pli.is_received', true)->selectRaw('MAX('.ReceiptDay::sql('pli', null).') as at')->value('at'))];
            }
        } elseif ($letter === 'p') {
            $facts[] = ['active_families', number_format(DB::table('family_enrollments as e')->join('partner_programs as pp', 'pp.id', '=', 'e.partner_program_id')->join('families as f', 'f.id', '=', 'e.family_id')
                ->where('pp.partner_id', $id)->where('e.center_id', $center)->where('e.is_active', true)->whereNull('e.deleted_at')->whereNull('f.deleted_at')->distinct()->count('e.family_id'))];
            if ($can('distributions.view')) {
                $lists = fn () => DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')
                    ->where('pp.partner_id', $id)->where('dp.center_id', $center)->whereNull('dp.deleted_at')->whereNull('d.deleted_at');
                $facts[] = ['open_lists', number_format($lists()->where('dp.receipt_approved', false)->count())];
                $facts[] = ['next_slot', $day($lists()->join('distribution_slots as s', 's.distribution_partner_id', '=', 'dp.id')->whereNull('s.deleted_at')->whereNull('s.cancelled_at')
                    ->where('s.slot_date', '>=', now()->toDateString())->min('s.slot_date'))];
            }
        } elseif ($letter === 'd') {
            $row = DB::table('distributions')->where('id', $id)->where('center_id', $center)->first(['distributed_on']);
            $next = $this->steps->for($center, $id, app()->getLocale())['next'];
            $facts[] = ['date', $row?->distributed_on === null ? '—' : substr((string) $row->distributed_on, 0, 7)];
            $facts[] = ['step', DistributionSteps::sentence($next)];
            [$done, $of] = [$next['received'], $next['rows']];
        } else {
            $b = $this->budgets->find($actor, $center, $id);
            $money = fn (int $cents) => number_format($cents / 100, $cents % 100 === 0 ? 0 : 2).' '.__('budgets.currencies.'.$b->currency);
            $facts = [['amount', $money($b->amount_cents)], ['remaining', $money($b->remaining)], ['ends', $day($b->ends_on)]];
        }

        return compact('facts', 'done', 'of');
    }
}
