<?php

declare(strict_types=1);

namespace App\Support\Filters;

/** A multi-choice filter as it arrives from a screen or an address: one value, a list or nothing. Always read it through here. */
final class Multi
{
    /**
     * @param  ?array<int|string, mixed>  $allowed  value => label of the choices; null when any value of the right shape is fine
     * @return list<string>
     */
    public static function clean(mixed $value, ?array $allowed = null, ?string $pattern = null): array
    {
        $allowed = $allowed === null ? null : array_map('strval', array_keys($allowed));
        $out = [];
        foreach (is_array($value) ? $value : [$value] as $one) {
            $one = is_string($one) || is_int($one) ? (string) $one : '';
            if ($one === '' || mb_strlen($one) > 100 || ($allowed !== null && ! in_array($one, $allowed, true)) || ($pattern !== null && preg_match($pattern, $one) !== 1)) {
                continue;
            }
            $out[$one] = $one;
        }

        return array_values(array_slice($out, 0, 200));
    }

    /** @return list<int> the numeric ids among the chosen values */
    public static function ids(mixed $value): array
    {
        return array_map('intval', self::clean($value, pattern: '/\A\d{1,18}\z/'));
    }
}
