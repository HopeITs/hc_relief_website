<?php

namespace App\Services\Distributions;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Eligibility\EligibilityFacts;
use App\Support\DataScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schema v8: the families chosen for a distribution that has no partners (audience `criteria` or `manual`), and the titled
 * lists they are split into. A family removed by hand stays removed when the criteria are applied again (note `removed`);
 * one that only stopped matching (note `auto`) comes back when it matches. Families on an approved list are never taken off.
 * Pricing, approval and receipt stay in PayoutLists / PayoutReceipts. Every call checks distributions.view / .manage again.
 */
final class Targets
{
    public const AUDIENCES = ['criteria', 'manual'];

    public const SPLITS = ['single', 'area'];

    public const FUNDING = ['funded', 'unfunded'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private EligibilityEvaluator $evaluator, private EligibilityFacts $facts) {}

    private function authorize(Account $actor, int $center, string $capability): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    private function distribution(int $center, int $id, bool $lock = false): object
    {
        $row = DB::table('distributions')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_if($row === null || ! in_array($row->audience, self::AUDIENCES, true), 404);

        return $row;
    }

    /** Criteria saved in the Criteria screen that can be picked here (they are shared by all centers). */
    public function savedCriteria(): Collection
    {
        return DB::table('eligibility_criteria')->where('is_active', true)->orderByDesc('year')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'year']);
    }

    /** @return array<string, mixed> the filters as stored; throws when nothing narrows the families */
    private function clean(array $input): array
    {
        $number = fn ($v) => is_numeric($v) && (int) $v > 0 ? min((int) $v, 999) : null;
        $ids = fn ($v) => array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : []))));
        $out = [
            'criterion_id' => $number($input['criterion_id'] ?? null) === null ? null : (int) $input['criterion_id'],
            'areas' => $ids($input['areas'] ?? []), 'members_min' => $number($input['members_min'] ?? null), 'members_max' => $number($input['members_max'] ?? null),
            'funding' => in_array($input['funding'] ?? null, self::FUNDING, true) ? $input['funding'] : null, 'exclude' => $ids($input['exclude'] ?? []),
        ];
        if (array_filter($out) === []) {
            throw ValidationException::withMessages(['criteria' => __('distributions.errors.no_filter')]);
        }
        if ($out['members_min'] !== null && $out['members_max'] !== null && $out['members_min'] > $out['members_max']) {
            throw ValidationException::withMessages(['criteria' => __('distributions.errors.members_range')]);
        }

        return $out + ['split' => in_array($input['split'] ?? null, self::SPLITS, true) ? $input['split'] : 'single'];
    }

    /** @return array{ids: list<int>, filters: array<string, mixed>} */
    private function matching(int $center, array $input): array
    {
        $f = $this->clean($input);
        $criterion = null;
        if ($f['criterion_id'] !== null) {
            $criterion = DB::table('eligibility_criteria')->where('id', $f['criterion_id'])->first();
            if ($criterion === null) {
                throw ValidationException::withMessages(['criteria' => __('distributions.errors.criterion')]);
            }
            $criterion->conditions = DB::table('eligibility_conditions')->where('criterion_id', $criterion->id)->orderBy('id')->get()
                ->map(function ($k) {
                    $k->value = $k->value === null ? null : json_decode((string) $k->value, true);

                    return $k;
                });
            $f['criterion_name'] = $criterion->name_ar;
            $f['conditions'] = $criterion->conditions->map(fn ($k) => ['field' => $k->field, 'operator' => $k->operator, 'value' => $k->value, 'is_exclusion' => (bool) $k->is_exclusion])->all();
        }
        $funded = fn ($q) => $q->from('family_enrollments as fe')->whereColumn('fe.family_id', 'fa.id')->where('fe.is_active', true)->whereNull('fe.deleted_at');
        $query = DB::table('families as fa')->where('fa.center_id', $center)->whereNull('fa.deleted_at')
            ->when($f['areas'] !== [], fn ($q) => $q->whereIn('fa.area_id', $f['areas']))
            ->when($f['funding'] === 'funded', fn ($q) => $q->whereExists($funded))
            ->when($f['funding'] === 'unfunded', fn ($q) => $q->whereNotExists($funded))
            ->when($f['exclude'] !== [], fn ($q) => $q->whereNotExists(fn ($e) => $e->from('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')
                ->whereColumn('pl.family_id', 'fa.id')->whereIn('dp.distribution_id', $f['exclude'])->where('dp.center_id', $center)->whereNull('pl.deleted_at')->whereNull('dp.deleted_at')));

        $ids = [];
        $query->select('fa.id')->chunkById(2000, function ($rows) use ($center, $f, $criterion, &$ids) {
            $chunk = $rows->pluck('id')->map(fn ($i) => (int) $i)->all();
            // Current members, the same count a payout list records; families without any are left out.
            $members = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereIn('fm.family_id', $chunk)->whereNull('fm.deleted_at')->whereNull('fm.left_on')
                ->whereNull('p.deleted_at')->selectRaw('fm.family_id, COUNT(*) as n')->groupBy('fm.family_id')->pluck('n', 'family_id');
            $chunk = array_values(array_filter($chunk, function ($id) use ($members, $f) {
                $n = (int) ($members[$id] ?? 0);

                return $n > 0 && ($f['members_min'] === null || $n >= $f['members_min']) && ($f['members_max'] === null || $n <= $f['members_max']);
            }));
            if ($criterion !== null && $chunk !== []) {
                $chunk = array_keys(array_filter($this->facts->forFamilies($center, $chunk), fn ($facts) => $this->evaluator::match($criterion, $facts)['ok']));
            }
            array_push($ids, ...$chunk);
        }, 'fa.id', 'id');

        return ['ids' => $ids, 'filters' => $f];
    }

    public function preview(Account $actor, int $center, int $distribution, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $this->distribution($center, $distribution);

        return count($this->matching($center, $input)['ids']);
    }

    /** @return array{added: int, removed: int, total: int} */
    public function apply(Account $actor, int $center, int $distribution, array $input): array
    {
        $this->authorize($actor, $center, 'distributions.manage');
        abort_unless($this->distribution($center, $distribution)->audience === 'criteria', 422);
        ['ids' => $ids, 'filters' => $filters] = $this->matching($center, $input);

        return DB::transaction(function () use ($actor, $center, $distribution, $ids, $filters) {
            $this->distribution($center, $distribution, true);
            $wanted = array_flip($ids);
            $existing = DB::table('distribution_targets')->where('distribution_id', $distribution)->lockForUpdate()->get()->keyBy('family_id');
            $frozen = $this->frozenFamilies($distribution);
            $leave = [];
            $revive = [];
            $new = [];
            foreach ($existing as $family => $t) {
                if ($t->deleted_at === null && $t->source === 'criteria' && ! isset($wanted[$family]) && ! isset($frozen[$family])) {
                    $leave[] = $family;
                } elseif ($t->deleted_at !== null && $t->note !== 'removed' && isset($wanted[$family])) {
                    $revive[] = $t->id;
                }
            }
            foreach ($ids as $family) {
                if (! $existing->has($family)) {
                    $new[] = ['center_id' => $center, 'distribution_id' => $distribution, 'family_id' => $family, 'source' => 'criteria',
                        'created_at' => now(), 'created_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id];
                }
            }
            $this->takeOff($actor, $distribution, $leave, 'auto');
            foreach (array_chunk($revive, 500) as $chunk) {
                DB::table('distribution_targets')->whereIn('id', $chunk)->update(['deleted_at' => null, 'note' => null, 'source' => 'criteria', 'distribution_partner_id' => null, 'updated_at' => now(), 'updated_by' => $actor->id]);
            }
            foreach (array_chunk($new, 500) as $chunk) {
                DB::table('distribution_targets')->insert($chunk);
            }
            DB::table('distributions')->where('id', $distribution)->update(['audience_criteria' => json_encode($filters, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->assign($actor, $center, $distribution, $filters['split']);
            $result = ['added' => count($new) + count($revive), 'removed' => count($leave), 'total' => DB::table('distribution_targets')->where('distribution_id', $distribution)->whereNull('deleted_at')->count()];
            $this->audit->record($actor->id, 'distributions.targets_applied', 'succeeded', $center, 'distributions', $distribution, AccountAuditTrail::changes([], $result));

            return $result;
        });
    }

    /**
     * Adds families by their codes (pasted, separated by spaces, commas or new lines), also to a criteria distribution.
     *
     * @return array{added: int, unknown: list<string>}
     */
    public function addCodes(Account $actor, int $center, int $distribution, string $text, ?string $split = null): array
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $codes = array_values(array_unique(array_filter(preg_split('/[\s,،;؛]+/u', mb_substr($text, 0, 20000)) ?: [])));
        if ($codes === [] || count($codes) > 1000) {
            throw ValidationException::withMessages(['codes' => __('distributions.errors.codes')]);
        }

        return DB::transaction(function () use ($actor, $center, $distribution, $codes, $split) {
            $d = $this->distribution($center, $distribution, true);
            $found = DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->whereIn('code', $codes)->pluck('id', 'code');
            $existing = DB::table('distribution_targets')->where('distribution_id', $distribution)->lockForUpdate()->get()->keyBy('family_id');
            $added = 0;
            foreach ($found as $family) {
                $t = $existing->get($family);
                if ($t && $t->deleted_at === null) {
                    continue;
                }
                $data = ['source' => 'manual', 'note' => null, 'deleted_at' => null, 'distribution_partner_id' => null, 'updated_at' => now(), 'updated_by' => $actor->id];
                $t ? DB::table('distribution_targets')->where('id', $t->id)->update($data)
                    : DB::table('distribution_targets')->insert($data + ['center_id' => $center, 'distribution_id' => $distribution, 'family_id' => $family, 'created_at' => now(), 'created_by' => $actor->id]);
                $added++;
            }
            $stored = $d->audience_criteria === null ? [] : (json_decode((string) $d->audience_criteria, true) ?: []);
            $split = in_array($split, self::SPLITS, true) ? $split : ($stored['split'] ?? 'single');
            if (($stored['split'] ?? null) !== $split) {
                DB::table('distributions')->where('id', $distribution)->update(['audience_criteria' => json_encode(['split' => $split] + $stored, JSON_UNESCAPED_UNICODE)]);
            }
            $this->assign($actor, $center, $distribution, $split);
            $unknown = array_values(array_filter($codes, fn ($c) => ! $found->has($c)));
            $this->audit->record($actor->id, 'distributions.targets_added', 'succeeded', $center, 'distributions', $distribution, AccountAuditTrail::changes([], ['added' => $added, 'unknown' => count($unknown)]));

            return ['added' => $added, 'unknown' => array_slice($unknown, 0, 50)];
        });
    }

    public function remove(Account $actor, int $center, int $distribution, int $family): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $distribution, $family) {
            $this->distribution($center, $distribution, true);
            abort_unless(DB::table('distribution_targets')->where('distribution_id', $distribution)->where('family_id', $family)->whereNull('deleted_at')->exists(), 404);
            if (isset($this->frozenFamilies($distribution)[$family])) {
                throw ValidationException::withMessages(['target' => __('distributions.errors.target_frozen')]);
            }
            $this->takeOff($actor, $distribution, [$family], 'removed');
            $this->audit->record($actor->id, 'distributions.target_removed', 'succeeded', $center, 'distributions', $distribution, AccountAuditTrail::changes([], ['family_id' => $family]));
        });
    }

    /** @return array<int, int> families on an approved list of the distribution, as keys */
    private function frozenFamilies(int $distribution): array
    {
        return DataScope::everything(fn () => DB::table('payout_list_items as pl')->join('distribution_partners as dp', 'dp.id', '=', 'pl.distribution_partner_id')->where('dp.distribution_id', $distribution)
            ->where('dp.list_approved', true)->whereNull('dp.deleted_at')->whereNull('pl.deleted_at')->whereNotNull('pl.family_id')->pluck('pl.family_id')->flip()->all());
    }

    /** Soft deletes the targets and their draft list rows. @param list<int> $families */
    private function takeOff(Account $actor, int $distribution, array $families, string $note): void
    {
        $stamp = ['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id];
        $drafts = DB::table('distribution_partners')->where('distribution_id', $distribution)->where('list_approved', false)->pluck('id')->all();
        foreach (array_chunk($families, 500) as $chunk) {
            DB::table('distribution_targets')->where('distribution_id', $distribution)->whereIn('family_id', $chunk)->update($stamp + ['note' => $note]);
            DB::table('payout_list_items')->whereIn('distribution_partner_id', $drafts ?: [0])->whereIn('family_id', $chunk)->whereNull('deleted_at')->update($stamp);
        }
    }

    /** Puts every chosen family that has no list yet on the titled list it belongs to, creating lists as needed. */
    private function assign(Account $actor, int $center, int $distribution, string $split): void
    {
        $lists = DB::table('distribution_partners')->where('distribution_id', $distribution)->whereNull('deleted_at')->whereNull('partner_program_id')->get(['id', 'title', 'list_approved'])->keyBy('id');
        $waiting = DB::table('distribution_targets as t')->join('families as fa', 'fa.id', '=', 't.family_id')->leftJoin('areas as ar', 'ar.id', '=', 'fa.area_id')
            ->where('t.distribution_id', $distribution)->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->whereNull('t.distribution_partner_id')->orWhereNotIn('t.distribution_partner_id', $lists->keys()->all() ?: [0]))
            ->get(['t.id', 'ar.name_ar as area']);
        $byTitle = $waiting->groupBy(fn ($t) => $split === 'area' ? mb_substr((string) ($t->area ?? __('distributions.no_area')), 0, 100) : __('distributions.single_list'));
        foreach ($byTitle as $title => $targets) {
            // A family added after its list was approved still belongs to it: it joins through "late addition".
            $list = $lists->first(fn ($l) => $l->title === $title);
            $id = $list?->id ?? DB::table('distribution_partners')->insertGetId(['center_id' => $center, 'distribution_id' => $distribution, 'title' => $title,
                'created_at' => now(), 'created_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);
            foreach ($targets->pluck('id')->chunk(500) as $chunk) {
                DB::table('distribution_targets')->whereIn('id', $chunk->all())->update(['distribution_partner_id' => $id, 'updated_at' => now(), 'updated_by' => $actor->id]);
            }
        }
    }

    public function page(Account $actor, int $center, int $distribution, string $search = ''): LengthAwarePaginator
    {
        $this->authorize($actor, $center, 'distributions.view');
        $this->distribution($center, $distribution);
        $search = trim($search);
        $receiver = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereColumn('fm.family_id', 't.family_id')->where('fm.is_receiver', true)
            ->whereNull('fm.deleted_at')->whereNull('p.deleted_at')->limit(1);
        $members = DB::table('family_members as fm')->join('people as p', 'p.id', '=', 'fm.person_id')->whereColumn('fm.family_id', 't.family_id')
            ->whereNull('fm.deleted_at')->whereNull('fm.left_on')->whereNull('p.deleted_at')->selectRaw('COUNT(*)');

        return DB::table('distribution_targets as t')->join('families as fa', 'fa.id', '=', 't.family_id')->leftJoin('areas as ar', 'ar.id', '=', 'fa.area_id')
            ->leftJoin('distribution_partners as dp', 'dp.id', '=', 't.distribution_partner_id')
            ->where('t.distribution_id', $distribution)->where('t.center_id', $center)->whereNull('t.deleted_at')
            ->when($search !== '', fn ($q) => $q->where('fa.code', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 20)).'%'))
            ->select(['t.family_id', 't.source', 'fa.code', 'ar.name_ar as area_ar', 'ar.name_en as area_en', 'dp.title as list'])
            ->selectSub($receiver->selectRaw("TRIM(CONCAT_WS(' ', p.first_name, p.father_name, p.last_name))"), 'receiver')
            ->selectSub($members, 'members')->orderBy('fa.code')->paginate(25, ['*'], 'targets');
    }
}
