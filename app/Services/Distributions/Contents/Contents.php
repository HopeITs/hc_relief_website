<?php

namespace App\Services\Distributions\Contents;

use App\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Schema v9: the contents of one in-kind distribution (baskets and single items with their rules): reading them, checking
 * what the form sent, and writing the difference. DistributionSetup decides who may and whether they are locked.
 */
final class Contents
{
    public const MAX_ITEMS = 40;

    public const MAX_KITS = 10;

    public function __construct(private Catalogue $catalogue) {}

    /** @return array{items: Collection, kits: Collection} live rows, items with their category's name */
    public function of(int $distribution): array
    {
        $items = DB::table('distribution_items as di')->leftJoin('item_categories as c', 'c.id', '=', 'di.category_id')
            ->where('di.distribution_id', $distribution)->whereNull('di.deleted_at')->orderBy('di.id')
            ->get(['di.id', 'di.item_name', 'di.unit', 'di.quantity', 'di.basis', 'di.rule', 'di.distribution_kit_id', 'di.category_id', 'c.name_ar as category']);
        $kits = DB::table('distribution_kits')->where('distribution_id', $distribution)->whereNull('deleted_at')->orderBy('id')->get(['id', 'kit_id', 'name', 'quantity', 'basis', 'rule']);

        return ['items' => $items, 'kits' => $kits];
    }

    /**
     * The rows the form sent, cleaned and keyed by existing id (int) or "new-N". Errors are keyed like the form fields.
     *
     * @return array{items: array<int|string, array<string, mixed>>, kits: array<int|string, array<string, mixed>>}
     */
    public function check(array $items, array $kits, string $kind, array &$errors): array
    {
        $filled = fn ($r) => is_array($r) && (filled($r['item_name'] ?? null) || filled($r['unit'] ?? null) || filled($r['quantity'] ?? null));
        if ($kind === 'cash') {
            if (collect($items)->contains($filled) || $kits !== []) {
                $errors['items'] = __('distributions.errors.items_on_cash');
            }

            return ['items' => [], 'kits' => []];
        }
        if (count($kits) > self::MAX_KITS) {
            $errors['items'] = __('distributions.errors.too_many_kits', ['max' => self::MAX_KITS]);

            return ['items' => [], 'kits' => []];
        }
        $out = ['items' => $this->lines($items, 'items', true, $errors), 'kits' => []];
        $names = [];
        foreach (array_values($kits) as $i => $kit) {
            $path = "kits.$i";
            $kit = is_array($kit) ? $kit : [];
            $name = self::text($kit['name'] ?? '');
            if ($name === '' || mb_strlen($name) > 100) {
                $errors["$path.name"] = __('distributions.errors.kit_name');
            } elseif (isset($names[mb_strtolower($name)])) {
                $errors["$path.name"] = __('distributions.errors.kit_duplicate');
            }
            $names[mb_strtolower($name)] = true;
            [$basis, $quantity, $rule] = $this->rule($kit, $path, true, $errors);
            $lines = $this->lines(is_array($kit['lines'] ?? null) ? $kit['lines'] : [], "$path.lines", false, $errors);
            if ($lines === []) {
                $errors["$path.name"] ??= __('distributions.errors.kit_empty');
            }
            $id = is_numeric($kit['id'] ?? null) ? (int) $kit['id'] : null;
            $key = $id !== null && ! isset($out['kits'][$id]) ? $id : "new-$i";
            $out['kits'][$key] = ['name' => $name, 'basis' => $basis, 'quantity' => $quantity, 'rule' => $rule, 'lines' => $lines,
                'kit_id' => is_numeric($kit['kit_id'] ?? null) ? (int) $kit['kit_id'] : null];
        }
        if ($out['items'] === [] && $out['kits'] === [] && ! $errors) {
            $errors['items'] = __('distributions.errors.items_required');
        }

        return $out;
    }

