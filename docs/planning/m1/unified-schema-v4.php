<?php

/* Owner-approved 2026-12-08: retain the archived workexp.Average value 1,000,000 exactly. */
$schema = require __DIR__.'/unified-schema-v3.php';
$schema['meta']['version'] = 'f2f-unified-v4';
$schema['tables']['legacy_scoring_rules']['columns']['mark'] = 'dec:15,4';

return $schema;
