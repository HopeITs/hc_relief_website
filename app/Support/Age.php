<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The one meaning of age (R25, George's answer of 2027-01-01): this year minus the year of birth. The day and the month never count, so
 * nobody grows older, or comes to meet a criterion, in the middle of a year; everyone does on the first of January.
 */
final class Age
{
    public static function in(int $year, ?string $birthDate): ?int
    {
        return $birthDate === null || $birthDate === '' ? null : max(0, $year - (int) substr($birthDate, 0, 4));
    }

    public static function sql(string $birthDate = 'p.birth_date'): string
    {
        return "(YEAR(CURDATE()) - YEAR($birthDate))";
    }
}
