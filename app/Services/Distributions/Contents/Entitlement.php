<?php

namespace App\Services\Distributions\Contents;

/**
 * Schema v9: what a family gets from an in-kind distribution. A rule belongs to a basket (its lines hold the quantity
 * inside one basket) or to a single item, and gives a number for a family of N members:
 * - per_family: the quantity itself;
 * - per_member: the quantity times N;
 * - tiers: the quantity of the last tier that starts at or below N (the first tier starts at 1, the last is open-ended).
 * Pure functions: the lists freeze what `lines()` returns.
 */
final class Entitlement
{
    public const BASES = ['per_family', 'per_member', 'tiers'];

    public const MAX_TIERS = 20;

    /** @param array<string, mixed>|string|null $rule */
    public static function tiers(array|string|null $rule): array
    {
        $rule = is_string($rule) ? json_decode($rule, true) : $rule;

        return array_values(is_array($rule['tiers'] ?? null) ? $rule['tiers'] : []);
    }

    /** The number a family of `$members` gets: baskets of a kit, or the quantity of a single item. */
    public static function amount(string $basis, mixed $quantity, array|string|null $rule, int $members): float
    {
        if ($basis === 'per_member') {
            return round((float) $quantity * $members, 2);
        }
        if ($basis !== 'tiers') {
            return (float) $quantity;
        }
        $amount = 0.0;
        foreach (self::tiers($rule) as $tier) {
            if ($members >= (int) $tier['from']) {
                $amount = (float) $tier['qty'];
            }
        }

        return $amount;
    }

    /**
     * The lines of a family: single items first, then each basket's items times the number of baskets. A line or basket
     * that comes to nothing is left out. `item_name`, `unit` and `total` are what reports add up.
     *
     * @param  iterable<object>  $items  distribution_items rows (with `category`), loose and in baskets
     * @param  iterable<object>  $kits  distribution_kits rows
     * @return list<array<string, mixed>>
     */
    public static function lines(iterable $items, iterable $kits, int $members): array
    {
        $items = collect($items);
        $lines = [];
        $add = function (object $item, string $basis, float $total, array $extra = []) use (&$lines) {
            if ($total > 0) {
                $lines[] = ['item_name' => $item->item_name, 'unit' => $item->unit, 'quantity' => self::decimal($item->quantity), 'basis' => $basis,
                    'total' => self::decimal($total), 'category' => $item->category ?? null] + $extra;
            }
        };
        foreach ($items->filter(fn ($i) => ($i->distribution_kit_id ?? null) === null) as $item) {
            $add($item, $item->basis, self::amount($item->basis, $item->quantity, $item->rule ?? null, $members));
        }
        foreach ($kits as $kit) {
            $count = self::amount($kit->basis, $kit->quantity, $kit->rule ?? null, $members);
            foreach ($items->filter(fn ($i) => (int) ($i->distribution_kit_id ?? 0) === (int) $kit->id) as $item) {
                $add($item, $kit->basis, round((float) $item->quantity * $count, 2), ['kit' => $kit->name, 'kits' => self::decimal($count)]);
            }
        }

        return $lines;
    }

    /**
     * Lines of a row grouped for display: single items (kit null), then one group per basket.
     *
     * @return list<array{kit: ?string, count: ?string, lines: list<array<string, mixed>>}>
     */
    public static function groups(array $lines): array
    {
        $groups = [];
        foreach ($lines as $line) {
            $kit = $line['kit'] ?? null;
            $groups[$kit ?? ''] ??= ['kit' => $kit, 'count' => isset($line['kits']) ? self::trim($line['kits']) : null, 'lines' => []];
            $groups[$kit ?? '']['lines'][] = $line;
        }

        return array_values($groups);
    }

    /** One text cell for exports: "Food basket × 2 (rice: 10 kg, oil: 2 l); soap: 3 pieces". */
    public static function text(array $lines): string
    {
        return collect(self::groups($lines))->map(function (array $group) {
            $items = collect($group['lines'])->map(fn ($l) => $l['item_name'].': '.self::trim($l['total']).' '.$l['unit']);

            return $group['kit'] === null ? $items->implode('; ') : $group['kit'].' × '.$group['count'].' ('.$items->implode('; ').')';
        })->implode('; ');
    }

    public static function decimal(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** "10.00" → "10", "1.50" → "1.5". */
    public static function trim(mixed $value): string
    {
        $value = (string) $value;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
