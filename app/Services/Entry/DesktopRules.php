<?php

declare(strict_types=1);

namespace App\Services\Entry;

use App\Support\DataScope;
use Illuminate\Support\Facades\DB;

/**
 * The input rules of the desktop forms (Family_Form and Person_Form, Check_Data and the key filters), for the web editors.
 * A required field is required when adding; on an existing record it may not be emptied, and one that was never filled (imported
 * data) only warns. A format rule applies to a value being entered or changed, never to an unchanged imported one.
 * The data classes of each module still validate types, lengths and lists on save.
 */
final class DesktopRules
{
    private const ARABIC = '/\A[\x{0621}-\x{063A}\x{0641}-\x{0655}\s]+\z/u';

    private const LATIN = '/\A[a-zA-Z\s]+\z/';

    private const PHONE = '/\A[0-9\x{0660}-\x{0669}\s\/\-+]+\z/u';

    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, string> */
    private array $warnings = [];

    /** @var list<string> required fields still empty on this form */
    private array $missing = [];

    /**
     * @param  array<string, mixed>  $form  the family form
     * @param  array<string, mixed>|null  $original  its stored values; null when adding
     * @return array{errors: array<string, string>, warnings: array<string, string>, missing: list<string>}
     */
    public function family(array $form, ?array $original, int $center, ?int $familyId): array
    {
        $this->reset();
        $label = fn (string $field) => __('families.fields.'.$field);
        foreach (['code', 'denomination_id', 'area_id', 'lives_with_other_family'] as $field) {
            $this->required($field, $label($field), $form[$field] ?? null, $original === null ? null : ($original[$field] ?? ''), $original === null);
        }
        $code = trim((string) ($form['code'] ?? ''));
        if ($code !== '' && $this->changed($code, $original['code'] ?? null)) {
            if (mb_strlen($code) !== 5) {
                $this->errors['code'] = __('entry.code_length');
            } elseif (DataScope::everything(fn () => DB::table('families')->where('center_id', $center)->where('code', $code)->when($familyId, fn ($q) => $q->where('id', '!=', $familyId))->exists())) {
                $this->errors['code'] = DataScope::hidesFamily($center, $code) ? __('scope.family_registered') : __('entry.code_taken');
            } elseif ($original !== null) {
                $this->warnings['code'] = __('entry.code_change');
            }
        }
        foreach (['mobile', 'mobile_2', 'landline'] as $field) {
            $this->format($field, $form[$field] ?? null, $original[$field] ?? null, self::PHONE, __('entry.phone'));
        }

        return $this->result();
    }

    /**
     * @param  array<string, mixed>  $form  identity, membership, status, marital and educations of the person form
     * @param  array<string, mixed>|null  $original  the same shape as stored; null when adding
     * @return array{errors: array<string, string>, warnings: array<string, string>, missing: list<string>}
     */
    public function person(array $form, ?array $original, int $center, ?int $personId, bool $inFamily, bool $contacts): array
    {
        $this->reset();
        $adding = $original === null;
        $check = function (string $key, string $path, ?string $label = null) use ($form, $original, $adding) {
            $this->required($key, $label ?? __('people.fields.'.substr($key, strrpos($key, '.') + 1)), data_get($form, $path), $adding ? null : (data_get($original, $path) ?? ''), $adding);
        };
        // A list nobody has filled yet cannot be required, or no person could be added.
        $nationality = DB::table('nationalities')->where('is_active', true)->exists() ? ['nationality_id'] : [];
        foreach (['first_name', 'father_name', 'last_name', 'birth_date', 'sex', ...$nationality, 'is_educated'] as $field) {
            $check('person.'.$field, 'identity.'.$field);
        }
        $check('marital.marital_status_id', 'marital.marital_status_id');
        if ($inFamily) {
            $check('status.person_status_id', 'status.person_status_id');
            if (! data_get($form, 'membership.is_receiver')) {
                $check('membership.relation_id', 'membership.relation_id');
            }
        }
        if ((string) data_get($form, 'identity.is_educated') === '1') {
            $check('educations.1.education_level_id', 'educations.1.education_level_id');
            $check('educations.1.education_type_id', 'educations.1.education_type_id');
        }
        foreach (['first_name' => self::ARABIC, 'father_name' => self::ARABIC, 'last_name' => self::ARABIC,
            'first_name_en' => self::LATIN, 'father_name_en' => self::LATIN, 'last_name_en' => self::LATIN] as $field => $pattern) {
            $this->format('person.'.$field, data_get($form, 'identity.'.$field), data_get($original, 'identity.'.$field), $pattern,
                __($pattern === self::ARABIC ? 'entry.arabic_only' : 'entry.latin_only'));
        }
        if ($contacts) {
            $this->nationalNumber((string) data_get($form, 'identity.national_number'), data_get($original, 'identity.national_number'), $center, $personId);
        }

        return $this->result();
    }

