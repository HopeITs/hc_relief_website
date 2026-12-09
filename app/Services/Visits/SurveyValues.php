<?php

namespace App\Services\Visits;

use Illuminate\Support\Facades\DB;

/** Shared answer handling of the visit questionnaire pages (T13): parsing, display text, comparison, list slots. */
trait SurveyValues
{
    /** Adapt questionnaire changes to the common audit contract (before/after, flat field paths). */
    protected function auditChanges(array $changes): array
    {
        return array_map(static function (array $change): array {
            $field = $change['field'];
            if (isset($change['row']) || isset($change['need_type_id'])) {
                $field .= '.'.($change['row'] ?? $change['need_type_id']);
            }

            return ['field' => $field, 'before' => $change['from'] ?? (isset($change['removed']) ? 'active' : null),
                'after' => $change['to'] ?? (isset($change['removed']) ? 'deleted' : (isset($change['added']) ? 'created' : null))];
        }, $changes);
    }

    /** The list id behind a desktop list slot ("aid" 4 → aid_types id), preferring the center's own map. */
    protected function legacyType(int $center, string $source, int $legacy, string $target): ?int
    {
        $id = DB::table('lookup_legacy_map')->where('lookup_table', $source)->where('legacy_id', $legacy)->where('target_table', $target)
            ->orderByRaw('center_id = ? DESC', [$center])->value('target_value');

        return $id === null ? null : (int) $id;
    }

    /** The validation kind of a slot field. */
    protected function slotKind(string $field): string
    {
        return match ($field) {
            'is_received', 'is_used' => 'bool', 'aid_source_id' => 'list:aid_sources', 'aid_period_id' => 'list:aid_periods', 'frequency' => 'frequency',
            'note' => 'text:255', 'quantity' => 'amps', default => 'money',
        };
    }

    /** One answer: '' is "not answered" (NULL), the desktop's -1 included. */
    protected function value(mixed $raw, string $kind, string $key, array &$errors, mixed $old): mixed
    {
        if (! is_scalar($raw) && $raw !== null) {
            $errors[$key] = __('survey.errors.'.explode(':', $kind, 2)[0]);

            return null;
        }
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        [$type, $arg] = array_pad(explode(':', $kind, 2), 2, null);
        $number = fn (float $max, int $decimals) => is_numeric($raw) && (float) $raw >= 0 && (float) $raw <= $max && preg_match('/^\d+(\.\d{1,'.$decimals.'})?$/', $raw);
        $ok = match ($type) {
            'bool' => in_array($raw, ['0', '1'], true),
            'int' => ctype_digit($raw) && (int) $raw <= 999,
            'amps' => $number(99999, 1),
            'money' => $number(9999999999999, 2),
            'year' => ctype_digit($raw) && (int) $raw >= 1900 && (int) $raw <= (int) date('Y') + 1,
            'text' => mb_strlen($raw) <= (int) ($arg ?? 255) && strlen($raw) <= 65535,
            'frequency' => in_array($raw, ['monthly', 'yearly'], true),
            'usage' => in_array($raw, ['public', 'private'], true),
            'ownership' => in_array($raw, FamilySurvey::OWNERSHIP, true),
            'severity' => in_array($raw, PersonSurvey::SEVERITY, true),
            'list' => ctype_digit($raw) && ((string) $old === $raw || DB::table($arg)->where('id', (int) $raw)->where('is_active', true)->exists()),
            default => false,
        };
        if (! $ok) {
            $errors[$key] = __('survey.errors.'.$type);

            return null;
        }

        return match ($type) {
            'bool' => $raw === '1',
            'int', 'year', 'list' => (int) $raw,
            'text' => $raw,
            'amps', 'money' => $raw,
            default => $raw,
        };
    }

    protected function text(mixed $value, string $kind): string
    {
        if ($value === null) {
            return '';
        }
        if ($kind === 'bool') {
            return $value ? '1' : '0';
        }
        if (is_string($value) && preg_match('/^-?\d+\.\d+$/', $value)) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return (string) $value;
    }

    protected function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_bool($b) || is_bool($a)) {
            return (bool) $a === (bool) $b;
        }
        if (is_numeric($a) && is_numeric($b)) {
            $normalize = static function ($value): string {
                $value = (string) $value;
                [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');

                return (ltrim($integer, '0') ?: '0').'.'.rtrim($fraction, '0');
            };

            return $normalize($a) === $normalize($b);
        }

        return (string) $a === (string) $b;
    }
}
