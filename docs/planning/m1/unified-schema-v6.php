<?php

/*
 * Owner-approved 2026-12-10 (v6), decision ق2 of docs/planning/m3/full-transfer-exceptions.md:
 * 1,997 desktop payout rows sit on a valid list with no family (or a deleted one). They keep their list totals and are
 * imported with family_id NULL; the old family id stays in migration_exceptions. New lists always carry a family.
 */
$schema = require __DIR__.'/unified-schema-v5.php';
$schema['meta']['version'] = 'f2f-unified-v6';
$schema['tables']['payout_list_items']['columns']['family_id'] = 'fk:families|null|src:family_id';

return $schema;
