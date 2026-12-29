<?php

namespace App\Services\Distributions\Setup;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\DataScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T15: payout scales (desktop segmentsgroup + details): family size -> cash amount per family. A family larger than the
 * last step gets the last (largest) step's amount. Amounts already frozen in signature lists never change when a scale is edited.
 * Every call checks distributions.view / distributions.manage in the given center again. No hard deletes.
 */
final class PayoutScales
{
    public const MAX_STEPS = 60;

    /** Set by save() when the edit of a scale used by distributions was stored as a new scale: [old id, new name]. */
    public ?array $forked = null;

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

    private function scales(int $center): Builder
    {
        return DB::table('payout_scales')->where('center_id', $center)->whereNull('deleted_at');
    }

    private function steps(int $scale): Builder
    {
        return DB::table('payout_scale_steps')->where('payout_scale_id', $scale)->whereNull('deleted_at');
    }

    /** Scales with their steps, top amount and the distributions using them. */
    public function list(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);

        $rows = $this->scales($center)->orderByDesc('is_default')->orderBy('name')->orderBy('id')
            ->select(['id', 'name', 'is_default'])
            ->selectSub(DB::table('payout_scale_steps as s')->whereColumn('s.payout_scale_id', 'payout_scales.id')->whereNull('s.deleted_at')->selectRaw('COUNT(*)'), 'steps_count')
            ->selectSub(DB::table('payout_scale_steps as s')->whereColumn('s.payout_scale_id', 'payout_scales.id')->whereNull('s.deleted_at')->selectRaw('MAX(s.amount)'), 'top_amount')
            ->selectSub(DB::table('distributions as d')->whereColumn('d.payout_scale_id', 'payout_scales.id')->whereNull('d.deleted_at')->selectRaw('COUNT(*)'), 'distributions')
            ->get();
        $steps = DB::table('payout_scale_steps')->whereIn('payout_scale_id', $rows->pluck('id'))->whereNull('deleted_at')->orderBy('members_count')
            ->get(['payout_scale_id', 'members_count', 'amount'])->groupBy('payout_scale_id');

