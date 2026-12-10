<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Writes account_audit_events: who did what, in which center, to which record. Details describe a change only
 * (field, before, after); secrets are never stored and the national number is recorded as "changed" without values.
 * Rules carried over from the Micro Projects audit trail.
 */
final class AccountAuditTrail
{
    public const MAX_FIELDS = 60;

    public const MAX_VALUE = 200;

    private const NEVER_STORED = '/(password|passwd|hash|token|secret|otp|payload|signature_data)/i';

    private const VALUE_HIDDEN = ['national_number'];

    private const IGNORED = ['id', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by'];

    /**
     * The fields that differ between a row before and the values written to it.
     *
     * @param  array<string, mixed>|object  $before
     * @param  array<string, mixed>  $after
     * @return ?list<array<string, mixed>>
     */
    public static function changes(array|object $before, array $after): ?array
    {
        $before = (array) $before;
        $out = [];
        foreach ($after as $field => $value) {
            $field = (string) $field;
            if (in_array($field, self::IGNORED, true) || preg_match(self::NEVER_STORED, $field) === 1) {
                continue;
            }
            if (self::plain($before[$field] ?? null) !== self::plain($value)) {
                $out[] = ['field' => $field, 'before' => $before[$field] ?? null, 'after' => $value];
            }
        }

        return self::sanitize($out);
    }

    /** @param  list<array<string, mixed>>  $details */
    public static function sanitize(array $details): ?array
    {
        $out = [];
        foreach ($details as $item) {
            $field = is_array($item) ? (string) ($item['field'] ?? '') : '';
            if (preg_match('/\A[a-z][a-z0-9_.]{0,63}\z/', $field) !== 1 || preg_match(self::NEVER_STORED, $field) === 1) {
                continue;
            }
            if (in_array($field, self::VALUE_HIDDEN, true) || ($item['hidden'] ?? false) === true) {
                $out[] = ['field' => $field, 'hidden' => true];
            } else {
                $entry = ['field' => $field];
                foreach (['before', 'after'] as $side) {
                    $text = self::plain($item[$side] ?? null);
                    if ($text !== null && mb_strlen($text) > self::MAX_VALUE) {
                        $text = mb_substr($text, 0, self::MAX_VALUE).'…';
                        $entry['cut'] = true;
                    }
                    $entry[$side] = $text;
                }
                $out[] = $entry;
            }
            if (count($out) === self::MAX_FIELDS) {
                break;
            }
        }

        return $out === [] ? null : $out;
    }

    private static function plain(mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === '' => null,
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_scalar($value) => is_numeric($value) && str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    public function record(?int $actor, string $event, string $outcome, ?int $center = null, ?string $subjectType = null, ?int $subjectId = null, ?array $details = null): void
    {
        $details = $details === null ? null : self::sanitize($details);
        if (preg_match('/\A[a-z_]+(\.[a-z_]+)+\z/', $event) !== 1 || ! in_array($outcome, ['succeeded', 'denied', 'failed'], true)
            || (($subjectType === null) !== ($subjectId === null))
            || ($details !== null && $outcome !== 'succeeded')) {
            throw new InvalidArgumentException('Invalid audit event.');
        }
        // A refusal may name a center that does not exist (it comes from the address bar); it is still recorded, without it.
        if ($center !== null && ! DB::table('centers')->where('id', $center)->exists()) {
            $center = null;
        }
        $request = app()->runningInConsole() ? null : request();
        DB::table('account_audit_events')->insert([
            'account_id' => $actor, 'center_id' => $center, 'event_type' => $event, 'outcome' => $outcome,
            'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'details' => $details === null ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ip' => $request?->ip(), 'user_agent' => $request === null ? null : mb_substr((string) $request->userAgent(), 0, 255),
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
