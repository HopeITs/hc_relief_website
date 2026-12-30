<?php

namespace App\Services\Entry;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Support\FamilyCodes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What an account typed and has not saved yet. A draft lives in the cache for seven days; beside the drafts there is a short list of
 * where they are (never what is in them), so the desk can lead back to them.
 */
final class Drafts
{
    public const DAYS = 7;

    public function __construct(private AccountAccess $access) {}

    private static function index(int $account): string
    {
        return 'drafts-of:'.$account;
    }

    /** @param array{kind: string, center: int, family?: ?int, visit?: ?int, person?: ?int} $where */
    public static function put(int $account, string $key, array $draft, array $where): void
    {
        $until = now()->addDays(self::DAYS);
        Cache::put($key, $draft, $until);
        Cache::put(self::index($account), [$key => $where + ['at' => $draft['at']]] + (array) Cache::get(self::index($account), []), $until);
    }

    public static function forget(int $account, string $key): void
    {
        Cache::forget($key);
        $all = (array) Cache::get(self::index($account), []);
        if (isset($all[$key])) {
            unset($all[$key]);
            Cache::put(self::index($account), $all, now()->addDays(self::DAYS));
        }
    }

    /** The drafts of this account in the center that it may still open, newest first. @return list<array{kind: string, code: ?string, at: string, url: string}> */
    public function of(Account $actor, int $center): array
    {
        $can = fn (string $c) => $this->access->check($actor, $center, $c);
        $at = ['locale' => app()->getLocale(), 'center' => $center];
        $out = [];
        foreach ((array) Cache::get(self::index((int) $actor->id), []) as $key => $d) {
            if ((int) $d['center'] !== $center || ! Cache::has($key)) {
                continue;
            }
            if ($d['kind'] === 'entry' && ($d['family'] ?? null) === null) {
                if ($can('families.manage')) {
                    $out[] = ['kind' => 'new', 'code' => null, 'at' => $d['at'], 'url' => route('families.create', ['locale' => $at['locale']])];
                }

                continue;
            }
            if (! $can('visits.manage') && ! ($d['kind'] === 'entry' && $can('people.manage'))) {
                continue;
            }
            $row = $d['kind'] === 'entry'
                ? DB::table('families as f')->where('f.id', $d['family'])->where('f.center_id', $center)->whereNull('f.deleted_at')->first(['f.code', 'f.city_id'])
                : DB::table('visits as v')->join('families as f', 'f.id', '=', 'v.family_id')->where('v.id', $d['visit'])->where('v.center_id', $center)
                    ->whereNull('v.deleted_at')->whereNull('f.deleted_at')->first(['f.code', 'f.city_id']);
            if ($row !== null) {
                $out[] = ['kind' => $d['kind'], 'code' => FamilyCodes::show($row->code, $row->city_id === null ? null : (int) $row->city_id), 'at' => $d['at'],
                    'url' => $d['kind'] === 'entry' ? route('entry.family', $at + ['family' => $d['family']]) : route('visits.show', $at + ['visit' => $d['visit']])];
            }
        }
        usort($out, fn ($a, $b) => $b['at'] <=> $a['at']);

        return $out;
    }
}