    /** Single items carry their own rule; the lines of a basket only the quantity inside one basket. */
    private function lines(array $rows, string $path, bool $ruled, array &$errors): array
    {
        if (count($rows) > self::MAX_ITEMS) {
            $errors['items'] = __('distributions.errors.too_many_items', ['max' => self::MAX_ITEMS]);

            return [];
        }
        $out = [];
        $seen = [];
        foreach (array_values($rows) as $i => $row) {
            $row = is_array($row) ? $row : [];
            if (! (filled($row['item_name'] ?? null) || filled($row['unit'] ?? null) || filled($row['quantity'] ?? null))) {
                continue; // an untouched blank row
            }
            $name = self::text($row['item_name'] ?? '');
            $unit = self::text($row['unit'] ?? '');
            if ($name === '' || mb_strlen($name) > 150) {
                $errors["$path.$i.item_name"] = __('distributions.errors.item_name');
            } elseif (isset($seen[mb_strtolower($name.'|'.$unit)])) {
                $errors["$path.$i.item_name"] = __('distributions.errors.item_duplicate');
            }
            $seen[mb_strtolower($name.'|'.$unit)] = true;
            if ($unit === '' || mb_strlen($unit) > 40) {
                $errors["$path.$i.unit"] = __('distributions.errors.item_unit');
            }
            if ($ruled) {
                [$basis, $quantity, $rule] = $this->rule($row, "$path.$i", false, $errors);
            } else {
                [$basis, $quantity, $rule] = ['per_family', self::number($row['quantity'] ?? null), null];
                if ($quantity === null || (float) $quantity <= 0) {
                    $errors["$path.$i.quantity"] = __('distributions.errors.item_quantity');
                }
            }
            $category = filled($row['category_id'] ?? null) ? (int) $row['category_id'] : null;
            if ($category !== null && ! DB::table('item_categories')->where('id', $category)->exists()) {
                $errors["$path.$i.category_id"] = __('catalogue.errors.category');
            }
            $id = is_numeric($row['id'] ?? null) ? (int) $row['id'] : null;
            $key = $id !== null && ! isset($out[$id]) ? $id : "new-$i";
            $out[$key] = ['item_name' => $name, 'unit' => $unit, 'quantity' => $quantity, 'basis' => $basis, 'rule' => $rule, 'category_id' => $category];
        }

        return $out;
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string} basis, quantity, rule as stored JSON. With tiers the quantity column
     *                                                   is not used and holds 1.
     */
    private function rule(array $row, string $path, bool $whole, array &$errors): array
    {
        $basis = $row['basis'] ?? null;
        if (! in_array($basis, Entitlement::BASES, true)) {
            $errors["$path.basis"] = __('distributions.errors.item_basis');

            return [null, null, null];
        }
        if ($basis !== 'tiers') {
            $quantity = self::number($row['quantity'] ?? null);
            if ($quantity === null || (float) $quantity <= 0 || ($whole && (float) $quantity != (int) $quantity)) {
                $errors["$path.quantity"] = __($whole ? 'distributions.errors.kit_quantity' : 'distributions.errors.item_quantity');
            }

            return [$basis, $quantity, null];
        }
        $rows = is_array($row['tiers'] ?? null) ? array_values($row['tiers']) : [];
        $tiers = [];
        $last = 0;
        $any = false;
        foreach ($rows as $n => $tier) {
            $from = $n === 0 ? 1 : (is_numeric($tier['from'] ?? null) && (float) $tier['from'] == (int) $tier['from'] ? (int) $tier['from'] : 0);
            $quantity = self::number($tier['qty'] ?? null);
            if ($from <= $last || $from > 999 || $quantity === null || ($whole && (float) $quantity != (int) $quantity)) {
                $errors["$path.tiers"] = __('distributions.errors.tiers');
                break;
            }
            $last = $from;
            $any = $any || (float) $quantity > 0;
            $tiers[] = ['from' => $from, 'qty' => $quantity];
        }
        if (! isset($errors["$path.tiers"]) && (! $any || count($rows) > Entitlement::MAX_TIERS)) {
            $errors["$path.tiers"] = __('distributions.errors.tiers');
        }

        return [$basis, '1.00', json_encode(['tiers' => $tiers])];
    }

