<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A family code is stored as it always was (A0001); the letter of its city is shown before it (Aleppo = A, so AA0001). The stored code
 * never changes, so signature lists and loaders keep working. `resolve` accepts either form when someone types or scans a code.
 */
final class FamilyCodes
{
    /** @var array<int, string>|null city id => letter, kept for the request */
    private static ?array $letters = null;

    public static function forget(): void
    {
        self::$letters = null;
    }

    public static function prefix(?int $cityId): string
    {
        self::$letters ??= DataScope::everything(fn () => DB::table('cities')->pluck('code', 'id')->map(fn ($c) => (string) $c)->all());

        return $cityId === null ? '' : (self::$letters[$cityId] ?? '');
    }

    public static function show(?string $code, ?int $cityId): string
    {
        return $code === null ? '' : self::prefix($cityId).$code;
    }

    /** SQL expression of the shown code; needs the cities table joined as `ci` to the family table alias. */
    public static function sql(string $familyAlias): string
    {
        return "CONCAT(COALESCE(ci.code, ''), {$familyAlias}.code)";
    }

    /** The id of the family a typed code means: the stored code first, then the code without its city letter. */
    public static function resolve(int $center, string $input): ?int
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        $found = DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->where('code', $input)->value('id');
        if ($found !== null) {
            return (int) $found;
        }
        foreach (DB::table('cities')->pluck('code') as $letter) {
            if (str_starts_with(strtoupper($input), strtoupper((string) $letter)) && strlen($input) > strlen((string) $letter)) {
                $id = DB::table('families')->where('center_id', $center)->whereNull('deleted_at')->where('code', substr($input, strlen((string) $letter)))->value('id');
                if ($id !== null) {
                    return (int) $id;
                }
            }
        }

        return null;
    }
}
