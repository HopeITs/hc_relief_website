<?php

namespace App\Services\Families;

use App\Support\DataScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Validation for new writes. Unchanged imported values and inactive selections remain readable. */
final class FamilyData
{
    public const FIELDS = [
        'code', 'booklet_number', 'denomination_id', 'area_id', 'address', 'building_no', 'floor',
        'latitude', 'longitude', 'landline', 'mobile', 'mobile_2', 'lives_with_other_family', 'notes', 'partner_notes', 'city_id', 'visit_suitable',
    ];

    public static function clean(array $input): array
    {
        return array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $input);
    }

    public static function validate(array $input, array $rules): array
    {
        $attributes = collect(array_keys($rules))->mapWithKeys(fn ($key) => [$key => __('families.fields.'.$key)])->all();

        $data = Validator::make(self::clean($input), $rules, __('families.validation'), $attributes)->validate();
        foreach (['notes', 'partner_notes', 'note'] as $name) {
            if (isset($data[$name]) && strlen($data[$name]) > 65535) {
                throw ValidationException::withMessages([$name => __('families.text_too_long')]);
            }
        }

        return $data;
    }

    public function profile(int $center, ?object $before, array $input): array
    {
        $input = array_intersect_key(self::clean($input), array_flip(self::FIELDS));
        $rules = [
            'code' => [$before ? 'sometimes' : 'required', 'required', 'string', 'max:10', function ($attribute, $value, $fail) use ($center, $before): void {
                if (DataScope::everything(fn () => DB::table('families')->where('center_id', $center)->where('code', $value)->when($before, fn ($q) => $q->where('id', '!=', $before->id))->exists())) {
                    $fail(DataScope::hidesFamily($center, (string) $value) ? __('scope.family_registered') : __('families.validation.unique'));
                }
            }],
            'booklet_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'denomination_id' => ['sometimes', 'nullable', 'integer', $this->lookup('denominations', $before?->denomination_id)],
            'area_id' => ['sometimes', 'nullable', 'integer', $this->lookup('areas', $before?->area_id, $center)],
            'address' => ['sometimes', 'nullable', 'string', 'max:200'],
            'building_no' => ['sometimes', 'nullable', 'integer', 'between:-2147483648,2147483647'],
            'floor' => ['sometimes', 'nullable', 'integer', 'between:-32768,32767'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'decimal:0,6'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'decimal:0,6'],
            'landline' => ['sometimes', 'nullable', 'string', 'max:30'],
            'mobile' => ['sometimes', 'nullable', 'string', 'max:30'],
            'mobile_2' => ['sometimes', 'nullable', 'string', 'max:30'],
            'lives_with_other_family' => ['sometimes', 'required', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'partner_notes' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'city_id' => ['sometimes', 'nullable', 'integer', Rule::exists('cities', 'id')],
            'visit_suitable' => ['sometimes', 'nullable', 'boolean'],
        ];
        $data = self::validate($input, $rules);
        if ($before === null || array_key_exists('city_id', $data)) {
            DataScope::checkCity($data['city_id'] ?? null, true);
        }
        if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
            $latitude = array_key_exists('latitude', $data) ? $data['latitude'] : ($before?->latitude);
            $longitude = array_key_exists('longitude', $data) ? $data['longitude'] : ($before?->longitude);
            if (($latitude === null) !== ($longitude === null)) {
                throw ValidationException::withMessages(['latitude' => __('families.coordinates_pair')]);
            }
        }

        return $data;
    }

    private function lookup(string $table, ?int $existing, ?int $center = null): mixed
    {
        return Rule::exists($table, 'id')->where(function ($query) use ($center, $existing) {
            if ($center !== null) {
                $query->where('center_id', $center);
            }
            $query->where(fn ($query) => $query->where('is_active', true)->when($existing !== null, fn ($query) => $query->orWhere('id', $existing)));
        });
    }
}
