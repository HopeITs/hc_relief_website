<?php

/*
 * Owner-approved M3 amendment, 2026-12-08: six sampled legacy member-count snapshots have
 * NumberOfBeneficiaries = NULL. Preserve unknown as NULL rather than inventing a zero.
 * Every other table, field, relationship, index and transformation remains the approved v2 design.
 */
$schema = require __DIR__.'/unified-schema-v2.php';
$schema['meta']['version'] = 'f2f-unified-v3';
$schema['tables']['family_member_count_snapshots']['columns']['beneficiaries_count'] = 'smallint|null|src:NumberOfBeneficiaries';

return $schema;
