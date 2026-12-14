<?php

/*
 * Owner-approved 2026-12-14 (v9), docs/planning/distribution-expansion-2026-12.md §3.2: the basics of in-kind
 * distributions: item categories, an item catalogue, ready-made baskets and baskets or items by family size.
 * Additive: five new tables, four new optional columns on distribution_items and one more value of its `basis`.
 */
$schema = require __DIR__.'/unified-schema-v8.php';
$schema['meta']['version'] = 'f2f-unified-v9';

$schema['tables']['item_categories'] = [
    'group' => 'lookups', 'scope' => 'lookup', 'note' => 'categories of in-kind items; web only',
];

$schema['tables']['catalog_items'] = [
    'group' => 'distributions', 'scope' => 'center', 'unique' => [['center_id', 'name', 'unit']],
    'columns' => ['category_id' => 'fk:item_categories', 'name' => 'str:150', 'unit' => 'str:40', 'is_active' => 'bool'],
    'note' => 'items that can be handed out; web only',
];

$schema['tables']['kits'] = [
    'group' => 'distributions', 'scope' => 'center', 'unique' => [['center_id', 'name']],
    'columns' => ['name' => 'str:100', 'notes' => 'text|null', 'is_active' => 'bool'],
    'note' => 'ready-made baskets; copied into a distribution, never linked live; web only',
];

$schema['tables']['kit_lines'] = [
    'group' => 'distributions', 'scope' => 'center',
    'columns' => ['kit_id' => 'fk:kits', 'catalog_item_id' => 'fk:catalog_items', 'quantity' => 'dec:10,2'],
    'note' => 'quantity inside one basket; web only',
];

$schema['tables']['distribution_kits'] = [
    'group' => 'distributions', 'scope' => 'center',
    'columns' => [
        'distribution_id' => 'fk:distributions', 'kit_id' => 'fk:kits|null', 'name' => 'str:100', 'quantity' => 'dec:10,2',
        'basis' => 'enum:per_family,per_member,tiers', 'rule' => 'json|null',
    ],
    'note' => 'a basket of one distribution and how many a family gets; its contents are distribution_items; web only',
];

$schema['tables']['distribution_items']['columns']['basis'] = 'enum:per_family,per_member,tiers';
$schema['tables']['distribution_items']['columns'] += [
    'distribution_kit_id' => 'fk:distribution_kits|null',
    'catalog_item_id' => 'fk:catalog_items|null',
    'category_id' => 'fk:item_categories|null',
    'rule' => 'json|null',
];

return $schema;
