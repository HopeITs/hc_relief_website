<?php

namespace App\Services\Lookups;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\DataScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LookupEditor
{
    public function __construct(private LookupCatalog $catalog, private AccountAccess $access, private AccountAuditTrail $audit) {}

    public function authorize(Account $actor, int $center): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, 'lookups.manage'), 403);
    }

    private function query(Account $actor, int $center, string $table): Builder
    {
        $this->authorize($actor, $center);
        $definition = $this->catalog->definition($table);
        $query = DB::table($table);
        if ($definition['scope'] === 'center_lookup') {
            $query->where('center_id', $center);
        }

        return $query;
    }

    public function rows(Account $actor, int $center, string $table, string $search = ''): mixed
    {
        return $this->query($actor, $center, $table)
            ->when(trim($search) !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q->where('name_ar', 'like', '%'.trim($search).'%')->orWhere('name_en', 'like', '%'.trim($search).'%')))
            ->orderBy('sort_order')->orderBy('id')->paginate(25);
    }

    public function find(Account $actor, int $center, string $table, int $id): object
    {
        $row = $this->query($actor, $center, $table)->where('id', $id)->first();
        abort_if($row === null, 404);

        return $row;
    }

    public function save(Account $actor, int $center, string $table, ?int $id, array $input): int
    {
        $this->authorize($actor, $center);

        return DB::transaction(function () use ($actor, $center, $table, $id, $input) {
            $query = $this->query($actor, $center, $table);
            $before = $id === null ? null : $query->where('id', $id)->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            $rules = [];
            $labels = [];
            $values = [];
            foreach ($this->catalog->fields($table) as $field) {
                $name = $field['name'];
                $value = $input[$name] ?? null;
                $values[$name] = is_string($value) ? trim($value) : $value;
                if ($values[$name] === '') {
                    $values[$name] = null;
                }
                $rules[$name] = [$field['nullable'] ? 'nullable' : 'required'];
                $type = $field['type'];
                $rules[$name] = [...$rules[$name], ...match (true) {
                    str_starts_with($type, 'str:') => ['string', 'max:'.substr($type, 4)],
                    str_starts_with($type, 'enum:') => [Rule::in(explode(',', substr($type, 5)))],
                    $type === 'bool' => ['boolean'],
                    $type === 'fk' => ['integer', Rule::exists($field['references'], 'id')],
                    default => ['integer', 'min:0', 'max:'.($type === 'smallint' ? '32767' : '2147483647')],
                }];
                if ($field['unique'] ?? false) {
                    $rules[$name][] = Rule::unique($table, $name)->ignore($id);
                }
                $labels[$name] = __('lookups.fields.'.$name);
            }
            $validator = Validator::make($values, $rules, __('lookups.validation'), $labels);
            $validator->after(function ($validator) use ($table, $values, $before) {
                if ($table === 'age_ranges' && is_numeric($values['min_age']) && is_numeric($values['max_age']) && $values['max_age'] < $values['min_age']) {
                    $validator->errors()->add('max_age', __('lookups.invalid_age_range'));
                }
                // Visit codes identify fixed questionnaire behaviours; renaming must not change that identity.
                if ($table === 'visit_types' && $before && $before->code !== $values['code']) {
                    $validator->errors()->add('code', __('lookups.fixed_code'));
                }
            });
            $data = $validator->validate();
            $changes = AccountAuditTrail::changes($before ?? [], $data);
            if ($before && $changes === null) {
                return $id;
            }
            $data['updated_at'] = now();
            if ($id === null) {
                $data['created_at'] = now();
                if ($this->catalog->definition($table)['scope'] === 'center_lookup') {
                    $data['center_id'] = $center;
                }
                $id = (int) DB::table($table)->insertGetId($data);
            } else {
                $query->update($data);
            }
            $this->audit->record($actor->id, $before ? 'lookups.updated' : 'lookups.created', 'succeeded', $center, $table, $id, $changes);

            return $id;
        });
    }

    public function delete(Account $actor, int $center, string $table, int $id): void
    {
        $this->authorize($actor, $center);
        try {
            DB::transaction(function () use ($actor, $center, $table, $id) {
                $query = $this->query($actor, $center, $table)->where('id', $id);
                $before = $query->lockForUpdate()->first();
                abort_if($before === null, 404);
                // Deliberately includes other centers and soft-deleted history. Never expose the referencing records.
                foreach ($this->catalog->schema() as $source => $definition) {
                    foreach ($definition['columns'] as $column) {
                        if (($column['references'] ?? null) === $table && DataScope::everything(fn () => DB::table($source)->where($column['name'], $id)->exists())) {
                            throw ValidationException::withMessages(['record' => __('lookups.in_use')]);
                        }
                    }
                }
                if (DB::table('lookup_legacy_map')->where('target_table', $table)->where('target_value', (string) $id)->exists()) {
                    throw ValidationException::withMessages(['record' => __('lookups.in_use')]);
                }
                $query->delete();
                $this->audit->record($actor->id, 'lookups.deleted', 'succeeded', $center, $table, $id,
                    AccountAuditTrail::changes($before, array_fill_keys(array_keys((array) $before), null)));
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1451) {
                throw ValidationException::withMessages(['record' => __('lookups.in_use')]);
            }
            throw $exception;
        }
    }
}
