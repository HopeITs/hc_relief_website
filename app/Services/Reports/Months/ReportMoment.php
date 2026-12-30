<?php

declare(strict_types=1);

namespace App\Services\Reports\Months;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The day a report is read as of: today, a chosen day, or a kept month. Its key is what addresses and lists carry. */
final class ReportMoment
{
    private function __construct(public readonly string $key, public readonly string $day, public readonly ?object $month = null) {}

    public static function today(): self
    {
        return new self('today', now()->toDateString());
    }

    /** "today", "2026-10-31" or "m:12"; null when it is none of these, is in the future, or is a month of another center. */
    public static function parse(int $center, string $key): ?self
    {
        if ($key === 'today') {
            return self::today();
        }
        if (preg_match('/\Am:(\d{1,18})\z/', $key, $m) === 1) {
            $month = DB::table('report_months')->where('center_id', $center)->where('id', (int) $m[1])->first();

            return $month === null ? null : new self($key, substr((string) $month->as_of, 0, 10), $month);
        }
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $key, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $key < '2000-01-01' || $key > now()->toDateString()) {
            return null;
        }

        return new self($key, $key);
    }

    public static function monthName(string $month): string
    {
        return Carbon::parse($month.'-01')->locale(app()->getLocale())->translatedFormat('F Y');
    }

    public function label(): string
    {
        return match (true) {
            $this->month !== null => __($this->month->version > 1 ? 'months.kept_version' : 'months.kept_label', ['month' => self::monthName($this->month->month), 'n' => $this->month->version]),
            $this->key === 'today' => __('months.today'),
            default => __('months.as_of', ['day' => $this->day]),
        };
    }
}
