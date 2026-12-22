<?php

declare(strict_types=1);

namespace App\Support\Filters;

use App\Support\TableTools\ArabicSearch;
use Illuminate\Support\Carbon;

/**
 * "Smart search": a sentence in Arabic or English becomes filter choices. It runs here, by matching the words against the names of the
 * choices the screen already offers — nothing is sent anywhere, and it can only ever pick what the account could pick by hand.
 *
 * A field is ['model' => property path, 'label' => string, 'options' => value => label] and optionally
 *   single: one value, not a list; words: value => other ways to say it; yesno: the field's name alone means yes, "بدون <name>" means no;
 *   ages: true when option values are "from-to", or value => [from, to], so "فوق 60" and "تحت 18" work; range: a from/to date filter; bound: 'from'|'to', a year number.
 */
final class FilterAsk
{
    private const STOP = 'اعرض اظهر هات اريد بدي ابحث عن لي من في على الى مع و او يا الذين التي الذي اللي كل جميع فقط حسب عبر ضمن لديهم عندهم لديها هم هي هو ما ان تقرير التقرير قائمه القائمه جدول عائلات عائله افراد فرد اشخاص شخص سجلات السنه سنه عام العام اعمارهم عمرهم العمر توزيع show me all the of in on at with and or list report only by for who are is that from to year يلي هاد هدول عندها عنده عندن اعطيني عطيني شوف فرجيني ورجيني العيل عيل عيلة عائلة يوجد فيها فيهم كلها كلهم give find families family';

    /** A sentence about the list itself, not a name being looked up. */
    private const SENTENCE = 'عائلات العيل عيل افراد اشخاص families people';

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array{set: array<string, mixed>, unknown: list<string>, sentence: bool} set: model => value
     */
    public static function parse(string $text, array $fields): array
    {
        [$tokens, $original] = self::tokens($text);
        $used = array_fill(0, count($tokens), false);
        $set = [];
        $add = function (array $field, mixed $value) use (&$set) {
            $model = $field['model'];
            if ($field['single'] ?? false) {
                $set[$model] ??= (string) $value;
            } elseif (! in_array((string) $value, $set[$model] ?? [], true)) {
                $set[$model][] = (string) $value;
            }
        };

        self::dates($fields, $tokens, $used, $set);
        self::ages($fields, $tokens, $used, $add);
        self::bounds($fields, $tokens, $used, $set);

        $phrases = [];
        foreach (array_values($fields) as $order => $field) {
            if ($field['range'] ?? false) {
                continue;
            }
            $name = self::tokens((string) $field['label'])[0];
            if ($field['yesno'] ?? false) {
                foreach (['yes' => [''], 'no' => ['غير', 'بدون', 'ليس', 'لا', 'not', 'no']] as $value => $prefixes) {
                    foreach ($prefixes as $prefix) {
                        $phrases[] = [array_values(array_filter([$prefix, ...$name])), $field, $value, $order, $name];
                    }
                }

                continue;
            }
            foreach ($field['options'] as $value => $label) {
                $label = (string) preg_replace('/\([^)]*\)/u', ' ', (string) $label);
                foreach ([$label, ...explode(' — ', $label), ...($field['words'][$value] ?? [])] as $say) {
                    $words = self::tokens((string) $say)[0];
                    if ($words !== [] && mb_strlen(implode('', $words)) > 1) {
                        $phrases[] = [$words, $field, $value, $order, $name];
                    }
                }
            }
        }
        // the longest wording wins ("غير فعالة" before "فعالة"); between equal wordings, the field whose name was also typed
        $named = fn (array $name) => $name !== [] && self::find($tokens, $name, array_fill(0, count($tokens), false)) !== null ? 0 : 1;
        usort($phrases, fn ($a, $b) => [count($b[0]), $named($a[4]), $a[3]] <=> [count($a[0]), $named($b[4]), $b[3]]);
        $taken = [];
        foreach ($phrases as [$words, $field, $value]) {
            $said = implode(' ', array_map(self::stem(...), $words));
            // one wording picks one field only, but may pick several values of that field
            if (isset($taken[$said]) && $taken[$said] !== $field['model']) {
                continue;
            }
            $at = self::find($tokens, $words, isset($taken[$said]) ? array_fill(0, count($tokens), false) : $used);
            if ($at === null) {
                continue;
            }
            $taken[$said] = $field['model'];
            for ($i = $at; $i < $at + count($words); $i++) {
                $used[$i] = true;
            }
            $add($field, $value);
        }

        $stop = array_flip(array_map(self::stem(...), self::tokens(self::STOP)[0]));
        $about = array_map(self::stem(...), self::tokens(self::SENTENCE)[0]);
        $sentence = array_intersect(array_map(self::stem(...), $tokens), $about) !== [];
        // part of a choice's name ("الأرمن" for both Armenian churches), only inside a sentence: a lone surname stays a search
        if ($sentence || $set !== []) {
            foreach ($tokens as $i => $token) {
                if ($used[$i] || isset($stop[self::stem($token)]) || mb_strlen(self::stem($token)) < 3 || ctype_digit($token)) {
                    continue;
                }
                $hits = [];
                foreach ($fields as $key => $field) {
                    if (array_filter([$field['range'] ?? false, $field['yesno'] ?? false, $field['ages'] ?? false, isset($field['bound']), $field['single'] ?? false])) {
                        continue;
                    }
                    foreach ($field['options'] as $value => $label) {
                        foreach (self::tokens((string) $label)[0] as $word) {
                            if (self::same($token, $word)) {
                                $hits[$key][] = $value;
                                break;
                            }
                        }
                    }
                }
                // a word found in two different filters says nothing for sure
                if (count($hits) === 1) {
                    $key = array_key_first($hits);
                    foreach ($hits[$key] as $value) {
                        $add($fields[$key], $value);
                    }
                    $used[$i] = true;
                }
            }
        }

        // the name of a field that took a value is not left over
        foreach ($fields as $field) {
            if (isset($set[$field['model']])) {
                $name = self::tokens((string) $field['label'])[0];
                if ($name !== [] && ($at = self::find($tokens, $name, $used)) !== null) {
                    for ($i = $at; $i < $at + count($name); $i++) {
                        $used[$i] = true;
                    }
                }
            }
        }

        $unknown = [];
        foreach ($tokens as $i => $token) {
            if (! $used[$i] && ! isset($stop[self::stem($token)])) {
                $unknown[] = $original[$i];
            }
        }

        return ['set' => $set, 'unknown' => $unknown, 'sentence' => $sentence];
    }