        return $rows->each(fn ($row) => $row->steps = $steps->get($row->id, collect()));
    }

    public function find(Account $actor, int $center, int $id): object
    {
        $this->authorize($actor, $center);
        $row = $this->scales($center)->where('id', $id)->first();
        abort_if($row === null, 404);
        $row->steps = $this->steps($id)->orderBy('members_count')->get(['id', 'members_count', 'amount']);
        $row->distributions = DB::table('distributions')->where('payout_scale_id', $id)->whereNull('deleted_at')->count();

        return $row;
    }

    /** The amount a family of this size gets on the scale: its own step, or the largest step when it is bigger than all. */
    public function amountFor(int $scale, int $members): ?string
    {
        $steps = $this->steps($scale)->orderBy('members_count')->get(['members_count', 'amount']);
        if ($steps->isEmpty()) {
            return null;
        }
        $step = $steps->firstWhere('members_count', $members) ?? ($members > $steps->last()->members_count ? $steps->last() : null);

        return $step?->amount;
    }

    /**
     * @param  array{name?: mixed, is_default?: mixed, steps?: mixed}  $input  steps = list of ['members_count', 'amount']
     */
    public function save(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? '')));
        $default = filter_var($input['is_default'] ?? false, FILTER_VALIDATE_BOOL);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = __('distributions.scale_errors.name');
        }
        $steps = [];
        $rows = is_array($input['steps'] ?? null) ? array_values($input['steps']) : [];
        if (count($rows) > self::MAX_STEPS) {
            $errors['steps'] = __('distributions.scale_errors.too_many', ['max' => self::MAX_STEPS]);
        }
        foreach ($rows as $i => $row) {
            $count = is_array($row) ? ($row['members_count'] ?? null) : null;
            $amount = is_array($row) ? ($row['amount'] ?? null) : null;
            if (is_string($count)) {
                $count = trim($count);
            }
            if (is_string($amount)) {
                $amount = trim(str_replace(',', '', $amount));
            }
            if (! is_numeric($count) || (float) $count != (int) $count || (int) $count < 1 || (int) $count > 32767) {
                $errors["steps.$i.members_count"] = __('distributions.scale_errors.members');

                continue;
            }
            if (! is_numeric($amount) || (float) $amount <= 0 || $amount > 9999999999999.99 || preg_match('/^\d+(\.\d{1,2})?$/', (string) $amount) !== 1) {
                $errors["steps.$i.amount"] = __('distributions.scale_errors.amount');

                continue;
            }
            if (isset($steps[(int) $count])) {
                $errors["steps.$i.members_count"] = __('distributions.scale_errors.duplicate_step');

                continue;
            }
            $steps[(int) $count] = number_format((float) $amount, 2, '.', '');
        }
        if ($steps === [] && ! isset($errors['steps'])) {
            $errors['steps'] = __('distributions.scale_errors.no_steps');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        ksort($steps);

        $this->forked = null;

        return DB::transaction(function () use ($actor, $center, $id, $name, $default, $steps) {
            $before = $id === null ? null : $this->scales($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            // The name is unique per center among live scales; MySQL has no partial unique index on deleted_at.
            $clash = $this->scales($center)->where('name', $name)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
            if ($clash) {
                throw ValidationException::withMessages(['name' => __('distributions.scale_errors.duplicate')]);
            }
            $count = $this->scales($center)->when($id, fn ($q) => $q->where('id', '!=', $id))->count();
            if ($count === 0) {
                $default = true; // the only scale is the default
            } elseif ($before && $before->is_default && ! $default) {
                throw ValidationException::withMessages(['is_default' => __('distributions.scale_errors.keep_default')]);
            }
            $data = ['name' => $name, 'is_default' => $default];
            $changes = AccountAuditTrail::changes($before ?? [], $data);
            $existing = $id === null ? collect() : DB::table('payout_scale_steps')->where('payout_scale_id', $id)->lockForUpdate()->get()->keyBy('members_count');
            $stepChanges = [];
            foreach ($steps as $members => $amount) {
                $old = $existing->get($members);
                if ($old === null || $old->deleted_at !== null || (string) $old->amount !== $amount) {
                    $stepChanges[] = ['field' => "step.$members", 'before' => ($old && $old->deleted_at === null) ? $old->amount : null, 'after' => $amount];
                }
            }
            foreach ($existing as $members => $old) {
                if ($old->deleted_at === null && ! isset($steps[$members])) {
                    $stepChanges[] = ['field' => "step.$members", 'before' => $old->amount, 'after' => null];
                }
            }
            // A scale that distributions already use is never changed in place: the edit is stored as a new scale and the old one stays as it was.
            if ($before && $stepChanges !== [] && DataScope::everything(fn () => DB::table('distributions')->where('payout_scale_id', $id)->whereNull('deleted_at')->exists())) {
                $from = (int) $id;
                $base = $name;
                for ($n = 2; $name === $before->name || $this->scales($center)->where('name', $name)->exists(); $n++) {
                    $name = mb_substr($base, 0, 54).' ('.$n.')';
                }
                $before = null;
                $id = null;
                $existing = collect();
                $data = ['name' => $name, 'is_default' => $default];
                $changes = AccountAuditTrail::changes([], $data);
                $stepChanges = [];
                foreach ($steps as $members => $amount) {
                    $stepChanges[] = ['field' => "step.$members", 'before' => null, 'after' => $amount];
                }
                $this->forked = [$from, $name];
            }
            if ($before && $changes === null && $stepChanges === []) {
                return $id;
            }
            if ($default) {
                $this->scales($center)->when($id, fn ($q) => $q->where('id', '!=', $id))->where('is_default', true)->update(['is_default' => false, 'updated_at' => now(), 'updated_by' => $actor->id]);
            }
            $data += ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('payout_scales')->insertGetId($data + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('payout_scales')->where('id', $id)->update($data);
            }
            foreach ($steps as $members => $amount) {
                $old = $existing->get($members);
                $values = ['amount' => $amount, 'deleted_at' => null, 'updated_at' => now(), 'updated_by' => $actor->id];
                if ($old) {
                    if ($old->deleted_at !== null || (string) $old->amount !== $amount) {
                        DB::table('payout_scale_steps')->where('id', $old->id)->update($values);
                    }
                } else {
                    DB::table('payout_scale_steps')->insert($values + ['center_id' => $center, 'payout_scale_id' => $id, 'members_count' => $members, 'created_at' => now(), 'created_by' => $actor->id]);
                }
            }
            foreach ($existing as $members => $old) {
                if ($old->deleted_at === null && ! isset($steps[$members])) {
                    DB::table('payout_scale_steps')->where('id', $old->id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
                }
            }
            $this->audit->record($actor->id, $before ? 'distributions.scale_updated' : 'distributions.scale_created', 'succeeded', $center, 'payout_scales', $id, array_merge($changes ?? [], $stepChanges));

            return $id;
        });
    }

    /** Soft delete a scale no distribution (even a deleted one) refers to, and never the default while others exist. */
    public function delete(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $before = $this->scales($center)->where('id', $id)->lockForUpdate()->first();
            abort_if($before === null, 404);
            if (DataScope::everything(fn () => DB::table('distributions')->where('payout_scale_id', $id)->exists())) {
                throw ValidationException::withMessages(['record' => __('distributions.scale_errors.in_use')]);
            }
            if ($before->is_default && $this->scales($center)->where('id', '!=', $id)->exists()) {
                throw ValidationException::withMessages(['record' => __('distributions.scale_errors.delete_default')]);
            }
            DB::table('payout_scales')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            DB::table('payout_scale_steps')->where('payout_scale_id', $id)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id]);
            $this->audit->record($actor->id, 'distributions.scale_deleted', 'succeeded', $center, 'payout_scales', $id, [['field' => 'name', 'before' => $before->name, 'after' => null]]);
        });
    }
}
