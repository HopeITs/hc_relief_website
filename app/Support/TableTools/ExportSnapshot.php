<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Hands a list's state (search text, filters, sort, columns) to the export route without putting it in an address: it is kept on the
 * server for five minutes under a single-use token bound to the account and the list. Search text may hold a name or a national number,
 * so it never appears in a URL, a history entry or an access log. The export route still checks every permission itself.
 */
final class ExportSnapshot
{
    public const PARAMETER = 'snapshot';

    public const MINUTES = 5;

    /** @param  array<string, mixed>  $state */
    public static function put(int $account, string $list, array $state): string
    {
        $token = Str::random(40);
        Cache::put('table-export:'.$token, ['account' => $account, 'list' => $list, 'state' => $state], now()->addMinutes(self::MINUTES));

        return $token;
    }

    /**
     * The state held under the request's token. A missing, used, expired or foreign token is refused with 404.
     *
     * @return array<string, mixed>
     */
    public static function pull(Request $request, string $list): array
    {
        $token = $request->query(self::PARAMETER);
        abort_unless(is_string($token) && preg_match('/\A[A-Za-z0-9]{40}\z/', $token) === 1, 404);
        $held = Cache::pull('table-export:'.$token);
        abort_unless(is_array($held) && $held['list'] === $list && $held['account'] === (int) $request->user()?->getKey(), 404);

        return is_array($held['state']) ? $held['state'] : [];
    }
}
