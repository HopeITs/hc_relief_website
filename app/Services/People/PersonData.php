<?php

namespace App\Services\People;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validation of new writes to a person, section by section, in the desktop's order. A value that the form sends back unchanged is not
 * re-validated, so imported legacy values (an old national number format, an inactive list choice) survive editing other fields.
 */
final class PersonData
{
    public const PERSON = ['first_name', 'father_name', 'last_name', 'first_name_en', 'father_name_en', 'last_name_en',
        'birth_date', 'sex', 'nationality_id', 'national_number', 'is_educated', 'notes'];

    public const MEMBERSHIP = ['relation_id', 'is_receiver', 'joined_on'];

    public const STATUS = ['person_status_id', 'status_year', 'residence_id', 'address_text', 'support_source_id', 'support_amount',
        'support_period_id', 'support_note'];

    public const EDUCATION = ['education_level_id', 'education_type_id', 'education_field_id', 'note'];

    /** The person form (identity, membership, status, marital, educations) in the sections PersonService accepts; no membership when the person has no family. */
    public static function fromForm(array $form, bool $contacts, bool $inFamily = true): array
    {
        $person = $form['identity'];
        $person['is_educated'] = ($person['is_educated'] ?? '') === '' ? null : (bool) (int) $person['is_educated'];
        if (! $contacts) {
            unset($person['national_number']);
        }
        $input = ['person' => $person, 'marital' => $form['marital'], 'educations' => $form['educations']];
        if ($inFamily) {
            $input['membership'] = ['relation_id' => $form['membership']['relation_id'] ?? null, 'is_receiver' => (bool) ($form['membership']['is_receiver'] ?? false), 'joined_on' => $form['membership']['joined_on'] ?? null];
            $input['status'] = $form['status'];
        }

        return $input;
    }

    public static function clean(array $input): array
    {
        return array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $input);
    }

    /** Keys whose value equals the stored one are dropped (string comparison, as the form posts strings). */
    private static function changedOnly(array $input, ?object $before): array
    {
        if ($before === null) {
            return $input;
        }
        $same = fn ($a, $b) => ($a === null || $a === '' ? null : (is_bool($a) ? (int) $a : (string) $a)) === ($b === null || $b === '' ? null : (is_bool($b) ? (int) $b : (string) $b));

        return array_filter($input, fn ($value, $key) => ! (property_exists($before, $key) && $same($value, $before->$key)), ARRAY_FILTER_USE_BOTH);
    }

    public static function validate(array $input, array $rules, string $prefix = ''): array
    {
        $attributes = [];
        foreach (array_keys($rules) as $key) {
            $attributes[$key] = __('people.fields.'.$key);
        }
        try {
            $data = Validator::make($input, $rules, __('people.validation'), $attributes)->validate();
        } catch (ValidationException $exception) {
            if ($prefix === '') {
                throw $exception;
            }
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors[$prefix.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        if (isset($data['notes']) && strlen($data['notes']) > 65535) {
            throw ValidationException::withMessages([$prefix.'notes' => __('people.text_too_long')]);
        }

        return $data;
    }

    public function person(?object $before, array $input): array
    {
        $input = self::changedOnly(array_intersect_key(self::clean($input), array_flip(self::PERSON)), $before);
        $create = $before === null;

        return self::validate($input, [
            'first_name' => [$create ? 'required' : 'sometimes', 'required', 'string', 'max:60'],
            'father_name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'last_name' => [$create ? 'required' : 'sometimes', 'required', 'string', 'max:60'],
            'first_name_en' => ['sometimes', 'nullable', 'string', 'max:60'],
            'father_name_en' => ['sometimes', 'nullable', 'string', 'max:60'],
            'last_name_en' => ['sometimes', 'nullable', 'string', 'max:60'],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'sex' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'nationality_id' => ['sometimes', 'nullable', 'integer', $this->lookup('nationalities', $before?->nationality_id ?? null)],
            'national_number' => ['sometimes', 'nullable', 'string', 'regex:/\A[0-9]{6,20}\z/'],
            'is_educated' => ['sometimes', 'nullable', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:65535'],
        ], 'person.');
    }

    public function membership(?object $before, array $input): array
    {
        $input = self::changedOnly(array_intersect_key(self::clean($input), array_flip(self::MEMBERSHIP)), $before);

        return self::validate($input, [
            'relation_id' => ['sometimes', 'nullable', 'integer', $this->lookup('relations', $before?->relation_id ?? null)],
            'is_receiver' => ['sometimes', 'required', 'boolean'],
            'joined_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
        ], 'membership.');
    }

    /** The whole status section (it becomes a new history row when it differs from the current one). */
    public function status(?object $current, array $input, bool $required): array
    {
        $input = array_intersect_key(self::clean($input), array_flip(self::STATUS));
        $input += array_fill_keys(self::STATUS, null);
        $rules = [
            'person_status_id' => [$required ? 'required' : 'nullable', 'integer', $this->lookup('person_statuses', $current?->person_status_id ?? null)],
            'status_year' => ['nullable', 'integer', 'between:1900,'.(now()->year + 1)],
            'residence_id' => ['nullable', 'integer', $this->lookup('residences', $current?->residence_id ?? null)],
            'address_text' => ['nullable', 'string', 'max:200'],
            'support_source_id' => ['nullable', 'integer', $this->lookup('aid_sources', $current?->support_source_id ?? null)],
            'support_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'],
            'support_period_id' => ['nullable', 'integer', $this->lookup('aid_periods', $current?->support_period_id ?? null)],
            'support_note' => ['nullable', 'string', 'max:255'],
        ];
        // An unchanged imported value is kept as it is (a year that was never a number stays in status_year_text).
        foreach ($input as $key => $value) {
            if ($current !== null && property_exists($current, $key) && (string) $value === (string) $current->$key) {
                $rules[$key] = array_values(array_filter($rules[$key], fn ($rule) => is_string($rule) && in_array($rule, ['nullable', 'required'], true)));
            }
        }

        return self::validate($input, $rules, 'status.');
    }

    public function marital(?object $current, array $input): array
    {
        $input = ['marital_status_id' => self::clean($input)['marital_status_id'] ?? null];

        $data = self::validate($input, ['marital_status_id' => ['nullable', 'integer', $this->lookup('marital_statuses', $current?->marital_status_id ?? null)]], 'marital.');

        return ['marital_status_id' => $data['marital_status_id'] === null ? null : (int) $data['marital_status_id']];
    }

    public function education(?object $before, array $input, int $position): array
    {
        $input = array_intersect_key(self::clean($input), array_flip(self::EDUCATION)) + array_fill_keys(self::EDUCATION, null);

        return self::validate($input, [
            'education_level_id' => ['nullable', 'integer', $this->lookup('education_levels', $before?->education_level_id ?? null)],
            'education_type_id' => ['nullable', 'integer', $this->lookup('education_types', $before?->education_type_id ?? null)],
            'education_field_id' => ['nullable', 'integer', $this->lookup('education_fields', $before?->education_field_id ?? null)],
            'note' => ['nullable', 'string', 'max:100'],
        ], 'educations.'.$position.'.');
    }

    private function lookup(string $table, mixed $existing): mixed
    {
        return Rule::exists($table, 'id')->where(fn ($query) => $query->where(fn ($q) => $q->where('is_active', true)
            ->when($existing !== null, fn ($q) => $q->orWhere('id', (int) $existing))));
    }
}