    /**
     * The visit states of the desktop, shown while typing; VisitService enforces the same on save.
     *
     * @param  array<string, mixed>  $form
     * @return array{errors: array<string, string>, warnings: array<string, string>, missing: list<string>}
     */
    public function visit(array $form): array
    {
        $this->reset();
        $state = (string) ($form['state'] ?? 'scheduled');
        $scheduled = (string) ($form['scheduled_on'] ?? '');
        $visited = (string) ($form['visited_on'] ?? '');
        if ($scheduled === '') {
            $this->errors['scheduled_on'] = __('visits.errors.scheduled_required');
        }
        if (in_array($state, ['cancelled', 'cancelled_final'], true) && trim((string) ($form['cancel_reason'] ?? '')) === '') {
            $this->errors['cancel_reason'] = __('visits.errors.reason_required');
        }
        if ($state === 'done') {
            if ($visited === '') {
                $this->errors['visited_on'] = __('visits.errors.visit_date_required');
            } elseif ($scheduled !== '' && $visited < $scheduled) {
                $this->errors['visited_on'] = __('visits.errors.before_schedule');
            } elseif ($visited > now()->format('Y-m-d')) {
                $this->errors['visited_on'] = __('visits.errors.future_visit');
            }
        }

        return $this->result();
    }

    private function nationalNumber(string $number, mixed $before, int $center, ?int $personId): void
    {
        $number = trim($number);
        if ($number === '' || ! $this->changed($number, $before)) {
            return;
        }
        if (preg_match('/\A[0-9]+\z/', $number) !== 1) {
            $this->errors['person.national_number'] = __('entry.digits_only');

            return;
        }
        $code = DataScope::everything(fn () => DB::table('people as p')->leftJoin('family_members as m', fn ($j) => $j->on('m.person_id', '=', 'p.id')->whereNull('m.deleted_at')->whereNull('m.left_on'))
            ->leftJoin('families as f', 'f.id', '=', 'm.family_id')->where('p.center_id', $center)->where('p.national_number', $number)->whereNull('p.deleted_at')
            ->when($personId, fn ($q) => $q->where('p.id', '!=', $personId))->selectRaw("COALESCE(f.code, '—') as code")->value('code'));
        if ($code !== null) {
            $this->errors['person.national_number'] = self::taken($center, $number, $code);
        } elseif (strlen($number) !== 11) {
            $this->warnings['person.national_number'] = __('entry.national_length');
        }
    }

    /** Says where the number is, or only that it is registered when the account may not read that person. */
    public static function taken(int $center, string $number, string $code): string
    {
        $seen = DataScope::current() === null || DB::table('people')->where('center_id', $center)->where('national_number', $number)->whereNull('deleted_at')->exists();

        return $seen ? __('people.national_number_taken', ['code' => $code]) : __('scope.person_registered');
    }

    /** @param  mixed  $before  the stored value, '' when the record has none; null when adding */
    private function required(string $key, string $label, mixed $value, mixed $before, bool $adding): void
    {
        if ($value !== null && $value !== '') {
            return;
        }
        if ($adding || ($before !== null && $before !== '')) {
            $this->errors[$key] = __('entry.required', ['field' => $label]);
            $this->missing[] = $key;
        } else {
            $this->warnings[$key] = __('entry.empty_before', ['field' => $label]);
        }
    }

    private function format(string $key, mixed $value, mixed $before, string $pattern, string $message): void
    {
        $value = trim((string) $value);
        if ($value !== '' && $this->changed($value, $before) && preg_match($pattern, $value) !== 1) {
            $this->errors[$key] = $message;
        }
    }

    private function changed(string $value, mixed $before): bool
    {
        return $value !== trim((string) $before);
    }

    private function reset(): void
    {
        $this->errors = $this->warnings = $this->missing = [];
    }

    /** @return array{errors: array<string, string>, warnings: array<string, string>, missing: list<string>} */
    private function result(): array
    {
        return ['errors' => $this->errors, 'warnings' => $this->warnings, 'missing' => $this->missing];
    }
}
