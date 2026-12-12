<?php

/*
 * Owner-approved 2026-12-12 (v8), docs/planning/distribution-expansion-2026-12.md §3.3: target audiences, lists without a
 * partner and budgets. Additive: two new tables, four new optional/defaulted columns on distributions, and a list may now
 * have a title instead of a partner. The transfer tool writes `audience = program_partners` for desktop distributions.
 */
$schema = require __DIR__.'/unified-schema-v7.php';
$schema['meta']['version'] = 'f2f-unified-v8';

$schema['tables']['distributions']['columns'] += [
    'audience' => 'enum:program_partners,selected_partners,criteria,manual,open_event,roster',
    'audience_criteria' => 'json|null',
    'budget_id' => 'fk:budgets|null',
    'in_kind_cost' => 'dec:15,2|null',
];

$schema['tables']['distribution_partners']['columns']['partner_program_id'] = 'fk:partner_programs|null|src:partner_donor_id';
$schema['tables']['distribution_partners']['columns']['title'] = 'str:100|null';

$schema['tables']['budgets'] = [
    'group' => 'distributions', 'scope' => 'center', 'unique' => [['center_id', 'name']],
    'columns' => [
        'name' => 'str:100', 'funder_partner_id' => 'fk:partners|null', 'funder_name' => 'str:150|null', 'amount' => 'dec:15,2',
        'currency' => 'enum:SYP,USD,EUR', 'starts_on' => 'date', 'ends_on' => 'date|null', 'notes' => 'text|null',
    ],
    'note' => 'money a funder gave for one distribution or a group of them; web only',
];

$schema['tables']['distribution_targets'] = [
    'group' => 'distributions', 'scope' => 'center', 'unique' => [['distribution_id', 'family_id']],
    'columns' => [
        'distribution_id' => 'fk:distributions', 'distribution_partner_id' => 'fk:distribution_partners|null', 'family_id' => 'fk:families',
        'source' => 'enum:criteria,manual,open_event,roster', 'note' => 'str:255|null',
    ],
    'note' => 'families chosen for a distribution whose audience is not a set of partners; web only',
];

return $schema;
