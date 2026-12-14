<?php

return [
    'title' => 'Item catalogue', 'intro' => 'Items handed out in kind, and ready-made baskets. Editing here never changes a distribution already set up.',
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
