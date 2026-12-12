<?php

return [
    'title' => 'Budgets', 'intro' => 'What funders gave, and how much of it is planned, delivered and left. Partner balances are not affected.',
    'new' => 'New budget', 'back' => 'All budgets', 'edit' => 'Edit', 'save' => 'Save', 'cancel' => 'Cancel', 'delete' => 'Delete budget', 'excel' => 'Export Excel', 'print' => 'Print',
    'saved' => 'Budget saved.', 'deleted' => 'Budget deleted.', 'linked' => 'Distribution added to the budget.', 'unlinked' => 'Distribution removed from the budget.',
    'confirm_delete' => 'Delete this budget? One with distributions cannot be deleted.', 'confirm_unlink' => 'Remove this distribution from the budget? Its in-kind cost is cleared.',
    'currencies' => ['SYP' => 'Syrian pound', 'USD' => 'US dollar', 'EUR' => 'Euro'],
    'fields' => ['name' => 'Budget name', 'funder' => 'Funder', 'funder_partner' => 'Funder (existing partner)', 'funder_name' => 'Or funder name', 'amount' => 'Amount', 'currency' => 'Currency',
        'period' => 'Period', 'starts_on' => 'From', 'ends_on' => 'To', 'notes' => 'Notes'],
    'no_partner' => 'Not a partner', 'funder_hint' => 'Pick a partner or type the name, only one of the two.',
    'planned' => 'Planned', 'delivered' => 'Delivered', 'admin' => 'Admin costs', 'remaining' => 'Remaining', 'unallocated' => 'Unallocated',
    'draft_note' => 'Drafts not counted: :amount',
    'figures_hint' => 'Planned: approved lists. Remaining = amount − delivered − admin. Unallocated = amount − planned − admin.',
    'over' => 'Planned and admin costs exceed the amount by :amount (:currency).', 'over_badge' => 'Over', 'incomplete_badge' => 'Data missing',
    'incomplete' => 'Distributions not fully counted: :count. See the mark beside each.',
    'issues' => ['no_rate' => 'Exchange rate missing', 'no_cost' => 'Cost missing'], 'outside_period' => 'Outside the budget period',
    'distributions' => 'Distributions', 'distribution' => 'Distribution', 'date' => 'Date', 'families' => 'Families', 'received_families' => 'Received', 'received_short' => '(:count received)', 'note' => 'Note',
    'no_distributions' => 'No distribution on this budget yet', 'no_distributions_hint' => 'Add one below, or choose the budget on the distribution form.',
    'link_label' => 'Add a distribution', 'choose_distribution' => 'Choose a distribution', 'link' => 'Add', 'unlink' => 'Remove',
    'summary' => 'Summary', 'field' => 'Item', 'value' => 'Value', 'empty' => 'No budgets', 'empty_hint' => 'Add a budget, then add one or more distributions to it.',
    'approval_over' => 'Note: approving this list exceeds the budget ":name" by :over (:currency). You can still approve.',
    'errors' => [
        'name' => 'The budget name is required, up to 100 characters.', 'duplicate' => 'A budget with this name exists in this center.', 'funder' => 'Pick a partner as funder or type a name, one of the two.',
        'amount' => 'The amount is a positive number with at most two decimals.', 'currency' => 'Choose the currency.', 'date' => 'Invalid date.', 'period' => 'The end date is before the start date.', 'notes' => 'The notes are too long.',
        'currency_fixed' => 'Distributions of this budget have costs in its currency, so the currency cannot change.', 'in_use' => 'This budget has distributions, so it cannot be deleted. Remove them first.',
        'already_linked' => 'This distribution is on another budget.', 'needs_rate' => 'Enter the exchange rate of the distribution ":name" first; the budget is not in Syrian pounds.',
    ],
];
