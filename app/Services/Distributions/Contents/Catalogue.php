<?php

namespace App\Services\Distributions\Contents;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\ArabicSearch;
use App\Support\Filters\Multi;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schema v9: the item catalogue and the ready-made baskets (kits) of a center. A distribution copies what it takes, so
 * editing here never changes a distribution. Items are switched off, not deleted. Viewing needs distributions.view,
 * writing distributions.manage.
 */
final class Catalogue
{
    public const MAX_LINES = 40;

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit) {}

    public function authorize(Account $actor, int $center, string $capability = 'distributions.view'): void
    {
        AccountAccess::forget();
        abort_unless($this->access->check($actor, $center, $capability), 403);
    }

    public function canManage(Account $actor, int $center): bool
    {
        AccountAccess::forget();

        return $this->access->check($actor, $center, 'distributions.manage');
    }

    public function categories(): Collection
    {
        return DB::table('item_categories')->orderBy('sort_order')->orderBy('id')->get(['id', 'name_ar', 'name_en', 'is_active']);
    }

    /** @param array{search?: string, category?: int|string|null} $filters */
    public function items(Account $actor, int $center, array $filters = []): LengthAwarePaginator
    {
        $this->authorize($actor, $center);
        $search = trim((string) ($filters['search'] ?? ''));

        return DB::table('catalog_items as ci')->join('item_categories as c', 'c.id', '=', 'ci.category_id')
            ->where('ci.center_id', $center)->whereNull('ci.deleted_at')
            ->when($search !== '', fn ($q) => $q->where(ArabicSearch::column('ci.name'), 'like', '%'.ArabicSearch::fold($search).'%'))
            ->when(Multi::ids($filters['category'] ?? null) !== [], fn ($q) => $q->whereIn('ci.category_id', Multi::ids($filters['category'])))
            ->orderBy('c.sort_order')->orderBy('ci.name')->orderBy('ci.id')
            ->select(['ci.id', 'ci.name', 'ci.unit', 'ci.category_id', 'ci.is_active', 'c.name_ar as category_ar', 'c.name_en as category_en'])
            ->paginate(30);
    }

    /** The items that can be chosen now, for pickers. */
    public function activeItems(int $center): Collection
    {
        return DB::table('catalog_items')->where('center_id', $center)->whereNull('deleted_at')->where('is_active', true)->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'unit', 'category_id']);
    }

    /** @param array{name?: mixed, unit?: mixed, category_id?: mixed, is_active?: mixed} $input */
    public function saveItem(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $name = self::clean($input['name'] ?? '');
        $unit = self::clean($input['unit'] ?? '');
        $category = (int) ($input['category_id'] ?? 0);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = __('catalogue.errors.item_name');
        }
        if ($unit === '' || mb_strlen($unit) > 40) {
            $errors['unit'] = __('catalogue.errors.unit');
        }
        if (! DB::table('item_categories')->where('id', $category)->exists()) {
            $errors['category_id'] = __('catalogue.errors.category');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $data = ['name' => $name, 'unit' => $unit, 'category_id' => $category, 'is_active' => filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOL)];

        return DB::transaction(function () use ($actor, $center, $id, $data) {
            $before = $id === null ? null : DB::table('catalog_items')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            if (DB::table('catalog_items')->where('center_id', $center)->where('name', $data['name'])->where('unit', $data['unit'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['name' => __('catalogue.errors.item_duplicate')]);
            }
            $changes = AccountAuditTrail::changes($before ?? [], $data);
            if ($before && $changes === null) {
                return $id;
            }
            $stamp = ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($before === null) {
                $id = (int) DB::table('catalog_items')->insertGetId($data + $stamp + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('catalog_items')->where('id', $id)->update($data + $stamp);
            }
            $this->audit->record($actor->id, $before ? 'distributions.item_updated' : 'distributions.item_created', 'succeeded', $center, 'catalog_items', $id, $changes);

            return $id;
        });
    }

    /**
     * The catalogue item of this name and unit, adding it when it is new (under "other" when no category is given).
     * Used while a distribution or basket is being saved; the caller has checked the capability.
     *
     * @return object{id: int, category_id: int}
     */
    public function match(Account $actor, int $center, string $name, string $unit, ?int $category): object
    {
        $find = fn () => DB::table('catalog_items')->where('center_id', $center)->where('name', $name)->where('unit', $unit)->first(['id', 'category_id', 'deleted_at']);
        if ($row = $find()) {
            return $row;
        }
        $category ??= (int) DB::table('item_categories')->orderByDesc('sort_order')->orderByDesc('id')->value('id');
        DB::table('catalog_items')->insert(['center_id' => $center, 'category_id' => $category, 'name' => $name, 'unit' => $unit, 'is_active' => true,
            'created_at' => now(), 'created_by' => $actor->id, 'updated_at' => now(), 'updated_by' => $actor->id]);

        return $find();
    }

    // Kits ----------------------------------------------------------------------------------------------------------

    public function kits(Account $actor, int $center): Collection
    {
        $this->authorize($actor, $center);
        $lines = $this->kitLines($center);

        return DB::table('kits')->where('center_id', $center)->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'notes', 'is_active'])
            ->map(function ($kit) use ($lines) {
                $kit->lines = $lines->get($kit->id, collect());

                return $kit;
            });
    }

    private function kitLines(int $center): Collection
    {
        return DB::table('kit_lines as l')->join('catalog_items as ci', 'ci.id', '=', 'l.catalog_item_id')->where('l.center_id', $center)->whereNull('l.deleted_at')->orderBy('l.id')
            ->get(['l.id', 'l.kit_id', 'l.catalog_item_id', 'l.quantity', 'ci.name', 'ci.unit', 'ci.category_id'])->groupBy('kit_id');
    }

    public function findKit(Account $actor, int $center, int $id): object
    {
        $kit = $this->kits($actor, $center)->firstWhere('id', $id);
        abort_if($kit === null, 404);

        return $kit;
    }

    /** @param array{name?: mixed, notes?: mixed, is_active?: mixed, lines?: mixed} $input  lines = list of ['catalog_item_id', 'quantity'] */
    public function saveKit(Account $actor, int $center, ?int $id, array $input): int
    {
        $this->authorize($actor, $center, 'distributions.manage');
        $name = self::clean($input['name'] ?? '');
        $notes = trim((string) ($input['notes'] ?? ''));
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = __('catalogue.errors.kit_name');
        }
        if (mb_strlen($notes) > 5000) {
            $errors['notes'] = __('catalogue.errors.notes');
        }
        $known = DB::table('catalog_items')->where('center_id', $center)->whereNull('deleted_at')->pluck('id')->flip();
        $lines = [];
        foreach (is_array($input['lines'] ?? null) ? array_values($input['lines']) : [] as $i => $line) {
            $item = (int) ($line['catalog_item_id'] ?? 0);
            $quantity = trim(str_replace(',', '', (string) ($line['quantity'] ?? '')));
            if ($item === 0 && $quantity === '') {
                continue; // an untouched blank row
            }
            if (! $known->has($item)) {
                $errors["lines.$i.catalog_item_id"] = __('catalogue.errors.line_item');
            } elseif (isset($lines[$item])) {
                $errors["lines.$i.catalog_item_id"] = __('catalogue.errors.line_duplicate');
            }
            if (preg_match('/\A\d{1,7}(\.\d{1,2})?\z/', $quantity) !== 1 || (float) $quantity <= 0) {
                $errors["lines.$i.quantity"] = __('catalogue.errors.quantity');
            }
            $lines[$item] = Entitlement::decimal($quantity);
        }
        if ($lines === [] && ! $errors) {
            $errors['lines'] = __('catalogue.errors.no_lines');
        }
        if (count($lines) > self::MAX_LINES) {
            $errors['lines'] = __('catalogue.errors.too_many', ['max' => self::MAX_LINES]);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $data = ['name' => $name, 'notes' => $notes === '' ? null : $notes, 'is_active' => filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOL)];

        return DB::transaction(function () use ($actor, $center, $id, $data, $lines) {
            $before = $id === null ? null : DB::table('kits')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);
            // The name is unique per center, deleted baskets included: a new basket of a deleted name takes its row back.
            $clash = DB::table('kits')->where('center_id', $center)->where('name', $data['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->lockForUpdate()->first();
            if ($clash && ($clash->deleted_at === null || $id !== null)) {
                throw ValidationException::withMessages(['name' => __('catalogue.errors.kit_duplicate')]);
            }
            $old = $id === null ? collect() : DB::table('kit_lines')->where('kit_id', $id)->whereNull('deleted_at')->pluck('quantity', 'catalog_item_id');
            $changes = AccountAuditTrail::changes($before ?? [], $data) ?? [];
            $text = fn ($list) => collect($list)->map(fn ($q, $item) => "$item:$q")->sort()->implode(' ');
            if ($text($old) !== $text($lines)) {
                $changes[] = ['field' => 'lines', 'before' => $text($old), 'after' => $text($lines)];
            }
            if ($before && $changes === []) {
                return $id;
            }
            $stamp = ['updated_at' => now(), 'updated_by' => $actor->id];
            if ($id === null && $clash) {
                $id = (int) $clash->id;
            }
            if ($id === null) {
                $id = (int) DB::table('kits')->insertGetId($data + $stamp + ['center_id' => $center, 'created_at' => now(), 'created_by' => $actor->id]);
            } else {
                DB::table('kits')->where('id', $id)->update($data + $stamp + ['deleted_at' => null]);
            }
            DB::table('kit_lines')->where('kit_id', $id)->whereNull('deleted_at')->update($stamp + ['deleted_at' => now()]);
            foreach ($lines as $item => $quantity) {
                DB::table('kit_lines')->insert($stamp + ['center_id' => $center, 'kit_id' => $id, 'catalog_item_id' => $item, 'quantity' => $quantity, 'created_at' => now(), 'created_by' => $actor->id]);
            }
            $this->audit->record($actor->id, $before ? 'distributions.kit_updated' : 'distributions.kit_created', 'succeeded', $center, 'kits', $id, $changes);

            return $id;
        });
    }

    /** Soft delete: distributions that used the basket hold their own copy. */
    public function deleteKit(Account $actor, int $center, int $id): void
    {
        $this->authorize($actor, $center, 'distributions.manage');
        DB::transaction(function () use ($actor, $center, $id) {
            $before = DB::table('kits')->where('id', $id)->where('center_id', $center)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($before === null, 404);
            $stamp = ['deleted_at' => now(), 'updated_at' => now(), 'updated_by' => $actor->id];
            DB::table('kit_lines')->where('kit_id', $id)->whereNull('deleted_at')->update($stamp);
            DB::table('kits')->where('id', $id)->update($stamp);
            $this->audit->record($actor->id, 'distributions.kit_deleted', 'succeeded', $center, 'kits', $id, [['field' => 'name', 'before' => $before->name, 'after' => null]]);
        });
    }

    private static function clean(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', is_scalar($value) ? (string) $value : ''));
    }
}
