<?php

/*
 * Owner-approved 2026-12-12 (v7), docs/planning/distribution-expansion-2026-12.md §3.1: distribution appointments become
 * calendar entries. All new columns are nullable. `slot_time` keeps the desktop text; `start_time` (HH:MM) is derived from it.
 */
$schema = require __DIR__.'/unified-schema-v6.php';
$schema['meta']['version'] = 'f2f-unified-v7';
$schema['tables']['distribution_slots']['columns'] += [
    'start_time' => 'str:5|null|src:time|tx:clock',
    'end_time' => 'str:5|null',
    'location' => 'str:150|null',
    'note' => 'str:255|null',
    'cancelled_at' => 'datetime|null',
    'cancel_reason' => 'str:255|null',
    'postponed_from' => 'date|null',
];

return $schema;
