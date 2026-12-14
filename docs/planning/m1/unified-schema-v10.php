<?php

/*
 * Owner-approved 2026-12-14 (v10), docs/planning/distribution-expansion-2026-12.md §3.6: who collected when it was not the
 * registered receiver. Additive: three optional columns on payout_list_items.
 */
$schema = require __DIR__.'/unified-schema-v9.php';
$schema['meta']['version'] = 'f2f-unified-v10';

$schema['tables']['payout_list_items']['columns'] += [
    'proxy_name' => 'str:100|null|new',
    'proxy_relation' => 'str:60|null|new',
    'proxy_outside' => 'bool|null|new',
];

return $schema;
