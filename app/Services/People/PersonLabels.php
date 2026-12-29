<?php

namespace App\Services\People;

use Illuminate\Support\Carbon;

/**
 * Display rules carried over from the desktop and the team's change list (owner, 2026-12-08):
 * - a person status named "N/A" reads «رب الأسرة» / "Head of family" (desktop v1.4.38 CASE WHEN personstate.name = 'N/A');
 * - motor, visual and hearing disabilities show the described degrees, and cancer shows "under treatment / recovered".
 */
final class PersonLabels
{
    public const SEVERITIES = ['mild', 'moderate', 'severe', 'complete'];

    public static function name(?string $ar, ?string $en): ?string
    {
        $value = app()->getLocale() === 'en' && $en !== null && $en !== '' ? $en : $ar;

        return $value === '' ? null : $value;
    }

    public static function status(?string $ar, ?string $en): ?string
    {
        if ($ar === null && $en === null) {
            return null;
        }
        if (strcasecmp(trim((string) $ar), 'N/A') === 0 || ($ar === null && strcasecmp(trim((string) $en), 'N/A') === 0)) {
            return __('people.head_of_family');
        }

        return self::name($ar, $en);
    }

    public static function fullName(object $person, bool $english = false): string
    {
        $parts = $english ? [$person->first_name_en ?? null, $person->father_name_en ?? null, $person->last_name_en ?? null]
            : [$person->first_name ?? null, $person->father_name ?? null, $person->last_name ?? null];

        return trim(implode(' ', array_filter($parts, fn ($part) => $part !== null && $part !== '')));
    }

    /** The words of one disease's degree on its scale; null when the disease has no degree or none was recorded. */
    public static function severity(?string $scale, ?string $severity, ?bool $recovered): ?string
    {
        if ($scale === 'cancer') {
            return $recovered === null ? null : __('people.cancer.'.($recovered ? 'recovered' : 'treatment'));
        }
        if ($severity === null || ! in_array($severity, self::SEVERITIES, true)) {
            return null;
        }
        $degree = __('people.severity.'.$severity);
        if (in_array($scale, ['motor', 'visual', 'hearing'], true)) {
            $degree .= ' ('.__('people.severity_'.$scale.'.'.$severity).')';
        }

        return $degree;
    }

    /** The first of January is how the old program kept a year without a day, so the file shows the year alone. */
    public static function birth(?string $date): string
    {
        return $date === null ? '—' : (substr($date, 5, 5) === '01-01' ? __('record.year_only', ['year' => substr($date, 0, 4)]) : substr($date, 0, 10));
    }

    public static function age(?string $birthDate): ?int
    {
        return $birthDate === null ? null : Carbon::parse($birthDate)->age;
    }
}
