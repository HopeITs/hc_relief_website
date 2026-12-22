<?php

// Input rules of the desktop forms and the guide rail beside the web forms.
return [
    'required' => ':field is required.', 'empty_before' => ':field is empty in the old record.',
    'distributed_on' => 'Distribution month',
    'code_length' => 'The family code must be 5 characters.', 'code_taken' => 'This family code is already used.', 'code_change' => 'Note: a family code should not change after entry.',
    'phone' => 'Only digits, spaces, / - and + are accepted.', 'arabic_only' => 'Use Arabic letters only.', 'latin_only' => 'Use English letters only.',
    'digits_only' => 'The national number is digits only.', 'national_length' => 'Note: the national number is not 11 digits.',
    'rail_title' => 'Form sections', 'filled' => ':filled of :total', 'before_save' => ':count left before saving', 'ready' => 'Ready to save', 'warnings' => 'Notes (they do not stop saving)',
    'unsaved' => 'Unsaved changes', 'leave' => 'There are unsaved changes.',
    'no_partner' => 'No partner and status set for this family yet (Funding tab).', 'no_receiver' => 'No receiver set for this family yet (People tab).',
];
