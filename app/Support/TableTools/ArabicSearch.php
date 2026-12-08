<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Arabic letter folding for search (from Micro Projects): أ إ آ ٱ → ا, ة → ه, ى → ي, ؤ → و, ئ → ي, and the tatweel ـ dropped. The typed
 * term and the stored column are folded the same way, so "احمد" finds "أحمد" and "فاطمه" finds "فاطمة". Data is never changed; only the
 * comparison is.
 */
final class ArabicSearch
{
    private const MAP = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي', 'ـ' => ''];

    public static function fold(string $text): string
    {
        return strtr($text, self::MAP);
    }

    /** SQL expression of a (code-written) column or fragment folded like fold(). */
    public static function column(string $sql): Expression
    {
        foreach (self::MAP as $from => $to) {
            $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
        }

        return DB::raw($sql);
    }
}
