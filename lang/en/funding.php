<?php

return [
    'title' => 'Funding', 'intro' => 'The funder and partner of this family. A family is active with one funder at a time.',
    'current' => 'Current funding', 'active' => 'Active', 'ended' => 'Ended', 'through' => 'through',
    'none' => 'Not active in any program.', 'activate' => 'Activate funding', 'move' => 'Move funding', 'activate_button' => 'Activate',
    'choose_program' => 'Choose a funder', 'program_first' => 'Choose the funder first', 'choose' => 'Choose a partner', 'program' => 'Funder', 'partner' => 'Partner', 'status' => 'Status',
    'activated_on' => 'Activated on', 'first_received_on' => 'First aid received', 'deactivated_on' => 'Ended on',
    'deactivate' => 'End funding', 'confirm_deactivate' => 'End funding', 'cancel' => 'Cancel',
    'not_yet' => 'Not yet', 'unknown' => 'Not recorded',
    'derived' => 'inferred',
    'derived_hint' => 'Dates marked "inferred" come from the desktop system: the first distribution the family received. Dates of new activations are the ones entered here.',
    'switch' => 'End it there and activate here', 'switch_hint' => 'The current funding ends on the activation date above, and the new one starts the same day, in one step.',
    'history' => 'Funding history', 'no_history' => 'No funding yet', 'no_history_hint' => 'Activate the family in a program to start its history.',
    'no_options' => 'No active partner and program links in this center. Link programs to partners first.',
    'activated' => 'Funding activated.', 'deactivated' => 'Funding ended.',
    'errors' => [
        'link' => 'Choose an active funder and partner of this center.',
        'already_here' => 'The family is already active on this program and partner.',
        'active_elsewhere' => 'The family is active in :program (:code) through :partner. End it there first, or move it here.',
        'concurrent' => 'Someone changed this family\'s funding at the same time. Reload and try again.',
        'not_active' => 'This funding has already ended.',
        'date' => 'Enter a valid date.', 'future' => 'The date cannot be in the future.',
        'before_activation' => 'The end date cannot be before the activation date (:date).',
    ],
];
