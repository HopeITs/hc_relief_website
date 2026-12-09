<?php

namespace App\Services\Eligibility;

use Illuminate\Support\Facades\DB;

/**
 * T21: the fixed field templates of the eligibility criteria (owner: fields and templates are code, only the values change in the
 * editor). Each field has a type, which fixes its operators and the shape of its value:
 *  - number: eq, neq, gte, lte (value = a number) and between (value = [min, max]);
 *  - enum / lookup: eq, neq (value = one option) and in, not_in (value = a list of options);
 *  - bool: is_true, is_false (no value).
 * EligibilityFacts computes the value of every field for a family; the evaluator compares it with the condition.
 */
final class EligibilityFields
{
    public const FIELDS = [
        'head_age' => ['type' => 'number'],
        'head_sex' => ['type' => 'enum', 'options' => ['male', 'female']],
        'head_marital' => ['type' => 'lookup', 'table' => 'marital_statuses'],
        'members_count' => ['type' => 'number'],
        'owned_properties' => ['type' => 'number'],
        'has_small_project' => ['type' => 'bool'],
        'has_solar_not_charity' => ['type' => 'bool'],
        'has_fatal_disease' => ['type' => 'bool'],
        'has_disability' => ['type' => 'bool'],
        'has_kidney_failure' => ['type' => 'bool'],
        'has_severe_illness' => ['type' => 'bool'],
    ];

    public const OPERATORS = [
        'number' => ['eq', 'neq', 'gte', 'lte', 'between'],
        'enum' => ['eq', 'neq', 'in', 'not_in'],
        'lookup' => ['eq', 'neq', 'in', 'not_in'],
        'bool' => ['is_true', 'is_false'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::FIELDS);
    }

    public static function type(string $field): ?string
    {
        return self::FIELDS[$field]['type'] ?? null;
    }

    /** @return list<string> */
    public static function operators(string $field): array
    {
        $type = self::type($field);

        return $type === null ? [] : self::OPERATORS[$type];
    }

    /** @return array<string, string> value => label of the options of an enum or lookup field */
    public static function options(string $field): array
    {
        $definition = self::FIELDS[$field] ?? null;
        if ($definition === null) {
            return [];
        }
        if ($definition['type'] === 'enum') {
            return collect($definition['options'])->mapWithKeys(fn ($o) => [$o => __('eligibility.options.'.$field.'.'.$o)])->all();
        }
        if ($definition['type'] === 'lookup') {
            $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

            return DB::table($definition['table'])->where('is_active', true)->orderBy('sort_order')->get(['id', 'name_ar', 'name_en'])
                ->mapWithKeys(fn ($r) => [(string) $r->id => $r->{$name} ?: $r->name_ar])->all();
        }

        return [];
    }

    /** The value of the condition as a clean, storable shape, or null when it does not fit the field and operator. */
    public static function normalize(string $field, string $operator, mixed $value): mixed
    {
        $type = self::type($field);
        if ($type === null || ! in_array($operator, self::OPERATORS[$type], true)) {
            return false;
        }
        if ($type === 'bool') {
            return null;
        }
        $isList = in_array($operator, ['in', 'not_in', 'between'], true);
        if (! $isList) {
            $value = is_array($value) ? null : $value;
        } elseif (is_string($value)) {
            $value = array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''));
        }
        if ($type === 'number') {
            if ($operator === 'between') {
                if (! is_array($value) || count($value) !== 2 || ! is_numeric($value[0] ?? null) || ! is_numeric($value[1] ?? null) || (float) $value[0] > (float) $value[1]) {
                    return false;
                }

                return [self::number($value[0]), self::number($value[1])];
            }

            return is_numeric($value) ? self::number($value) : false;
        }
        $allowed = array_map('strval', array_keys(self::options($field)));
        if ($isList) {
            $list = array_values(array_unique(array_map('strval', is_array($value) ? $value : [])));

            return $list !== [] && array_diff($list, $allowed) === [] ? $list : false;
        }

        return is_scalar($value) && in_array((string) $value, $allowed, true) ? (string) $value : false;
    }

    private static function number(mixed $v): int|float
    {
        return $v + 0;
    }
}
