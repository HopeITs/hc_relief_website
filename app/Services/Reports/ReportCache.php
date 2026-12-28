<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Support\DataScope;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Keeps the numbers of a report screen until something is recorded again. Every change made through the site writes an audit event, so
 * the number of the last one that is not a mere read (sign-in, export, download, print) is the version of the data: a save makes every
 * screen calculate again, and opening or filtering the same report twice costs nothing. The day is part of the key (ages change with
 * it) and nothing is kept longer than TTL, for a change made outside the site. Only the screens use it; exports read the database.
 */
final class ReportCache
{
    private const TTL = 3600;

    /**
     * @param  array<mixed>  $key  everything the numbers depend on; the caller checks access before asking
     * @return array{data: mixed, at: string} at: when the numbers were calculated (H:i)
     */
    public static function remember(array $key, Closure $calculate): array
    {
        // Kept as text and restored here: the cache itself refuses objects (cache.serializable_classes), and a report is made of rows.
        $text = Cache::remember(self::key($key), self::TTL, fn () => serialize(['data' => $calculate(), 'at' => now()->format('H:i')]));

        return unserialize($text, ['allowed_classes' => [stdClass::class, Collection::class]]);
    }

    /** @param  array<mixed>  $key */
    public static function forget(array $key): void
    {
        Cache::forget(self::key($key));
    }

    /** @param  array<mixed>  $key */
    private static function key(array $key): string
    {
        $version = DB::table('account_audit_events')->where('outcome', 'succeeded')
            ->where('event_type', 'not like', 'login.%')->where('event_type', 'not like', 'logout.%')->where('event_type', 'not like', 'exports.%')
            ->whereNotIn('event_type', ['attachments.downloaded', 'payouts.printed', 'payouts.signature_viewed'])
            ->orderByDesc('id')->value('id');

        return 'report-text:'.sha1(serialize([$key, DataScope::signature(), app()->getLocale(), now()->toDateString(), (int) $version]));
    }
}
