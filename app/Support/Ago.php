<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** A past date in words: "3 weeks ago". A date that has not come yet (a typing mistake in old records) stays a date. */
final class Ago
{
    public static function words(?string $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }
        $then = Carbon::parse(substr($date, 0, 10));
        $days = (int) $then->diffInDays(today());
        if ($days < 0) {
            return $then->format('Y-m-d');
        }
        $months = (int) $then->diffInMonths(today());
        [$unit, $n] = match (true) {
            $days < 14 => ['days', $days],
            $months < 1 => ['weeks', intdiv($days, 7)],
            $months < 24 => ['months', $months],
            default => ['years', intdiv($months, 12)],
        };

        return trans_choice('ago.'.$unit, $n, ['count' => $n]);
    }

    /** More than this many months since $date. */
    public static function olderThan(?string $date, int $months): bool
    {
        return $date !== null && $date !== '' && Carbon::parse(substr($date, 0, 10))->lt(today()->subMonthsNoOverflow($months));
    }
}
