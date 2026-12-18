<?php

/*
 * Owner plan approved 2026-12-18 (v11), meeting of 18-12-2026: cities (a letter before the family code), the place of a
 * distribution, the QR token of a family card, "suitable for a visit", and criteria that apply to a period. Additive: one new
 * table and optional columns; nothing is renamed or rewritten, and existing codes stay as they are.
 */
$schema = require __DIR__.'/unified-schema-v10.php';
$schema['meta']['version'] = 'f2f-unified-v11';

$schema['tables']['cities'] = [
    'group' => 'lookups', 'scope' => 'global',
    'columns' => ['code' => 'str:2|unique', 'name_ar' => 'str:100', 'name_en' => 'str:100|null', 'is_active' => 'bool'],
    'note' => 'the letter shown before a family code (A = Aleppo, H = Hama, D = Damascus); web only',
];

$schema['tables']['families']['columns'] += [
    'city_id' => 'fk:cities|null',
    'qr_token' => 'str:40|null|unique',
    'visit_suitable' => 'bool|null',
];

$schema['tables']['distributions']['columns'] += [
    'city_id' => 'fk:cities|null',
    'location' => 'str:150|null',
];

$schema['tables']['eligibility_criteria']['columns'] += [
    'valid_from' => 'date|null',
    'valid_to' => 'date|null',
];

return $schema;
