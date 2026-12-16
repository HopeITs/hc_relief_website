<?php

return [
    'title' => 'Payouts without a family', 'intro' => 'Payout rows that came from the desktop without a family (the link was lost there). They still count in the lists and totals. Enter the family code for each row, here or from a file.',
    'warning' => ':n payout rows have no family (:received of them received, amount :amount). Each needs a family: download the file, add the family code beside each row and upload it here, or type the code on the row.',
    'download' => 'Download a file to fill in', 'upload' => 'Upload the filled file', 'apply_file' => 'Apply the file',
    'file_hint' => 'The CSV opens in Excel. Fill only the family_code column and leave the others. Empty rows are ignored; errors are shown with their line numbers.',
    'row' => 'Row', 'distribution' => 'Distribution', 'date' => 'Date', 'partner' => 'Partner', 'members' => 'Members', 'amount' => 'Amount', 'received' => 'Received', 'family_code' => 'Family code',
    'yes' => 'Yes', 'no' => 'No', 'saved' => 'The family was saved on the row.', 'imported' => ':n rows were applied from the file.', 'line' => 'Line :line',
    'empty' => 'No rows without a family', 'empty_hint' => 'Every payout row is linked to its family.',
    'notice' => 'Payout rows without a family are waiting to be filled in: :n.', 'open' => 'Open the page',
    'errors' => [
        'row' => 'The row does not exist or already has a family.',
        'family' => 'No family with code ":code" in this center.',
        'twice' => 'Family ":code" is already on this list; a family is not repeated on one list.',
        'columns' => 'The file must have the columns row_id and family_code.',
    ],
];
