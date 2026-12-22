<?php

namespace App\Services\Eligibility;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * T21: the editor of the eligibility criteria. A criterion is a name, a year, an optional program and a list of conditions; every
 * condition uses a fixed field template (EligibilityFields) and only its operator and value are chosen. Saving replaces the conditions
 * in one transaction, so a criterion is never half written. Criteria are global (not tied to a center): the capability criteria.manage
 * in any center is enough, and the audit event is recorded in the first such center. Changes are audited (names and counts, not data).
 */
final class CriteriaEditor
{
    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    /** The center the actor manages criteria from (for audit); 403 when there is none. */
    private function center(Account $actor): int
    {
        AccountAccess::forget();
        $center = $this->access->centers($actor, 'criteria.manage')->first();
        abort_if($center === null, 403);

        return (int) $center->id;
    }

    public function can(Account $actor): bool
    {
        AccountAccess::forget();

        return $this->access->centers($actor, 'criteria.manage')->isNotEmpty();
    }

    /** @return Collection<int, object> every criterion (any status) with its conditions */
    public function all(Account $actor): Collection
    {
        $this->center($actor);
        $criteria = DB::table('eligibility_criteria as c')->leftJoin('programs as p', 'p.id', '=', 'c.program_id')
            ->orderByDesc('c.year')->orderBy('c.sort_order')->orderBy('c.id')->get(['c.*', 'p.code as program_code']);
        $conditions = DB::table('eligibility_conditions')->orderBy('id')->get()->groupBy('criterion_id');

        return $criteria->map(function ($c) use ($conditions) {
            $c->conditions = ($conditions[$c->id] ?? collect())->map(function ($k) {
                $k->value = $k->value === null ? null : json_decode((string) $k->value, true);

                return $k;
            })->values();

            return $c;
        });
    }

    /**
     * @param  array{name_ar?: string, name_en?: ?string, valid_from?: mixed, valid_to?: mixed, program_id?: mixed, sort_order?: mixed, is_active?: mixed}  $data
     * @param  list<array{field?: string, operator?: string, value?: mixed, is_exclusion?: mixed, note?: ?string}>  $conditions
     */
    public function save(Account $actor, ?int $id, array $data, array $conditions): int
    {
        $center = $this->center($actor);
        $errors = [];
        $name = trim((string) ($data['name_ar'] ?? ''));
        $nameEn = trim((string) ($data['name_en'] ?? ''));
        $from = trim((string) ($data['valid_from'] ?? ''));
        $to = trim((string) ($data['valid_to'] ?? ''));
        if ($name === '' || mb_strlen($name) > 255) {
            $errors['name_ar'] = __('eligibility.error_name');
        }
        if (mb_strlen($nameEn) > 255) {
            $errors['name_en'] = __('eligibility.error_name');
        }
        $parse = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? Carbon::parse($v) : null;
        $fromDate = $parse($from);
        $toDate = $parse($to);
        if ($fromDate === null || $fromDate->year < 2000 || $fromDate->year > 2100) {
            $errors['valid_from'] = __('eligibility.error_period');
        }
        if ($toDate === null || ($fromDate !== null && $toDate < $fromDate)) {
            $errors['valid_to'] = __('eligibility.error_period');
        }
        $program = filled($data['program_id'] ?? null) ? (int) $data['program_id'] : null;
        if ($program !== null && ! DB::table('programs')->where('id', $program)->exists()) {
            $errors['program_id'] = __('eligibility.error_program');
        }
        $clean = [];
        foreach (array_values($conditions) as $i => $c) {
            $field = (string) ($c['field'] ?? '');
            $operator = (string) ($c['operator'] ?? '');
            $value = EligibilityFields::normalize($field, $operator, $c['value'] ?? null);
            $note = trim((string) ($c['note'] ?? ''));
            if ($value === false || mb_strlen($note) > 255) {
                $errors['conditions.'.$i.'.value'] = __('eligibility.error_condition');

                continue;
            }
            $clean[] = ['field' => $field, 'operator' => $operator, 'value' => $value, 'is_exclusion' => filter_var($c['is_exclusion'] ?? false, FILTER_VALIDATE_BOOLEAN), 'note' => $note === '' ? null : $note];
        }
        if ($clean === [] && $errors === []) {
            $errors['conditions'] = __('eligibility.error_none');
        } elseif (collect($clean)->every(fn ($c) => $c['is_exclusion']) && $errors === []) {
            $errors['conditions'] = __('eligibility.error_only_exclusions');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $row = ['name_ar' => $name, 'name_en' => $nameEn === '' ? null : $nameEn, 'year' => $fromDate ? $fromDate->year : 0, 'valid_from' => $from, 'valid_to' => $to, 'program_id' => $program,
            'sort_order' => (int) ($data['sort_order'] ?? 0), 'is_active' => filter_var($data['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN)];

        return DB::transaction(function () use ($actor, $center, $id, $row, $clean) {
            $now = now();
            $before = null;
            if ($id === null) {
                $id = (int) DB::table('eligibility_criteria')->insertGetId($row + ['created_at' => $now, 'updated_at' => $now]);
            } else {
                $before = DB::table('eligibility_criteria')->where('id', $id)->lockForUpdate()->first();
                abort_if($before === null, 404);
                DB::table('eligibility_criteria')->where('id', $id)->update($row + ['updated_at' => $now]);
                DB::table('eligibility_conditions')->where('criterion_id', $id)->delete();
            }
            foreach ($clean as $c) {
                DB::table('eligibility_conditions')->insert(['criterion_id' => $id, 'field' => $c['field'], 'operator' => $c['operator'], 'value' => $c['value'] === null ? null : json_encode($c['value']),
                    'is_exclusion' => $c['is_exclusion'], 'note' => $c['note'], 'created_at' => $now, 'updated_at' => $now]);
            }
            $changes = AccountAuditTrail::changes($before ?? [], $row + ['conditions_count' => count($clean)]);
            $this->audit->record($actor->id, $before === null ? 'criteria.created' : 'criteria.updated', 'succeeded', $center, 'eligibility_criteria', $id, $changes);

            return $id;
        });
    }

    public function setActive(Account $actor, int $id, bool $active): void
    {
        $center = $this->center($actor);
        DB::transaction(function () use ($actor, $center, $id, $active) {
            $row = DB::table('eligibility_criteria')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null, 404);
            DB::table('eligibility_criteria')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
            $this->audit->record($actor->id, 'criteria.updated', 'succeeded', $center, 'eligibility_criteria', $id, AccountAuditTrail::changes($row, ['is_active' => $active]));
        });
    }

    public function delete(Account $actor, int $id): void
    {
        $center = $this->center($actor);
        DB::transaction(function () use ($actor, $center, $id) {
            $row = DB::table('eligibility_criteria')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null, 404);
            DB::table('eligibility_conditions')->where('criterion_id', $id)->delete();
            DB::table('eligibility_criteria')->where('id', $id)->delete();
            $this->audit->record($actor->id, 'criteria.deleted', 'succeeded', $center, 'eligibility_criteria', $id, AccountAuditTrail::changes([], ['name_ar' => $row->name_ar, 'year' => $row->year]));
        });
    }
}
