<?php

namespace App\Services\Transfer;

/** Value and optional exception reason. Context-dependent references are resolved by the importer. */
final class Transforms
{
    public static function apply(?string $rule, mixed $raw, bool $withTime = false): array
    {
        $value = is_string($raw) ? trim($raw) : $raw;
        if ($value === null || $value === '') {
            return [null, null];
        }

        return match ($rule) {
            null => [$raw, null],
            'trim' => [$value, null],
            'yesno' => self::yesno($value),
            'bool01', 'need_flag' => self::enum($value, [0 => false, 1 => true], $rule),
            'sex' => self::enum($value, [0 => null, 1 => 'male', 2 => 'female'], $rule),
            'food_level' => self::enum($value, [1 => 'below', 2 => 'average', 3 => 'above'], $rule),
            'savings' => self::enum($value, [1 => 'spending', 2 => 'not_spending', 3 => 'none'], $rule),
            'car_usage' => self::enum($value, [0 => null, 1 => 'public', 2 => 'private'], $rule),
            'frequency' => self::enum($value, [0 => null, 1 => 'monthly', 2 => 'yearly'], $rule),
            'visit_state' => self::enum($value, [1 => 'scheduled', 2 => 'cancelled', 3 => 'done', 4 => 'cancelled_final'], $rule),
            'device_state' => self::enum($value, [0 => 'none', 1 => 'present', 2 => 'broken'], $rule),
            'device_present' => self::enum($value, [0 => 'none', 1 => 'present'], $rule),
            'active_type' => [$value === 'Active', null],
            'int' => filter_var($value, FILTER_VALIDATE_INT) !== false ? [(int) $value, null] : [null, 'integer_invalid'],
            'year' => self::year($value),
            'date' => self::date((string) $value, $withTime),
            'clock' => ($time = self::clock((string) $value)) === null ? [null, 'clock_invalid'] : [$time, null],
            'money' => self::decimal($value, 15, 2),
            'rate' => self::decimal($value, 14, 4),
            'me_round' => [preg_match('/M\s*&\s*E\s*-\s*(\d+)/i', (string) $value, $m) ? (int) $m[1] : null, null],
            'visit_type_code' => self::enum($value, ['Story' => 'story', 'Video' => 'video', 'M&E' => 'me', 'Follow-up' => 'follow_up', 'Christmas Article' => 'christmas_article', 'Easter Article' => 'easter_article'], $rule),
            'role' => self::enum($value, ['L0_Admin' => 'administrator', 'Admin' => 'administrator', 'Data' => 'data_entry', 'Viewer' => 'viewer'], $rule),
            default => throw new \InvalidArgumentException("Context required for transform {$rule}."),
        };
    }

    /** "HH:MM" (24h) from the desktop's "10:00 AM" or a typed "14:30"; null when the text is not one clock time. */
    public static function clock(?string $text): ?string
    {
        if (! preg_match('/^\s*(\d{1,2}):(\d{2})\s*(am|pm|ص|م)?\s*$/iu', (string) $text, $m)) {
            return null;
        }
        [$hour, $minute, $half] = [(int) $m[1], (int) $m[2], mb_strtolower($m[3] ?? '')];
        if ($minute > 59 || $hour > ($half === '' ? 23 : 12) || ($half !== '' && $hour === 0)) {
            return null;
        }
        if ($half !== '') {
            $hour = $hour % 12 + (in_array($half, ['pm', 'م'], true) ? 12 : 0);
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    private static function enum(mixed $value, array $map, string $rule): array
    {
        $key = (string) $value;

        return array_key_exists($key, $map) ? [$map[$key], null] : [null, $rule.'_invalid'];
    }

    private static function yesno(mixed $value): array
    {
        if ((string) $value === '-1') {
            return [null, null];
        }
        if (is_numeric($value) && (float) $value >= 0) {
            return [(float) $value > 0, null];
        }

        return [null, 'yesno_invalid'];
    }

    private static function year(mixed $value): array
    {
        if ((string) $value === '0') {
            return [null, null];
        }

        return preg_match('/^\d+$/D', (string) $value) && $value >= 1900 && $value <= 2100
            ? [(int) $value, null] : [null, 'year_invalid'];
    }

    private static function date(string $value, bool $withTime): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2})(?:\.\d+)?)?$/D', $value, $m)
            || (int) $m[1] < 1900 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59))) {
            return [null, 'date_invalid'];
        }

        return [substr($value, 0, 10).($withTime ? ' '.(isset($m[4]) ? "$m[4]:$m[5]:$m[6]" : '00:00:00') : ''), null];
    }

    /** Round the source decimal text without converting it through a binary float. */
    public static function decimal(mixed $value, int $precision, int $scale): array
    {
        $text = trim((string) $value);
        if (preg_match('/^([+-]?)(\d+)(?:\.(\d*))?[eE]([+-]?\d+)$/D', $text, $scientific)) {
            $exponent = (int) $scientific[4];
            if (abs($exponent) > 1000) {
                return [null, 'decimal_overflow'];
            }
            $all = $scientific[2].($scientific[3] ?? '');
            $point = strlen($scientific[2]) + $exponent;
            $text = $scientific[1].($point <= 0 ? '0.'.str_repeat('0', -$point).$all
                : ($point >= strlen($all) ? $all.str_repeat('0', $point - strlen($all)) : substr($all, 0, $point).'.'.substr($all, $point)));
        }
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d*))?$/D', $text, $m)) {
            return [null, 'decimal_invalid'];
        }
        $fraction = $m[3] ?? '';
        $digits = ltrim($m[2].substr(str_pad($fraction, $scale, '0'), 0, $scale), '0') ?: '0';
        $rounded = strlen($fraction) > $scale && $fraction[$scale] >= '5';
        if ($rounded) {
            $carry = 1;
            for ($i = strlen($digits) - 1; $i >= 0 && $carry; $i--) {
                $n = (int) $digits[$i] + $carry;
                $digits[$i] = (string) ($n % 10);
                $carry = intdiv($n, 10);
            }
            if ($carry) {
                $digits = '1'.$digits;
            }
        }
        if (strlen($digits) > $precision) {
            return [null, 'decimal_overflow'];
        }
        $digits = str_pad($digits, $scale + 1, '0', STR_PAD_LEFT);
        $result = ($m[1] === '-' && trim($digits, '0') !== '' ? '-' : '').substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
        $changed = trim(substr($fraction, $scale), '0') !== '';

        return [$result, $changed ? 'decimal_rounded' : null];
    }
}
