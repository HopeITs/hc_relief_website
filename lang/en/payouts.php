<?php

return [
    'errors' => [
        'no_scale' => 'Choose a payout scale with steps for the cash distribution before generating the list.',
        'no_items' => 'Add at least one item to the in-kind distribution before generating the list.',
        'frozen' => 'The list is approved and frozen; only late additions are possible.',
        'empty' => 'There are no families on the list to approve.',
        'late_state' => 'Late additions are possible only after the list is approved and before the receipt is approved.',
        'not_funded' => 'This family is not currently funded through this list\'s partner and program.',
        'already_listed' => 'The family is already on a list of this distribution.',
        'no_price' => 'This family cannot be priced: its member count is not covered by the scale, or it has no members.',
    ],
];
