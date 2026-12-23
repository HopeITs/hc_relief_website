<?php

return [
    'current' => 'In use now: the :year criteria', 'current_hint' => 'All active criteria of the latest year are used together. Adding a criterion for a newer year makes that year the one in use. A family meeting several is counted once, under the first in order.',
    'counting' => 'Counting the families…',
    'families_matching' => 'families meet the criteria now.', 'show_families' => 'Show the families', 'in_use' => 'In use', 'older_year' => 'Earlier year — not used', 'families_count' => 'Families: :count',
    'title' => 'Eligibility criteria', 'intro' => 'The fields are fixed in the system; you edit the conditions and their values. The result is guidance for search and complaints and never changes a family or a payout list.',
    'create' => 'New criterion', 'edit' => 'Edit', 'delete' => 'Delete', 'delete_confirm' => 'Permanently delete this criterion and its conditions?', 'save' => 'Save criterion', 'cancel' => 'Cancel', 'saved' => 'Criterion saved.', 'deleted' => 'Criterion deleted.',
    'valid_from' => 'Starts on', 'valid_to' => 'Ends on', 'error_period' => 'Enter a valid start and end date (the end is not before the start).',
    'name_ar' => 'Arabic name', 'name_en' => 'English name', 'year' => 'Year', 'program' => 'Program', 'all_programs' => 'All programs', 'sort_order' => 'Order', 'active' => 'Active', 'inactive' => 'Inactive', 'activate' => 'Activate', 'deactivate' => 'Deactivate',
    'conditions' => 'Conditions', 'conditions_hint' => 'A criterion matches a family when every normal condition holds and no exclusion condition holds.', 'add_condition' => 'Add condition', 'remove_condition' => 'Remove condition',
    'field' => 'Field', 'operator' => 'Operator', 'value' => 'Value', 'from' => 'From', 'to' => 'To', 'choose' => 'Choose…', 'exclusion' => 'Exclusion', 'note' => 'Note',
    'empty' => 'No criteria.', 'empty_hint' => 'Add a criterion or run the 2026 criteria seeder.',
    'error_name' => 'The criterion name is required and at most 255 characters.', 'error_year' => 'Enter a valid year.', 'error_program' => 'The program does not exist.', 'error_condition' => 'The condition value does not fit the field and operator.',
    'error_none' => 'Add at least one condition.', 'error_only_exclusions' => 'At least one normal condition is needed besides exclusions.',
    'check_title' => 'Check a family', 'check_hint' => 'Enter a family code to see why it is inside or outside the criteria.', 'center' => 'Center', 'family_code' => 'Family code', 'check' => 'Check', 'check_not_found' => 'No family has this code.',
    'inside' => 'Inside criteria', 'outside' => 'Outside criteria', 'matches' => 'matches', 'no_match' => 'does not match', 'failed' => 'Condition not met', 'excluded_by' => 'Excluded by', 'no_visit' => 'No completed visit: the result rests on the head of family only.',
    'unknown' => 'Unknown',
    'fields' => [
        'head_age' => 'Head of family age', 'head_sex' => 'Head of family sex', 'head_marital' => 'Head of family marital status', 'members_count' => 'Family size', 'owned_properties' => 'Properties owned (not sold)',
        'has_small_project' => 'Has a small project', 'has_solar_not_charity' => 'Solar power not from a church or charity', 'has_fatal_disease' => 'Malignant illness', 'has_disability' => 'Disability', 'has_kidney_failure' => 'Kidney failure', 'has_severe_illness' => 'Malignant illness, disability or kidney failure',
    ],
    'operators' => ['eq' => 'equals', 'neq' => 'does not equal', 'gte' => 'at least', 'lte' => 'at most', 'between' => 'between', 'in' => 'is one of', 'not_in' => 'is not one of', 'is_true' => 'yes', 'is_false' => 'no'],
    'options' => ['head_sex' => ['male' => 'Male', 'female' => 'Female']],
    'column' => 'Eligibility', 'filter' => 'Eligibility',
];
