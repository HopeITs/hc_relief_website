<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the owner-approved v9 amendment to databases that already exist: item categories, the item catalogue, ready-made
 * baskets and entitlement by family size. Additive and safe to run again: nothing is dropped and no row is rewritten. On a
 * fresh database the generated migrations have already created the tables and only the starting categories are added.
 */
return new class extends Migration
{
    private const CATEGORIES = [
        ['غذائية', 'Food'], ['نظافة', 'Hygiene'], ['مفروشات وأغطية', 'Bedding and blankets'], ['ملابس', 'Clothing'],
        ['مدرسية', 'School supplies'], ['وقود وتدفئة', 'Fuel and heating'], ['طبية', 'Medical'], ['أخرى', 'Other'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('item_categories')) {
            Schema::create('item_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name_ar', 255);
                $table->string('name_en', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        $this->table('catalog_items', ['category_id' => 'item_categories'], function (Blueprint $table): void {
            $table->unsignedBigInteger('category_id')->index('catalog_items_category_id_ix');
            $table->string('name', 150);
            $table->string('unit', 40);
            $table->boolean('is_active')->default(true);
        }, ['center_id', 'name', 'unit']);

        $this->table('kits', [], function (Blueprint $table): void {
            $table->string('name', 100);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
        }, ['center_id', 'name']);

        $this->table('kit_lines', ['kit_id' => 'kits', 'catalog_item_id' => 'catalog_items'], function (Blueprint $table): void {
            $table->unsignedBigInteger('kit_id')->index('kit_lines_kit_id_ix');
            $table->unsignedBigInteger('catalog_item_id')->index('kit_lines_catalog_item_id_ix');
            $table->decimal('quantity', 10, 2);
        });

        $this->table('distribution_kits', ['distribution_id' => 'distributions', 'kit_id' => 'kits'], function (Blueprint $table): void {
            $table->unsignedBigInteger('distribution_id')->index('distribution_kits_distribution_id_ix');
            $table->unsignedBigInteger('kit_id')->nullable()->index('distribution_kits_kit_id_ix');
            $table->string('name', 100);
            $table->decimal('quantity', 10, 2);
            $table->enum('basis', ['per_family', 'per_member', 'tiers']);
            $table->json('rule')->nullable();
        });

        if (! Schema::hasColumn('distribution_items', 'distribution_kit_id')) {
            Schema::table('distribution_items', function (Blueprint $table): void {
                $table->enum('basis', ['per_family', 'per_member', 'tiers'])->change();
                $table->unsignedBigInteger('distribution_kit_id')->nullable()->after('basis');
                $table->unsignedBigInteger('catalog_item_id')->nullable()->after('distribution_kit_id');
                $table->unsignedBigInteger('category_id')->nullable()->after('catalog_item_id');
                $table->json('rule')->nullable()->after('category_id');
                foreach (['distribution_kit_id' => 'distribution_kits', 'catalog_item_id' => 'catalog_items', 'category_id' => 'item_categories'] as $column => $on) {
                    $table->index($column, "distribution_items_{$column}_ix");
                    $table->foreign($column, "distribution_items_{$column}_fk")->references('id')->on($on)->restrictOnDelete()->restrictOnUpdate();
                }
            });
        }

        if (! DB::table('item_categories')->exists()) {
            foreach (self::CATEGORIES as $order => [$ar, $en]) {
                DB::table('item_categories')->insert(['name_ar' => $ar, 'name_en' => $en, 'sort_order' => ($order + 1) * 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** A center table with the usual id, audit and soft-delete columns, created only when it is missing. */
    private function table(string $name, array $references, Closure $columns, ?array $unique = null): void
    {
        if (Schema::hasTable($name)) {
            return;
        }
        Schema::create($name, function (Blueprint $table) use ($name, $references, $columns, $unique): void {
            $table->id();
            $table->unsignedBigInteger('center_id');
            $table->integer('legacy_id')->nullable();
            $columns($table);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->index('center_id', "{$name}_center_id_ix");
            $table->index('created_by', "{$name}_created_by_ix");
            $table->index('updated_by', "{$name}_updated_by_ix");
            $table->unique(['center_id', 'legacy_id'], "{$name}_center_id_legacy_id_uq");
            if ($unique !== null) {
                $table->unique($unique, $name.'_'.implode('_', $unique).'_uq');
            }
            foreach (['center_id' => 'centers', 'created_by' => 'accounts', 'updated_by' => 'accounts'] + $references as $column => $on) {
                $table->foreign($column, "{$name}_{$column}_fk")->references('id')->on($on)->restrictOnDelete()->restrictOnUpdate();
            }
        });
    }

    /** Keeps the columns and their data, like the earlier additive amendments. */
    public function down(): void {}
};