    /**
     * Readable before and after of everything that differs, for the audit trail and for the lock: empty when nothing changed.
     *
     * @param  array{items: Collection, kits: Collection}  $old
     * @return list<array<string, mixed>>
     */
    public function changes(array $old, array $new): array
    {
        $categories = $this->catalogue->categories()->pluck('name_ar', 'id');
        $describe = function (array|object $r, bool $line) use ($categories) {
            $r = (array) $r;
            $how = $r['basis'] === 'tiers'
                ? collect(Entitlement::tiers($r['rule']))->map(fn ($t) => $t['from'].'+:'.Entitlement::trim($t['qty']))->implode(' ')
                : $r['quantity'].' / '.$r['basis'];

            return $line ? trim(($r['unit'] ?? '').' '.$how.' '.($categories[$r['category_id'] ?? 0] ?? '')) : $how;
        };
        $map = function (iterable $items, iterable $kits, bool $stored) use ($describe) {
            $out = [];
            $kits = collect($kits);
            foreach ($kits as $key => $kit) {
                $kit = (array) $kit;
                $out['kit.'.$kit['name']] = $describe($kit, false);
                foreach ($stored ? [] : $kit['lines'] as $line) {
                    $out['item.'.$kit['name'].'/'.$line['item_name']] = $describe(array_merge($line, ['basis' => 'per_family']), true);
                }
            }
            foreach ($items as $item) {
                $item = (array) $item;
                $basket = $stored && $item['distribution_kit_id'] !== null ? $kits->firstWhere('id', $item['distribution_kit_id'])?->name : null;
                $out['item.'.($basket === null ? '' : $basket.'/').$item['item_name']] = $describe($item, true);
            }

            return $out;
        };
        $before = $map($old['items'], $old['kits'], true);
        $after = $map($new['items'], $new['kits'], false);
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changes[] = ['field' => $field, 'before' => $before[$field] ?? null, 'after' => $after[$field] ?? null];
            }
        }

        return $changes;
    }

    /** A row sent without a category keeps the one it has; only a brand-new one takes the catalogue's. */
    public function keepCategories(array $old, array &$new): void
    {
        $known = $old['items']->pluck('category_id', 'id');
        $keep = function (array &$rows) use ($known) {
            foreach ($rows as $key => &$row) {
                if (is_int($key)) {
                    $row['category_id'] ??= $known->get($key) === null ? null : (int) $known->get($key);
                }
            }
        };
        $keep($new['items']);
        foreach ($new['kits'] as &$kit) {
            $keep($kit['lines']);
        }
    }

    /** Writes what check() returned over what is stored. Must run inside a transaction. */
    public function write(Account $actor, int $center, int $distribution, array $new): void
    {
        $old = $this->of($distribution);
        $stamp = fn () => ['updated_at' => now(), 'updated_by' => $actor->id];
        $create = fn () => ['center_id' => $center, 'distribution_id' => $distribution, 'created_at' => now(), 'created_by' => $actor->id];
        $keptItems = [];
        $keptKits = [];
        $item = function (int|string $key, array $line, ?int $kit) use ($actor, $center, $old, $stamp, $create, &$keptItems) {
            $row = is_int($key) ? $old['items']->firstWhere('id', $key) : null;
            $match = $this->catalogue->match($actor, $center, $line['item_name'], $line['unit'], $line['category_id']);
            $line = ['catalog_item_id' => $match->id, 'category_id' => $line['category_id'] ?? $match->category_id, 'distribution_kit_id' => $kit] + $line;
            if ($row === null) {
                DB::table('distribution_items')->insert($line + $stamp() + $create());

                return;
            }
            $keptItems[] = $row->id;
            $same = collect(['item_name', 'unit', 'quantity', 'basis', 'category_id', 'distribution_kit_id'])->every(fn ($c) => (string) $row->{$c} === (string) $line[$c])
                && Entitlement::tiers($row->rule) == Entitlement::tiers($line['rule']);
            if (! $same) {
                DB::table('distribution_items')->where('id', $row->id)->update($line + $stamp());
            }
        };
        foreach ($new['kits'] as $key => $kit) {
            $lines = $kit['lines'];
            unset($kit['lines']);
            // The origin is only a note of which ready-made basket was copied; one of another center is ignored.
            if ($kit['kit_id'] !== null && ! DB::table('kits')->where('id', $kit['kit_id'])->where('center_id', $center)->exists()) {
                $kit['kit_id'] = null;
            }
            $row = is_int($key) ? $old['kits']->firstWhere('id', $key) : null;
            if ($row === null) {
                $id = (int) DB::table('distribution_kits')->insertGetId($kit + $stamp() + $create());
            } else {
                $id = (int) $row->id;
                DB::table('distribution_kits')->where('id', $id)->update($kit + $stamp());
            }
            $keptKits[] = $id;
            foreach ($lines as $lineKey => $line) {
                $item($lineKey, $line, $id);
            }
        }
        foreach ($new['items'] as $key => $line) {
            $item($key, $line, null);
        }
        DB::table('distribution_items')->whereIn('id', $old['items']->pluck('id')->diff($keptItems)->values()->all() ?: [0])->update($stamp() + ['deleted_at' => now()]);
        DB::table('distribution_kits')->whereIn('id', $old['kits']->pluck('id')->diff($keptKits)->values()->all() ?: [0])->update($stamp() + ['deleted_at' => now()]);
    }

    private static function text(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : ''));
    }

    /** A plain number of at most two decimals as "0.00", or null. */
    private static function number(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim(str_replace(',', '', (string) $value)) : '';

        return preg_match('/\A\d{1,7}(\.\d{1,2})?\z/', $value) === 1 ? Entitlement::decimal($value) : null;
    }
}