    /** @return array{0: list<string>, 1: list<string>} folded words to compare, and the same words as typed */
    private static function tokens(string $text): array
    {
        $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '+' => ' فوق ']);
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text);
        $year = (int) now()->year;
        $text = (string) preg_replace(['/(هذه السنة|هذه السنه|هذا العام|this year)/u', '/(السنة الماضية|السنه الماضيه|العام الماضي|last year)/u'], [" $year ", ' '.($year - 1).' '], $text);
        $original = preg_split('/[^\p{L}\p{N}\-\/]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [array_map(fn ($w) => mb_strtolower(ArabicSearch::fold($w)), $original), $original];
    }

    private static function stem(string $word): string
    {
        foreach (['وال', 'بال', 'فال', 'كال', 'ولل', 'لل', 'ال'] as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) > 1) {
                return mb_substr($word, mb_strlen($prefix));
            }
        }

        return $word;
    }

    private static function same(string $typed, string $wanted): bool
    {
        $wanted = self::stem($wanted);
        if (self::stem($typed) === $wanted) {
            return true;
        }

        // "والذكور", "بالكنيسة", "وذكور": one joined letter before the word
        return mb_strlen($typed) > 3 && in_array(mb_substr($typed, 0, 1), ['و', 'ب', 'ل'], true) && self::stem(mb_substr($typed, 1)) === $wanted;
    }

    /** @return ?int where the words stand, in a row and not used yet */
    private static function find(array $tokens, array $words, array $used): ?int
    {
        for ($at = 0; $at + count($words) <= count($tokens); $at++) {
            foreach ($words as $i => $word) {
                if ($used[$at + $i] || ! self::same($tokens[$at + $i], $word)) {
                    continue 2;
                }
            }

            return $at;
        }

        return null;
    }

    private static function dates(array $fields, array $tokens, array &$used, array &$set): void
    {
        $ranges = array_values(array_filter($fields, fn ($f) => $f['range'] ?? false));
        if ($ranges === []) {
            return;
        }
        // the field named in the sentence, else the first
        $field = $ranges[0];
        foreach ($ranges as $candidate) {
            if (self::find($tokens, self::tokens((string) $candidate['label'])[0], $used) !== null) {
                $field = $candidate;
            }
        }
        $range = ['from' => '', 'to' => ''];
        foreach ($tokens as $i => $token) {
            if (preg_match('/\A(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})\z/', $token, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $end = $i > 0 && in_array($tokens[$i - 1], ['الي', 'حتي', 'لغايه', 'قبل', 'to', 'until', 'before'], true) ? 'to' : ($range['from'] === '' ? 'from' : 'to');
                $range[$end] = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
                $used[$i] = true;
                $i > 0 && $used[$i - 1] = true;
            }
        }
        foreach ([[['هذا', 'الشهر'], fn () => now()->startOfMonth()], [['this', 'month'], fn () => now()->startOfMonth()]] as [$words, $start]) {
            if (($at = self::find($tokens, $words, $used)) !== null) {
                $from = $start();
                $range = ['from' => $from->toDateString(), 'to' => Carbon::parse($from)->endOfMonth()->toDateString()];
                $used[$at] = $used[$at + 1] = true;
            }
        }
        $yearField = array_filter($fields, fn ($f) => ! ($f['range'] ?? false) && preg_grep('/\A\d{4}\z/', array_map('strval', array_keys($f['options'] ?? []))) !== []);
        if ($range === ['from' => '', 'to' => ''] && $yearField === []) {
            foreach ($tokens as $i => $token) {
                if (! $used[$i] && preg_match('/\A(19|20)\d{2}\z/', $token)) {
                    $range = ['from' => "$token-01-01", 'to' => "$token-12-31"];
                    $used[$i] = true;
                    break;
                }
            }
        }
        if ($range !== ['from' => '', 'to' => '']) {
            $set[$field['model']] = $range;
        }
    }

    private static function ages(array $fields, array $tokens, array &$used, \Closure $add): void
    {
        $field = current(array_filter($fields, fn ($f) => $f['ages'] ?? false));
        if ($field === false) {
            return;
        }
        foreach ($tokens as $i => $token) {
            if (! ctype_digit($token) || (int) $token > 130 || $i === 0) {
                continue;
            }
            $before = self::stem($tokens[$i - 1]);
            $two = $i > 1 ? self::stem($tokens[$i - 2]) : '';
            $over = in_array($before, ['فوق', 'over', 'above'], true) || ($before === 'من' && in_array($two, ['اكبر', 'اكثر'], true));
            $under = in_array($before, ['تحت', 'دون', 'under', 'below'], true) || ($before === 'من' && in_array($two, ['اصغر', 'اقل'], true));
            if (! $over && ! $under) {
                continue;
            }
            foreach (array_keys($field['options']) as $value) {
                // the limits are given by value, or the value itself is "from-to"
                [$from, $to] = is_array($field['ages']) ? $field['ages'][$value] : array_pad(array_map('intval', explode('-', (string) $value)), 2, 130);
                if (($over && $from >= (int) $token) || ($under && $to <= (int) $token)) {
                    $add($field, $value);
                }
            }
            $used[$i] = $used[$i - 1] = true;
            $before === 'من' && $used[$i - 2] = true;
        }
    }

    private static function bounds(array $fields, array $tokens, array &$used, array &$set): void
    {
        $ends = [];
        foreach ($fields as $field) {
            isset($field['bound']) && $ends[$field['bound']] = $field['model'];
        }
        if ($ends === []) {
            return;
        }
        foreach ($tokens as $i => $token) {
            if (! preg_match('/\A(19|20)\d{2}\z/', $token) || $used[$i]) {
                continue;
            }
            $before = $i > 0 ? $tokens[$i - 1] : '';
            $end = match (true) {
                in_array($before, ['من', 'منذ', 'بعد', 'from', 'since', 'after'], true) => 'from',
                in_array($before, ['الي', 'حتي', 'قبل', 'to', 'until', 'before'], true) => 'to',
                default => null,
            };
            if ($end !== null && isset($ends[$end])) {
                $set[$ends[$end]] = $token;
                $used[$i] = $used[$i - 1] = true;
            } elseif (count($ends) === 2) {
                $set[$ends['from']] = $set[$ends['to']] = $token;
                $used[$i] = true;
            }
        }
    }
}
