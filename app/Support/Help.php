<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** The support address (T35) and who has already seen "what's new" (T36). */
final class Help
{
    public static function supportEmail(): ?string
    {
        return filter_var(config('f2f.support_email'), FILTER_VALIDATE_EMAIL) ?: null;
    }

    public static function isNewFor(int $account): bool
    {
        return Cache::get('whats-new:'.$account) !== config('f2f.whats_new_version');
    }

    public static function markSeen(int $account): void
    {
        Cache::forever('whats-new:'.$account, config('f2f.whats_new_version'));
    }
}
