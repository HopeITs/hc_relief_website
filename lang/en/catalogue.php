<?php

return [
    'title' => 'Scales and baskets', 'intro' => 'The amount by family size, what each basket holds, and the items. Editing here never changes a distribution already set up.',
    'kits_intro' => 'Ready-made baskets, copied into an in-kind distribution when chosen.', 'items_intro' => 'Items handed out in kind. One that is off is not offered, and stays in the baskets that hold it.',
    'scales_intro' => 'Each family size has an amount. A family larger than the last step gets the last step\'s amount.', 'more_steps' => 'More steps: :count', 'or_more' => 'or more',
    'scale_used' => 'Distributions using this scale: :count. If you change the steps, the edit is saved as a new scale and these distributions stay on this one with its amounts.',
    'scale_copied' => 'Distributions use this scale, so it was not changed. The edit was saved as a new scale named “:name”. If a budget uses the old scale, choose the new one there.',
    'stop' => 'Switch selected off', 'start' => 'Switch selected on', 'items_search' => 'Search by item name or category', 'pick_items' => 'Select every item of this page',
    'switched_off' => '{0} The selected items were already off.|{1} 1 item switched off.|[2,*] :count items switched off.',
    'switched_on' => '{0} The selected items were already on.|{1} 1 item switched on.|[2,*] :count items switched on.',
    'tab_items' => 'Items', 'tab_kits' => 'Baskets', 'center' => 'Center', 'search' => 'Search', 'all' => 'All',
    'name' => 'Name', 'unit' => 'Unit', 'unit_hint' => 'For example: kg, litre, box, piece.', 'category' => 'Category', 'active' => 'Active', 'inactive' => 'Off', 'status' => 'Status', 'actions' => 'Actions',
    'add_item' => 'Add item', 'edit_item' => 'Edit item', 'items_empty' => 'No items yet', 'items_empty_hint' => 'Add one here, or type it in an in-kind distribution and it is added.',
    'add_kit' => 'New basket', 'edit_kit' => 'Edit basket', 'copy' => 'Copy', 'copy_name' => ':name (copy)', 'notes' => 'Note', 'contents' => 'Contents', 'quantity' => 'Quantity in one basket',
    'item' => 'Item', 'choose_item' => 'Choose an item', 'add_line' => 'Add line', 'kits_empty' => 'No baskets yet', 'kits_empty_hint' => 'Add the items first, then put them in a basket.',
    'edit' => 'Edit', 'view' => 'View', 'save' => 'Save', 'cancel' => 'Cancel', 'remove' => 'Remove', 'delete' => 'Delete basket', 'confirm_delete' => 'Delete this basket? Distributions that used it are not affected.',
    'saved' => 'Saved.', 'deleted' => 'Basket deleted.',
    'errors' => [
        'item_name' => 'An item needs a name of up to 150 characters.', 'unit' => 'A unit of up to 40 characters is needed.', 'category' => 'Choose a category.',
        'item_duplicate' => 'An item with this name and unit exists.', 'kit_name' => 'A basket needs a name of up to 100 characters.', 'kit_duplicate' => 'A basket of this name exists.', 'notes' => 'The note is too long.',
        'line_item' => 'Choose the item.', 'line_duplicate' => 'The item is twice in the basket.', 'quantity' => 'The quantity is a positive number with at most two decimals.', 'no_lines' => 'Add at least one item.', 'too_many' => 'At most :max items.',
    ],
    // The needs sheet of a distribution
    'needs_title' => 'Needs sheet', 'needs_intro' => 'What has to be prepared for the lists of this distribution. Approved is fixed; drafts may change.',
    'list' => 'List', 'all_lists' => 'All lists', 'approved' => 'Approved', 'draft' => 'Draft', 'total' => 'Total', 'families' => 'Families',
    'items_section' => 'Items', 'kits_section' => 'Baskets', 'per_family' => 'Spread over families', 'spread' => ':families families × :count',
    'kit' => 'Basket', 'baskets' => 'Baskets', 'needs_empty' => 'No families on the lists yet', 'needs_empty_hint' => 'Generate the payout lists first; the needs show here.',
    'excel' => 'Excel', 'print' => 'Print', 'back' => 'The distribution', 'category_total' => 'Category',
];
